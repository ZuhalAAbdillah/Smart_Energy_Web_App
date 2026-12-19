# 05 — RENCANA EKSEKUSI BERTAHAP (HEMAT TOKEN)

Kerjakan proyek ini **berurutan dari Fase 0 hingga Fase 4**.
**ATURAN KERAS:** Selesaikan 1 fase, berikan ringkasan singkat, lalu **BERHENTI** menunggu konfirmasi user (`"Lanjut Fase X"`) sebelum masuk fase berikutnya.

---

## 🛑 FASE 0 — Gerbang Referensi Desain (HARD STOP)
**Tujuan:** Mengunci desain visual sebelum menulis satu baris kode pun agar tidak ada perombakan CSS yang boros token.

- [ ] Cek apakah folder `docs/ref-ui/` berisi gambar atau user sudah mengirim referensi tampilan.
- [ ] Jika **BELUM ADA**: Berhenti total (jangan buat file kode apa pun). Minta user mencari & mengirimkan 1–2 referensi tampilan menggunakan kata kunci di `docs/04_DESIGN_SYSTEM.md`.
- [ ] Jika **SUDAH ADA**: Analisa referensi tersebut, isi lengkap `docs/04_DESIGN_SYSTEM.md`, dan tampilkan rangkuman palet warna + struktur layout ke user.
- [ ] Setelah user menyetujui, ubah header `docs/04_DESIGN_SYSTEM.md` menjadi `STATUS: APPROVED`.

**Kriteria Selesai Fase 0:** `docs/04_DESIGN_SYSTEM.md` terisi lengkap dan disetujui user.

---

## ⚙️ FASE 1 — Pondasi Backend PHP Native, SQLite & API ESP32
**Tujuan:** Membangun mesin database & seluruh endpoint API yang langsung siap diuji secara lokal maupun oleh ESP32-S3 teman.

- [ ] Buat `data/.htaccess` dan `docs/.htaccess` (`Require all denied`).
- [ ] Buat `config.php`: koneksi PDO SQLite (WAL mode + busy_timeout), auto-create semua tabel (`readings`, `settings`, `device_sessions`, `users`), seed tarif default `1444.70` & akun admin default (`admin` / `admin123`), serta konstanta `API_KEY` dan `AUTH_REQUIRED = false`.
- [ ] Buat `api/ingest.php` sesuai `docs/03_API_CONTRACT.md` (termasuk perhitungan `kwh_delta` aman reset & auto-cleanup > 35 hari).
- [ ] Buat `api/stats.php` (realtime, status online/offline, deteksi anomali, biaya aktual + proyeksi Rupiah untuk `1h/1d/1w/1m`, agregasi grafik WIB `+7 hours`).
- [ ] Buat `api/settings.php` (GET & POST tarif Rp/kWh).
- [ ] Buat `api/sessions.php` (mulai sesi, hentikan sesi & hitung statistik/biaya Rupiah, ambil peringkat perangkat paling boros, hapus sesi).
- [ ] Buat `tools/seed.php` untuk mengisi data dummy realistis 30 hari + 4 contoh sesi perangkat agar testing mandiri langsung jalan.

**Kriteria Selesai Fase 1:** Menjalankan `tools/seed.php` dan mengetes `api/ingest.php`, `api/stats.php`, serta `api/sessions.php` mengembalikan JSON valid sesuai kontrak tanpa error PHP.

---

## 🎨 FASE 2 — Dashboard Utama Responsif & Autentikasi Admin
**Tujuan:** Membangun tampilan web yang estetik, responsif (nyaman di laptop pameran & HP), serta siap dijalankan di LAN/offline.

- [ ] Siapkan `assets/js/chart.umd.min.js` lokal (unduh/vendor Chart.js v4 UMD atau pastikan ada fallback yang jelas).
- [ ] Buat `assets/css/style.css` yang 100% mengikuti `docs/04_DESIGN_SYSTEM.md` (responsive Desktop `>= 1024px` & Mobile `< 768px`).
- [ ] Buat `index.php` dan `assets/js/app.js`:
  - 6 kartu realtime (Tegangan, Arus, Daya, kWh, Frekuensi, Faktor Daya + % Efisiensi) + status Online/Offline.
  - Banner/indikator Peringatan Anomali otomatis.
  - 4 kartu Estimasi Biaya Rupiah (Aktual & Proyeksi Instan) + input edit tarif `Rp/kWh`.
  - Grafik interaktif (`1 Jam`, `1 Hari`, `1 Minggu`, `1 Bulan`) + toggle metrik (`kWh` / `Watt`).
  - Sertakan flag `IS_CLOUD` di `app.js` dan gunakan *relative path* untuk semua pemanggilan API.
