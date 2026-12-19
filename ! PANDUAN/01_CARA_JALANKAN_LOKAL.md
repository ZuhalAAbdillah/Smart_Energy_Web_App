# Cara Menjalankan Website Smart Energy Monitor di Lokal

Panduan langkah demi langkah untuk menyalakan website **Smart Energy** di laptop atau PC Windows. Cocok untuk mengecek tampilan sendiri, uji coba langsung dengan alat **ESP32-S3** (dipakai gantian per alat), maupun demo kampus tanpa internet.

---

## 1. Persiapan Awal (Cek PHP)

Website ini dibangun dengan **Native PHP 8.0+ dan SQLite3** tanpa butuh *install* `npm`, Node.js, Composer, atau MySQL. Database `data/energy.sqlite` akan terbentuk otomatis saat pertama kali dibuka.

Buka **PowerShell** atau **Command Prompt (CMD)**, lalu cek versi PHP:

```powershell
php -v
```

Pastikan muncul versi **PHP 8.0 atau lebih baru** (misalnya `PHP 8.4.x`) dan ekstensi SQLite aktif:

```powershell
php -m | Select-String sqlite
```

Harus muncul `pdo_sqlite` dan `sqlite3`.

> **Belum punya PHP?** Anda bisa menggunakan **Laragon** (paling ringan & otomatis mengatur PATH) atau **XAMPP**. Jika memakai XAMPP, jalankan perintah PHP memakai `C:\xampp\php\php.exe` atau salin folder proyek ke `C:\xampp\htdocs\smart-energy\`.

---

## 2. Cara Tercepat Menyalakan Website (PHP Built-in Server)

### Opsi A: Hanya Dibuka dari Laptop Sendiri (`localhost`)

1. Buka **PowerShell** dan masuk ke folder proyek:
   ```powershell
   cd "d:\02_Project\02_Project_Kuliah\01_Project_Bu_Wening"
   ```
2. Jalankan server lokal:
   ```powershell
   php -S 127.0.0.1:8000
   ```
3. Buka browser (Chrome / Edge), lalu kunjungi:
   ```
   http://127.0.0.1:8000/login.php
   ```
4. Biarkan jendela PowerShell tetap terbuka selama website digunakan. Untuk mematikan server, tekan **`Ctrl + C`**.

---

### Opsi B: Agar Bisa Diakses HP & Menerima Data dari ESP32-S3 (Satu Wi-Fi / Hotspot)

Agar **ESP32-S3** dan **HP** di jaringan Wi-Fi / Hotspot HP yang sama bisa terhubung ke laptop Anda, jalankan server pada `0.0.0.0:8000` (bukan `127.0.0.1`):

1. Masuk ke folder proyek lalu jalankan:
   ```powershell
   cd "d:\02_Project\02_Project_Kuliah\01_Project_Bu_Wening"
   php -S 0.0.0.0:8000
   ```
2. Cek alamat IP Wi-Fi laptop Anda di PowerShell baru:
   ```powershell
   ipconfig
   ```
   Cari bagian **Wireless LAN adapter Wi-Fi** → lihat baris **IPv4 Address**, misalnya: `192.168.1.15` (atau `192.168.43.100` jika memakai Hotspot HP).
3. Akses dari browser laptop atau HP di Wi-Fi yang sama:
   ```
   http://192.168.1.15:8000/
   ```
   *(Ganti `192.168.1.15` dengan IPv4 laptop Anda.)*
4. Alamat kirim data untuk **ESP32-S3** adalah:
   ```
   http://192.168.1.15:8000/api/ingest.php
   ```

> **Catatan Windows Firewall:** Saat pertama kali menjalankan `php -S 0.0.0.0:8000`, Windows Defender Firewall akan memunculkan pop-up izin akses jaringan. Centang **Private networks** (dan **Public networks** jika memakai hotspot kampus/HP) lalu klik **Allow access**.
> Jika HP/ESP32 tetap tidak bisa terhubung, buka PowerShell sebagai **Administrator** lalu izinkan port `8000`:
> ```powershell
> New-NetFirewallRule -DisplayName "Smart Energy PHP 8000" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow
> ```

---

## 3. Alternatif Menggunakan XAMPP / Laragon

Jika Anda lebih nyaman memakai Apache (XAMPP / Laragon):

1. Salin seluruh folder proyek ke:
   - **XAMPP:** `C:\xampp\htdocs\smart-energy\`
   - **Laragon:** `C:\laragon\www\smart-energy\`
2. Jalankan service **Apache** di XAMPP/Laragon (MySQL **tidak perlu** dinyalakan karena proyek ini memakai SQLite).
3. Pastikan ekstensi `pdo_sqlite` dan `sqlite3` aktif di `php.ini` (hapus tanda titik koma `;` di depan `;extension=pdo_sqlite` dan `;extension=sqlite3` jika masih ada, lalu restart Apache).
4. Buka di browser:
   ```
   http://localhost/smart-energy/
   ```
   Untuk ESP32-S3, alamat endpoint-nya menjadi:
   ```
   http://<IP-LAPTOP>/smart-energy/api/ingest.php
   ```

---

## 4. Akun Login Default & Mode Tanpa Login

Secara default, halaman login **aktif** (`AUTH_REQUIRED = true` di `config.php`) agar aplikasi siap deploy:

| Field | Nilai Default |
|---|---|
| **Username** | `admin` |
| **Password** | `admin123` |

### Mengganti Password Admin (Sangat Disarankan Sebelum Deploy)
1. Login ke dashboard.
2. Buka menu **Panduan** (di navbar atas atau pintasan di halaman Beranda).
3. Gulir ke bagian **Pengaturan Akun & Data**.
4. Isi formulir **Ganti Username & Password**, lalu klik **Simpan Perubahan**.

### Ingin Demo Pameran Tanpa Halaman Login?
Buka file `config.php` baris 21, lalu ubah:
```php
define('AUTH_REQUIRED', false);
```
Kembalikan ke `true` sebelum upload ke Cloud Hosting.

---

## 5. Mengisi Data Dummy vs Mengosongkan Database (Reset Total)

Aplikasi ini menyediakan dua skrip praktis di folder `tools/` serta tombol reset langsung di Web UI:

### A. Mengosongkan Total Database (0 Data, Siap Pakai Alat Asli / Siap Deploy)

**Cara 1 (Paling Mudah, Lewat Web UI):**
1. Login ke dashboard, lalu buka menu **Panduan**.
2. Gulir ke bagian bawah ke kotak **Hapus Semua Data (Mulai dari Awal)**.
3. Ketik kata `RESET`, lalu klik **Hapus Semua Data**.

**Cara 2 (Lewat Terminal PowerShell):**
```powershell
php tools/reset.php
```
*(Tambahkan `--reset-tariff` jika ingin sekalian mengembalikan tarif PLN ke `Rp 1.444,70/kWh`.)*

> Akun login admin (`users`) **tidak terhapus** saat reset, jadi Anda tetap bisa login seperti biasa.

### B. Mengisi Data Dummy Simulasi 30 Hari (Untuk Cek Tampilan Grafik & Laporan PDF)

Jika perangkat ESP32-S3 belum tersambung dan Anda ingin mencoba tampilan grafik 1H/1D/1W/1M, 5 contoh sesi alat, dan Laporan PDF:

```powershell
php tools/seed.php
```

---

## 6. Uji Cepat Kirim Data Tanpa ESP32-S3 (Simulasi dari PowerShell)

Pastikan server `php -S 0.0.0.0:8000` sedang berjalan, lalu kirim 1 data sensor palsu dari PowerShell lain:

```powershell
$headers = @{
  "Content-Type" = "application/json"
  "X-API-Key"    = "ESP32S3_RAHASIA_2026"
}
$body = '{"voltage":221.5,"current":1.65,"power":345.2,"frequency":50.0,"pf":0.94}'
Invoke-RestMethod -Uri "http://127.0.0.1:8000/api/ingest.php" -Method Post -Headers $headers -Body $body
```

Jika berhasil, PowerShell akan membalas:
```json
{"status":"ok","id":1,"kwh_delta":0,"timestamp":1766000000}
```
Dalam 1 sampai 3 detik, indikator di browser otomatis berubah hijau (**Alat Terhubung**) dengan nilai **345,2 W**. Selama alat terus mengirim data, angka di layar akan bergerak langsung tiap detik!

---

## 7. Masalah Umum & Solusinya

| Gejala | Penyebab | Solusi |
|---|---|---|
| Browser muncul pesan `cannot connect` | Server PHP belum dijalankan atau terminal tertutup | Jalankan ulang `php -S 0.0.0.0:8000` dari folder proyek |
| Error `could not find driver` | Ekstensi `pdo_sqlite` belum aktif | Aktifkan `extension=pdo_sqlite` & `extension=sqlite3` di `php.ini` |
| HP / ESP32-S3 tidak bisa mengakses laptop | Server jalan di `127.0.0.1`, beda Wi-Fi, atau diblokir Firewall | Pakai `0.0.0.0:8000`, samakan Wi-Fi/Hotspot, dan izinkan port `8000` di Windows Firewall |
| Status di dashboard **Alat Terputus** padahal database ada isinya | Tidak ada data baru masuk dalam **15 detik** terakhir | Wajar jika ESP32-S3 mati atau hanya memakai data `seed.php`. Begitu ESP32-S3 mengirim data, status langsung berubah menjadi **Alat Terhubung** |
| Lupa password admin setelah diganti | Password tersimpan terenkripsi di SQLite | Hapus file `data/energy.sqlite`, lalu buka `login.php`. Akun bawaan `admin` / `admin123` otomatis dibuat ulang |
