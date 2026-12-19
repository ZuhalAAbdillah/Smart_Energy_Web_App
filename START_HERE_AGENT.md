# 🤖 INSTRUKSI UTAMA AGEN AI (ANTIGRAVITY / MUSE AI)

Selamat datang di proyek **Smart Energy Monitor (IoT ESP32-S3 + PHP Native + SQLite)**.
Folder ini dirancang khusus agar pengerjaan **efisien, terstruktur, dan hemat token**.

## ⛔ ATURAN WAJIB SEBELUM MENULIS KODE (ALUR 1 — HARD STOP)

1. **Baca `docs/01_RULES.md` terlebih dahulu** sebelum melakukan aksi apa pun.
2. **Cek status di `docs/04_DESIGN_SYSTEM.md`** dan isi folder `docs/ref-ui/`.
3. **JIKA `docs/04_DESIGN_SYSTEM.md` masih berstatus `STATUS: PENDING_USER_REFERENCE`:**
   - **DILARANG KERAS** membuat file kode apa pun (PHP, HTML, CSS, JS, SQL) atau menjalankan perintah terminal!
   - **WAJIB BERHENTI (HARD STOP)** dan segera sampaikan pesan kepada user untuk:
     1. Mencari 1–2 gambar referensi tampilan UI yang disukai (berikan ulang daftar kata kunci pencarian dari `docs/04_DESIGN_SYSTEM.md`).
     2. Menaruh gambar tersebut di folder `docs/ref-ui/` atau melampirkannya langsung di chat.
     3. Menyebutkan preferensi tema (Dark Mode / Light Mode / Toggle) dan bagian mana yang paling disukai dari referensi tersebut.
4. Setelah user memberikan referensi desain, ekstrak sistem desainnya ke dalam `docs/04_DESIGN_SYSTEM.md`, tampilkan ringkasannya ke user, dan **tunggu persetujuan user ("Oke / Lanjut")** sebelum masuk ke Fase 1 di `docs/05_TASKS.md`.

## 📂 Peta Berkas Dokumentasi

| File | Kapan Dibaca | Isi |
| :--- | :--- | :--- |
| `docs/01_RULES.md` | **Wajib di awal** | Batasan teknis (PHP Native + SQLite), struktur folder, dan protokol hemat token. |
| `docs/02_PRD.md` | Fase 1–3 | Spesifikasi lengkap fitur, rumus biaya (Rp), peringatan anomali, Sesi Perangkat, Login, & Laporan PDF. |
| `docs/03_API_CONTRACT.md` | Fase 1–2 | Kontrak baku JSON antara Web Server dan ESP32-S3 (juga jadi pegangan tim hardware). |
| `docs/04_DESIGN_SYSTEM.md` | Fase 0 & Fase 2 | Template panduan visual responsif (Laptop Pameran + HP). Diisi setelah user memberi referensi UI. |
| `docs/05_TASKS.md` | Setiap Fase | Daftar kerja bertahap (Fase 0 sampai Fase 4) + kriteria selesai per fase. |