- [ ] Buat `login.php` dan `logout.php` (1 akun admin, aktif bila `AUTH_REQUIRED = true` di `config.php`).

**Kriteria Selesai Fase 2:** Dashboard tampil rapi di layar laptop dan mobile, grafik & angka ter-update otomatis tanpa error console, dan login bekerja saat `AUTH_REQUIRED = true`.

---

## 🏆 FASE 3 — UI Sesi Perangkat (Ranking Terboros) & Laporan PDF
**Tujuan:** Menyelesaikan fitur pembeda untuk pameran kampus dan export laporan kesimpulan.

- [ ] Integrasikan panel **Sesi / Tag Perangkat** ke `index.php` & `assets/js/app.js`:
  - Form mulai sesi (nama perangkat + catatan opsional), timer aktif live, tombol Selesai & Simpan.
  - Tabel/Kartu **Peringkat Perangkat Paling Boros** (menampilkan rata-rata Watt, estimasi biaya/jam, /hari, /bulan dalam Rupiah, badge `#1 Paling Boros`, dan tombol hapus).
- [ ] Buat `report.php` (Halaman Laporan Siap Cetak / Simpan PDF):
  - Desain bersih putih ramah cetak (`@media print` ukuran A4).
  - Memuat ringkasan pemakaian & biaya (Rp), evaluasi kondisi kelistrikan/anomali, tabel peringkat perangkat paling boros, dan **Kesimpulan Otomatis** dalam Bahasa Indonesia.
  - Tombol "Simpan / Cetak PDF" (`window.print()`) dan tombol "Kembali ke Dashboard".

**Kriteria Selesai Fase 3:** User bisa menjalankan simulasi sesi perangkat dari awal sampai muncul di peringkat terboros, lalu mencetak/menyimpan halaman `report.php` sebagai PDF yang rapi tanpa terpotong.

---

## 🚀 FASE 4 — Uji Akhir, Akses LAN & Panduan Upload Cloud
**Tujuan:** Memastikan proyek bebas bug dan siap dipakai di pameran maupun hosting pribadi.

- [ ] Audit keamanan & relative path (pastikan tidak ada URL `localhost` yang di-hardcode).
- [ ] Cek responsivitas terakhir (layar HP 375px & layar laptop 1366px/1920px).
- [ ] Buat file `README_DEPLOY.md` super ringkas berisi:
  1. Cara menjalankan di Laptop sebagai Server LAN (`php -S 0.0.0.0:8000` atau XAMPP/Laragon) + cara cek IP untuk ESP32-S3.
  2. Cara upload ke Hosting pribadi + mengaktifkan `AUTH_REQUIRED = true` & mengganti `API_KEY` + password admin.
  3. Cara menyalin UI ke LittleFS ESP32-S3 (`IS_CLOUD = false`).

---

## 💡 Contekan Prompt Pendek untuk User di Antigravity (Hemat Token)
Gunakan prompt singkat ini per fase agar agen tidak membuang token:
- **Awal buka proyek:** `"Baca START_HERE_AGENT.md dan docs/01_RULES.md lalu jalankan Fase 0."`
- **Setelah kirim gambar referensi:** `"Ini referensi UI-nya. Ekstrak ke docs/04_DESIGN_SYSTEM.md dan tampilkan ringkasannya dulu sebelum ngoding."`
- **Setelah setuju desain:** `"Design system disetujui. Ubah status jadi APPROVED, lalu kerjakan Fase 1 di docs/05_TASKS.md saja."`
- **Lanjut fase berikutnya:** `"Fase 1 oke. Sekarang kerjakan Fase 2 saja sesuai docs/04_DESIGN_SYSTEM.md dan docs/05_TASKS.md."`
