import argparse
import gc
import json
import os
import pickle
import re
import shutil
import subprocess
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime
from pathlib import Path

try:
    import cv2
except ImportError as exc:
    cv2 = None
    CV_IMPORT_ERROR = exc
else:
    CV_IMPORT_ERROR = None

try:
    from google.auth.transport.requests import Request
    from google_auth_oauthlib.flow import InstalledAppFlow
    from googleapiclient.discovery import build
    from googleapiclient.http import MediaFileUpload, MediaIoBaseDownload
except ImportError as exc:
    InstalledAppFlow = None
    Request = None
    MediaFileUpload = None
    MediaIoBaseDownload = None
    build = None
    GOOGLE_IMPORT_ERROR = exc
else:
    GOOGLE_IMPORT_ERROR = None

try:
    from natsort import natsorted
except ImportError:
    def natsorted(items, key=None, reverse=False):
        return sorted(items, key=key, reverse=reverse)


ROOT = Path(__file__).resolve().parents[1]
STORAGE_DIR = ROOT / "storage"
CONFIG_PATH = ROOT / "gdrive_config.json"
BOT_CONFIG_PATH = ROOT / "config.json"
HISTORY_PATH = ROOT / "processed_history.json"
TOKEN_PATH = ROOT / "token.pickle"
CREDENTIALS_PATH = ROOT / "credentials.json"
LOG_PATH = STORAGE_DIR / "gdrive_autocut.log"
STATUS_PATH = STORAGE_DIR / "gdrive_autocut_status.json"
STOP_PATH = STORAGE_DIR / "gdrive_autocut.stop"
PID_PATH = STORAGE_DIR / "gdrive_autocut.pid"
OAUTH_STATE_PATH = STORAGE_DIR / "gdrive_oauth_state.json"
TEMP_ROOT = STORAGE_DIR / "gdrive-temp"
DEFAULT_LOCAL_OUTPUT = STORAGE_DIR / "gdrive-output"
SCOPES = ["https://www.googleapis.com/auth/drive"]
WA_BRIDGE_URL = os.environ.get("WA_BRIDGE_URL", "http://127.0.0.1:8182").rstrip("/")
WA_BRIDGE_SECRET = os.environ.get("WA_BRIDGE_SECRET", "angin-surga-local-secret")


DEFAULT_TVS = ["BANTEN TV", "MGS TV", "TV MU", "JAWAPOS TV", "CAHAYA TV"]
MONTH_ALIASES = {
    "januari": "01",
    "january": "01",
    "jan": "01",
    "februari": "02",
    "february": "02",
    "feb": "02",
    "maret": "03",
    "march": "03",
    "mar": "03",
    "april": "04",
    "apr": "04",
    "mei": "05",
    "may": "05",
    "juni": "06",
    "june": "06",
    "jun": "06",
    "juli": "07",
    "july": "07",
    "jul": "07",
    "agustus": "08",
    "august": "08",
    "agu": "08",
    "ags": "08",
    "september": "09",
    "sep": "09",
    "oktober": "10",
    "october": "10",
    "okt": "10",
    "oct": "10",
    "november": "11",
    "nov": "11",
    "desember": "12",
    "december": "12",
    "des": "12",
    "dec": "12",
}


def now_iso():
    return datetime.now().isoformat(timespec="seconds")


def ensure_storage():
    STORAGE_DIR.mkdir(parents=True, exist_ok=True)
    TEMP_ROOT.mkdir(parents=True, exist_ok=True)


def log(message, echo=True):
    ensure_storage()
    line = f"[{datetime.now().strftime('%H:%M:%S')}] {message}"
    with LOG_PATH.open("a", encoding="utf-8") as handle:
        handle.write(line + "\n")
    if echo:
        print(line, flush=True)


def write_status(**updates):
    ensure_storage()
    current = {}
    if STATUS_PATH.exists():
        try:
            current = json.loads(STATUS_PATH.read_text(encoding="utf-8"))
        except Exception:
            current = {}
    current.update(updates)
    current["updated_at"] = now_iso()
    STATUS_PATH.write_text(json.dumps(current, indent=2), encoding="utf-8")


def read_json(path, default):
    if not path.exists():
        return default
    try:
        text = path.read_text(encoding="utf-8-sig")
        data = json.loads(text)
        return data if isinstance(data, type(default)) else default
    except Exception:
        return default


def write_json(path, data):
    path.write_text(json.dumps(data, indent=2, ensure_ascii=False), encoding="utf-8")


def default_tv_config():
    return {
        "folder_id": "",
        "dest_folder_id": "",
        "local_save_dir": "",
        "intro_template_path": "",
        "gandakan_count": "5",
        "intro_duration": "2.0",
        "match_threshold": "0.8",
        "first_slice_duration": "13.0",
        "other_slice_duration": "10.0",
        "tanpa_intro": "0",
    }


def default_config():
    return {
        "selected_tv": "BANTEN TV",
        "monitor_all_tvs": 0,
        "monitor_mode": 0,
        "monitor_all_dates": 0,
        "monitor_dates": datetime.now().strftime("%d %m %Y"),
        "tvs": {tv: default_tv_config() for tv in DEFAULT_TVS},
    }


