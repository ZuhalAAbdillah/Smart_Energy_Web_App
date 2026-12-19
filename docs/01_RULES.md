# 01 — ATURAN TEKNIS & PROTOKOL HEMAT TOKEN

Dokumen ini adalah aturan mutlak. Agen AI **tidak boleh** melanggar batasan di bawah ini tanpa persetujuan eksplisit dari user.

---

## 1. Tech Stack Wajib (Ringan & Zero-Build)
- **Backend:** PHP Native (kompatibel PHP 8.0+).
- **Database:** SQLite3 menggunakan PHP PDO (`pdo_sqlite`) dengan `PRAGMA journal_mode = WAL;` dan `PRAGMA busy_timeout = 5000;`.
- **Frontend:** HTML5 + CSS3 murni (gunakan CSS Custom Properties / Variables) + Vanilla JavaScript (`fetch` API).
- **Library Grafik:** Hanya 1 library ringan yaitu **Chart.js (UMD minified)** — idealnya disimpan lokal di `assets/js/chart.umd.min.js` (atau fallback CDN) agar dashboard tetap berjalan mulus saat pameran kampus tanpa internet.
- **Laporan PDF:** Gunakan halaman HTML khusus cetak (`report.php`) dengan CSS `@media print` + `window.print()`. **DILARANG** memasang DomPDF, TCPDF, mPDF, atau library PDF pihak ketiga.

## 2. Larangan Keras (Anti Over-Engineering)
- **DILARANG** menggunakan Laravel, CodeIgniter, Slim, Symfony, atau framework PHP apa pun.
- **DILARANG** menggunakan Composer, Node.js, npm, Vite, Webpack, React, Vue, atau Tailwind CLI.
- **DILARANG** melakukan *hardcode* `http://localhost` di JavaScript/PHP. Selalu gunakan **relative path** (mis. `api/stats.php`, `assets/css/style.css`) agar aplikasi otomatis jalan saat diakses lewat **IP LAN laptop** (mis. `http://192.168.1.10/energy-monitor`) maupun saat di-upload ke **hosting pribadi**.
- **DILARANG** membuat halaman UI tanpa mengikuti palet warna, tipografi, dan komponen yang sudah disetujui di `docs/04_DESIGN_SYSTEM.md`.

## 3. Struktur Folder Baku
Pertahankan struktur ini tetap datar, bersih, dan mudah di-upload via File Manager cPanel/hosting:

```text
/ (root proyek)
├── START_HERE_AGENT.md
├── docs/                        # Dokumentasi & referensi UI (jangan ikut di-expose di production)
│   ├── 01_RULES.md
│   ├── 02_PRD.md
│   ├── 03_API_CONTRACT.md
│   ├── 04_DESIGN_SYSTEM.md
│   ├── 05_TASKS.md
│   └── ref-ui/                  # Tempat user menaruh screenshot referensi tampilan
├── index.php                    # Dashboard Utama (UI responsif Laptop & HP)
├── login.php                    # Halaman Login Admin (khusus mode Cloud / bila AUTH aktif)
├── logout.php                   # Proses logout session
├── report.php                   # Halaman Laporan Siap Cetak / Simpan PDF (@media print)
├── config.php                   # Konfigurasi app, koneksi PDO SQLite, auto-create tabel, helper
├── data/
│   ├── .htaccess                # "Require all denied" agar file .sqlite aman
│   └── energy.sqlite            # Otomatis dibuat oleh config.php
├── api/
│   ├── ingest.php               # POST dari ESP32-S3 (dilindungi X-API-Key)
│   ├── stats.php                # GET data realtime, grafik (1h/1d/1w/1m), anomali, biaya
│   ├── settings.php             # GET/POST tarif listrik (Rp/kWh) & ambang batas anomali
│   └── sessions.php             # GET/POST/DELETE fitur Sesi/Tag Perangkat (ranking paling boros)
├── assets/
│   ├── css/
│   │   └── style.css            # Styling utama berdasarkan 04_DESIGN_SYSTEM.md
│   └── js/
│       ├── app.js               # Logika dashboard, polling, chart, & sesi perangkat
│       └── chart.umd.min.js     # Chart.js lokal (agar aman offline saat pameran)
└── tools/
    └── seed.php                 # Generator data dummy 30 hari & simulasi sesi (untuk testing mandiri)
```

## 4. Protokol Hemat Token (WAJIB DIPATUHI AGEN)
1. **Kerjakan 1 Fase per Giliran:** Ikuti urutan di `docs/05_TASKS.md`. Setelah 1 fase selesai, berhenti, laporkan ringkasan file yang dibuat/diubah, dan minta persetujuan user sebelum lanjut ke fase berikutnya.
2. **Minimalkan Pembacaan Ulang:** Jangan membaca ulang seluruh file di repo jika tidak diperlukan oleh fase yang sedang dikerjakan.
3. **Tulis File Lengkap Sekali Jadi:** Hindari melakukan 5–10 kali edit mikro pada satu file. Rancang rapi dalam pikiran, lalu tulis file yang bersih, modular, dan siap jalan.
4. **Kompatibilitas Porting ESP32-S3:** Pisahkan logika tampilan (`assets/css/style.css` + `assets/js/app.js`) dan sediakan flag konfigurasi `APP_CONFIG.IS_CLOUD` di `app.js` agar tim hardware dapat menyalin tampilan dashboard ke LittleFS ESP32-S3 dengan modifikasi minimal.
5. **Keamanan Dasar:**
   - Selalu gunakan PDO *prepared statements* (anti SQL Injection).
   - Escape seluruh output HTML dengan `htmlspecialchars()` (anti XSS).
   - Simpan password admin dengan `password_hash()` dan verifikasi dengan `password_verify()`.
   - Proteksi folder `data/` dan `docs/` dari akses web publik via `.htaccess`.
