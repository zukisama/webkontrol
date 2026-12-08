<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Angin Surga Bot</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root {
            color-scheme: dark;
            --bg: #0a0d12;
            --surface: #101720;
            --surface-2: #141d28;
            --surface-3: #0d131b;
            --line: #273545;
            --line-soft: #1d2a38;
            --text: #e8eef6;
            --muted: #93a4b8;
            --blue: #36bffa;
            --green: #2dd36f;
            --amber: #f6b84b;
            --red: #ef5b5b;
            --radius: 8px;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
        }
        * { box-sizing: border-box; }
        html, body { overflow-x: hidden; }
        body { margin: 0; background: var(--bg); color: var(--text); }
        .app { min-height: 100vh; display: grid; grid-template-rows: auto 1fr; }
        header { height: 70px; display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 0 24px; border-bottom: 1px solid var(--line); background: #0c1219; }
        .brand { min-width: 0; display: flex; align-items: center; gap: 12px; }
        .brand img { width: 40px; height: 40px; flex: 0 0 auto; }
        .brand > div { min-width: 0; }
        .brand h1 { margin: 0; font-size: 18px; line-height: 1.1; }
        .brand small { display: block; margin-top: 4px; color: var(--muted); font-size: 12px; overflow-wrap: anywhere; }
        .header-actions { display: flex; align-items: center; gap: 10px; min-width: 0; }
        main { display: grid; grid-template-columns: 340px minmax(0, 1fr); gap: 18px; padding: 18px 22px 26px; }
        .stack { display: grid; align-content: start; gap: 14px; min-width: 0; }
        .panel { min-width: 0; background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); overflow: hidden; }
        .panel-head { min-height: 48px; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; border-bottom: 1px solid var(--line); background: rgba(255, 255, 255, .015); }
        .panel-title { margin: 0; font-size: 14px; letter-spacing: .2px; }
        .panel-body { padding: 14px; }
        .grid-2 { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 14px; }
        .grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .grid-4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .field { margin-bottom: 12px; }
        .field-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        label { display: block; margin-bottom: 6px; color: var(--muted); font-size: 12px; }
        input, select, textarea { width: 100%; min-width: 0; min-height: 38px; background: #090f16; color: var(--text); border: 1px solid #314255; border-radius: 6px; padding: 9px 10px; font: inherit; font-size: 13px; outline: none; }
        textarea { min-height: 230px; resize: vertical; font-family: Consolas, "Courier New", monospace; color: #b8f8cd; }
        select[multiple] { min-height: 210px; padding: 6px; }
        input:focus, select:focus, textarea:focus { border-color: var(--blue); box-shadow: 0 0 0 2px rgba(54, 191, 250, .12); }
        button { max-width: 100%; min-height: 36px; border: 0; border-radius: 6px; padding: 9px 12px; background: var(--blue); color: #03111c; font: inherit; font-size: 13px; font-weight: 800; cursor: pointer; white-space: nowrap; }
        button.secondary { background: #314155; color: var(--text); }
        button.success { background: var(--green); color: #031508; }
        button.warning { background: var(--amber); color: #1b1000; }
        button.danger { background: var(--red); color: #fff; }
        button.ghost { background: transparent; color: var(--text); border: 1px solid var(--line); }
        button:disabled { opacity: .55; cursor: not-allowed; }
        button.loading { position: relative; padding-left: 34px; }
        button.loading::before { content: ""; position: absolute; width: 14px; height: 14px; left: 12px; top: 50%; margin-top: -7px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: spin .75s linear infinite; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .toolbar > input, .toolbar > select { flex: 1 1 180px; }
        .tv-actions { display: grid; grid-template-columns: minmax(160px, 1fr) minmax(160px, 1fr) auto auto; gap: 10px; align-items: end; margin-bottom: 14px; }
        .input-action { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 8px; align-items: center; }
        .input-action button, .tv-actions button { height: 38px; }
        .checkbox-field { display: flex; align-items: center; gap: 9px; min-height: 38px; margin-top: 22px; color: var(--text); font-size: 13px; }
        .checkbox-field input { width: auto; min-height: auto; }
        .muted { color: var(--muted); font-size: 12px; line-height: 1.45; }
        .toast { min-width: 170px; color: #9df7c4; font-size: 12px; text-align: right; }
        .pill { display: inline-flex; align-items: center; min-height: 24px; border-radius: 999px; padding: 3px 9px; background: #334155; color: #e2e8f0; font-size: 12px; font-weight: 800; }
        .pill.online, .pill.ready, .pill.completed { background: rgba(45, 211, 111, .13); color: #8df5b0; border: 1px solid rgba(45, 211, 111, .35); }
        .pill.qr, .pill.starting, .pill.logout, .pill.processing, .pill.warning, .pill.slow { background: rgba(246, 184, 75, .14); color: #ffd78b; border: 1px solid rgba(246, 184, 75, .35); }
        .pill.offline, .pill.disconnected, .pill.failed, .pill.error, .pill.down { background: rgba(239, 91, 91, .14); color: #ffaaa8; border: 1px solid rgba(239, 91, 91, .35); }
        .pill.unchecked { background: #263445; color: #b7c6d8; border: 1px solid #3a4c61; }
        .status-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; margin-right: 6px; background: currentColor; flex: 0 0 auto; }
        .monitor-link { color: var(--blue); text-decoration: none; font-weight: 700; }
        .monitor-link:hover { text-decoration: underline; }
        .btn-sm { min-height: 28px; padding: 4px 10px; font-size: 11px; }
        .metric strong.is-online { color: #8df5b0; }
        .metric strong.is-slow { color: #ffd78b; }
        .metric strong.is-down { color: #ffaaa8; }
        .metric { min-height: 86px; padding: 13px; border: 1px solid var(--line); border-radius: var(--radius); background: var(--surface-2); }
        .metric span { color: var(--muted); font-size: 12px; }
        .metric strong { display: block; margin-top: 8px; font-size: 20px; line-height: 1.2; overflow-wrap: anywhere; }
        .qr-wrap { min-height: 214px; display: grid; place-items: center; padding: 14px; border: 1px dashed #3b4c60; border-radius: var(--radius); background: #080d13; text-align: center; }
        .qr-wrap img { width: 220px; max-width: 100%; background: #fff; border-radius: 6px; }
        .toggle-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
        .toggle-row input { width: auto; min-height: auto; }
        .group-list { display: grid; gap: 8px; }
        .group-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 8px; padding: 9px; border: 1px solid var(--line-soft); border-radius: 6px; background: #090f16; }
        .tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        .tab-button { background: #182231; color: var(--muted); border: 1px solid var(--line); }
        .tab-button.active { background: var(--blue); color: #03111c; border-color: var(--blue); }
        .tab-page { display: none; }
        .tab-page.active { display: grid; gap: 14px; }
        [hidden] { display: none !important; }
        .table-wrap { overflow: auto; border: 1px solid var(--line); border-radius: var(--radius); }
        table { width: 100%; min-width: 760px; border-collapse: collapse; }
        th, td { padding: 10px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: middle; font-size: 12px; }
        th { color: var(--muted); background: #0f1721; font-weight: 800; }
        tr:last-child td { border-bottom: 0; }
        .site-form { display: grid; grid-template-columns: 1.35fr .75fr .8fr .75fr auto; gap: 10px; align-items: end; margin-bottom: 12px; }
        .logbox { height: 390px; overflow: auto; padding: 10px; background: #060a0f; border: 1px solid var(--line); border-radius: var(--radius); font: 12px/1.55 Consolas, "Courier New", monospace; }
        .log-row { white-space: pre-wrap; overflow-wrap: anywhere; }
        .type-error { color: #ff9b9b; }
        .type-success { color: #7df0a5; }
        .type-bot { color: #9ff7bb; }
        .type-server { color: #8ddcff; }
        .gdrive-log { color: #aefac3; }
        details summary { cursor: pointer; color: var(--muted); font-weight: 800; }
        @media (max-width: 1180px) {
            main { grid-template-columns: 1fr; }
            .site-form { grid-template-columns: 1fr 1fr; }
            .grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 760px) {
            header { height: auto; padding: 14px; align-items: flex-start; flex-direction: column; }
            .brand { width: 100%; }
            .header-actions { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            main { padding: 14px; }
            .grid-2, .grid-3, .grid-4, .field-grid, .site-form { grid-template-columns: 1fr; }
            .tv-actions { grid-template-columns: 1fr; }
            .tabs { display: grid; grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>
<div class="app">
    <header>
        <div class="brand">
            <img src="/brand.svg" alt="Angin Surga">
            <div>
                <h1>Angin Surga Bot</h1>
                <small>Dashboard posting, WhatsApp, WordPress, dan Monitoring Web</small>
            </div>
        </div>
        <div class="header-actions">
            <span class="toast" id="statusText">Siap</span>
            <button class="ghost" id="refreshAll">Refresh Semua</button>
        </div>
    </header>

    <main>
        <aside class="stack">
            <section class="panel">
                <div class="panel-head">
                    <h2 class="panel-title">WhatsApp</h2>
                    <span class="pill" id="waStatus">loading</span>
                </div>
                <div class="panel-body stack">
                    <div class="qr-wrap" id="qrWrap">
                        <span class="muted">Memuat status WhatsApp...</span>
                    </div>
                    <div>
                        <label>Nomor terhubung</label>
                        <input id="waNumber" type="text" value="-" readonly>
                    </div>
                    <div class="toolbar">
                        <button class="secondary" id="refreshWa">Refresh WA</button>
                        <button class="danger" id="logoutWa">Logout WA</button>
                    </div>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <h2 class="panel-title">Pengaturan Bot</h2>
                </div>
                <div class="panel-body">
                    <div class="toggle-row">
                        <div>
                            <strong>Bot aktif</strong>
                            <div class="muted">Saat nonaktif, webhook WA diabaikan.</div>
                        </div>
                        <input type="checkbox" id="botActive">
                    </div>
                    <div class="field">
                        <label for="defaultAuthor">Nama author Google Sheet</label>
                        <input id="defaultAuthor" type="text">
                    </div>
                    <div class="field">
                        <label for="notificationTarget">Notifikasi hasil posting</label>
                        <select id="notificationTarget">
                            <option value="source_group">Kirim ke grup sumber yang diproses</option>
                            <option value="selected_group">Kirim ke grup pilihan tetap</option>
                        </select>
                    </div>
                    <div class="field" id="notificationGroupField">
                        <label for="notificationGroupSelect">Grup notifikasi</label>
                        <select id="notificationGroupSelect"></select>
                    </div>
                    <button class="success" id="saveMainConfig">Simpan Pengaturan</button>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <h2 class="panel-title">Grup Dipantau</h2>
                    <span class="pill" id="groupCount">0</span>
                </div>
                <div class="panel-body">
                    <div class="field">
                        <label for="monitoredGroupSelect">Pilih dari grup WhatsApp</label>
                        <select id="monitoredGroupSelect"></select>
                    </div>
                    <div class="toolbar" style="margin-bottom: 10px;">
                        <input id="newGroupInput" type="text" placeholder="Atau ketik nama grup manual">
                        <button id="addGroup">Tambah</button>
                    </div>
                    <div class="group-list" id="groupList"></div>
                </div>
            </section>
        </aside>

        <section class="stack">
            <div class="tabs">
                <button class="tab-button active" data-tab="posting">Posting</button>
                <button class="tab-button" data-tab="monitor">Monitoring Web</button>
                <button class="tab-button" data-tab="gdrive" hidden>Auto Cut GDrive</button>
                <button class="tab-button" data-tab="service">Service & Log</button>
                <button class="tab-button" data-tab="advanced">Advanced</button>
            </div>

            <div class="tab-page active" id="tab-posting">
                <section class="grid-3">
                    <div class="metric">
                        <span>Website aktif</span>
                        <strong id="activeSitesMetric">0</strong>
                    </div>
                    <div class="metric">
                        <span>Posting terbaru</span>
                        <strong id="lastPostingMetric">-</strong>
                    </div>
                    <div class="metric">
                        <span>Service</span>
                        <strong id="serviceMetric">Checking</strong>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <h2 class="panel-title">Website Target</h2>
                        <span class="pill" id="siteCount">0</span>
                    </div>
                    <div class="panel-body">
                        <div class="site-form">
                            <div>
                                <label for="siteUrl">URL XML-RPC</label>
                                <input id="siteUrl" type="text" placeholder="https://domain.com/xmlrpc.php">
                            </div>
                            <div>
                                <label for="siteUsername">Username</label>
                                <input id="siteUsername" type="text" placeholder="admin">
                            </div>
                            <div>
                                <label for="sitePassword">Password aplikasi</label>
                                <input id="sitePassword" type="password">
                            </div>
                            <div>
                                <label for="siteLinkFormat">Format link</label>
                                <select id="siteLinkFormat">
                                    <option value="postname">Post name</option>
                                    <option value="year_month_day">Tanggal / slug</option>
                                </select>
                            </div>
                            <button id="saveSiteButton">Tambah Website</button>
                        </div>
                        <label style="display:flex; align-items:center; gap:8px; margin:0 0 12px;">
                            <input id="siteActive" type="checkbox" style="width:auto; min-height:auto;" checked>
                            Aktif
                        </label>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                <tr>
                                    <th>Status</th>
                                    <th>Website</th>
                                    <th>User</th>
                                    <th>Format</th>
                                    <th>Aksi</th>
                                </tr>
                                </thead>
                                <tbody id="sitesBody"></tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <h2 class="panel-title">Riwayat Posting</h2>
                    </div>
                    <div class="panel-body">
                        <div class="table-wrap">
                            <table>
                                <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Judul</th>
                                    <th>Status</th>
                                    <th>Hasil</th>
                                </tr>
                                </thead>
                                <tbody id="runsBody"></tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>

            <div class="tab-page" id="tab-monitor">
                <section class="grid-4">
                    <div class="metric">
                        <span>Total Website</span>
                        <strong id="monitorTotalMetric">0</strong>
                    </div>
                    <div class="metric">
                        <span>Online</span>
                        <strong class="is-online" id="monitorOnlineMetric">0</strong>
                    </div>
                    <div class="metric">
                        <span>Lambat (&gt; 3 dtk)</span>
                        <strong class="is-slow" id="monitorSlowMetric">0</strong>
                    </div>
                    <div class="metric">
                        <span>Down / Error</span>
                        <strong class="is-down" id="monitorDownMetric">0</strong>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <h2 class="panel-title">Sumber Spreadsheet &amp; Kontrol Monitoring</h2>
                        <span class="pill" id="monitorSyncBadge">Manual</span>
                    </div>
                    <div class="panel-body stack">
                        <div class="field" style="margin-bottom: 0;">
                            <label for="monitorSheetUrl">URL Google Sheets (tab Monitor — akses share: Siapa saja yang memiliki link / Viewer)</label>
                            <div class="toolbar">
                                <input id="monitorSheetUrl" type="text" placeholder="https://docs.google.com/spreadsheets/d/.../edit?gid=793330039#gid=793330039">
                                <button id="monitorSyncBtn">Sync Spreadsheet</button>
                                <button class="success" id="monitorCheckAllBtn">Cek Semua Website</button>
                                <button class="secondary" id="monitorCheckFilteredBtn">Cek Yang Tampil</button>
                            </div>
                        </div>
                        <div class="muted" id="monitorMetaInfo">Memuat daftar website monitoring...</div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <h2 class="panel-title">Status Website Berjalan</h2>
                        <span class="pill" id="monitorShownCount">0 web</span>
                    </div>
                    <div class="panel-body">
                        <div class="toolbar" style="margin-bottom: 12px;">
                            <select id="monitorStatusFilter" style="max-width: 190px;">
                                <option value="all">Semua Status</option>
                                <option value="down">Down / Error</option>
                                <option value="slow">Lambat</option>
                                <option value="online">Online</option>
                                <option value="unchecked">Belum Dicek</option>
                            </select>
                            <select id="monitorPicFilter" style="max-width: 220px;">
                                <option value="all">Semua PIC</option>
                            </select>
                            <input id="monitorSearchInput" type="text" placeholder="Cari domain, PIC, atau pesan error...">
                        </div>

                        <div class="table-wrap">
                            <table>
                                <thead>
                                <tr>
                                    <th style="width: 44px;">#</th>
                                    <th>Website</th>
                                    <th>PIC</th>
                                    <th>Indikator</th>
                                    <th style="width: 74px;">HTTP</th>
                                    <th style="width: 96px;">Respon</th>
                                    <th>Keterangan &amp; Cek Terakhir</th>
                                    <th style="width: 82px;">Aksi</th>
                                </tr>
                                </thead>
                                <tbody id="monitorTableBody">
                                    <tr><td colspan="8" class="muted">Memuat data monitoring...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>

            <div class="tab-page" id="tab-gdrive" hidden>
                <section class="grid-3">
                    <div class="metric">
                        <span>Status Auto Cut</span>
                        <strong><span class="pill" id="gdriveStatusPill">idle</span></strong>
                    </div>
                    <div class="metric">
                        <span>Google Drive</span>
                        <strong id="gdriveConnectedMetric">Belum cek</strong>
                    </div>
                    <div class="metric">
                        <span>Folder dipilih</span>
                        <strong id="gdriveFolderMetric">0</strong>
                    </div>
                </section>

                <section class="grid-2">
                    <div class="panel">
                        <div class="panel-head">
                            <h2 class="panel-title">Koneksi & Kontrol</h2>
                        </div>
                        <div class="panel-body stack">
                            <div class="muted" id="gdriveMessage">Memuat status Auto Cut GDrive...</div>
                            <div class="toolbar">
                                <button class="success" id="gdriveAuth">Hubungkan Google Drive</button>
                                <button class="secondary" id="gdriveRefresh">Refresh</button>
                                <button class="danger" id="gdriveStop">Stop</button>
                                <button class="secondary" id="gdriveClearHistory">Bersihkan Riwayat</button>
                            </div>
                            <div class="muted" id="gdriveRuntimeInfo"></div>
                        </div>
                    </div>

                    <div class="panel">
                        <div class="panel-head">
                            <h2 class="panel-title">TV Channel</h2>
                        </div>
                        <div class="panel-body">
                            <div class="tv-actions">
                                <select id="gdTvSelect"></select>
                                <input id="gdNewTvName" type="text" placeholder="Nama TV baru">
                                <button class="secondary" id="gdAddTv">Tambah TV</button>
                                <button class="danger" id="gdDeleteTv">Hapus TV</button>
                            </div>
                            <div class="field-grid">
                                <div class="field">
                                    <label for="gdSourceFolder">Folder sumber/root GDrive</label>
                                    <input id="gdSourceFolder" type="text" placeholder="Link root, bulan, atau tanggal folder">
                                </div>
                                <div class="field">
                                    <label for="gdDestFolder">Folder tujuan GDrive</label>
                                    <input id="gdDestFolder" type="text" placeholder="Link atau ID folder">
                                </div>
                                <div class="field">
                                    <label for="gdLocalDir">Folder simpan lokal</label>
                                    <div class="input-action">
                                        <input id="gdLocalDir" type="text" placeholder="D:\hasil-video">
                                        <button class="secondary" id="gdBrowseLocalDir" type="button">Browse</button>
                                    </div>
                                </div>
                                <div class="field">
                                    <label for="gdIntroTemplate">Template intro</label>
                                    <div class="input-action">
                                        <input id="gdIntroTemplate" type="text" placeholder="Path gambar intro">
                                        <button class="secondary" id="gdBrowseIntro" type="button">Browse</button>
                                    </div>
                                    <input id="gdIntroFile" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" hidden>
                                </div>
                                <div class="field">
                                    <label for="gdGandakan">Jumlah gandakan</label>
                                    <input id="gdGandakan" type="number" min="1" value="5">
                                </div>
                                <div class="field">
                                    <label for="gdIntroDuration">Durasi intro</label>
                                    <input id="gdIntroDuration" type="number" step="0.1" value="2.0">
                                </div>
                                <div class="field">
                                    <label for="gdFirstSlice">Durasi potongan A</label>
                                    <input id="gdFirstSlice" type="number" step="0.1" value="13.0">
                                </div>
                                <div class="field">
                                    <label for="gdOtherSlice">Durasi potongan B-F</label>
                                    <input id="gdOtherSlice" type="number" step="0.1" value="10.0">
                                </div>
                                <div class="field">
                                    <label for="gdThreshold">Threshold intro</label>
                                    <input id="gdThreshold" type="number" step="0.05" value="0.8">
                                </div>
                                <label class="checkbox-field">
                                    <input id="gdNoIntro" type="checkbox" style="width:auto; min-height:auto;">
                                    Tanpa deteksi intro
                                </label>
                            </div>
                            <button class="success" id="gdSaveConfig">Simpan Config TV</button>
                        </div>
                    </div>
                </section>

                <section class="grid-2">
                    <div class="panel">
                        <div class="panel-head">
                            <h2 class="panel-title">Folder GDrive</h2>
                            <button class="secondary" id="gdFetchFolders">Ambil Folder</button>
                        </div>
                        <div class="panel-body stack">
                            <select id="gdFolderSelect" multiple></select>
                            <div class="toolbar">
                                <button class="success" id="gdStartSelected">Mulai Folder Terpilih</button>
                            </div>
                        </div>
                    </div>

                    <div class="panel">
                        <div class="panel-head">
                            <h2 class="panel-title">Monitor Otomatis</h2>
                        </div>
                        <div class="panel-body">
                            <div class="toggle-row">
                                <span>Monitor semua TV</span>
                                <input type="checkbox" id="gdMonitorAllTvs">
                            </div>
                            <div class="toggle-row">
                                <span>Pantau berkala 5 menit</span>
                                <input type="checkbox" id="gdMonitorContinuous">
                            </div>
                            <div class="toggle-row">
                                <span>Pantau semua tanggal</span>
                                <input type="checkbox" id="gdMonitorAllDates">
                            </div>
                            <div class="field">
                                <label for="gdMonitorDates">Tanggal target</label>
                                <input id="gdMonitorDates" type="text" placeholder="22 07 2026, 23 07 2026">
                            </div>
                            <button class="warning" id="gdStartMonitor">Mulai Monitor</button>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <h2 class="panel-title">Log Auto Cut GDrive</h2>
                    </div>
                    <div class="panel-body">
                        <div class="logbox gdrive-log" id="gdriveLogBox"></div>
                    </div>
                </section>
            </div>

            <div class="tab-page" id="tab-service">
                <section class="panel">
                    <div class="panel-head">
                        <h2 class="panel-title">Status Service</h2>
                        <button class="secondary" id="refreshSystem">Cek Ulang</button>
                    </div>
                    <div class="panel-body">
                        <div class="grid-3" id="systemGrid"></div>
                        <p class="muted" style="margin: 12px 0 0;">Kalau PC restart, cek dari dashboard ini atau jalankan <strong>check-angin-surga-status.bat</strong>.</p>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <h2 class="panel-title">Log Aktivitas Bot</h2>
                        <button class="secondary" id="clearLogs">Bersihkan</button>
                    </div>
                    <div class="panel-body">
                        <div class="logbox" id="logBox"></div>
                    </div>
                </section>
            </div>

            <div class="tab-page" id="tab-advanced">
                <section class="panel">
                    <div class="panel-body">
                        <details open>
                            <summary>Config Bot JSON</summary>
                            <textarea id="configBox" style="margin-top: 12px;">{{ json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</textarea>
                            <div class="toolbar" style="margin-top: 10px;">
                                <button id="saveJsonConfig">Simpan JSON</button>
                                <button class="secondary" id="reloadConfig">Reload</button>
                            </div>
                        </details>
                    </div>
                </section>
            </div>
        </section>
    </main>
</div>

<script>
    const statusText = document.getElementById('statusText');
    const configBox = document.getElementById('configBox');
    const logBox = document.getElementById('logBox');
    const runsBody = document.getElementById('runsBody');
    const groupList = document.getElementById('groupList');
    const botActive = document.getElementById('botActive');
    const defaultAuthor = document.getElementById('defaultAuthor');
    const notificationTarget = document.getElementById('notificationTarget');
    const notificationGroupField = document.getElementById('notificationGroupField');
    const notificationGroupSelect = document.getElementById('notificationGroupSelect');
    const monitoredGroupSelect = document.getElementById('monitoredGroupSelect');
    const waStatus = document.getElementById('waStatus');
    const waNumber = document.getElementById('waNumber');
    const qrWrap = document.getElementById('qrWrap');
    const sitesBody = document.getElementById('sitesBody');
    const siteUrl = document.getElementById('siteUrl');
    const siteUsername = document.getElementById('siteUsername');
    const sitePassword = document.getElementById('sitePassword');
    const siteLinkFormat = document.getElementById('siteLinkFormat');
    const siteActive = document.getElementById('siteActive');
    const saveSiteButton = document.getElementById('saveSiteButton');
    const systemGrid = document.getElementById('systemGrid');

    const gdTvSelect = document.getElementById('gdTvSelect');
    const gdNewTvName = document.getElementById('gdNewTvName');
    const gdFolderSelect = document.getElementById('gdFolderSelect');
    const gdIntroFile = document.getElementById('gdIntroFile');
    const gdriveLogBox = document.getElementById('gdriveLogBox');

    let currentConfig = {};
    let editingSiteIndex = null;
    let waGroups = [];
    let gdriveConfig = {};
    let gdriveFolders = [];
    let statusTimer = null;
    let gdriveFastPollUntil = 0;

    function setStatus(text) {
        statusText.textContent = text;
        clearTimeout(statusTimer);
        statusTimer = setTimeout(() => statusText.textContent = 'Siap', 2600);
    }

    async function withLoading(button, text, callback) {
        const original = button.textContent;
        button.textContent = text;
        button.classList.add('loading');
        button.disabled = true;
        try {
            return await callback();
        } finally {
            button.textContent = original;
            button.classList.remove('loading');
            button.disabled = false;
        }
    }

    async function apiJson(url, options = {}) {
        const timeoutMs = options.timeoutMs === undefined ? 8000 : Number(options.timeoutMs);
        const fetchOptions = { ...options };
        delete fetchOptions.timeoutMs;
        const controller = timeoutMs > 0 ? new AbortController() : null;
        const timer = controller ? setTimeout(() => controller.abort(), timeoutMs) : null;

        const response = await fetch(url, {
            ...fetchOptions,
            signal: controller?.signal,
            headers: {
                'Content-Type': 'application/json',
                ...(fetchOptions.headers || {})
            }
        }).finally(() => {
            if (timer) clearTimeout(timer);
        });

        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || `HTTP ${response.status}`);
        return data;
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function normalizeXmlRpcUrl(value) {
        let url = value.trim();
        if (!/^https?:\/\//i.test(url)) url = `https://${url}`;
        if (!/\/xmlrpc\.php$/i.test(url)) url = url.replace(/\/+$/, '') + '/xmlrpc.php';
        return url;
    }

    function syncFormFromConfig() {
        currentConfig.notificationTarget ||= 'source_group';
        currentConfig.monitoredGroups = Array.isArray(currentConfig.monitoredGroups) ? currentConfig.monitoredGroups : [];
        currentConfig.websites = Array.isArray(currentConfig.websites) ? currentConfig.websites : [];
        botActive.checked = Boolean(currentConfig.botActive);
        defaultAuthor.value = currentConfig.defaultAuthor || '';
        notificationTarget.value = currentConfig.notificationTarget === 'selected_group' ? 'selected_group' : 'source_group';
        notificationGroupField.style.display = notificationTarget.value === 'selected_group' ? 'block' : 'none';
        configBox.value = JSON.stringify(currentConfig, null, 2);
        renderWaGroupOptions();
        renderGroups();
        renderSites();
        updateMetrics();
    }

    function syncConfigFromForm() {
        currentConfig.botActive = botActive.checked;
        currentConfig.defaultAuthor = defaultAuthor.value.trim();
        currentConfig.notificationTarget = notificationTarget.value;
        if (notificationTarget.value === 'selected_group') {
            currentConfig.notificationGroupJid = notificationGroupSelect.value;
            currentConfig.notificationGroupName = notificationGroupSelect.selectedOptions[0]?.textContent?.replace(/\s+\(\d+\)$/, '') || '';
        } else {
            currentConfig.notificationGroupJid ||= '';
            currentConfig.notificationGroupName ||= '';
        }
    }

    function renderWaGroupOptions() {
        const groupOptions = waGroups.map(group => `<option value="${escapeHtml(group.name)}">${escapeHtml(group.name)}${group.participantsCount ? ` (${group.participantsCount})` : ''}</option>`).join('');
        monitoredGroupSelect.innerHTML = groupOptions || '<option value="">Belum ada grup WA terbaca</option>';
        notificationGroupSelect.innerHTML = waGroups.map(group => `<option value="${escapeHtml(group.jid)}">${escapeHtml(group.name)}${group.participantsCount ? ` (${group.participantsCount})` : ''}</option>`).join('') || '<option value="">Belum ada grup WA terbaca</option>';
        notificationGroupSelect.value = currentConfig.notificationGroupJid || '';
    }

    function renderGroups() {
        const groups = currentConfig.monitoredGroups;
        document.getElementById('groupCount').textContent = groups.length;
        groupList.innerHTML = groups.length
            ? groups.map((name, index) => `<div class="group-row">
                <span>${escapeHtml(name)}</span>
                <button class="danger" data-delete-group="${index}">Hapus</button>
            </div>`).join('')
            : '<div class="muted">Belum ada grup dipantau.</div>';
    }

    function renderSites() {
        const sites = currentConfig.websites;
        document.getElementById('siteCount').textContent = sites.length;
        sitesBody.innerHTML = sites.length
            ? sites.map((site, index) => {
                const host = String(site.url || '').replace(/^https?:\/\//, '').replace(/\/xmlrpc\.php$/i, '');
                const status = site.active ? '<span class="pill online">Aktif</span>' : '<span class="pill offline">Nonaktif</span>';
                return `<tr>
                    <td>${status}</td>
                    <td>${escapeHtml(host)}</td>
                    <td>${escapeHtml(site.username || '-')}</td>
                    <td>${site.linkFormat === 'year_month_day' ? 'Tanggal / slug' : 'Post name'}</td>
                    <td>
                        <div class="toolbar">
                            <button class="secondary" data-edit-site="${index}">Edit</button>
                            <button class="danger" data-delete-site="${index}">Hapus</button>
                        </div>
                    </td>
                </tr>`;
            }).join('')
            : '<tr><td colspan="5" class="muted">Belum ada website target.</td></tr>';
    }

    function updateMetrics(lastPosting = '-') {
        const sites = Array.isArray(currentConfig.websites) ? currentConfig.websites : [];
        document.getElementById('activeSitesMetric').textContent = sites.filter(site => site.active).length;
        document.getElementById('lastPostingMetric').textContent = lastPosting;
    }

    function resetSiteForm() {
        editingSiteIndex = null;
        siteUrl.value = '';
        siteUsername.value = '';
        sitePassword.value = '';
        siteLinkFormat.value = 'postname';
        siteActive.checked = true;
        saveSiteButton.textContent = 'Tambah Website';
    }

    async function loadConfig() {
        currentConfig = await apiJson('/api/config');
        syncFormFromConfig();
    }

    async function saveConfig(payload, message = 'Config tersimpan') {
        const data = await apiJson('/api/config', {
            method: 'POST',
            body: JSON.stringify(payload)
        });
        currentConfig = payload;
        syncFormFromConfig();
        setStatus(data.message || message);
    }

    async function loadWaStatus() {
        try {
            const data = await apiJson('/api/wa/status');
            const status = data.status || 'offline';
            waStatus.textContent = status;
            waStatus.className = `pill ${status}`;
            waNumber.value = data.number ? `+${data.number}${data.name ? ` - ${data.name}` : ''}` : '-';

            if (data.qrImage) {
                qrWrap.innerHTML = `<img src="${data.qrImage}" alt="QR WhatsApp">`;
            } else if (status === 'ready') {
                qrWrap.innerHTML = '<span class="muted">WhatsApp sudah terhubung.</span>';
            } else {
                qrWrap.innerHTML = `<span class="muted">${escapeHtml(data.message || 'Menunggu QR dari Baileys...')}</span>`;
            }
        } catch (err) {
            waStatus.textContent = 'offline';
            waStatus.className = 'pill offline';
            waNumber.value = '-';
            qrWrap.innerHTML = '<span class="muted">Baileys bridge belum aktif.</span>';
        }
    }

    async function loadWaGroups() {
        try {
            const data = await apiJson('/api/wa/groups');
            waGroups = Array.isArray(data.groups) ? data.groups : [];
            renderWaGroupOptions();
        } catch (err) {
            waGroups = [];
            renderWaGroupOptions();
        }
    }

    async function logoutWa() {
        if (!confirm('Logout WhatsApp dan tampilkan QR baru?')) return;
        const data = await apiJson('/api/wa/logout', { method: 'POST', body: JSON.stringify({}) });
        setStatus(data.message || 'WhatsApp logout');
        setTimeout(() => Promise.all([loadWaStatus(), loadWaGroups()]), 1800);
    }

    async function loadSystemStatus() {
        const data = await apiJson('/api/system/status');
        const items = [data.caddy, data.php_fastcgi, data.queue, data.baileys, data.database].filter(Boolean);
        const online = items.filter(item => item.status === 'online').length;
        document.getElementById('serviceMetric').textContent = `${online}/${items.length} online`;
        systemGrid.innerHTML = items.map(item => `<div class="metric">
            <span>${escapeHtml(item.label)}</span>
            <strong><span class="pill ${escapeHtml(item.status)}">${escapeHtml(item.status)}</span></strong>
            <div class="muted" style="margin-top:8px;">${escapeHtml(item.detail)}</div>
        </div>`).join('');
    }

    async function loadLogs() {
        const data = await apiJson('/api/logs');
        logBox.innerHTML = data.logs.map(log => {
            const time = new Date(log.created_at).toLocaleTimeString('id-ID', { hour12: false });
            return `<div class="log-row type-${log.type}">[${time}] [${String(log.type).toUpperCase()}] ${escapeHtml(log.message)}</div>`;
        }).join('');
        logBox.scrollTop = logBox.scrollHeight;

        runsBody.innerHTML = data.runs.length
            ? data.runs.map(run => {
                const time = new Date(run.created_at).toLocaleString('id-ID', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
                return `<tr>
                    <td>${time}</td>
                    <td>${escapeHtml(run.title || '-')}</td>
                    <td><span class="pill ${escapeHtml(run.status || '')}">${escapeHtml(run.status || '-')}</span></td>
                    <td>${run.success_count || 0} post, ${run.skipped_count || 0} skip, ${run.google_sheet_success_count || 0} sheet</td>
                </tr>`;
            }).join('')
            : '<tr><td colspan="4" class="muted">Belum ada riwayat posting.</td></tr>';

        const latest = data.runs[0]?.created_at
            ? new Date(data.runs[0].created_at).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' })
            : '-';
        updateMetrics(latest);
    }

    async function clearLogs() {
        await fetch('/api/logs', { method: 'DELETE' });
        await loadLogs();
    }

    function activeGdriveTv() {
        return gdTvSelect.value || gdriveConfig.selected_tv || Object.keys(gdriveConfig.tvs || {})[0] || '';
    }

    function currentTvSettings() {
        const tv = activeGdriveTv();
        gdriveConfig.tvs ||= {};
        gdriveConfig.tvs[tv] ||= {};
        return gdriveConfig.tvs[tv];
    }

    function syncGdriveForm() {
        gdriveConfig.tvs ||= {};
        const tvNames = Object.keys(gdriveConfig.tvs);
        gdTvSelect.innerHTML = tvNames.map(tv => `<option value="${escapeHtml(tv)}">${escapeHtml(tv)}</option>`).join('');
        gdTvSelect.value = gdriveConfig.selected_tv || tvNames[0] || '';
        fillGdriveTvFields();
        document.getElementById('gdMonitorAllTvs').checked = Number(gdriveConfig.monitor_all_tvs || 0) === 1;
        document.getElementById('gdMonitorContinuous').checked = Number(gdriveConfig.monitor_mode || 0) === 1;
        document.getElementById('gdMonitorAllDates').checked = Number(gdriveConfig.monitor_all_dates || 0) === 1;
        document.getElementById('gdMonitorDates').value = gdriveConfig.monitor_dates || '';
    }

    function fillGdriveTvFields() {
        const settings = currentTvSettings();
        document.getElementById('gdSourceFolder').value = settings.folder_id || '';
        document.getElementById('gdDestFolder').value = settings.dest_folder_id || '';
        document.getElementById('gdLocalDir').value = settings.local_save_dir || '';
        document.getElementById('gdIntroTemplate').value = settings.intro_template_path || '';
        document.getElementById('gdGandakan').value = settings.gandakan_count || '5';
        document.getElementById('gdIntroDuration').value = settings.intro_duration || '2.0';
        document.getElementById('gdFirstSlice').value = settings.first_slice_duration || '13.0';
        document.getElementById('gdOtherSlice').value = settings.other_slice_duration || '10.0';
        document.getElementById('gdThreshold').value = settings.match_threshold || '0.8';
        document.getElementById('gdNoIntro').checked = Number(settings.tanpa_intro || 0) === 1;
    }

    function readGdriveTvFields() {
        const tv = activeGdriveTv();
        if (!tv) return;
        gdriveConfig.selected_tv = tv;
        gdriveConfig.tvs ||= {};
        gdriveConfig.tvs[tv] = {
            ...(gdriveConfig.tvs[tv] || {}),
            folder_id: document.getElementById('gdSourceFolder').value.trim(),
            dest_folder_id: document.getElementById('gdDestFolder').value.trim(),
            local_save_dir: document.getElementById('gdLocalDir').value.trim(),
            intro_template_path: document.getElementById('gdIntroTemplate').value.trim(),
            gandakan_count: document.getElementById('gdGandakan').value || '5',
            intro_duration: document.getElementById('gdIntroDuration').value || '2.0',
            first_slice_duration: document.getElementById('gdFirstSlice').value || '13.0',
            other_slice_duration: document.getElementById('gdOtherSlice').value || '10.0',
            match_threshold: document.getElementById('gdThreshold').value || '0.8',
            tanpa_intro: document.getElementById('gdNoIntro').checked ? '1' : '0'
        };
        gdriveConfig.monitor_all_tvs = document.getElementById('gdMonitorAllTvs').checked ? 1 : 0;
        gdriveConfig.monitor_mode = document.getElementById('gdMonitorContinuous').checked ? 1 : 0;
        gdriveConfig.monitor_all_dates = document.getElementById('gdMonitorAllDates').checked ? 1 : 0;
        gdriveConfig.monitor_dates = document.getElementById('gdMonitorDates').value.trim();
    }

    async function loadGdriveConfig() {
        gdriveConfig = await apiJson('/api/gdrive/config');
        syncGdriveForm();
    }

    async function saveGdriveConfig() {
        readGdriveTvFields();
        await persistGdriveConfig('Config GDrive tersimpan');
    }

    async function persistGdriveConfig(message = 'Config GDrive tersimpan') {
        const data = await apiJson('/api/gdrive/config', {
            method: 'POST',
            body: JSON.stringify(gdriveConfig)
        });
        gdriveConfig = data.config || gdriveConfig;
        syncGdriveForm();
        setStatus(data.message || message);
    }

    async function loadGdriveStatus() {
        const data = await apiJson('/api/gdrive/status');
        const status = data.running ? 'processing' : (data.last_error ? 'error' : 'ready');
        const pill = document.getElementById('gdriveStatusPill');
        pill.textContent = data.running ? 'running' : (data.message || 'idle');
        pill.className = `pill ${status}`;
        document.getElementById('gdriveConnectedMetric').textContent = data.connected ? 'Terhubung' : 'Belum login';
        document.getElementById('gdriveMessage').textContent = data.last_error
            ? `${data.message || 'Error'}: ${data.last_error}`
            : (data.message || (data.connected ? 'Google Drive siap.' : 'Belum terhubung Google Drive.'));
        const monitorConfig = data.monitor_config || {};
        const monitorTarget = monitorConfig.active
            ? `Monitor: ${monitorConfig.target_tv || 'TV terpilih'} | Tanggal: ${monitorConfig.all_dates ? 'Semua tanggal' : (monitorConfig.dates || '-')}`
            : 'Monitor otomatis nonaktif';
        document.getElementById('gdriveRuntimeInfo').textContent = `${monitorTarget} | ${data.credentials_exists ? 'credentials.json ada' : 'credentials.json belum ada'} | ${data.python || 'python belum dicek'}`;
        gdriveLogBox.innerHTML = (data.logs || []).map(line => `<div class="log-row">${escapeHtml(line)}</div>`).join('');
        gdriveLogBox.scrollTop = gdriveLogBox.scrollHeight;
    }

    function confirmLargeGandakan() {
        const count = Number(document.getElementById('gdGandakan').value || 0);
        return count <= 50 || confirm(`Jumlah gandakan ${count} akan membuat banyak output video. Lanjutkan proses?`);
    }

    function watchGdriveProgress() {
        gdriveFastPollUntil = Date.now() + 120000;
        loadGdriveStatus().catch(() => {});
    }

    async function fetchGdriveFolders() {
        readGdriveTvFields();
        await saveGdriveConfig();
        const tv = encodeURIComponent(activeGdriveTv());
        const data = await apiJson(`/api/gdrive/folders?tv=${tv}`, { timeoutMs: 60000 });
        gdriveFolders = Array.isArray(data.folders) ? data.folders : [];
        document.getElementById('gdriveFolderMetric').textContent = gdriveFolders.length;
        gdFolderSelect.innerHTML = gdriveFolders.map((folder, index) => `<option value="${index}">${escapeHtml(folder.label || folder.name)}</option>`).join('');
        setStatus(`${gdriveFolders.length} folder GDrive terbaca`);
    }

    async function startSelectedGdrive() {
        const selected = Array.from(gdFolderSelect.selectedOptions).map(option => gdriveFolders[Number(option.value)]).filter(Boolean);
        if (!selected.length) {
            setStatus('Pilih folder GDrive dulu');
            return;
        }
        readGdriveTvFields();
        if (!confirmLargeGandakan()) return;
        await saveGdriveConfig();
        const data = await apiJson('/api/gdrive/start', {
            method: 'POST',
            body: JSON.stringify({ mode: 'selected', tv: activeGdriveTv(), folders: selected }),
            timeoutMs: 15000
        });
        setStatus(data.message || 'Auto Cut dimulai');
        watchGdriveProgress();
    }

    async function startMonitorGdrive() {
        readGdriveTvFields();
        if (!confirmLargeGandakan()) return;
        await saveGdriveConfig();
        const data = await apiJson('/api/gdrive/start', {
            method: 'POST',
            body: JSON.stringify({
                mode: 'monitor',
                tv: activeGdriveTv(),
                monitor_all_tvs: document.getElementById('gdMonitorAllTvs').checked,
                monitor_all_dates: document.getElementById('gdMonitorAllDates').checked,
                monitor_dates: document.getElementById('gdMonitorDates').value.trim(),
                continuous: document.getElementById('gdMonitorContinuous').checked
            }),
            timeoutMs: 15000
        });
        setStatus(data.message || 'Monitor dimulai');
        watchGdriveProgress();
    }

    async function uploadIntroTemplate(file) {
        const formData = new FormData();
        formData.append('template', file);

        const response = await fetch('/api/gdrive/template', {
            method: 'POST',
            body: formData
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) throw new Error(data.message || `HTTP ${response.status}`);

        document.getElementById('gdIntroTemplate').value = data.path || '';
        readGdriveTvFields();
        await persistGdriveConfig('Template intro tersimpan');
        setStatus(data.message || 'Template intro dipilih');
    }

    async function browseLocalFolder() {
        const currentPath = document.getElementById('gdLocalDir').value.trim() || 'C:\\';
        const bridgeUrl = 'http://127.0.0.1:8182';

        const res0 = await fetch(bridgeUrl + '/folder-picker-launch?path=' + encodeURIComponent(currentPath)).catch(() => null);
        if (!res0 || !res0.ok) throw new Error('Gagal menghubungi service folder picker. Pastikan baileys-service berjalan.');

        setStatus('Menunggu pemilihan folder...');

        let selectedPath = null;
        for (let attempt = 0; attempt < 60; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 1000));
            try {
                const res = await fetch(bridgeUrl + '/folder-picker-result?t=' + Date.now());
                const data = await res.json();
                if (data && !data.pending && data.path) {
                    selectedPath = data.path;
                    break;
                }
                if (data && data.cancelled) break;
                if (data && data.success === false && data.message) {
                    throw new Error('Dialog error: ' + data.message);
                }
            } catch (e) {
                if (e.message && e.message.startsWith('Dialog error:')) throw e;
            }
        }

        if (!selectedPath) {
            setStatus('Pilih folder dibatalkan');
            return;
        }

        document.getElementById('gdLocalDir').value = selectedPath;
        readGdriveTvFields();
        await persistGdriveConfig('Folder lokal tersimpan');
        setStatus('Folder lokal dipilih: ' + selectedPath);
    }

    function activateTab(name) {
        const button = document.querySelector(`.tab-button[data-tab="${name}"]`);
        const page = document.getElementById(`tab-${name}`);
        if (!button || !page || button.hidden || page.hidden) return;
        document.querySelectorAll('.tab-button').forEach(item => item.classList.remove('active'));
        document.querySelectorAll('.tab-page').forEach(item => item.classList.remove('active'));
        button.classList.add('active');
        page.classList.add('active');
    }

    document.querySelectorAll('.tab-button').forEach(button => {
        button.addEventListener('click', () => {
            activateTab(button.dataset.tab);
            history.replaceState(null, '', `#${button.dataset.tab}`);
        });
    });

    notificationTarget.addEventListener('change', () => {
        notificationGroupField.style.display = notificationTarget.value === 'selected_group' ? 'block' : 'none';
    });

    gdTvSelect.addEventListener('change', () => {
        gdriveConfig.selected_tv = gdTvSelect.value;
        gdriveFolders = [];
        gdFolderSelect.innerHTML = '';
        document.getElementById('gdriveFolderMetric').textContent = '0';
        fillGdriveTvFields();
    });

    const gdriveTabEnabled = !document.getElementById('tab-gdrive')?.hidden;

    document.getElementById('refreshAll').addEventListener('click', event => withLoading(event.currentTarget, 'Refresh...', async () => {
        const tasks = [loadConfig(), loadWaStatus(), loadLogs(), loadMonitorWebsites()];
        if (gdriveTabEnabled) tasks.push(loadGdriveConfig(), loadGdriveStatus());
        await Promise.all(tasks);
        loadWaGroups().catch(() => {});
        loadSystemStatus().catch(() => {});
        setStatus('Data direfresh');
    }).catch(err => setStatus(err.message)));
    document.getElementById('refreshWa').addEventListener('click', event => withLoading(event.currentTarget, 'Cek WA...', async () => {
        await Promise.all([loadWaStatus(), loadWaGroups()]);
        setStatus('Status WA direfresh');
    }).catch(err => setStatus(err.message)));
    document.getElementById('refreshSystem').addEventListener('click', event => withLoading(event.currentTarget, 'Cek...', () => loadSystemStatus().then(() => setStatus('Status service dicek'))).catch(err => setStatus(err.message)));
    document.getElementById('logoutWa').addEventListener('click', event => withLoading(event.currentTarget, 'Logout...', () => logoutWa()).catch(err => setStatus(err.message)));
    document.getElementById('clearLogs').addEventListener('click', event => withLoading(event.currentTarget, 'Bersihkan...', () => clearLogs()).catch(err => setStatus(err.message)));

    document.getElementById('saveMainConfig').addEventListener('click', event => withLoading(event.currentTarget, 'Simpan...', async () => {
        syncConfigFromForm();
        await saveConfig(currentConfig);
    }).catch(err => setStatus(err.message)));

    document.getElementById('addGroup').addEventListener('click', event => withLoading(event.currentTarget, 'Tambah...', async () => {
        const input = document.getElementById('newGroupInput');
        const selected = monitoredGroupSelect.value || '';
        const value = input.value.trim() || selected.trim();
        if (!value) return;
        currentConfig.monitoredGroups = Array.isArray(currentConfig.monitoredGroups) ? currentConfig.monitoredGroups : [];
        if (!currentConfig.monitoredGroups.some(name => String(name).toLowerCase() === value.toLowerCase())) {
            currentConfig.monitoredGroups.push(value);
        }
        input.value = '';
        await saveConfig(currentConfig, 'Grup tersimpan');
    }).catch(err => setStatus(err.message)));

    groupList.addEventListener('click', event => {
        const index = event.target.dataset.deleteGroup;
        if (index === undefined) return;
        currentConfig.monitoredGroups.splice(Number(index), 1);
        saveConfig(currentConfig, 'Grup dihapus').catch(err => setStatus(err.message));
    });

    saveSiteButton.addEventListener('click', event => withLoading(event.currentTarget, 'Simpan...', async () => {
        currentConfig.websites = Array.isArray(currentConfig.websites) ? currentConfig.websites : [];
        const site = {
            url: normalizeXmlRpcUrl(siteUrl.value),
            username: siteUsername.value.trim(),
            password: sitePassword.value,
            active: siteActive.checked,
            linkFormat: siteLinkFormat.value
        };
        if (!site.url || !site.username || !site.password) {
            setStatus('URL, username, dan password wajib diisi');
            return;
        }
        if (editingSiteIndex === null) currentConfig.websites.push(site);
        else currentConfig.websites[editingSiteIndex] = site;
        resetSiteForm();
        await saveConfig(currentConfig, 'Website tersimpan');
    }).catch(err => setStatus(err.message)));

    sitesBody.addEventListener('click', event => {
        const editIndex = event.target.dataset.editSite;
        const deleteIndex = event.target.dataset.deleteSite;
        if (editIndex !== undefined) {
            const site = currentConfig.websites[Number(editIndex)];
            editingSiteIndex = Number(editIndex);
            siteUrl.value = site.url || '';
            siteUsername.value = site.username || '';
            sitePassword.value = site.password || '';
            siteActive.checked = Boolean(site.active);
            siteLinkFormat.value = site.linkFormat || 'postname';
            saveSiteButton.textContent = 'Update Website';
        }
        if (deleteIndex !== undefined) {
            if (!confirm('Hapus website target ini?')) return;
            currentConfig.websites.splice(Number(deleteIndex), 1);
            resetSiteForm();
            saveConfig(currentConfig, 'Website dihapus').catch(err => setStatus(err.message));
        }
    });

    document.getElementById('saveJsonConfig').addEventListener('click', event => withLoading(event.currentTarget, 'Simpan...', async () => {
        try {
            await saveConfig(JSON.parse(configBox.value));
        } catch (err) {
            setStatus('JSON tidak valid');
        }
    }).catch(err => setStatus(err.message)));
    document.getElementById('reloadConfig').addEventListener('click', event => withLoading(event.currentTarget, 'Reload...', () => loadConfig().then(() => setStatus('Config direload'))).catch(err => setStatus(err.message)));

    document.getElementById('gdriveAuth').addEventListener('click', event => withLoading(event.currentTarget, 'Login...', async () => {
        const data = await apiJson('/api/gdrive/auth', { method: 'POST', body: JSON.stringify({}), timeoutMs: 30000 });
        if (data.auth_url) {
            const popup = window.open(data.auth_url, '_blank', 'noopener');
            const link = `<a href="${escapeHtml(data.auth_url)}" target="_blank" rel="noopener" style="color:#8ddcff;">Buka login Google Drive</a>`;
            document.getElementById('gdriveMessage').innerHTML = popup
                ? `Tab login Google Drive sudah dibuka. Kalau tidak muncul, ${link}.`
                : `Popup diblokir browser. ${link}.`;
        }
        setStatus(data.message || 'Link login Google Drive dibuat');
        setTimeout(loadGdriveStatus, 1500);
    }).catch(err => setStatus(err.message)));
    document.getElementById('gdriveRefresh').addEventListener('click', event => withLoading(event.currentTarget, 'Refresh...', () => loadGdriveStatus().then(() => setStatus('Status GDrive dicek'))).catch(err => setStatus(err.message)));
    document.getElementById('gdriveStop').addEventListener('click', event => withLoading(event.currentTarget, 'Stop...', async () => {
        const data = await apiJson('/api/gdrive/stop', { method: 'POST', body: JSON.stringify({}) });
        setStatus(data.message || 'Stop dikirim');
        await loadGdriveStatus();
    }).catch(err => setStatus(err.message)));
    document.getElementById('gdriveClearHistory').addEventListener('click', event => withLoading(event.currentTarget, 'Bersihkan...', async () => {
        if (!confirm('Bersihkan riwayat proses Auto Cut GDrive?')) return;
        const data = await apiJson('/api/gdrive/clear-history', { method: 'POST', body: JSON.stringify({}) });
        setStatus(data.message || 'Riwayat dibersihkan');
        await loadGdriveStatus();
    }).catch(err => setStatus(err.message)));
    document.getElementById('gdSaveConfig').addEventListener('click', event => withLoading(event.currentTarget, 'Simpan...', () => saveGdriveConfig()).catch(err => setStatus(err.message)));
    document.getElementById('gdFetchFolders').addEventListener('click', event => withLoading(event.currentTarget, 'Ambil...', () => fetchGdriveFolders()).catch(err => setStatus(err.message)));
    document.getElementById('gdStartSelected').addEventListener('click', event => withLoading(event.currentTarget, 'Mulai...', () => startSelectedGdrive()).catch(err => setStatus(err.message)));
    document.getElementById('gdStartMonitor').addEventListener('click', event => withLoading(event.currentTarget, 'Mulai...', () => startMonitorGdrive()).catch(err => setStatus(err.message)));
    document.getElementById('gdBrowseLocalDir').addEventListener('click', event => withLoading(event.currentTarget, 'Browse...', () => browseLocalFolder()).catch(err => setStatus(err.message)));
    document.getElementById('gdBrowseIntro').addEventListener('click', () => gdIntroFile.click());
    gdIntroFile.addEventListener('change', event => {
        const file = event.target.files?.[0];
        if (!file) return;
        withLoading(document.getElementById('gdBrowseIntro'), 'Upload...', () => uploadIntroTemplate(file))
            .catch(err => setStatus(err.message))
            .finally(() => {
                gdIntroFile.value = '';
            });
    });
    document.getElementById('gdAddTv').addEventListener('click', event => withLoading(event.currentTarget, 'Tambah...', async () => {
        const name = gdNewTvName.value.trim();
        if (!name) return;
        gdriveConfig.tvs ||= {};
        gdriveConfig.tvs[name] ||= {
            folder_id: '',
            dest_folder_id: '',
            local_save_dir: '',
            intro_template_path: '',
            gandakan_count: '5',
            intro_duration: '2.0',
            match_threshold: '0.8',
            first_slice_duration: '13.0',
            other_slice_duration: '10.0',
            tanpa_intro: '0'
        };
        gdriveConfig.selected_tv = name;
        gdNewTvName.value = '';
        await persistGdriveConfig('TV ditambahkan');
    }).catch(err => setStatus(err.message)));
    document.getElementById('gdDeleteTv').addEventListener('click', event => withLoading(event.currentTarget, 'Hapus...', async () => {
        const tv = activeGdriveTv();
        if (!tv || !confirm(`Hapus config TV ${tv}?`)) return;
        delete gdriveConfig.tvs[tv];
        gdriveConfig.selected_tv = Object.keys(gdriveConfig.tvs)[0] || '';
        await persistGdriveConfig('TV dihapus');
    }).catch(err => setStatus(err.message)));

    const monitorSheetUrl = document.getElementById('monitorSheetUrl');
    const monitorStatusFilter = document.getElementById('monitorStatusFilter');
    const monitorPicFilter = document.getElementById('monitorPicFilter');
    const monitorSearchInput = document.getElementById('monitorSearchInput');
    const monitorTableBody = document.getElementById('monitorTableBody');
    const monitorMetaInfo = document.getElementById('monitorMetaInfo');
    const monitorShownCount = document.getElementById('monitorShownCount');
    const monitorSyncBadge = document.getElementById('monitorSyncBadge');
    let monitorData = { config: {}, summary: { total: 0, online: 0, slow: 0, down: 0, unchecked: 0 }, pics: [], websites: [] };

    function formatMonitorResponseTime(ms) {
        if (ms === null || ms === undefined) return '-';
        if (ms >= 1000) return `${(ms / 1000).toFixed(2)} dtk`;
        return `${ms} ms`;
    }

    function monitorStatusMeta(status) {
        if (status === 'online') return { cls: 'online', label: 'Online' };
        if (status === 'slow') return { cls: 'slow', label: 'Lambat' };
        if (status === 'down') return { cls: 'down', label: 'Down' };
        return { cls: 'unchecked', label: 'Belum Dicek' };
    }

    function getFilteredMonitorWebsites() {
        const statusFilter = monitorStatusFilter.value;
        const picFilter = monitorPicFilter.value;
        const keyword = monitorSearchInput.value.trim().toLowerCase();

        return (monitorData.websites || []).filter(site => {
            if (statusFilter !== 'all' && site.status !== statusFilter) return false;
            if (picFilter !== 'all' && (site.pic || '') !== picFilter) return false;
            if (keyword) {
                const haystack = `${site.domain || ''} ${site.pic || ''} ${site.error_message || ''} ${site.http_status || ''}`.toLowerCase();
                if (!haystack.includes(keyword)) return false;
            }
            return true;
        });
    }

    function renderMonitorDashboard() {
        const summary = monitorData.summary || { total: 0, online: 0, slow: 0, down: 0, unchecked: 0 };
        const config = monitorData.config || {};

        document.getElementById('monitorTotalMetric').textContent = summary.total ?? 0;
        document.getElementById('monitorOnlineMetric').textContent = summary.online ?? 0;
        document.getElementById('monitorSlowMetric').textContent = summary.slow ?? 0;
        document.getElementById('monitorDownMetric').textContent = summary.down ?? 0;

        if (config.sheet_url && document.activeElement !== monitorSheetUrl) {
            monitorSheetUrl.value = config.sheet_url;
        }

        const currentPic = monitorPicFilter.value;
        const pics = monitorData.pics || [];
        monitorPicFilter.innerHTML = `<option value="all">Semua PIC (${pics.length})</option>` + pics.map(pic => (
            `<option value="${escapeHtml(pic)}">${escapeHtml(pic)}</option>`
        )).join('');
        monitorPicFilter.value = pics.includes(currentPic) ? currentPic : 'all';

        const metaParts = [];
        if (config.last_synced_at) metaParts.push(`Sync terakhir: ${config.last_synced_at}`);
        if (config.last_checked_at) metaParts.push(`Cek semua terakhir: ${config.last_checked_at}`);
        if ((summary.unchecked || 0) > 0) metaParts.push(`${summary.unchecked} web belum dicek`);
        monitorMetaInfo.textContent = metaParts.length
            ? metaParts.join(' | ')
            : 'Belum ada data. Klik "Sync Spreadsheet" untuk memuat daftar website.';

        if (summary.total === 0) {
            monitorSyncBadge.textContent = 'Kosong';
            monitorSyncBadge.className = 'pill unchecked';
        } else if (summary.down > 0) {
            monitorSyncBadge.textContent = `${summary.down} Down`;
            monitorSyncBadge.className = 'pill down';
        } else if (summary.slow > 0) {
            monitorSyncBadge.textContent = `${summary.slow} Lambat`;
            monitorSyncBadge.className = 'pill slow';
        } else if (summary.online > 0) {
            monitorSyncBadge.textContent = 'Semua Online';
            monitorSyncBadge.className = 'pill online';
        } else {
            monitorSyncBadge.textContent = 'Siap Dicek';
            monitorSyncBadge.className = 'pill unchecked';
        }

        const rows = getFilteredMonitorWebsites();
        monitorShownCount.textContent = `${rows.length} / ${summary.total ?? 0} web`;

        if (!rows.length) {
            monitorTableBody.innerHTML = `<tr><td colspan="8" class="muted">${summary.total ? 'Tidak ada website yang cocok dengan filter.' : 'Belum ada daftar website. Klik "Sync Spreadsheet" di atas.'}</td></tr>`;
            return;
        }

        monitorTableBody.innerHTML = rows.map((site, idx) => {
            const meta = monitorStatusMeta(site.status);
            const detailText = site.error_message
                ? `<div style="color:${site.status === 'down' ? '#ffaaa8' : '#ffd78b'};">${escapeHtml(site.error_message)}</div>`
                : (site.status === 'online' ? '<div style="color:#8df5b0;">Normal</div>' : '<div class="muted">Belum dicek</div>');
            const checkedLine = site.checked_at ? `<div class="muted">${escapeHtml(site.checked_at)}</div>` : '';
            const articleInfo = site.article_count ? `<div class="muted">${Number(site.article_count).toLocaleString('id-ID')} artikel</div>` : '';

            return `<tr>
                <td class="muted">${idx + 1}</td>
                <td>
                    <a class="monitor-link" href="${escapeHtml(site.url)}" target="_blank" rel="noopener">${escapeHtml(site.domain)}</a>
                </td>
                <td>
                    <div>${escapeHtml(site.pic || '-')}</div>
                    ${articleInfo}
                </td>
                <td><span class="pill ${meta.cls}"><span class="status-dot"></span>${meta.label}</span></td>
                <td>${site.http_status ? `<strong>${escapeHtml(site.http_status)}</strong>` : '<span class="muted">-</span>'}</td>
                <td>${escapeHtml(formatMonitorResponseTime(site.response_time_ms))}</td>
                <td>${detailText}${checkedLine}</td>
                <td><button class="secondary btn-sm" data-check-monitor-id="${site.id}">Cek</button></td>
            </tr>`;
        }).join('');
    }

    async function loadMonitorWebsites() {
        monitorData = await apiJson('/api/monitor/websites', { timeoutMs: 10000 });
        renderMonitorDashboard();
    }

    async function syncMonitorWebsites() {
        const data = await apiJson('/api/monitor/sync', {
            method: 'POST',
            body: JSON.stringify({ sheet_url: monitorSheetUrl.value.trim() }),
            timeoutMs: 30000
        });
        monitorData = data;
        renderMonitorDashboard();
        setStatus(data.message || 'Spreadsheet berhasil disync');
    }

    async function checkMonitorWebsites(ids = null) {
        const body = Array.isArray(ids) && ids.length ? { ids } : {};
        const data = await apiJson('/api/monitor/check', {
            method: 'POST',
            body: JSON.stringify(body),
            timeoutMs: 180000
        });
        monitorData = data;
        renderMonitorDashboard();
        setStatus(data.message || 'Pengecekan website selesai');
    }

    monitorStatusFilter.addEventListener('change', renderMonitorDashboard);
    monitorPicFilter.addEventListener('change', renderMonitorDashboard);
    monitorSearchInput.addEventListener('input', renderMonitorDashboard);

    document.getElementById('monitorSyncBtn').addEventListener('click', event => withLoading(event.currentTarget, 'Sync...', () => syncMonitorWebsites()).catch(err => {
        monitorMetaInfo.textContent = `Sync gagal: ${err.message}`;
        setStatus(err.message);
    }));

    document.getElementById('monitorCheckAllBtn').addEventListener('click', event => withLoading(event.currentTarget, 'Mengecek...', async () => {
        monitorMetaInfo.textContent = 'Sedang mengecek semua website secara paralel, mohon tunggu...';
        await checkMonitorWebsites();
    }).catch(err => {
        monitorMetaInfo.textContent = `Cek gagal: ${err.message}`;
        setStatus(err.message);
    }));

    document.getElementById('monitorCheckFilteredBtn').addEventListener('click', event => withLoading(event.currentTarget, 'Mengecek...', async () => {
        const ids = getFilteredMonitorWebsites().map(site => site.id);
        if (!ids.length) {
            setStatus('Tidak ada website untuk dicek');
            return;
        }
        monitorMetaInfo.textContent = `Sedang mengecek ${ids.length} website...`;
        await checkMonitorWebsites(ids);
    }).catch(err => {
        monitorMetaInfo.textContent = `Cek gagal: ${err.message}`;
        setStatus(err.message);
    }));

    monitorTableBody.addEventListener('click', event => {
        const button = event.target.closest('button[data-check-monitor-id]');
        if (!button) return;
        const id = Number(button.dataset.checkMonitorId);
        withLoading(button, 'Cek...', () => checkMonitorWebsites([id])).catch(err => setStatus(err.message));
    });

    const initialTab = location.hash.replace('#', '');
    if (initialTab) activateTab(initialTab);

    const initialTasks = [loadConfig(), loadWaStatus(), loadLogs(), loadMonitorWebsites()];
    if (gdriveTabEnabled) initialTasks.push(loadGdriveConfig(), loadGdriveStatus());
    Promise.all(initialTasks).catch(err => setStatus(err.message));
    setTimeout(() => loadWaGroups().catch(() => {}), 700);
    setTimeout(() => loadSystemStatus().catch(() => {}), 1200);
    setInterval(() => loadWaStatus().catch(() => {}), 10000);
    setInterval(() => loadWaGroups().catch(() => {}), 60000);
    setInterval(() => loadSystemStatus().catch(() => {}), 30000);
    setInterval(() => loadLogs().catch(() => {}), 6000);
    if (gdriveTabEnabled) {
        setInterval(() => loadGdriveStatus().catch(() => {}), 15000);
        setInterval(() => {
            if (Date.now() < gdriveFastPollUntil) {
                loadGdriveStatus().catch(() => {});
            }
        }, 3000);
    }
</script>
</body>
</html>