def load_config():
    config = read_json(CONFIG_PATH, {})
    if not config:
        config = default_config()

    config.setdefault("selected_tv", "BANTEN TV")
    config.setdefault("monitor_all_tvs", 0)
    config.setdefault("monitor_mode", 0)
    config.setdefault("monitor_all_dates", 0)
    config.setdefault("monitor_dates", datetime.now().strftime("%d %m %Y"))
    config.setdefault("tvs", {})

    if "JAWA POS TV" in config["tvs"] and "JAWAPOS TV" not in config["tvs"]:
        config["tvs"]["JAWAPOS TV"] = config["tvs"].pop("JAWA POS TV")

    for tv in DEFAULT_TVS:
        config["tvs"].setdefault(tv, default_tv_config())

    for tv, tv_data in list(config["tvs"].items()):
        merged = default_tv_config()
        if isinstance(tv_data, dict):
            merged.update(tv_data)
        config["tvs"][tv] = merged

    return config


def save_config(config):
    write_json(CONFIG_PATH, config)


def load_history():
    return read_json(HISTORY_PATH, {})


def save_history(history):
    write_json(HISTORY_PATH, history)


def normalize_name(value):
    return re.sub(r"\s+", " ", str(value or "").strip().lower())


def post_json(url, payload, timeout=15):
    data = json.dumps(payload, ensure_ascii=False).encode("utf-8")
    request = urllib.request.Request(
        url,
        data=data,
        headers={"Content-Type": "application/json"},
        method="POST",
    )

    with urllib.request.urlopen(request, timeout=timeout) as response:
        raw = response.read().decode("utf-8", errors="ignore")
        try:
            return json.loads(raw) if raw else {}
        except json.JSONDecodeError:
            return {"raw": raw}


def get_json(url, timeout=15):
    request = urllib.request.Request(url, headers={"Accept": "application/json"})
    with urllib.request.urlopen(request, timeout=timeout) as response:
        raw = response.read().decode("utf-8", errors="ignore")
        try:
            return json.loads(raw) if raw else {}
        except json.JSONDecodeError:
            return {}


def autocut_notification_target():
    config = read_json(BOT_CONFIG_PATH, {})
    target = str(config.get("notificationGroupJid") or "").strip()

    if target:
        return target

    group_name = str(config.get("notificationGroupName") or "").strip()
    if group_name:
        return group_name

    if isinstance(config.get("monitoredGroups"), list):
        for name in config.get("monitoredGroups"):
            group_name = str(name or "").strip()
            if group_name:
                return group_name

    if str(config.get("notificationTarget") or "") == "legacy_number":
        return str(config.get("notificationNumber") or "").strip()

    return ""


def send_autocut_notification(summary):
    target = autocut_notification_target()
    if not target:
        log("Notif Auto Cut tidak dikirim: grup notifikasi belum dipilih.")
        return False

    message = autocut_notification_text(summary)

    try:
        post_json(f"{WA_BRIDGE_URL}/send-message", {
            "secret": WA_BRIDGE_SECRET,
            "to": target,
            "message": message,
        }, timeout=20)
        log("Notif Auto Cut terkirim ke WhatsApp.")
        return True
    except urllib.error.HTTPError as exc:
        detail = exc.read().decode("utf-8", errors="ignore")
        log(f"Gagal kirim notif Auto Cut HTTP {exc.code}: {detail}")
    except Exception as exc:
        log(f"Gagal kirim notif Auto Cut: {exc}")

    return False


def should_send_autocut_notification(summary, continuous=False):
    if not summary:
        return False

    if continuous and int(summary.get("created_output_count") or 0) <= 0:
        return False

    return True


def autocut_notification_text(summary):
    message = "*INFO BOT ANGIN SURGA LARAVEL*\n\n"
    message += "Auto Cut GDrive selesai diproses.\n\n"
    message += f"*TV:* {summary.get('tv_name', '-')}\n"
    message += f"*Tanggal:* {summary.get('date', '-')}\n"
    message += f"*Folder:* {summary.get('folder_label') or summary.get('folder_name', '-')}\n\n"
    message += f"*Video asli:* {summary.get('source_video_count', 0)}\n"
    message += f"*Setelah digandakan:* {summary.get('duplicated_video_count', 0)} video\n"
    message += f"*Total file output A-F:* {summary.get('expected_output_count', 0)} file\n"

    if summary.get("created_output_count") is not None:
        message += f"*Baru dibuat/upload:* {summary.get('created_output_count', 0)} file\n"
    if summary.get("skipped_output_count") is not None:
        message += f"*Sudah ada/skip:* {summary.get('skipped_output_count', 0)} file\n"

    message += f"\n*Output lokal:* {summary.get('local_output_dir', '-')}\n"
    message += "*Upload GDrive:* " + ("Aktif" if summary.get("dest_enabled") else "Tidak aktif")

    return message


def safe_remove(filepath, retries=5, delay=0.8):
    path = Path(filepath)
    for attempt in range(retries):
        try:
            gc.collect()
            if path.exists():
                path.unlink()
            return True
        except PermissionError:
            log(f"File masih terkunci, retry {attempt + 1}/{retries}: {path.name}")
            time.sleep(delay)
        except Exception as exc:
            log(f"Gagal menghapus {path.name}: {exc}")
            return False
    return False


def require_dependencies():
    if GOOGLE_IMPORT_ERROR is not None:
        raise RuntimeError(
            "Dependency Python Google Drive belum lengkap. Jalankan setup-oneclick.bat. "
            f"Detail: {GOOGLE_IMPORT_ERROR}"
        )


