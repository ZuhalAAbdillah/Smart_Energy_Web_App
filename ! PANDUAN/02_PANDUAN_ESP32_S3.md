# Panduan Integrasi Hardware untuk Tim ESP32-S3

Dokumen ini khusus disiapkan untuk rekan yang memprogram **ESP32-S3** agar data sensor listrik bisa langsung masuk ke website **Smart Energy** secara realtime.

Alat dipakai dengan **Skema 1 (dipakai gantian satu alat per waktu)**: cukup 1 unit ESP32-S3 + sensor listrik yang dipasang di stopkontak uji, lalu alat rumah tangga dicolokkan satu per satu untuk melihat daya, perkiraan biaya, dan urutan paling boros.

---

## 1. Gambaran Alur Komunikasi

```
[Sensor Listrik] --> [ESP32-S3] --(Wi-Fi / HTTP POST JSON tiap 1 detik)--> [Server PHP: api/ingest.php] --> [SQLite DB] --> [Dashboard Web (Realtime)]
```

- **ESP32-S3 cukup menjadi pengirim data (HTTP Client).** Semua hitungan biaya Rupiah, grafik (`Live / 1 Jam / 1 Hari / 1 Minggu / 1 Bulan`), deteksi gangguan listrik, dan pencatatan menu **Cek Alat** dikerjakan otomatis oleh server PHP.
- **Bebas Jenis Sensor:** Backend mendukung berbagai modul sensor:
  - **PZEM-004T v3** (mengirim lengkap 6 nilai: `voltage`, `current`, `power`, `kwh`, `frequency`, `pf`)
  - **ZMPT101B + ACS712** atau **INA219 / INA226** (cukup kirim `voltage` dan `current` saja, server otomatis menghitung `power`, `kwh`, `frequency`, dan `pf`)

---

## 2. Pengaturan Koneksi Wajib

| Parameter | Nilai |
|---|---|
| **Method** | `POST` |
| **URL (Mode Lokal Laptop)** | `http://<IP-LAPTOP>:8000/api/ingest.php` *(contoh: `http://192.168.1.15:8000/api/ingest.php`)* |
| **URL (Mode Cloud Hosting)** | `https://domain-kamu.com/api/ingest.php` |
| **Header 1** | `Content-Type: application/json` |
| **Header 2 (Wajib)** | `X-API-Key: ESP32S3_RAHASIA_2026` *(sesuai konstanta `API_KEY` di `config.php`)* |
| **Interval Pengiriman** | **1 detik** (`1000 ms`) untuk mode realtime (boleh `1000` sampai `2000 ms` menyesuaikan kecepatan baca sensor) |
| **Batas Online Dashboard** | **15 detik** (jika lewat 15 detik tidak ada data masuk, dashboard otomatis menandai **Alat Terputus**) |

> **Catatan Keamanan:** Jika nanti nilai `API_KEY` di file `config.php` diubah saat deploy ke Cloud Hosting, pastikan variabel `API_KEY` di kode ESP32-S3 ikut disamakan.

---

## 3. Kontrak Format JSON Payload

### A. Format Lengkap (Disarankan untuk PZEM-004T v3)

```json
{
  "voltage": 220.8,
  "current": 1.540,
  "power": 322.5,
  "kwh": 12.456,
  "frequency": 50.0,
  "pf": 0.95
}
```

### B. Format Minimal (Untuk ACS712 + ZMPT101B / INA219)

```json
{
  "voltage": 220.5,
  "current": 1.25
}
```

### C. Penjelasan Tiap Field & Aturan Otomatis Server

| Field | Wajib? | Tipe | Keterangan & Perilaku Server |
|---|---|---|---|
| `voltage` | **WAJIB** | float (`>= 0`) | Tegangan listrik dalam Volt (`V`). Wajib angka valid (bukan `NaN` / negatif). |
| `current` | **WAJIB** | float (`>= 0`) | Arus listrik dalam Ampere (`A`). Wajib angka valid (bukan `NaN` / negatif). |
| `power` | Opsional | float (`>= 0`) | Daya aktif dalam Watt (`W`). Jika tidak dikirim, server menghitung otomatis: `voltage * current * pf`. |
| `kwh` | Opsional | float (`>= 0`) | Total energi kumulatif meter (`kWh`). Jika tidak dikirim atau bernilai `0`, server otomatis menghitung akumulasi energi dari daya dan selisih waktu antar kirim! |
| `frequency` | Opsional | float (`> 0`) | Frekuensi listrik AC (`Hz`). Jika tidak dikirim, server mengisi default `50.0`. |
| `pf` | Opsional | float (`0.0–1.0`) | Faktor daya (*Power Factor*). Jika tidak dikirim, server mengisi default `1.0`. |

