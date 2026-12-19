# 02 — PRODUCT REQUIREMENTS DOCUMENT (PRD)

## 1. Ringkasan Proyek
**Smart Energy Monitor** adalah aplikasi web monitoring konsumsi listrik berbasis IoT (1 unit ESP32-S3, *sensor-agnostic*). Aplikasi ini dirancang untuk dua kebutuhan utama:
1. **Pameran Kampus (Prioritas 1 — Server Lokal Laptop / LAN):** Laptop berperan sebagai web server lokal yang dapat diakses melalui IP jaringan Wi-Fi lokal oleh ESP32-S3, layar monitor pameran (Laptop), dan HP pengunjung. Fokus utamanya mendeteksi dan membandingkan **perangkat listrik mana yang paling boros dalam satuan Rupiah (Rp)**.
2. **Pemantauan Jarak Jauh (Prioritas 2 — Cloud Hosting Pribadi):** Kode yang sama langsung dapat di-upload ke hosting PHP pribadi dengan proteksi login 1 akun pemilik/admin serta histori hingga 1 bulan.
3. **Referensi UI untuk Mode Hotspot ESP32-S3:** Tampilan frontend dirancang murni HTML/CSS/JS tanpa ketergantungan PHP yang rumit di sisi UI, sehingga tim hardware dapat mencontek UI untuk mode Access Point lokal ESP32-S3 (tanpa fitur 1 bulan & tanpa login).

> **Catatan Ruang Lingkup:** Sistem ini murni untuk **monitoring & deteksi** (tidak ada fitur kontrol/matikan relay jarak jauh).

---

## 2. Daftar Fitur Utama

### A. Monitoring Realtime (6 Parameter Listrik)
Menampilkan data terbaru dari ESP32-S3 dengan *auto-refresh* setiap 3–5 detik (tanpa reload halaman):
1. **Tegangan (Voltage)** — Satuan `V` (1 desimal, mis. `221.4 V`).
2. **Arus (Current)** — Satuan `A` (3 desimal, mis. `1.850 A`).
3. **Daya Aktif (Active Power)** — Satuan `W` (1 desimal, mis. `389.2 W`).
4. **Total Energi (Energy)** — Satuan `kWh` (3 desimal, mis. `12.456 kWh`).
5. **Frekuensi (Frequency)** — Satuan `Hz` (1 desimal, mis. `50.0 Hz`).
6. **Faktor Daya / Efisiensi (Power Factor)** — Nilai `0.00` s.d. `1.00` disertai persentase efisiensi (mis. `0.95` / `95%`).
7. **Status Perangkat:** Badge `Online` (hijau) jika data terakhir diterima ≤ 30 detik yang lalu, atau `Offline` (merah) jika > 30 detik, disertai timestamp pembaruan terakhir (WIB).

### B. Sistem Peringatan Anomali (Visual Alert)
Dashboard otomatis mengevaluasi pembacaan realtime dan menampilkan indikator warna/banner peringatan apabila terjadi kondisi tidak normal:
- **Tegangan Rendah (Undervoltage):** `< 200 V` (Kuning/Merah).
- **Tegangan Berlebih (Overvoltage):** `> 240 V` (Merah).
- **Faktor Daya Rendah (Boros/Tidak Efisien):** `< 0.80` saat arus `> 0.05 A` (Kuning).
- **Frekuensi Tidak Stabil:** `< 49.0 Hz` atau `> 51.0 Hz` (Kuning).
- Jika semua normal, tampilkan status ringkas: `Kondisi Listrik Normal`.

### C. Grafik Penggunaan Interaktif
- **Rentang Waktu:**
  - `1 Jam Terakhir` (agregasi per 2 menit)
  - `1 Hari Terakhir` (agregasi per 1 jam / 24 titik)
  - `1 Minggu Terakhir` (agregasi per 1 hari / 7 titik)
  - `1 Bulan Terakhir` (agregasi per 1 hari / 30 titik — otomatis disembunyikan jika `IS_CLOUD = false`)