def get_credentials():
    require_dependencies()
    creds = None

    if TOKEN_PATH.exists():
        with TOKEN_PATH.open("rb") as token:
            creds = pickle.load(token)

    if creds and creds.expired and creds.refresh_token:
        creds.refresh(Request())
        with TOKEN_PATH.open("wb") as token:
            pickle.dump(creds, token)

    if not creds or not creds.valid:
        raise RuntimeError("Google Drive belum terhubung. Klik Hubungkan Google Drive dulu.")

    return creds


def build_drive_service():
    return build("drive", "v3", credentials=get_credentials())


def auth_google_drive():
    require_dependencies()
    ensure_storage()
    write_status(running=True, mode="auth", message="Menunggu login Google Drive", started_at=now_iso())

    if not CREDENTIALS_PATH.exists():
        raise RuntimeError("credentials.json tidak ditemukan di folder aplikasi.")

    creds = None
    if TOKEN_PATH.exists():
        with TOKEN_PATH.open("rb") as token:
            creds = pickle.load(token)

    if not creds or not creds.valid:
        if creds and creds.expired and creds.refresh_token:
            creds.refresh(Request())
        else:
            flow = InstalledAppFlow.from_client_secrets_file(str(CREDENTIALS_PATH), SCOPES)
            creds = flow.run_local_server(port=0)
        with TOKEN_PATH.open("wb") as token:
            pickle.dump(creds, token)

    write_status(running=False, mode="auth", connected=True, message="Google Drive terhubung", stopped_at=now_iso())
    log("Google Drive berhasil terhubung.")


def google_auth_url(redirect_uri):
    require_dependencies()

    if not CREDENTIALS_PATH.exists():
        raise RuntimeError("credentials.json tidak ditemukan di folder aplikasi.")

    flow = InstalledAppFlow.from_client_secrets_file(str(CREDENTIALS_PATH), SCOPES)
    flow.redirect_uri = redirect_uri
    auth_url, state = flow.authorization_url(
        access_type="offline",
        include_granted_scopes="false",
        prompt="consent",
    )

    write_json(OAUTH_STATE_PATH, {
        "state": state,
        "code_verifier": flow.code_verifier,
        "redirect_uri": redirect_uri,
        "created_at": now_iso(),
    })

    write_status(
        running=False,
        mode="auth",
        connected=TOKEN_PATH.exists(),
        message="Klik link login Google Drive",
        oauth_state=state,
    )

    print(json.dumps({"success": True, "auth_url": auth_url, "state": state}, ensure_ascii=False))


def complete_google_auth(code, redirect_uri, state=None):
    require_dependencies()

    if not CREDENTIALS_PATH.exists():
        raise RuntimeError("credentials.json tidak ditemukan di folder aplikasi.")

    oauth_state = read_json(OAUTH_STATE_PATH, {})
    code_verifier = oauth_state.get("code_verifier")

    if not code_verifier:
        raise RuntimeError("Sesi login Google Drive tidak ditemukan. Klik Hubungkan Google Drive ulang.")

    if state and oauth_state.get("state") and state != oauth_state.get("state"):
        raise RuntimeError("State login Google Drive tidak cocok. Klik Hubungkan Google Drive ulang.")

    flow = InstalledAppFlow.from_client_secrets_file(str(CREDENTIALS_PATH), SCOPES, code_verifier=code_verifier)
    flow.redirect_uri = redirect_uri
    os.environ["OAUTHLIB_RELAX_TOKEN_SCOPE"] = "1"
    flow.fetch_token(code=code)

    creds = flow.credentials
    with TOKEN_PATH.open("wb") as token:
        pickle.dump(creds, token)

    write_status(
        running=False,
        mode="auth",
        connected=True,
        message="Google Drive terhubung",
        stopped_at=now_iso(),
        last_error="",
    )
    if OAUTH_STATE_PATH.exists():
        OAUTH_STATE_PATH.unlink()
    log("Google Drive berhasil terhubung via dashboard.", echo=False)
    print(json.dumps({"success": True, "message": "Google Drive terhubung"}, ensure_ascii=False))


def extract_gdrive_folder_id(value):
    text = str(value or "").strip()
    folder_match = re.search(r"/folders/([a-zA-Z0-9-_]+)", text)
    if folder_match:
        return folder_match.group(1)
    id_match = re.search(r"[?&]id=([a-zA-Z0-9-_]+)", text)
    if id_match:
        return id_match.group(1)
    return text


def get_or_create_folder(service, parent_id, folder_name):
    safe_name = folder_name.replace("'", "\\'")
    query = (
        f"'{parent_id}' in parents and name = '{safe_name}' and "
        "mimeType = 'application/vnd.google-apps.folder' and trashed = false"
    )
    try:
        results = service.files().list(q=query, fields="files(id)", includeItemsFromAllDrives=True, supportsAllDrives=True).execute()
    except TypeError:
        results = service.files().list(q=query, fields="files(id)").execute()
    files = results.get("files", [])
    if files:
        return files[0]["id"]

    metadata = {
        "name": folder_name,
        "mimeType": "application/vnd.google-apps.folder",
        "parents": [parent_id],
    }
    try:
        folder = service.files().create(body=metadata, fields="id", supportsAllDrives=True).execute()
    except TypeError:
        folder = service.files().create(body=metadata, fields="id").execute()
    return folder.get("id")


def get_folder_metadata(service, folder_id):
    try:
        return service.files().get(fileId=folder_id, fields="id, name", supportsAllDrives=True).execute()
    except TypeError:
        return service.files().get(fileId=folder_id, fields="id, name").execute()