> **Aman Jika Sensor / ESP32 Restart:** Server menggunakan kolom `kwh_delta` (selisih energi per pembacaan). Jika suatu saat PZEM-004T di-reset kembali ke `0.000 kWh` atau ESP32 restart, server otomatis mendeteksi nilai turun dan menghitung selisih energi dari rata-rata Watt (`trapezoidal integration`), sehingga **biaya Rupiah dan grafik tidak akan minus atau melonjak aneh**.

> **Wajib Filter `isnan()` di ESP32:** Modul seperti PZEM-004T sering mengembalikan `NaN` saat sensor belum siap atau stopkontak belum dicolok. **Jangan kirim kata `nan` ke JSON** karena akan membuat JSON rusak (`400 Bad Request`). Selalu ganti `isnan(x)` menjadi `0.0` sebelum membuat JSON (sudah dicontohkan di kode bawah).

---

## 4. Respons HTTP dari Server

| Kode HTTP | Contoh Respons JSON | Arti |
|---|---|---|
| **`201 Created`** | `{"status":"ok","id":42,"kwh_delta":0.00018,"timestamp":1766000000}` | **Sukses!** Data tersimpan di SQLite. |
| **`400 Bad Request`** | `{"status":"error","message":"Field voltage dan current wajib diisi"}` | JSON rusak, ada nilai `NaN`/negatif, atau `voltage`/`current` tidak terkirim. |
| **`401 Unauthorized`** | `{"status":"error","message":"API Key tidak valid"}` | Header `X-API-Key` salah atau tidak terkirim. |
| **`405 Method Not Allowed`** | `{"status":"error","message":"Gunakan method POST"}` | Salah method (mengirim `GET`, seharusnya `POST`). |
| **`500 Server Error`** | `{"status":"error","message":"Gagal menyimpan data sensor"}` | Masalah izin tulis folder `data/` di server. |

---

## 5. Contoh Kode Arduino IDE C++ Siap Pakai (ESP32-S3)

Kode berikut menggunakan **non-blocking `millis()`** (tidak menghambat pembacaan sensor), otomatis reconnect Wi-Fi, dan aman terhadap nilai `NaN`.

> **Board di Arduino IDE:** Pilih `ESP32S3 Dev Module` (dari paket *esp32 by Espressif Systems*). Tidak butuh library tambahan untuk Wi-Fi & HTTP karena `WiFi.h` dan `HTTPClient.h` sudah bawaan core ESP32.

