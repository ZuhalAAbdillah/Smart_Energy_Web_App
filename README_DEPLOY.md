# Panduan Deploy & Operasional — Smart Energy Monitor

Panduan ringkas untuk menjalankan **Smart Energy Monitor** (Native PHP 8.0+ & SQLite3, tanpa Node/Composer) di 3 skenario: **Pameran Kampus (Server LAN)**, **Cloud Hosting Pribadi**, dan **Porting UI ke LittleFS ESP32-S3**.

---

## 1. Mode Pameran Kampus (Server LAN di Laptop)

Mode default (`AUTH_REQUIRED = false` di `config.php`) sudah siap pakai tanpa halaman login agar pengunjung pameran bisa langsung memindai/membuka dashboard dari HP masing-masing.

### A. Menjalankan Server di Laptop
Pastikan laptop dan ESP32-S3 terhubung ke **Wi-Fi / Hotspot HP yang sama**, lalu pilih salah satu cara:

1. **Paling Cepat (PHP Built-in Server):**
   Buka PowerShell / Terminal di folder proyek ini, lalu jalankan:
   ```powershell
   php -S 0.0.0.0:8000
   ```
   > Wajib gunakan `0.0.0.0` (bukan `127.0.0.1` atau `localhost`) agar bisa diakses oleh ESP32-S3 dan HP pengunjung di jaringan LAN.

2. **Alternatif XAMPP / Laragon:**
   Salin seluruh folder proyek ke `C:\xampp\htdocs\energy-monitor\` (atau `C:\laragon\www\energy-monitor\`), lalu nyalakan **Apache**.

### B. Cek IP Laptop & Buka Akses Firewall Windows
1. Jalankan `ipconfig` di PowerShell, catat alamat **`IPv4 Address`** pada adaptor Wi-Fi aktif (misal: `192.168.43.105`).
2. Jika HP/ESP32 belum bisa mengakses port `8000`, izinkan lewat Windows Defender Firewall (jalankan PowerShell as Administrator):
   ```powershell
   New-NetFirewallRule -DisplayName "Smart Energy Monitor PHP 8000" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow -Profile Private
   ```
3. **Alamat Akses Dashboard:**
   - Di laptop pameran: `http://127.0.0.1:8000` (atau `http://192.168.43.105:8000`)
   - Di HP pengunjung: `http://192.168.43.105:8000` (ganti sesuai IP laptop Anda)
   - Halaman Cetak / Simpan PDF: `http://192.168.43.105:8000/report.php`

### C. Konfigurasi Firmware ESP32-S3
Arahkan HTTP `POST` dari ESP32-S3 ke endpoint ingest berikut:
- **URL:** `http://<IP-LAPTOP>:8000/api/ingest.php`
- **Header Wajib:**
  - `Content-Type: application/json`
  - `X-API-Key: ESP32S3_RAHASIA_2026` *(sesuai `API_KEY` di `config.php`)*
- **Body JSON (sensor-agnostic — kirim nilai yang tersedia dari sensor):**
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
  > Jika sensor hanya mengirim sebagian parameter (misal `voltage` & `current`), backend otomatis menghitung `power` dan `kwh_delta` secara aman terhadap reset counter.