def list_child_folders(service, parent_id):
    folders = []
    page_token = None

    while True:
        kwargs = {
            "q": f"'{parent_id}' in parents and mimeType = 'application/vnd.google-apps.folder' and trashed = false",
            "pageSize": 1000,
            "pageToken": page_token,
            "fields": "nextPageToken, files(id, name)",
        }
        try:
            response = service.files().list(
                **kwargs,
                includeItemsFromAllDrives=True,
                supportsAllDrives=True,
            ).execute()
        except TypeError:
            response = service.files().list(**kwargs).execute()

        folders.extend(response.get("files", []))
        page_token = response.get("nextPageToken")
        if not page_token:
            break

    return natsorted(folders, key=lambda item: item["name"])


def list_items_in_folder(service, parent_id, fields="id, name, mimeType"):
    files = []
    page_token = None

    while True:
        kwargs = {
            "q": f"'{parent_id}' in parents and trashed = false",
            "pageSize": 1000,
            "pageToken": page_token,
            "fields": f"nextPageToken, files({fields})",
        }
        try:
            response = service.files().list(
                **kwargs,
                includeItemsFromAllDrives=True,
                supportsAllDrives=True,
            ).execute()
        except TypeError:
            response = service.files().list(**kwargs).execute()

        files.extend(response.get("files", []))
        page_token = response.get("nextPageToken")
        if not page_token:
            break

    return files


def clean_folder_parts(folder_name):
    cleaned = re.sub(r"[^0-9A-Za-z]+", " ", str(folder_name or "")).strip()
    return cleaned, cleaned.split()


def parse_year_info(folder_name):
    _, parts = clean_folder_parts(folder_name)
    return next((part for part in parts if part.isdigit() and len(part) == 4), None)


def parse_month_info(folder_name, parent_year=None):
    _, parts = clean_folder_parts(folder_name)
    if not parts:
        return None

    year = parse_year_info(folder_name) or parent_year or str(datetime.now().year)
    month = next((MONTH_ALIASES[part.lower()] for part in parts if part.lower() in MONTH_ALIASES), None)
    numbers = [int(part) for part in parts if part.isdigit() and len(part) <= 2]

    if not month and len(numbers) == 1 and 1 <= numbers[0] <= 12:
        month = str(numbers[0]).zfill(2)

    if not month:
        return None

    return {"month": month, "year": year}


def parse_date_info(folder_name, parent_month=None, parent_year=None):
    raw_name = str(folder_name or "")
    _, parts = clean_folder_parts(folder_name)
    if not parts:
        return None

    year = next((part for part in parts if part.isdigit() and len(part) == 4), str(datetime.now().year))
    if parent_year:
        year = year if any(part.isdigit() and len(part) == 4 for part in parts) else parent_year

    month_from_word = next((MONTH_ALIASES[part.lower()] for part in parts if part.lower() in MONTH_ALIASES), None)
    month = month_from_word or parent_month
    numbers = [
        str(int(part)).zfill(2)
        for part in parts
        if part.isdigit() and len(part) <= 2 and 0 < int(part) <= 31
    ]
    day = None

    if month_from_word:
        month_prefix = re.match(rf"^\s*0?{int(month_from_word)}\s*[\.\-_/]", raw_name)
        if len(numbers) == 1 and numbers[0] == month_from_word and month_prefix:
            return None
        if numbers:
            day = numbers[0]
    elif len(numbers) >= 2:
        day = numbers[0]
        month = month or numbers[1]
    elif len(numbers) == 1 and parent_month:
        day = numbers[0]

    if not day or not month:
        return None

    try:
        day_number = int(day)
        month_number = int(month)
    except ValueError:
        return None

    if not (1 <= day_number <= 31 and 1 <= month_number <= 12):
        return None

    return {
        "day": str(day_number).zfill(2),
        "month": str(month_number).zfill(2),
        "year": year,
        "text": f"{str(day_number).zfill(2)} {str(month_number).zfill(2)} {year}",
    }


def parse_indonesian_date(folder_name):
    date_info = parse_date_info(folder_name)
    if date_info:
        return date_info["text"]

    cleaned, _ = clean_folder_parts(folder_name)
    return cleaned


def normalize_monitor_dates(raw_dates):
    dates = []
    for item in str(raw_dates or "").split(","):
        value = item.strip()
        if not value:
            continue
        date_info = parse_date_info(value)
        dates.append(date_info["text"] if date_info else parse_indonesian_date(value))
    return dates


def target_months(target_dates):
    months = set()
    for value in target_dates:
        date_info = parse_date_info(value)
        if date_info:
            months.add((date_info["month"], date_info["year"]))
    return months


def target_years(target_dates):
    years = set()
    for value in target_dates:
        date_info = parse_date_info(value)
        if date_info:
            years.add(date_info["year"])
    return years


def date_matches(date_info, target_dates, all_dates):
    return bool(date_info and (all_dates or date_info["text"] in target_dates))


def should_scan_year(year, target_dates, all_dates):
    if not year:
        return False
    return all_dates or year in target_years(target_dates)


def should_scan_month(month_info, target_dates, all_dates):
    if not month_info:
        return False
    return all_dates or (month_info["month"], month_info["year"]) in target_months(target_dates)


def folder_candidate(folder, date_info, label=None):
    return {
        "id": folder["id"],
        "name": folder["name"],
        "label": label or folder["name"],
        "date": date_info["text"],
    }