```cpp
#include <WiFi.h>
#include <HTTPClient.h>
#include <math.h>

// =========================================================================
// 1. KONFIGURASI WI-FI & SERVER (SESUAIKAN DI SINI)
// =========================================================================
const char* WIFI_SSID     = "NAMA_WIFI_ATAU_HOTSPOT";
const char* WIFI_PASSWORD = "PASSWORD_WIFI";

// Mode Lokal: ganti IP dengan hasil `ipconfig` laptop yang menjalankan `php -S 0.0.0.0:8000`
// Mode Cloud: ganti menjadi "https://domain-kamu.com/api/ingest.php"
const char* SERVER_URL    = "http://192.168.1.15:8000/api/ingest.php";

// Wajib sama persis dengan define('API_KEY', ...) di config.php
const char* API_KEY       = "ESP32S3_RAHASIA_2026";

const unsigned long SEND_INTERVAL_MS = 1000; // Kirim tiap 1 detik (mode realtime)
unsigned long lastSendMs = 0;

// Struktur data sensor yang rapi
struct SensorReading {
  float voltage;
  float current;
  float power;
  float kwh;
  float frequency;
  float pf;
  bool  hasFullMetrics; // true jika pakai PZEM-004T; false jika hanya Volt & Ampere
};

// Helper: mencegah NaN / negatif masuk ke JSON
float safeVal(float val, float fallback = 0.0f) {
  if (isnan(val) || isinf(val) || val < 0.0f) {
    return fallback;
  }
  return val;
}

// =========================================================================
// 2. FUNGSI BACA SENSOR (GANTI ISI FUNGSI INI DENGAN SENSOR ASLI KAMU)
// =========================================================================
SensorReading readSensor() {
  SensorReading data;

  // --- CONTOH A: Jika memakai PZEM-004T v3 (HardwareSerial UART) ---
  // data.voltage        = safeVal(pzem.voltage(), 0.0f);
  // data.current        = safeVal(pzem.current(), 0.0f);
  // data.power          = safeVal(pzem.power(), 0.0f);
  // data.kwh            = safeVal(pzem.energy(), 0.0f);
  // data.frequency      = safeVal(pzem.frequency(), 50.0f);
  // data.pf             = safeVal(pzem.pf(), 1.0f);
  // data.hasFullMetrics = true;

  // --- CONTOH B: Jika memakai ZMPT101B + ACS712 / INA219 ---
  // data.voltage        = safeVal(bacaTeganganRMS(), 0.0f);
  // data.current        = safeVal(bacaArusRMS(), 0.0f);
  // data.hasFullMetrics = false; // Server akan hitung power, kwh, freq, pf otomatis!

  // --- SEMENTARA: Data dummy simulasi untuk tes koneksi awal ---
  data.voltage        = 221.4f + (random(-15, 16) / 10.0f);
  data.current        = 1.50f  + (random(-10, 11) / 100.0f);
  data.pf             = 0.94f;
  data.power          = data.voltage * data.current * data.pf;
  data.kwh            = 0.0f; // Isi 0 agar server otomatis mengakumulasi kWh
  data.frequency      = 50.0f;
  data.hasFullMetrics = true;

  return data;
}

// =========================================================================
// 3. FUNGSI KIRIM HTTP POST JSON KE SERVER PHP
// =========================================================================
void sendReadingToServer(const SensorReading& d) {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[WiFi] Terputus, mencoba reconnect...");
    WiFi.reconnect();
    return;
  }

  // Susun payload JSON dengan snprintf (ringan, tanpa fragmentasi heap String)
  char payload[256];
  if (d.hasFullMetrics) {
    snprintf(
      payload, sizeof(payload),
      "{\"voltage\":%.2f,\"current\":%.4f,\"power\":%.2f,\"kwh\":%.4f,\"frequency\":%.2f,\"pf\":%.3f}",
      safeVal(d.voltage),
      safeVal(d.current),
      safeVal(d.power),
      safeVal(d.kwh),
      safeVal(d.frequency, 50.0f),
      min(1.0f, safeVal(d.pf, 1.0f))
    );
  } else {
    snprintf(
      payload, sizeof(payload),
      "{\"voltage\":%.2f,\"current\":%.4f}",
      safeVal(d.voltage),
      safeVal(d.current)
    );
  }

  HTTPClient http;
  http.setTimeout(5000); // Timeout 5 detik agar loop tidak macet
  http.begin(SERVER_URL);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-API-Key", API_KEY);

  int httpCode = http.POST((uint8_t*)payload, strlen(payload));

  if (httpCode > 0) {
    String resp = http.getString();
    Serial.printf("[POST %d] Sent: %s | Resp: %s\n", httpCode, payload, resp.c_str());
  } else {
    Serial.printf("[POST GAGAL] Error: %s\n", http.errorToString(httpCode).c_str());
  }

  http.end();
}

// =========================================================================
// 4. SETUP & LOOP
// =========================================================================
void setup() {
  Serial.begin(115200);
  delay(500);

  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  Serial.print("[WiFi] Menghubungkan ke ");
  Serial.println(WIFI_SSID);

  unsigned long startAttempt = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - startAttempt < 15000) {
    delay(500);
    Serial.print(".");
  }

  if (WiFi.status() == WL_CONNECTED) {
    Serial.printf("\n[WiFi] Terhubung! IP ESP32-S3: %s\n", WiFi.localIP().toString().c_str());
  } else {
    Serial.println("\n[WiFi] Belum terhubung, akan dicoba ulang otomatis di loop().");
  }
}

void loop() {
  unsigned long now = millis();
  if (now - lastSendMs >= SEND_INTERVAL_MS) {
    lastSendMs = now;
    SensorReading reading = readSensor();
    sendReadingToServer(reading);
  }
}
```

