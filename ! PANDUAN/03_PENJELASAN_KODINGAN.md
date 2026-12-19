# Penjelasan Kodingan Smart Energy

Dokumen ini menjelaskan struktur folder, fungsi tiap file, alur data dari ESP32-S3 sampai tampil di layar, dan cara kerja database. Tujuannya agar seluruh tim mudah memahami isi kode, baik untuk pengembangan lanjutan maupun saat presentasi.

---

## 1. Arsitektur Singkat

Aplikasi ini sengaja dibangun tanpa framework berat (tanpa Node.js, tanpa npm build, tanpa MySQL) supaya ringan, mudah dijalankan di laptop mana pun, dan langsung siap upload ke hosting PHP biasa.

Alur besarnya:

```
ESP32-S3 (Sensor)
    |
    |  HTTP POST JSON tiap 1 detik (+ Header X-API-Key)
    v
api/ingest.php  --->  SQLite (data/energy.sqlite)
                           ^
                           |  Query PHP PDO
                           v
api/stats.php & api/sessions.php  --->  assets/js/app.js  --->  Tampilan Web (index.php)
                                                                       |
                                                                       v
                                                                Laporan PDF (report.php)
```

---

## 2. Peta Folder & File

```
01_Project_Bu_Wening/
├── config.php              # Pusat konfigurasi, koneksi SQLite, helper auth/CSRF, & deteksi gangguan
├── index.php               # Halaman utama (4 tampilan: Beranda, Grafik & Detail, Cek Alat, Panduan)
├── login.php               # Halaman masuk admin
├── logout.php              # Menghapus sesi login dan mengarahkan balik ke login.php
├── report.php              # Halaman laporan siap cetak / simpan PDF (pakai @media print A4)
│
├── api/
│   ├── ingest.php          # Penerima data sensor dari ESP32-S3 (POST + X-API-Key)
│   ├── stats.php           # Pengirim data realtime, status alat, gangguan, biaya & data grafik
│   ├── sessions.php        # Mulai, hentikan, tampilkan urutan, dan hapus sesi Cek Alat
│   ├── settings.php        # Ambil & ubah tarif listrik PLN (Rp/kWh)
│   ├── account.php         # Ganti username & password admin (pakai CSRF & cek password lama)
│   └── reset.php           # Cek ukuran/jumlah data SQLite & hapus semua data (wajib ketik RESET)
│
├── assets/
│   ├── css/style.css       # Seluruh tampilan Warm Light, layout responsif & animasi halus
│   ├── js/app.js           # Logika realtime, grafik, simulasi jam/hari, maskot & router 4 menu
│   ├── js/chart.umd.min.js # Library Chart.js lokal (jalan tanpa internet)
│   └── img/mascot-*.png    # 7 gambar maskot transparan siap pakai (10-17 KB per file)
│
├── data/
│   ├── energy.sqlite       # File database SQLite (terbentuk otomatis saat pertama dibuka)
│   └── .htaccess           # Melindungi folder data/ agar file .sqlite tidak bisa diunduh lewat web
│
├── tools/
│   ├── seed.php            # Pengisi data dummy 30 hari + contoh sesi alat untuk uji tampilan
│   └── reset.php           # Skrip terminal/browser untuk mengosongkan database
│
└── ! PANDUAN/
    ├── 01_CARA_JALANKAN_LOKAL.md
    ├── 02_PANDUAN_ESP32_S3.md
    └── 03_PENJELASAN_KODINGAN.md
```

---

## 3. Penjelasan Tiap File Utama

### A. `config.php` (Jantung Aplikasi)
Semua file PHP lain memanggil `require_once __DIR__ . '/config.php';`. Isinya dibagi menjadi 4 bagian:
1. **Konstanta Pengaturan**:
   - `API_KEY`: kunci rahasia yang harus dikirim ESP32-S3 lewat header `X-API-Key`.
   - `AUTH_REQUIRED`: `true` artinya wajib login; ubah ke `false` kalau mau demo tanpa halaman login.
   - `DEFAULT_TARIFF`: tarif PLN bawaan (`1444.70` Rp/kWh).
   - `ONLINE_TIMEOUT_SEC`: `15` detik. Jika lebih dari 15 detik tidak ada data baru dari ESP32-S3, status di layar otomatis berubah menjadi **Alat Terputus**.
   - Ambang batas gangguan listrik: Tegangan aman `200 - 240 V`, efisiensi (PF) bagus `>= 0.80` (saat arus `> 0.05 A`), frekuensi normal `49 - 51 Hz`.