def discover_source_date_folders(service, root_id, target_dates=None, all_dates=True, respect_stop=False):
    target_dates = set(target_dates or [])
    candidates = []
    seen = set()

    def add_candidate(folder, date_info, label=None):
        if folder["id"] in seen or not date_matches(date_info, target_dates, all_dates):
            return
        seen.add(folder["id"])
        candidates.append(folder_candidate(folder, date_info, label))

    try:
        root_meta = get_folder_metadata(service, root_id)
    except Exception:
        root_meta = {"id": root_id, "name": ""}

    def scan_folder(parent, parent_label="", parent_month=None, parent_year=None, depth=0):
        if respect_stop and stop_requested():
            return

        label_prefix = parent_label or str(parent.get("name", ""))
        current_year = parse_year_info(parent.get("name", "")) or parent_year
        current_month = parse_month_info(parent.get("name", ""), current_year)
        if current_month:
            current_year = current_month["year"]
            parent_month = current_month["month"]
            parent_year = current_month["year"]

        parent_date = parse_date_info(parent.get("name", ""), parent_month, parent_year)
        add_candidate(parent, parent_date, label_prefix)

        if parent_date or depth >= 4:
            return

        try:
            children = list_child_folders(service, parent["id"])
        except Exception as exc:
            log(f"Gagal membaca folder anak {label_prefix}: {exc}")
            return

        for child in children:
            if respect_stop and stop_requested():
                break

            child_label = f"{label_prefix} / {child['name']}" if label_prefix else child["name"]
            child_year = parse_year_info(child["name"]) or current_year
            child_date = parse_date_info(child["name"], parent_month, child_year)
            add_candidate(child, child_date, child_label)

            if child_date:
                continue

            child_month = parse_month_info(child["name"], child_year)
            if child_month:
                if should_scan_month(child_month, target_dates, all_dates):
                    scan_folder(
                        child,
                        child_label,
                        parent_month=child_month["month"],
                        parent_year=child_month["year"],
                        depth=depth + 1,
                    )
                continue

            if should_scan_year(child_year, target_dates, all_dates):
                scan_folder(
                    child,
                    child_label,
                    parent_month=None,
                    parent_year=child_year,
                    depth=depth + 1,
                )

    root_year = parse_year_info(root_meta.get("name", ""))
    root_month = parse_month_info(root_meta.get("name", ""), root_year)
    scan_folder(
        root_meta,
        parent_label=root_meta.get("name", ""),
        parent_month=root_month["month"] if root_month else None,
        parent_year=(root_month["year"] if root_month else root_year),
        depth=0,
    )

    return natsorted(candidates, key=lambda item: item.get("date", item["name"]), reverse=True)


def find_ffmpeg():
    candidates = [
        ROOT / "tools" / "ffmpeg" / "bin" / "ffmpeg.exe",
        Path("C:/ffmpeg/bin/ffmpeg.exe"),
    ]

    ffmpeg_root = ROOT / "tools" / "ffmpeg"
    if ffmpeg_root.exists():
        candidates.extend(ffmpeg_root.glob("**/bin/ffmpeg.exe"))

    for candidate in candidates:
        if candidate and Path(candidate).exists():
            return str(candidate)

    return "ffmpeg"


def stop_requested():
    return STOP_PATH.exists()


def list_source_folders(tv_name):
    config = load_config()
    tv_data = config["tvs"].get(tv_name, {})
    folder_id = extract_gdrive_folder_id(tv_data.get("folder_id", ""))
    if not folder_id:
        raise RuntimeError(f"Folder sumber GDrive untuk {tv_name} belum diisi.")

    service = build_drive_service()
    date_folders = discover_source_date_folders(service, folder_id, all_dates=True)
    if date_folders:
        return date_folders

    folders = list_child_folders(service, folder_id)
    folders = natsorted(folders, key=lambda item: item["name"], reverse=True)
    return [{"id": item["id"], "name": item["name"], "label": item["name"], "date": parse_indonesian_date(item["name"])} for item in folders]


def existing_files_in_folder(service, folder_id):
    return list_items_in_folder(service, folder_id, "id, name")


def detect_intro(video_path, template_path, threshold, intro_duration):
    if cv2 is None:
        log(f"OpenCV belum tersedia. Intro tidak dideteksi. Detail: {CV_IMPORT_ERROR}")
        return None

    template = cv2.imread(str(template_path), cv2.IMREAD_GRAYSCALE)
    if template is None:
        log("Template intro gagal dibaca.")
        return None

    cap = cv2.VideoCapture(str(video_path))
    if not cap.isOpened():
        log("Video gagal dibuka untuk deteksi intro.")
        return None

    fps = cap.get(cv2.CAP_PROP_FPS) or 25.0
    scale = 0.25
    height, width = template.shape
    if width * scale < 60 or height * scale < 15:
        scale = 0.5
    if width * scale < 30 or height * scale < 8:
        scale = 1.0

    resized_template = cv2.resize(template, (0, 0), fx=scale, fy=scale) if scale < 1.0 else template
    sample_rate = max(1, int(fps / 5))
    max_scan_frames = int(fps * 90)
    frame_idx = 0

    log(f"Memindai intro, threshold {threshold}.")
    try:
        while frame_idx < max_scan_frames:
            ret, frame = cap.read()
            if not ret:
                break
            if frame_idx % sample_rate == 0:
                gray_frame = cv2.cvtColor(frame, cv2.COLOR_BGR2GRAY)
                resized_frame = cv2.resize(gray_frame, (0, 0), fx=scale, fy=scale) if scale < 1.0 else gray_frame
                tf_h, tf_w = resized_template.shape
                fr_h, fr_w = resized_frame.shape
                if fr_h < tf_h or fr_w < tf_w:
                    ratio = min(fr_h / tf_h, fr_w / tf_w)
                    new_w = max(1, int(tf_w * ratio))
                    new_h = max(1, int(tf_h * ratio))
                    resized_template = cv2.resize(resized_template, (new_w, new_h))
                    log(f"Intro template di-scale ulang dari {tf_w}x{tf_h} ke {new_w}x{new_h} karena video lebih kecil.")
                match = cv2.matchTemplate(resized_frame, resized_template, cv2.TM_CCOEFF_NORMED)
                _, max_val, _, _ = cv2.minMaxLoc(match)
                time_now = frame_idx / fps
                if max_val >= threshold:
                    log(f"Intro terdeteksi di detik {time_now:.2f}, kemiripan {max_val:.3f}.")
                    return time_now + intro_duration
            frame_idx += 1
    finally:
        cap.release()

    return None


