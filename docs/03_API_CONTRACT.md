# 03 — KONTRAK API (WEB SERVER ↔ ESP32-S3)

> **Tips Kolaborasi Tim:** Berkas ini dapat langsung dikirim ke anggota tim yang membuat firmware **ESP32-S3**. Selama ESP32-S3 mengikuti format POST di Bagian 1 (dan mengembalikan JSON Bagian 2 saat mode Local Hotspot AP), integrasi dijamin langsung cocok.

---

## 1. Kirim Data Sensor dari ESP32-S3 (`POST api/ingest.php`)

- **URL Lokal (LAN Laptop):** `http://<IP_LAPTOP>/<folder_proyek>/api/ingest.php`
- **URL Cloud (Hosting):** `https://<domain_anda>/api/ingest.php`
- **Method:** `POST`
- **Interval Pengiriman Disarankan:** Setiap `3` sampai `10` detik.
- **Headers:**
  ```http
  Content-Type: application/json
  X-API-Key: ESP32S3_RAHASIA_2026
  ```
  *(API Key juga boleh dikirim di dalam body JSON dengan key `"api_key"` sebagai alternatif).*

### Request Body (JSON — Sensor-Agnostic)
```json
{
  "voltage": 221.4,
  "current": 1.85,
  "power": 389.2,
  "kwh": 12.456,
  "frequency": 50.0,
  "pf": 0.95
}
```
| Field | Tipe | Wajib? | Keterangan |
| :--- | :--- | :---: | :--- |
| `voltage` | float | **Ya** | Tegangan AC dalam Volt (`V`) |
| `current` | float | **Ya** | Arus dalam Ampere (`A`) |
| `power` | float | Opsional | Daya aktif (`W`). Jika kosong, server hitung otomatis: `voltage * current * pf` |
| `kwh` | float | Opsional | Energi kumulatif meteran (`kWh`). Jika kosong/`0`, server hitung otomatis dari integrasi daya |
| `frequency` | float | Opsional | Frekuensi (`Hz`). Default server: `50.0` |
| `pf` | float | Opsional | Faktor daya (`0.00` – `1.00`). Default server: `1.0` |

### Response Sukses (`201 Created`)
```json
{
  "status": "ok",
  "id": 1042,
  "kwh_delta": 0.000541,
  "timestamp": 1766068500
}
```

### Response Error
- `401 Unauthorized`: `{"status": "error", "message": "API Key tidak valid"}`
- `400 Bad Request`: `{"status": "error", "message": "Field voltage dan current wajib diisi"}`
- `405 Method Not Allowed`: `{"status": "error", "message": "Gunakan method POST"}`

---

## 2. Ambil Data Dashboard (`GET api/stats.php`)

- **Endpoint Cloud/Lokal PHP:** `GET api/stats.php?range=1h`
- **Endpoint Mode AP ESP32-S3 (jika dicontek):** `GET /api/stats?range=1h`
- **Parameter `range`:** `1h` | `1d` | `1w` | `1m` (default `1h`).

### Response Sukses (`200 OK`)
```json
{
  "online": true,
  "last_update": "18 Des 2026 21:30:05",
  "tariff": 1444.70,
  "latest": {
    "voltage": 221.4,
    "current": 1.850,
    "power": 389.2,
    "kwh": 12.456,
    "frequency": 50.0,
    "pf": 0.95
  },
  "anomalies": [
    {
      "code": "LOW_PF",
      "level": "warning",
      "message": "Faktor daya rendah (0.72), penggunaan listrik kurang efisien."
    }
  ],
  "costs": {
    "1h": { "kwh": 0.3892, "actual_cost": 562, "projected_cost": 562 },
    "1d": { "kwh": 4.2150, "actual_cost": 6089, "projected_cost": 13495 },
    "1w": { "kwh": 28.4000, "actual_cost": 41030, "projected_cost": 94466 },
    "1m": { "kwh": 115.6000, "actual_cost": 167007, "projected_cost": 404855 }
  },
  "chart": {
    "labels": ["21:00", "21:02", "21:04", "21:06"],
    "kwh": [0.012, 0.014, 0.011, 0.013],
    "power": [360.5, 420.0, 330.2, 390.1]
  }
}
```
> *Catatan untuk Mode AP ESP32-S3:* Cukup kosongkan key `"1m"` di `costs` dan set `IS_CLOUD = false` pada `assets/js/app.js`.

---

## 3. Pengaturan Tarif (`GET / POST api/settings.php`)

- **GET:** Mengembalikan `{"tariff": 1444.70}`.
- **POST Body:** `{"tariff": 1699.53}`
- **Response (`200 OK`):** `{"status": "ok", "tariff": 1699.53}`

---

## 4. Sesi / Tag Perangkat (`GET / POST / DELETE api/sessions.php`)

### A. Ambil Daftar Sesi & Peringkat (`GET api/sessions.php`)
Mengembalikan sesi aktif (jika ada) dan daftar sesi selesai yang sudah diurutkan dari **estimasi biaya tertinggi (terboros)** ke terendah:
```json
{
  "active_session": {
    "id": 5,
    "device_name": "Hair Dryer",
    "started_at": 1766068400,
    "elapsed_seconds": 95,
    "current_avg_power": 820.5
  },
  "ranking": [
    {
      "id": 3,
      "device_name": "Teko Listrik",
      "duration_seconds": 180,
      "avg_power": 1150.2,
      "peak_power": 1210.0,
      "avg_pf": 0.99,
      "total_kwh": 0.0575,
      "est_cost_1h": 1662,
      "est_cost_1d": 39880,
      "est_cost_1m": 1196402
    }
  ]
}
```

### B. Mulai Sesi Baru (`POST api/sessions.php`)
```json
{ "action": "start", "device_name": "Hair Dryer", "notes": "Mode panas maksimal" }
```

### C. Akhiri Sesi Aktif (`POST api/sessions.php`)
```json
{ "action": "stop", "id": 5 }
```

### D. Hapus Riwayat Sesi (`POST api/sessions.php` atau `DELETE api/sessions.php?id=3`)
```json
{ "action": "delete", "id": 3 }
```

---

## 5. Contoh Tes Cepat via cURL (Sebelum ESP32-S3 Siap)
```bash
curl -X POST http://127.0.0.1/energy-monitor/api/ingest.php   -H "Content-Type: application/json"   -H "X-API-Key: ESP32S3_RAHASIA_2026"   -d '{"voltage":221.4,"current":1.85,"power":389.2,"kwh":12.456,"frequency":50.0,"pf":0.95}'
```
