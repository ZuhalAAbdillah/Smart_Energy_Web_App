<p align="center">
  <img src="assets/img/mascot-hero.png" alt="Maskot Smart Energy" width="140">
</p>

<h1 align="center">Smart Energy Web App</h1>

<p align="center">
  Aplikasi web pemantau pemakaian listrik dan estimasi biaya Rupiah per perangkat secara realtime, terhubung dengan mikrokontroler <strong>ESP32-S3</strong>.
</p>

---

## Tentang Proyek

**Smart Energy** dibuat untuk membantu pengguna melihat konsumsi listrik alat rumah tangga secara mudah, termasuk untuk pengguna awam yang belum terbiasa dengan istilah teknis kelistrikan.

Satu unit alat ukur berbasis **ESP32-S3** dapat dipakai bergantian untuk menguji beberapa perangkat elektronik. Data yang masuk langsung dihitung ke dalam satuan kWh dan estimasi biaya Rupiah sesuai tarif PLN yang bisa disesuaikan sendiri.

> **Batasan Ruang Lingkup:** Aplikasi ini fokus pada pemantauan, pencatatan sesi uji perangkat, simulasi biaya, deteksi gangguan listrik, dan cetak laporan. Tidak ada fitur kontrol sakelar atau relay jarak jauh.

## Fitur Utama

- **Pemantauan Realtime:** Menampilkan daya aktif (Watt), tegangan (Volt), arus (Ampere), frekuensi (Hz), faktor daya (PF), serta status alat (Online / Offline / Gangguan).
- **Simulasi Biaya Rupiah:** Menghitung otomatis perkiraan biaya listrik berdasarkan tarif PLN per kWh yang bisa diubah kapan saja.
- **Sesi Uji Perangkat & Peringkat:** Catat sesi pemakaian tiap perangkat yang diuji bergantian, lalu bandingkan mana perangkat yang paling hemat dan paling boros.
- **Deteksi Gangguan Listrik:** Memberi peringatan jika tegangan di luar batas aman (di bawah 200 V atau di atas 240 V), faktor daya rendah (< 0.80), atau frekuensi menyimpang (di luar 49-51 Hz).
- **Laporan Siap Cetak (PDF A4):** Halaman khusus `report.php` untuk mencetak atau menyimpan rangkuman pemakaian listrik ke format PDF.
- **Panduan Awam di Dalam Aplikasi:** Penjelasan singkat tentang Watt, Volt, Ampere, kWh, dan PF dengan bahasa yang mudah dipahami.
- **Login Admin & Pengaturan:** Dilengkapi autentikasi akun admin, ganti password, cek ukuran database, dan tombol reset data bersih dari nol.

## Teknologi yang Dipakai

- **Backend:** Native PHP 8.0+ (tanpa framework, tanpa Composer)
- **Database:** SQLite3 melalui PDO (`WAL mode`), tabel terbentuk otomatis saat aplikasi pertama kali dijalankan
- **Frontend:** HTML5, CSS3, Vanilla JavaScript, Chart.js (tanpa proses build / tanpa Node.js)
- **Perangkat Keras:** ESP32-S3 (bebas jenis sensor listrik, mengirim data JSON lewat HTTP/HTTPS `POST`)

## Struktur Proyek

```text
.
├── index.php              # Halaman utama dashboard
├── login.php              # Halaman login admin
├── logout.php             # Proses keluar sesi
├── report.php             # Halaman laporan siap cetak / PDF A4
├── config.php             # Konfigurasi aplikasi, API key, tarif default & koneksi SQLite
├── api/
│   ├── ingest.php         # Endpoint penerima data JSON dari ESP32-S3 (POST)
│   ├── stats.php          # Data statistik, grafik, riwayat, dan status alat (GET)
│   ├── sessions.php       # Kelola sesi uji perangkat & peringkat (GET/POST)
│   ├── settings.php       # Pengaturan tarif PLN & informasi database (GET/POST)
│   ├── account.php        # Ubah password akun admin (POST)
│   └── reset.php          # Reset seluruh data ke kondisi kosong (POST)
├── assets/
│   ├── css/style.css      # Styling utama & animasi ringan
│   ├── js/app.js          # Logika realtime dashboard, grafik, dan interaksi UI
│   └── img/               # Aset gambar maskot aplikasi
├── data/                  # Lokasi database SQLite (otomatis terbuat & diproteksi .htaccess)
├── tools/
│   ├── seed.php           # Pengisi data contoh untuk pengujian lokal
│   └── reset.php          # Reset database lewat terminal (CLI)
└── ! PANDUAN/             # Dokumentasi lengkap lokal, ESP32-S3, dan alur kode
```

## Cara Menjalankan di Lokal

Pastikan **PHP 8.0+** dengan ekstensi `pdo_sqlite` sudah terpasang di komputer (bisa lewat XAMPP, Laragon, atau instalasi PHP langsung).

1. Clone repository ini:
   ```bash
   git clone https://github.com/ZuhalAAbdillah/Smart_Energy_Web_App.git
   cd Smart_Energy_Web_App
   ```
2. Jalankan server PHP bawaan di folder proyek:
   ```bash
   php -S 0.0.0.0:8000
   ```
3. Buka browser dan akses:
   ```text
   http://127.0.0.1:8000
   ```
4. Login menggunakan akun default:
   - **Username:** `admin`
   - **Password:** `admin123`

*(Opsional)* Jika ingin mengisi data contoh sementara untuk mencoba grafik dan laporan:
```bash
php tools/seed.php
```

## Integrasi ESP32-S3

ESP32-S3 mengirim data pembacaan sensor ke endpoint berikut:

- **Endpoint:** `POST /api/ingest.php`
- **Header:**
  - `Content-Type: application/json`
  - `X-API-Key: <sesuai API_KEY di config.php>`
- **Contoh Body JSON:**
  ```json
  {
    "voltage": 220.4,
    "current": 1.85,
    "power": 388.5,
    "kwh": 12.456,
    "frequency": 50.0,
    "pf": 0.95
  }
  ```

Jika sensor yang dipakai tidak membaca seluruh parameter (misalnya hanya `voltage` dan `current`), backend akan tetap menghitung daya dan akumulasi kWh secara otomatis.

## Panduan Lengkap

Seluruh panduan teknis sudah tersedia di dalam repository ini:

1. [Cara Menjalankan Website di Lokal](./!%20PANDUAN/01_CARA_JALANKAN_LOKAL.md)
2. [Panduan Integrasi & Program ESP32-S3](./!%20PANDUAN/02_PANDUAN_ESP32_S3.md)
3. [Penjelasan Struktur & Alur Kodingan](./!%20PANDUAN/03_PENJELASAN_KODINGAN.md)
4. [Panduan Deploy ke LAN & Hosting](./README_DEPLOY.md)

## Catatan Keamanan Saat Deploy ke Hosting

Sebelum aplikasi dipakai secara online di hosting publik, pastikan hal berikut sudah dilakukan langsung di server:

- Ganti `API_KEY` dan `DEFAULT_ADMIN_PASS` di `config.php` dengan nilai rahasia sendiri, dan pastikan tidak ikut ter-commit ke GitHub.
- Jangan unggah folder `tools/` dan file database lokal (`data/energy.sqlite*`) ke server produksi.
- Pastikan akses browser ke `/data/energy.sqlite` diblokir (`403` / `404`). Jika server memakai Nginx yang mengabaikan `.htaccess`, pindahkan `DB_PATH` di `config.php` ke folder di luar `httpdocs` / `public_html`.