def download_file(service, file_id, output_path):
    request = service.files().get_media(fileId=file_id)
    with open(output_path, "wb") as handle:
        downloader = MediaIoBaseDownload(handle, request)
        done = False
        while not done:
            if stop_requested():
                raise RuntimeError("Proses dihentikan saat download.")
            _, done = downloader.next_chunk()


def upload_file(service, folder_id, file_path, filename):
    metadata = {"name": filename, "parents": [folder_id]}
    media = MediaFileUpload(str(file_path), mimetype="video/mp4", resumable=True)
    try:
        service.files().create(body=metadata, media_body=media, fields="id", supportsAllDrives=True).execute()
    except TypeError:
        service.files().create(body=metadata, media_body=media, fields="id").execute()


def execute_slicing_process(service, history, gdrive_folder_id, folder_name, tv_name, tv_data, date_formatted=None, folder_label=None):
    date_formatted = date_formatted or parse_indonesian_date(folder_name)
    write_status(message=f"Memproses {tv_name} - {folder_name}", current_tv=tv_name, current_folder=folder_name)
    log("=" * 54)
    log(f"FOLDER: {folder_name} | TV: {tv_name} | Tanggal: {date_formatted}")

    local_base = str(tv_data.get("local_save_dir", "")).strip()
    local_output_dir = Path(local_base) if local_base else DEFAULT_LOCAL_OUTPUT
    local_output_dir = local_output_dir / date_formatted
    local_output_dir.mkdir(parents=True, exist_ok=True)
    log(f"Folder output lokal: {local_output_dir}")

    summary = {
        "tv_name": tv_name,
        "date": date_formatted,
        "folder_name": folder_name,
        "folder_label": folder_label or folder_name,
        "local_output_dir": str(local_output_dir),
        "source_video_count": 0,
        "duplicated_video_count": 0,
        "expected_output_count": 0,
        "created_output_count": 0,
        "skipped_output_count": 0,
        "dest_enabled": False,
    }

    dest_root_id = extract_gdrive_folder_id(tv_data.get("dest_folder_id", ""))
    dest_date_folder_id = None
    dest_existing_files = set()
    bypass_history = False
    gandakan_count = int(tv_data.get("gandakan_count") or "5")

    if dest_root_id:
        log("Menyiapkan folder tanggal tujuan di Google Drive...")
        summary["dest_enabled"] = True
        dest_date_folder_id = get_or_create_folder(service, dest_root_id, date_formatted)
        dest_files = existing_files_in_folder(service, dest_date_folder_id)
        for item in dest_files:
            match = re.search(r"([A-F]?)(\d+)\.mp4$", item["name"], re.IGNORECASE)
            if match and int(match.group(2)) > gandakan_count:
                log(f"Menghapus file tujuan kelebihan: {item['name']}")
                try:
                    service.files().delete(fileId=item["id"], supportsAllDrives=True).execute()
                except TypeError:
                    service.files().delete(fileId=item["id"]).execute()
            else:
                dest_existing_files.add(item["name"])
        if not dest_existing_files:
            bypass_history = True

    files = list_items_in_folder(service, gdrive_folder_id, "id, name, mimeType")
    video_files = [item for item in files if item.get("mimeType", "").startswith("video/")]
    video_files = natsorted(video_files, key=lambda item: item["name"])

    if not video_files:
        log("Tidak ada video di folder sumber.")
        return summary

    log(f"Menemukan {len(video_files)} video sumber.")
    source_count = len(video_files)
    duplicated_count = max(source_count, gandakan_count)
    summary["source_video_count"] = source_count
    summary["duplicated_video_count"] = duplicated_count
    summary["expected_output_count"] = duplicated_count * 6

    ffmpeg = find_ffmpeg()
    intro_duration = float(tv_data.get("intro_duration") or "2.0")
    match_threshold = float(tv_data.get("match_threshold") or "0.8")
    first_slice_dur = float(tv_data.get("first_slice_duration") or "13.0")
    other_slice_dur = float(tv_data.get("other_slice_duration") or "10.0")
    template_path = Path(str(tv_data.get("intro_template_path", "")).strip())
    tanpa_intro = int(tv_data.get("tanpa_intro") or "0")
    temp_dir = TEMP_ROOT / f"{tv_name.replace(' ', '_')}_{int(time.time())}"
    temp_dir.mkdir(parents=True, exist_ok=True)

    try:
        for index, video in enumerate(video_files):
            if stop_requested():
                break

            file_id = video["id"]
            file_name = video["name"]
            num_source = index + 1
            suffixes = [num_source] if gandakan_count < source_count else list(range(num_source, gandakan_count + 1, source_count))
            expected_files = [
                f"{tv_name} {date_formatted} {chr(ord('A') + part)}{num:02d}.mp4"
                for part in range(6)
                for num in suffixes
            ]

            if dest_date_folder_id:
                all_exist = all(name in dest_existing_files for name in expected_files)
            else:
                all_exist = all((local_output_dir / name).exists() for name in expected_files)

            if file_id in history and not bypass_history and all_exist:
                log(f"[{index + 1}/{len(video_files)}] Skip, sudah lengkap: {file_name}")
                summary["skipped_output_count"] += len(expected_files)
                continue

            write_status(progress={"current": index + 1, "total": len(video_files), "file": file_name})
            log(f"[{index + 1}/{len(video_files)}] Download: {file_name}")
            local_input_path = temp_dir / re.sub(r'[\\/:*?"<>|]', "_", file_name)
            download_file(service, file_id, local_input_path)

            start_second = 3.0
            if tanpa_intro == 1:
                log("Mode tanpa intro aktif. Mulai dari detik 3.0.")
            elif template_path.exists():
                detected = detect_intro(local_input_path, template_path, match_threshold, intro_duration)
                if detected is not None:
                    start_second = detected
                    log(f"Mulai potong setelah intro: {start_second:.2f}s")
                else:
                    log("Intro tidak terdeteksi. Mulai dari detik 3.0.")
            else:
                log("Template intro kosong/tidak ditemukan. Mulai dari detik 3.0.")

            current_start = start_second
            for part in range(6):
                if stop_requested():
                    break

                letter = chr(ord("A") + part)
                duration = first_slice_dur if part == 0 else other_slice_dur
                segment_path = temp_dir / f"seg_{letter}.mp4"
                log(f"Memotong bagian {letter}: {current_start:.1f}s selama {duration:.1f}s")
                command = [
                    ffmpeg,
                    "-y",
                    "-hide_banner",
                    "-loglevel",
                    "quiet",
                    "-ss",
                    str(current_start),
                    "-i",
                    str(local_input_path),
                    "-t",
                    str(duration),
                    "-c:v",
                    "libx264",
                    "-preset",
                    "ultrafast",
                    "-crf",
                    "22",
                    "-c:a",
                    "aac",
                    "-b:a",
                    "128k",
                    str(segment_path),
                ]

                startupinfo = None
                if os.name == "nt":
                    startupinfo = subprocess.STARTUPINFO()
                    startupinfo.dwFlags |= subprocess.STARTF_USESHOWWINDOW

                result = subprocess.run(command, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, startupinfo=startupinfo)
                if result.returncode != 0 or not segment_path.exists():
                    log(f"FFmpeg gagal memotong bagian {letter}.")
                    break

                for num in suffixes:
                    out_filename = f"{tv_name} {date_formatted} {letter}{num:02d}.mp4"
                    if dest_date_folder_id:
                        if out_filename in dest_existing_files:
                            log(f"Skip upload, sudah ada: {out_filename}")
                            summary["skipped_output_count"] += 1
                            continue
                        log(f"Upload ke GDrive: {out_filename}")
                        upload_file(service, dest_date_folder_id, segment_path, out_filename)
                        dest_existing_files.add(out_filename)
                        summary["created_output_count"] += 1
                    else:
                        dest_path = local_output_dir / out_filename
                        if dest_path.exists():
                            log(f"Skip lokal, sudah ada: {out_filename}")
                            summary["skipped_output_count"] += 1
                            continue
                        shutil.copy2(segment_path, dest_path)
                        summary["created_output_count"] += 1

                safe_remove(segment_path)
                current_start += duration

            safe_remove(local_input_path)
            if not stop_requested():
                history[file_id] = now_iso()
                save_history(history)
    finally:
        if temp_dir.exists():
            for item in temp_dir.glob("*"):
                safe_remove(item)
            shutil.rmtree(temp_dir, ignore_errors=True)

    return summary