2. **Koneksi & Auto-Create Database (`get_db()` & `init_db()`)**:
   - Menggunakan **PHP PDO SQLite** dengan mode `WAL` (*Write-Ahead Logging*) supaya ESP32 bisa menulis data sambil browser membaca data tanpa bentrok (*database locked*).
   - Saat database belum ada, tabel `readings`, `settings`, `device_sessions`, dan `users` langsung dibuat otomatis beserta akun bawaan `admin` / `admin123`.
3. **Deteksi Gangguan (`evaluate_anomalies()`)**:
   - Mengecek pembacaan terakhir terhadap batas aman tegangan, PF, dan frekuensi, lalu mengembalikan daftar pesan gangguan berbahasa sehari-hari.
4. **Keamanan & Reset (`require_auth_*`, `require_csrf_api()`, `reset_energy_database()`)**:
   - Mengelola session cookie (`httponly`, `samesite=Lax`), token CSRF per sesi, dan fungsi hapus data yang membersihkan `readings` + `device_sessions` lalu menjalankan `VACUUM` agar ukuran file mengecil lagi.

---

### B. Struktur Database SQLite (`data/energy.sqlite`)

Ada 4 tabel di dalam satu file SQLite:

| Tabel | Fungsi | Kolom Utama |
|---|---|---|
| `readings` | Menyimpan tiap data yang dikirim ESP32-S3 | `voltage`, `current`, `power`, `kwh`, `kwh_delta`, `frequency`, `pf`, `created_at` (Unix timestamp) |
| `device_sessions` | Menyimpan riwayat pengecekan di menu **Cek Alat** | `device_name`, `notes`, `started_at`, `ended_at`, `status` (`active`/`completed`), `avg_power`, `peak_power`, `avg_pf`, `total_kwh` |
| `settings` | Menyimpan pengaturan aplikasi (key-value) | `key` (misal `tariff`), `value` |
| `users` | Menyimpan akun login admin | `username`, `password_hash` (dienkripsi dengan `password_hash()` PHP) |

> **Kenapa ada kolom `kwh_delta`?**
> Sensor seperti PZEM-004T bisa sewaktu-waktu di-reset ke `0.000 kWh` atau ESP32 restart. Dengan menyimpan selisih energi per pembacaan (`kwh_delta`), ketika angka `kwh` dari sensor mendadak turun atau tidak dikirim, `api/ingest.php` otomatis menghitung selisih energinya dari rata-rata daya Watt dan selisih waktu antar kirim. Hasil biaya dan grafik jadi selalu aman dan tidak pernah minus.

---

### C. File API di Folder `api/`

| File | Method | Siapa yang Memanggil | Cara Kerja |
|---|---|---|---|
| `api/ingest.php` | `POST` | ESP32-S3 | Cek `X-API-Key`, validasi `voltage` & `current`, hitung nilai opsional jika sensor hanya kirim Volt & Ampere, hitung `kwh_delta`, simpan ke `readings`. Juga membersihkan data lebih tua dari 35 hari secara berkala. |
| `api/stats.php` | `GET` | Browser (`app.js`) | Ambil data terakhir, cek apakah `<= 15` detik (online/offline), jalankan `evaluate_anomalies()`, hitung ringkasan biaya 4 periode, dan kelompokkan data grafik sesuai `?range=live|1h|1d|1w|1m` dalam zona waktu WIB (`UTC+7`). |
| `api/sessions.php` | `GET`, `POST`, `DELETE` | Browser (`app.js`) | `GET` mengambil sesi yang sedang berjalan + urutan alat paling boros. `POST` menerima `action: start` (buat sesi baru), `stop` (hitung rata-rata & puncak Watt selama sesi berlangsung lalu simpan), atau `delete`. |
| `api/settings.php` | `GET`, `POST` | Browser (`app.js`) | Membaca dan menyimpan tarif listrik PLN ke tabel `settings`. |
| `api/account.php` | `POST` | Browser (`app.js`) | Verifikasi token CSRF + password lama (`password_verify`), lalu mengganti username/password admin dengan hash baru. |
| `api/reset.php` | `GET`, `POST` | Browser (`app.js`) | `GET` menampilkan jumlah data, jumlah alat, dan ukuran file DB. `POST` wajib kirim token CSRF + `confirm: "RESET"` untuk mengosongkan `readings` dan `device_sessions`. |

---

### D. Tampilan & Logika Frontend (`index.php`, `assets/js/app.js`, `assets/css/style.css`)