- **Mode Tampilan Grafik (Toggle):**
  - **Energi (`kWh`)** — Bar Chart (atau Area/Bar sesuai Design System).
  - **Rata-rata Daya (`Watt`)** — Line Chart halus.
  - **Estimasi Biaya (`Rp`)** — Opsional di tooltip grafik saat hover (`kWh × tarif`).

### D. Estimasi Biaya Listrik (Fokus Rupiah / IDR)
- **Tarif Listrik Dinamis:** Input tarif PLN dalam `Rp/kWh` yang dapat diubah langsung dari dashboard dan tersimpan di SQLite (default: `Rp 1.444,70 / kWh`).
- **4 Kartu Periode Biaya:** `1 Jam`, `1 Hari`, `1 Minggu`, dan `1 Bulan` (Cloud).
- **Dual Angka pada Setiap Kartu (Krusial untuk Demo Pameran):**
  1. **Biaya Aktual Tercatat (Rp):** `SUM(kwh_delta pada periode) × tarif` beserta jumlah `kWh`-nya.
  2. **Proyeksi Beban Saat Ini (Rp):** `(power_sekarang_watt / 1000) × jam_periode × tarif`.
     - `1 Jam` = × 1 jam
     - `1 Hari` = × 24 jam
     - `1 Minggu` = × 168 jam
     - `1 Bulan` = × 720 jam
     - *Alasan:* Saat pameran alat baru menyala beberapa menit; angka proyeksi instan langsung melonjak begitu alat boros dicolokkan sehingga pengunjung langsung melihat dampak biayanya dalam Rupiah.

### E. Fitur Unggulan Pameran: Sesi / Tag Perangkat (Ranking Paling Boros)
Karena hanya menggunakan **1 unit ESP32-S3**, user dapat menguji berbagai perangkat listrik secara bergantian untuk mencari tahu mana yang paling boros:
1. User mengetik nama perangkat (mis. *"Hair Dryer"*, *"Kipas Angin"*, *"Charger Laptop"*, *"Teko Listrik"*) lalu klik **Mulai Ukur**.
2. Sistem mencatat `started_at` dan menandai sesi tersebut berstatus `active` (hanya boleh ada 1 sesi aktif dalam satu waktu).
3. Selama sesi berjalan, dashboard menampilkan timer durasi + rata-rata daya + estimasi biaya sementara.
4. User klik **Selesai & Simpan**. Sistem menghitung dari tabel `readings` antara `started_at` dan `ended_at`:
   - `avg_power_w` (Rata-rata Watt)
   - `peak_power_w` (Daya Puncak Watt)
   - `avg_pf` (Rata-rata Faktor Daya)
   - `total_kwh` (Total kWh selama pengujian)
   - `est_cost_hour`, `est_cost_day`, `est_cost_month` (Estimasi biaya dalam **Rupiah** jika perangkat dipakai 1 jam, 24 jam, atau 30 hari; atau opsional estimasi pemakaian harian).
5. **Tabel/Kartu Peringkat Perangkat Paling Boros:** Diurutkan otomatis dari estimasi biaya terbesar (Rp) ke terkecil, lengkap dengan badge **#1 Paling Boros** dan tombol hapus sesi jika salah rekam.