def run_worker(payload_path):
    ensure_storage()
    if STOP_PATH.exists():
        STOP_PATH.unlink()
    PID_PATH.write_text(str(os.getpid()), encoding="ascii")
    payload = read_json(Path(payload_path), {})
    config = load_config()
    history = load_history()
    service = build_drive_service()
    mode = payload.get("mode", "selected")
    started_at = now_iso()
    write_status(running=True, mode=mode, message="Auto Cut GDrive berjalan", started_at=started_at, connected=TOKEN_PATH.exists())
    log(f"Auto Cut GDrive dimulai. Mode: {mode}")

    try:
        if mode == "monitor":
            continuous = bool(payload.get("continuous"))
            while True:
                tvs = list(config["tvs"].keys()) if payload.get("monitor_all_tvs") else [payload.get("tv") or config["selected_tv"]]
                dates = normalize_monitor_dates(payload.get("monitor_dates"))
                all_dates = bool(payload.get("monitor_all_dates"))

                for tv_name in tvs:
                    if stop_requested():
                        break
                    tv_data = config["tvs"].get(tv_name, default_tv_config())
                    root_id = extract_gdrive_folder_id(tv_data.get("folder_id", ""))
                    if not root_id:
                        log(f"Skip {tv_name}, folder sumber belum diisi.")
                        continue
                    folders = discover_source_date_folders(service, root_id, dates, all_dates, respect_stop=True)
                    if not folders:
                        target_label = "semua tanggal" if all_dates else ", ".join(dates)
                        log(f"Tidak menemukan folder tanggal untuk {tv_name}: {target_label}")
                        continue

                    for folder in folders:
                        if stop_requested():
                            break
                        summary = execute_slicing_process(
                            service,
                            history,
                            folder["id"],
                            folder["name"],
                            tv_name,
                            tv_data,
                            folder.get("date"),
                            folder.get("label"),
                        )
                        if should_send_autocut_notification(summary, continuous) and not stop_requested():
                            send_autocut_notification(summary)

                if stop_requested() or not continuous:
                    break

                log("Siklus monitor selesai. Menunggu 5 menit.")
                for _ in range(300):
                    if stop_requested():
                        break
                    time.sleep(1)
        else:
            tv_name = payload.get("tv") or config["selected_tv"]
            tv_data = config["tvs"].get(tv_name, default_tv_config())
            folders = payload.get("folders") or []
            if not folders:
                raise RuntimeError("Belum ada folder yang dipilih.")

            for folder in folders:
                if stop_requested():
                    break
                summary = execute_slicing_process(
                    service,
                    history,
                    folder["id"],
                    folder["name"],
                    tv_name,
                    tv_data,
                    folder.get("date"),
                    folder.get("label"),
                )
                if should_send_autocut_notification(summary, False) and not stop_requested():
                    send_autocut_notification(summary)

        if stop_requested():
            log("Auto Cut GDrive dihentikan oleh user.")
            write_status(running=False, mode=mode, message="Dihentikan", stopped_at=now_iso())
        else:
            log("Auto Cut GDrive selesai.")
            write_status(running=False, mode=mode, message="Selesai", stopped_at=now_iso())
    except Exception as exc:
        log(f"ERROR: {exc}")
        write_status(running=False, mode=mode, message="Error", last_error=str(exc), stopped_at=now_iso())
        raise
    finally:
        if PID_PATH.exists():
            PID_PATH.unlink()