1. **Struktur 4 Tampilan dalam 1 Halaman (`index.php`)**:
   - `#view-ringkasan` (**Beranda**): menampilkan daya alat yang sedang tercolok, karakter maskot reaktif, simulasi biaya per hari & per bulan sesuai pilihan lama pakai (`1 / 2 / 4 / 8 / 24 jam/hari`), kondisi aliran listrik, dan sorotan Cek Alat.
   - `#view-grafik` (**Grafik & Detail**): 6 kartu parameter listrik lengkap, grafik Chart.js (default ke **Watt** dengan rentang **Live 5 menit**, 1 Jam, 1 Hari, 1 Minggu, 1 Bulan), dan editor tarif PLN.
   - `#view-sesi` (**Cek Alat**): form mulai catat (dengan tombol cepat alat rumah tangga), stopwatch live, dan daftar urutan alat paling boros lengkap dengan tombol simulasi lama pakai per hari.
   - `#view-panduan` (**Panduan & Pengaturan**): penjelasan arti angka listrik untuk pengguna awam, arti ekspresi karakter maskot, langkah cek alat, ganti password, dan reset data.
   - Pindah antar 4 tampilan memakai hash URL (`#ringkasan`, `#grafik`, `#sesi`, `#panduan`) tanpa reload halaman, sehingga animasi dan koneksi realtime tidak terputus.

2. **Polling Realtime Adaptif (`assets/js/app.js`)**:
   - Saat alat **terhubung (`online = true`)** atau sedang mencatat sesi Cek Alat, browser mengambil data terbaru tiap **1 detik** (`POLL_LIVE_MS: 1000`).
   - Saat alat **terputus**, jeda otomatis melambat ke **3 detik** (`POLL_IDLE_MS: 3000`) supaya hemat baterai & ringan di server, tapi langsung cepat lagi begitu ESP32 mengirim data.
   - Saat tab browser tidak dibuka (`document.hidden`), polling berhenti sementara lalu langsung aktif lagi begitu tab dibuka kembali.

3. **Simulasi Pemakaian Harian (`usageHours`)**:
   - Karena 1 alat sensor dipakai gantian dari satu perangkat ke perangkat lain (Skema 1), Beranda, Cek Alat, dan Laporan PDF menyediakan pilihan `1 / 2 / 4 / 8 / 24 jam/hari`.
   - Pilihan ini disimpan di `localStorage` browser dan otomatis diteruskan ke link `report.php?hours=...` saat mencetak laporan.

4. **Karakter Maskot Reaktif**:
   - Kondisi tampilan maskot ditentukan oleh fungsi `computeMascotMood()` dan `renderMascot()`:
     - Database kosong -> `mascot-waiting.png`
     - Alat terputus (> 15 dtk, ada data lama) -> `mascot-idle.png`
     - Ada gangguan listrik atau daya `>= 1.200 W` -> `mascot-alert.png`
     - Daya `150 - 1.199 W` -> `mascot-active.png`
     - Daya `< 150 W` -> `mascot-normal.png`
   - Karakter di Beranda juga bisa diketuk untuk menampilkan 5 tips hemat listrik secara bergantian.

---

### E. Laporan Siap Cetak PDF (`report.php`)

- Dibuat langsung dengan HTML + CSS `@media print` berukuran kertas **A4 portrait** tanpa perlu install library PDF tambahan.
- Urutan isi laporan difokuskan untuk pengecekan per alat:
  1. **Urutan Alat Paling Boros** (lengkap dengan simulasi `Per Jam`, `Per Hari`, dan `Per Bulan` sesuai jam pakai yang dipilih di toolbar atas).
  2. **Kondisi Aliran Listrik (30 Hari Terakhir)** (rata-rata tegangan, PF, frekuensi, dan jumlah catatan gangguan).
  3. **Catatan Total Melewati Meteran** (rekap 1 jam, 1 hari, 1 minggu, 1 bulan).
  4. **Ringkasan & Saran** yang disusun otomatis dari data hasil pengecekan.
- Saat tombol **Simpan / Cetak PDF** diklik (`window.print()`), toolbar tombol atas otomatis disembunyikan sehingga hasil PDF rapi dan bersih.

---

## 4. Ringkasan Keamanan (Siap Deploy)

1. **Autentikasi Halaman & API**: Semua halaman dashboard dan endpoint browser memeriksa session login (`require_auth_page()` / `require_auth_api()`).
2. **Password Terenkripsi**: Password admin disimpan menggunakan `password_hash()` (bukan teks biasa) dan diverifikasi dengan `password_verify()`.
3. **Anti-CSRF**: Aksi penting (`login.php`, `api/account.php`, `api/reset.php`) mewajibkan token CSRF per sesi dan diperiksa dengan `hash_equals()`.
4. **Anti-SQL Injection & Anti-XSS**: Semua query memakai PDO *Prepared Statement*, dan seluruh teks yang ditampilkan di HTML melewati helper `e()` (`htmlspecialchars`).
5. **Proteksi Data ESP32 & Folder SQLite**: `api/ingest.php` hanya menerima request dengan `X-API-Key` yang cocok, dan `data/.htaccess` memblokir akses langsung ke file database di server Apache.