### Catatan Khusus Jika Memakai HTTPS (Cloud Hosting)

Jika `SERVER_URL` nanti menggunakan **`https://`** (SSL), tambahkan `WiFiClientSecure`:

```cpp
#include <WiFiClientSecure.h>

WiFiClientSecure client;
client.setInsecure(); // Praktis untuk proyek kuliah/demo; di production gunakan setCACert()
HTTPClient http;
http.begin(client, SERVER_URL);
```

---

## 6. Checklist Pengujian Cepat Bersama Tim Web

1. Pastikan laptop menjalankan `php -S 0.0.0.0:8000` (lihat `01_CARA_JALANKAN_LOKAL.md`).
2. Pastikan **Laptop** dan **ESP32-S3** tersambung ke **Wi-Fi / Hotspot HP yang sama** (ESP32-S3 hanya mendukung Wi-Fi **2,4 GHz**, bukan 5 GHz).
3. Upload kode di atas ke ESP32-S3, lalu buka **Serial Monitor (`115200 baud`)**.
4. Cek apakah muncul log `[POST 201] ... {"status":"ok", ...}`.
5. Buka dashboard di browser laptop. Indikator di pojok kanan atas akan langsung berubah hijau (**Alat Terhubung**) dan angka Watt bergerak realtime tiap 1 detik.
6. Coba buka menu **Grafik & Detail** lalu pilih tombol **Live** untuk melihat grafik daya bergerak per 5 detik secara langsung.

---

## 7. Troubleshooting Khusus ESP32-S3

| Log di Serial Monitor | Penyebab Paling Sering | Solusi |
|---|---|---|
| `[POST GAGAL] Error: connection refused` | Server PHP di laptop belum jalan, atau dijalankan di `127.0.0.1` bukan `0.0.0.0`, atau diblokir Windows Firewall | Jalankan `php -S 0.0.0.0:8000` dan izinkan port `8000` di Windows Firewall |
| `[POST GAGAL] Error: read Timeout` / `connection lost` | IP laptop berubah (DHCP), atau ESP32 dan laptop beda jaringan Wi-Fi | Jalankan ulang `ipconfig` di laptop dan samakan `SERVER_URL` |
| `[POST 401] API Key tidak valid` | Typo pada `API_KEY` | Samakan persis dengan `define('API_KEY', ...)` di `config.php` |
| `[POST 400] Field voltage dan current wajib diisi` | Nilai sensor `NaN` masuk ke JSON sehingga format JSON rusak | Pastikan semua angka melewati fungsi `safeVal()` sebelum `snprintf()` |
| ESP32 tidak bisa connect Wi-Fi sama sekali | Hotspot/Router memakai frekuensi 5 GHz | Ubah pengaturan Hotspot HP ke pita **2,4 GHz** |
| Pengiriman terasa lambat saat menggunakan PZEM-004T | Library PZEM menunggu respons UART saat beban/AC mati | Pastikan TX/RX tidak tertukar dan gunakan pin UART aman di ESP32-S3 (misal `GPIO 17` & `GPIO 18`, hindari pin USB/Flash) |

---

## 8. Catatan Opsional: Jika Ingin Mode Mandiri (UI di LittleFS ESP32-S3 Tanpa Laptop)

Kode frontend (`assets/css/style.css` dan `assets/js/app.js`) sudah dirancang terpisah dari PHP. Jika suatu saat tim hardware ingin menyajikan UI langsung dari **LittleFS ESP32-S3** (mode Access Point lokal tanpa server PHP):

1. Salin `assets/css/style.css`, `assets/js/app.js`, `assets/js/chart.umd.min.js`, dan 4 gambar `assets/img/mascot-*.png` (total hanya ~66 KB) ke folder `data/` LittleFS.
2. Pada HTML di ESP32, atur konfigurasi JS:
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
3. Ketika `IS_CLOUD: false`, frontend otomatis menyembunyikan fitur khusus server (grafik 1 Bulan `1M`, kartu estimasi 30 hari, dan panel pengaturan database SQLite), dan cukup membutuhkan endpoint `GET api/stats.php` + `POST api/settings.php` dari ESP32 WebServer.