def print_status():
    status = read_json(STATUS_PATH, {})
    status.setdefault("running", PID_PATH.exists())
    status.setdefault("connected", TOKEN_PATH.exists())
    if status.get("connected") and status.get("message") != "Error":
        status.pop("last_error", None)
        status["message"] = status.get("message") or "Google Drive terhubung"
        write_json(STATUS_PATH, status)
    if (
        not status.get("running")
        and not status.get("connected")
        and status.get("message") == "Error"
        and "No module named 'cv2'" in str(status.get("last_error", ""))
    ):
        status["message"] = "Belum login"
        status.pop("last_error", None)
        write_json(STATUS_PATH, status)
    print(json.dumps(status, ensure_ascii=False))


def tail_log(limit):
    if not LOG_PATH.exists():
        print(json.dumps([]))
        return
    lines = LOG_PATH.read_text(encoding="utf-8", errors="ignore").splitlines()
    print(json.dumps(lines[-limit:], ensure_ascii=False))


def main():
    ensure_storage()
    parser = argparse.ArgumentParser(description="Angin Surga Auto Cut GDrive worker")
    sub = parser.add_subparsers(dest="command", required=True)
    sub.add_parser("auth")
    auth_url_parser = sub.add_parser("auth-url")
    auth_url_parser.add_argument("--redirect-uri", required=True)
    auth_code_parser = sub.add_parser("auth-code")
    auth_code_parser.add_argument("--code", required=True)
    auth_code_parser.add_argument("--redirect-uri", required=True)
    auth_code_parser.add_argument("--state", default="")
    folders_parser = sub.add_parser("folders")
    folders_parser.add_argument("--tv", required=True)
    run_parser = sub.add_parser("run")
    run_parser.add_argument("--payload", required=True)
    sub.add_parser("stop")
    sub.add_parser("status")
    logs_parser = sub.add_parser("logs")
    logs_parser.add_argument("--limit", type=int, default=120)
    sub.add_parser("clear-history")

    args = parser.parse_args()

    try:
        if args.command == "auth":
            auth_google_drive()
        elif args.command == "auth-url":
            google_auth_url(args.redirect_uri)
        elif args.command == "auth-code":
            complete_google_auth(args.code, args.redirect_uri, args.state or None)
        elif args.command == "folders":
            print(json.dumps({"folders": list_source_folders(args.tv)}, ensure_ascii=False))
        elif args.command == "run":
            run_worker(args.payload)
        elif args.command == "stop":
            STOP_PATH.write_text(now_iso(), encoding="ascii")
            write_status(message="Stop diminta")
            print(json.dumps({"success": True, "message": "Stop diminta"}))
        elif args.command == "status":
            print_status()
        elif args.command == "logs":
            tail_log(args.limit)
        elif args.command == "clear-history":
            save_history({})
            log("Riwayat proses Auto Cut GDrive dibersihkan.")
            print(json.dumps({"success": True, "message": "Riwayat proses dibersihkan"}))
    except Exception as exc:
        write_status(running=False, message="Error", last_error=str(exc), connected=TOKEN_PATH.exists())
        print(json.dumps({"success": False, "message": str(exc)}, ensure_ascii=False), file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
