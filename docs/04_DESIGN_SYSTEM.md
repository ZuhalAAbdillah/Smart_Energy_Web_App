# 04 — DESIGN SYSTEM & PANDUAN VISUAL

> **STATUS: APPROVED**
>
> ✅ **DISETUJUI USER:** Tema **Warm Light Mode** (gaya *Loop Habit Tracking App* + maskot interaktif) telah disetujui. Seluruh file UI/CSS wajib mengikuti panduan di dokumen ini.

---

## 1. Referensi Desain User
- **Sumber Referensi:** `Loop — Habit Tracking App` (diunggah user di chat Fase 0).
- **Konsep Utama:** Mengadaptasi estetika hangat, bersih, ramah, dan berbasis maskot interaktif dari referensi *Loop* ke dalam dashboard **Smart Energy Monitor** yang tetap profesional, informatif di layar laptop pameran, dan nyaman di layar HP.

---

## 2. Ekstraksi Design System (FASE 0)

### A. Arah Visual & Tema
- **Tema Utama:** **Warm Light Mode** (latar krem hangat `#FAF7EB` dengan aksen biru pastel/slate; opsi toggle Dark Mode dapat ditambahkan jika user menginginkan).
- **Gaya Visual:** **Warm Playful Minimalist + Modular Bento Cards + Interactive Mascot**.
- **Karakteristik dari Referensi:**
  1. **Kanvas Krem Hangat & Aksen Biru Pastel:** Latar utama menggunakan krem lembut (`#FAF7EB`) yang nyaman dipandang lama di layar pameran, dipadukan kartu putih hangat (`#FFFDF7`) dan panel sorotan biru langit pastel (`#D7E8F6` / `#A7CBE8`) ber-border tipis.
  2. **Garis Pemisah Bergelombang (Wavy Divider):** Header atas memakai garis gelombang tipis organik sebagai ciri khas visual referensi tanpa mengganggu keterbacaan angka.
  3. **Maskot Karakter Reaktif:** Karakter 2D datar bergaris luar biru-slate (`#52728C`) yang ekspresinya berubah otomatis sesuai kondisi listrik (*Hemat/Normal*, *Beban Aktif*, *Anomali/Boros*, *Offline/Idle*, dan *Peek Hero* di halaman login).
  4. **Kontrol Pill & Nav Gelap Kontras Tinggi:** Tombol berbentuk pil (`999px`), *segmented toggle* untuk rentang waktu (`1H | 1D | 1W | 1M`), kartu angka besar bergaya timer (`tabular-nums`), serta bilah navigasi bawah gelap (`#14171A`) dengan tombol aksi bulat biru-slate (`+`) di tampilan mobile.

### B. Palet Warna (CSS Variables)
```css
:root {
  --bg-page: #FAF7EB;
  --bg-surface: #FFFDF7;
  --bg-surface-alt: #E5F1FA;
  --bg-surface-hover: #F2EFE2;
  --bg-highlight: #A7CBE8;
  --bg-nav-dark: #14171A;
  --border-subtle: #CBD8E2;
  --border-strong: #8AA9C2;
  --text-primary: #1A1D21;
  --text-muted: #5C6B78;
  --text-on-dark: #FAF7EB;
  --accent-primary: #52728C;
  --accent-primary-hover: #3F5B72;
  --accent-secondary: #9BC4E2;
  --status-success: #3B8A68;
  --status-success-bg: #E3F4EC;
  --status-warning: #D4882A;
  --status-warning-bg: #FDF2DF;
  --status-danger: #C94A4A;
  --status-danger-bg: #FBE8E8;
}
```

### C. Tipografi & Angka
- **Font Brand / Judul:** `'Fredoka', 'Nunito', ui-rounded, 'Segoe UI', system-ui, sans-serif` (memiliki karakter bulat ramah seperti logo *Loop*, tetap aman offline dengan fallback sistem).
- **Font UI / Isi:** `'Plus Jakarta Sans', 'Nunito', system-ui, -apple-system, 'Segoe UI', sans-serif`.
- **Angka Metrik Realtime:** Wajib menggunakan `font-variant-numeric: tabular-nums;` dan bobot tebal (`700`) agar angka Watt, Volt, Ampere, kWh, dan estimasi biaya (Rp) tidak bergeser saat pembaruan tiap detik.