- **Tes Kirim Data dari PowerShell (tanpa menunggu ESP32):**
  ```powershell
  Invoke-RestMethod -Uri "http://127.0.0.1:8000/api/ingest.php" -Method Post `
    -Headers @{ "X-API-Key" = "ESP32S3_RAHASIA_2026" } `
    -ContentType "application/json" `
    -Body '{"voltage":221.2,"current":2.10,"power":445.0,"kwh":14.205,"frequency":50.0,"pf":0.96}'
  ```

### D. Reset Data Bersih vs Data Demo
- **Isi ulang data simulasi 30 hari + 4 sesi perangkat:**
  ```powershell
  php tools/seed.php
  ```
- **Mulai bersih dari 0 (saat hari-H pameran dengan sensor asli):**
  Hentikan server, hapus file `data/energy.sqlite` (beserta `-wal`/`-shm` jika ada), lalu jalankan server lagi. Database dan tabel otomatis dibuat ulang saat halaman pertama dibuka.

---

## 2. Mode Cloud Hosting Pribadi (Shared Hosting PHP / VPS)

### A. File yang Di-upload
Upload seluruh file proyek ke `public_html/` (atau subdirektori seperti `public_html/energy/` — semua link & API menggunakan *relative path* sehingga aman di folder mana pun).

**Disarankan TIDAK perlu di-upload ke hosting publik:**
- Folder `docs/` (dokumentasi internal; sudah ada `docs/.htaccess`, namun lebih aman tidak di-upload)
- File `tools/seed.php` (agar data produksi tidak tidak sengaja ter-reset)
- File arsip `vibecoding-blueprint-energy-monitor.zip`
- 5 file backup mentah `assets/img/Maskot *.jpeg` (~6,5 MB total). Web hanya memakai 5 file terkompresi `assets/img/mascot-*.png` (total hanya **66 KB**).

### B. Langkah Wajib Keamanan di `config.php`
Sebelum dipakai publik, buka `config.php` dan ubah 3 konstanta berikut:
```php
define('API_KEY', 'GANTI_DENGAN_KUNCI_ACAK_PANJANG_2026');
define('AUTH_REQUIRED', true);
define('DEFAULT_ADMIN_PASS', 'GantiPasswordAdminKuat!2026');
```
> **Catatan Password Admin:** `DEFAULT_ADMIN_PASS` di-hash otomatis (`password_hash`) saat tabel `users` pertama kali dibuat. Jika Anda meng-upload tanpa file `data/energy.sqlite`, akun admin otomatis dibuat dengan password baru Anda saat halaman `login.php` pertama kali dibuka.
>
> Endpoint `api/ingest.php` **hanya** menggunakan `API_KEY` (tidak memerlukan cookie login), sehingga ESP32-S3 tetap dapat mengirim data walaupun `AUTH_REQUIRED = true`.

### C. Checklist Hosting
1. Versi **PHP 8.0+** dengan ekstensi `pdo_sqlite` aktif.
2. Folder `data/` memiliki izin tulis (*writable*, `chmod 755` atau `775`).
3. Pastikan `data/.htaccess` ikut ter-upload. Uji dengan membuka `https://domain-anda.com/data/energy.sqlite` di browser — hasilnya harus **403 Forbidden** (tidak boleh terunduh).

---

## 3. Porting Frontend ke LittleFS ESP32-S3 (Mode AP Mandiri)

Antarmuka web sudah dipisahkan dari PHP (`assets/css/style.css`, `assets/js/app.js`) sehingga tim hardware dapat menyalinnya langsung ke memori flash **LittleFS** ESP32-S3:

1. **Salin file berikut ke folder `data/` proyek Arduino IDE / PlatformIO:**
   - Simpan hasil render HTML dari `index.php` menjadi file statis `index.html` (hapus blok `<?php ... ?>` di bagian atas dan tombol Logout).
   - `assets/css/style.css`
   - `assets/js/app.js`
   - `assets/js/chart.umd.min.js` *(Chart.js lokal — 100% bekerja tanpa internet)*
   - `assets/img/mascot-normal.png`, `mascot-active.png`, `mascot-alert.png`, `mascot-idle.png` *(total hanya ~50 KB, sangat muat di LittleFS!)*
2. **Aktifkan Mode ESP32 AP di `index.html`:**
   Ubah konfigurasi `window.APP_CONFIG` menjadi:
   ```html
   <script>
     window.APP_CONFIG = {
       IS_CLOUD: false,
       POLL_INTERVAL_MS: 3000,
       API_BASE: 'api/',
       AUTH_REQUIRED: false
     };
   </script>
   ```
   Dengan `IS_CLOUD: false`, elemen khusus cloud (kartu & filter grafik **1 Bulan**) otomatis disembunyikan oleh `app.js`.
3. **Sediakan Endpoint JSON di Firmware ESP32-S3 (`WebServer` / `ESPAsyncWebServer`):**
   - `GET /api/stats.php` *(atau ubah path di `app.js` sesuai route ESP32)* mengembalikan JSON berformat sama dengan kontrak di `docs/03_API_CONTRACT.md` (`online`, `tariff`, `latest`, `anomalies`, `costs`, `chart`).
   - `GET` & `POST /api/settings.php` untuk baca/simpan tarif `Rp/kWh` ke NVS/Preferences.
   - `GET` / `POST` / `DELETE /api/sessions.php` *(opsional jika ingin fitur uji perangkat berjalan di mode AP)*.