### F. Laporan Siap Cetak / Simpan PDF (`report.php`)
- Dapat diakses lewat tombol **"Export Laporan PDF"** di dashboard.
- Memuat ringkasan lengkap yang langsung bisa disimpan sebagai PDF lewat dialog cetak browser (`Ctrl+P` / tombol **Simpan PDF**):
  1. Header laporan (Judul, Tanggal Cetak, Tarif Listrik Rp/kWh yang berlaku).
  2. Ringkasan Pemakaian & Biaya (1 Jam, 1 Hari, 1 Minggu, 1 Bulan dalam kWh & Rp).
  3. Ringkasan Kondisi Kelistrikan (Rata-rata Tegangan, Frekuensi, Faktor Daya, dan jumlah kejadian anomali).
  4. **Tabel Peringkat Perangkat Paling Boros** (hasil dari fitur Sesi/Tag Perangkat).
  5. **Kotak Kesimpulan Otomatis:** Kalimat analisis otomatis dalam Bahasa Indonesia, misalnya menyebut perangkat mana yang paling mahal biayanya per bulan serta rekomendasi efisiensi jika faktor daya rata-rata di bawah `0.85`.

### G. Autentikasi Sederhana (1 Akun Admin)
- Disiapkan untuk deployment Cloud agar data pribadi tidak bisa diakses/diubah sembarang orang.
- Menggunakan 1 akun pemilik (default: `admin` / `admin123`, wajib bisa diubah di `config.php` atau halaman pengaturan).
- Dilengkapi sakelar `define('AUTH_REQUIRED', false);` di `config.php`:
  - **`false` (Default untuk Lokal/Pameran):** Langsung buka dashboard tanpa ribet login saat pameran.
  - **`true` (Saat naik ke Cloud Hosting):** Mengunci seluruh halaman dashboard, report, dan endpoint GET/POST internal (kecuali `api/ingest.php` yang tetap memakai `X-API-Key`).

---

## 3. Skema Database SQLite (`data/energy.sqlite`)

```sql
CREATE TABLE IF NOT EXISTS readings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    voltage REAL NOT NULL,
    current REAL NOT NULL,
    power REAL NOT NULL,
    kwh REAL NOT NULL,
    kwh_delta REAL NOT NULL DEFAULT 0,
    frequency REAL NOT NULL,
    pf REAL NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_readings_created_at ON readings(created_at);

CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS device_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_name TEXT NOT NULL,
    notes TEXT DEFAULT '',
    started_at INTEGER NOT NULL,
    ended_at INTEGER DEFAULT NULL,
    status TEXT NOT NULL DEFAULT 'active', -- 'active' | 'completed'
    avg_power REAL DEFAULT 0,
    peak_power REAL DEFAULT 0,
    avg_pf REAL DEFAULT 0,
    total_kwh REAL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_sessions_status ON device_sessions(status);

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT UNIQUE NOT NULL,
    password_hash TEXT NOT NULL
);
```

### Aturan Perhitungan `kwh_delta` (Anti-Error Saat Reset Sensor)
Saat `api/ingest.php` menerima data baru, bandingkan dengan baris terakhir di `readings`:
1. Jika `kwh > 0` dan `last.kwh > 0` dan `kwh >= last.kwh`:
   `kwh_delta = kwh - last.kwh`
2. Jika sensor di-reset (nilai `kwh` lebih kecil dari sebelumnya) atau ESP32 hanya mengirim `voltage`, `current`, `power` tanpa `kwh` kumulatif, dan selisih waktu `dt` antara `1` s.d. `600` detik:
   `kwh_delta = (((power + last.power) / 2) * dt) / 3600000`
3. Auto-cleanup: Secara berkala (misal peluang 1 dari 200 request), hapus baris `readings` yang lebih tua dari **35 hari** agar ukuran file SQLite tetap kecil dan kencang.

---

## 4. Target Responsivitas
- **Layar Laptop / Monitor Pameran (`>= 1024px`):** Layout grid multi-kolom (Bento/Dashboard grid) agar seluruh metrik utama, estimasi biaya, grafik, dan peringkat perangkat terlihat lapang tanpa banyak scroll.
- **Layar HP (`< 768px`):** Otomatis berubah menjadi 1–2 kolom ringkas, tombol mudah ditekan ibu jari, tabel peringkat perangkat tidak terpotong (*horizontal scroll* halus atau tampilan kartu).
