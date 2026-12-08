# Angin Surga Laravel + Baileys

Arsitektur baru ini memisahkan tugas:

- `laravel/`: dashboard, config, queue, posting WordPress XML-RPC, Google Sheet, Auto Cut GDrive, log, dan duplicate check.
- `baileys-service/`: koneksi WhatsApp Web ringan via Baileys, monitor grup, download media, lalu kirim webhook ke Laravel.
- `tools/gdrive_autocut_worker.py`: worker Python headless untuk Auto Cut GDrive.

Data website masih dibaca dari `config.json` lama di root project.

## Menjalankan

1. Jalankan `start-angin-surga-laravel.bat`.
2. Buka dashboard: `http://127.0.0.1:8000`.
3. Scan QR dari panel "Koneksi WhatsApp" di dashboard jika belum login.
4. Tambah/hapus grup dari panel "Grup Dipantau".
5. Forward/kirim rilis ke grup yang dipantau.

Notifikasi hasil posting default dikirim balik ke grup sumber yang diproses. Dari dashboard, bisa juga diarahkan ke grup WhatsApp pilihan tetap.

## Pindah PC / Install Sekali Klik

Jalankan:

```bat
setup-oneclick.bat
```

Script ini akan:

- download portable PHP jika PC belum punya PHP/XAMPP,
- download Node.js portable jika PC belum punya Node,
- download Caddy portable,
- download Composer,
- download FFmpeg portable untuk Auto Cut GDrive,
- membuat Python virtualenv `.venv` dan menginstal dependency Google Drive/OpenCV,
- menjalankan `composer install`,
- menjalankan `npm install` untuk Baileys,
- menyiapkan `.env`, SQLite, dan migration,
- memasang auto-start di Startup folder Windows,
- menyalakan semua service.

## Runtime Ringan

Dashboard Laravel sekarang dilayani oleh Caddy portable:

- Caddy: `tools/caddy/caddy.exe`
- Config Caddy: `infra/Caddyfile`
- PHP FastCGI: `C:\xampp\php\php-cgi.exe` di pool `127.0.0.1:9010-9013`
- Dashboard: `http://127.0.0.1:8000`

Baileys dijalankan langsung dengan `node src/index.js`, bukan `npm start`.

## Auto Start

Auto-start dipasang lewat Startup folder Windows tanpa admin:

- Install/aktifkan: `install-autostart.bat`
- Setup full pindah PC: `setup-oneclick.bat`
- Hapus auto-start: `uninstall-autostart.bat`
- Stop semua service: `stop-angin-surga-laravel.bat`
- Cek status service: `check-angin-surga-status.bat`
- Buat ZIP pindah PC: `package-portable.bat`

Entry Startup menjalankan `infra/start-all.ps1` secara hidden saat user login setelah restart.

Jika bot harus jalan saat Windows boot walaupun user belum login, pakai mode service-style auto-start:

- Install/aktifkan sebelum login: `install-service-autostart.bat`
- Hapus mode sebelum-login: `uninstall-service-autostart.bat`
- Cek status task: `check-angin-surga-status.bat`

Mode ini membuat Task Scheduler `AnginSurgaBotService` dengan akun `SYSTEM`, trigger `ONSTART`, dan menjalankan `infra/service-autostart-host.ps1` sebagai host penjaga proses. Installer perlu dijalankan sebagai Administrator. Saat mode ini aktif, `stop-angin-surga-laravel.bat` juga menghentikan host service agar proses tidak langsung hidup lagi.

Jika config Auto Cut menyimpan `Pantau berkala 5 menit` dalam keadaan aktif, mode service-style juga otomatis menjalankan monitor Auto Cut dari setting tersimpan setelah Windows boot. Monitor memakai `selected_tv`, `monitor_all_tvs`, `monitor_all_dates`, dan `monitor_dates` dari `gdrive_config.json`. Jika tombol Stop Auto Cut pernah ditekan, auto-start monitor ditahan sampai monitor dijalankan lagi dari dashboard.

Di dashboard, bagian "Status Service" juga menampilkan apakah Caddy, PHP FastCGI, Laravel Queue, Baileys WA, dan SQLite sedang online.

## Dashboard

Dashboard menyediakan:

- QR WhatsApp di browser,
- nomor WhatsApp yang terhubung,
- tombol Logout WA,
- CRUD grup dipantau,
- CRUD website target,
- notifikasi ke grup sumber atau grup pilihan,
- tab Auto Cut GDrive,
- status service,
- log aktivitas,
- riwayat posting,
- advanced JSON config.

## Flow Posting

1. Baileys menerima pesan grup dan download media langsung.
2. Baileys menunggu grouping 5 detik untuk teks + gambar.
3. Payload dikirim ke `POST /api/wa/incoming`.
4. Laravel Queue memproses:
   - parse judul, isi, tanggal,
   - generate slug dan tag WP,
   - cek duplikat post di WordPress via `wp.getPosts`,
   - upload gambar via `wp.uploadFile`,
   - gambar pertama menjadi featured image,
   - gambar kedua masuk isi artikel,
   - create post via `wp.newPost`,
   - submit link baru ke Google Sheet.

## Duplicate Check

- WordPress: dicek per situs berdasarkan slug sebelum membuat post.
- Google Sheet: link yang sudah berhasil dikirim dicatat di SQLite table `google_sheet_submissions`, sehingga tidak terkirim dua kali oleh app Laravel ini.

## Auto Cut GDrive

Tab "Auto Cut GDrive" memakai config lama `gdrive_config.json`.

Fitur yang tersedia:

- login Google Drive dari dashboard,
- simpan config TV channel,
- ambil daftar folder tanggal dari Google Drive,
- proses folder terpilih,
- monitor otomatis,
- stop proses,
- log proses di dashboard,
- notifikasi WhatsApp ke grup notifikasi posting saat folder tanggal selesai diproses.

Folder sumber GDrive boleh diisi link/ID folder tanggal langsung, folder bulan, root tahunan, atau root TV. Contoh yang didukung:

- `TVMU` -> `2026` -> `7. JULI` -> `20 JULI`
- `2026 - Evidence Upload` -> `07. JULI 2026` -> `21`, `21 07 2026`, atau `21 JULI 2026`
- `7. JULI` -> `1 JULI`, `2 JULI`, `20 JULI`

Folder bulan seperti `PLN JULI` juga diperlakukan sebagai folder bulan Juli jika berada di dalam folder tahun.
Nama bulan boleh memakai format Indonesia atau Inggris, misalnya `JULI`, `JULY`, `JANUARY`, atau `FEBRUARY`.

Notifikasi Auto Cut memakai grup yang dipilih di pengaturan notifikasi posting. Isi notifikasi memuat TV, tanggal, folder, jumlah video asli, jumlah setelah digandakan, total file output A-F, file baru dibuat/upload, dan file yang sudah ada/di-skip.

Sebelum login, taruh `credentials.json` dari Google Cloud Console di root project. Token login akan disimpan sebagai `token.pickle`.

## Paket Portable

Untuk membuat ZIP pindah PC, jalankan:

```bat
package-portable.bat
```

Hasilnya: `angin-surga-laravel-baileys-portable.zip`.

Di PC baru:

1. Extract ZIP.
2. Jalankan `setup-oneclick.bat`.
3. Buka `http://127.0.0.1:8000`.
4. Scan WA lagi kalau session belum ikut terbaca.

## Catatan

Laravel memakai SQLite bawaan di `laravel/database/database.sqlite` dan queue database.
Pastikan window queue worker tetap hidup selama bot berjalan.