### D. Komponen & Layout Responsif
- **Border Radius & Bayangan:**
  - Kartu utama: `18px`, border `1.5px solid var(--border-subtle)`, bayangan sangat lembut `0 4px 14px rgba(82, 114, 140, 0.08)`.
  - Kartu sorotan / metrik utama (gaya kartu timer): `16px`, background `--bg-surface-alt` dengan border `1.5px solid var(--border-strong)`.
  - Tombol utama & segmented control: `999px` (pill).
  - Input form: `12px`, fokus dengan ring `rgba(82, 114, 140, 0.25)`.
- **Desktop / Layar Pameran (`>= 1024px`):**
  - Header ringkas dengan logo, status koneksi sensor, tombol cetak laporan PDF, dan garis pemisah bergelombang (*wavy divider*).
  - Baris atas (Bento 12 kolom): **Kartu Status Maskot & Daya Realtime** (4 kolom, menampilkan maskot sesuai kondisi daya + Watt besar) berdampingan dengan **Grid 4 Kartu Metrik Ringkas** (Tegangan, Arus, Energi Hari Ini, Estimasi Biaya Rp) (8 kolom).
  - Baris tengah: **Grafik Konsumsi Daya** (8 kolom, Chart.js dengan *segmented pill* `1H | 1D | 1W | 1M` dan garis kurva biru-slate `#52728C`) berdampingan dengan **Panel Sesi / Tag Perangkat** (4 kolom, gaya panel biru pastel `#CFE3F4` berisi daftar perangkat & ranking paling boros).
  - Baris bawah / Modal: Pengaturan tarif listrik (Rp/kWh) & ambang batas anomali.
- **Mobile (`< 768px`):**
  - Layout vertikal 1 kolom (kartu metrik 2x2 ringkas agar tidak terlalu panjang saat di-scroll).
  - Header *compact* dengan sapaan singkat + badge persentase/status beban + garis gelombang.
  - Bilah navigasi mengambang (*floating dark pill bar* `#14171A`) di bagian bawah layar dengan tombol cepat `+` (Mulai Sesi Perangkat) di tengah, meniru persis komposisi mobile di referensi *Loop*.
- **Halaman Login (`login.php`):**
  - Mengadaptasi layar pembuka *Loop*: panel atas biru-slate/pastel dengan maskot mengintip di batas kartu, form input bersih bergaya garis bawah/rounded di bagian bawah, dan tombol pill `#52728C`.
- **Print / PDF (`@media print`):**
  - Wajib menggunakan latar putih bersih (`#FFFFFF`), teks gelap (`#111827`), border tipis `#D1D5DB`, menyembunyikan tombol/navigasi mengambang, dan menjaga grafik/tabel rapi tanpa boros tinta.

### E. Sistem Aset Maskot Karakter (Disiapkan User via Gemini)
Simpan gambar hasil generate ke folder `assets/img/` dengan nama file berikut (format `.png`, latar transparan atau krem solid `#FAF7EB` agar menyatu mulus):
1. `assets/img/mascot-normal.png` — Kondisi daya normal / hemat (tersenyum melambai).
2. `assets/img/mascot-active.png` — Beban aktif / sesi perangkat berjalan (berlari/energik membawa percikan listrik).
3. `assets/img/mascot-alert.png` — Peringatan anomali / daya boros (panik/menggoyangkan lonceng peringatan).
4. `assets/img/mascot-idle.png` — Sensor offline / standby (tidur santai / istirahat).
5. `assets/img/mascot-hero.png` — *(Opsional)* Pose mengintip dari bawah untuk halaman Login (`login.php`).
*(Catatan: UI akan tetap menyediakan fallback SVG minimalis bergaya sama apabila file PNG belum ditaruh, sehingga dashboard tetap rapi kapan saja).*
