<?php
declare(strict_types=1);

/**
 * Smart Energy Monitor — Halaman Laporan Monitoring & Kesimpulan (Siap Cetak / Simpan PDF)
 * Menggunakan native HTML + CSS @media print (A4) + window.print() tanpa library PDF berat.
 */

require_once __DIR__ . '/config.php';
require_auth_page();

$pdo    = get_db();
$now    = time();
$tariff = get_tariff($pdo);

// Pilihan simulasi lama pemakaian harian (disinkronkan dengan Beranda & Cek Alat)
$allowedHours = [1, 2, 4, 8, 24];
$usageHours   = isset($_GET['hours']) ? (int) $_GET['hours'] : 2;
if (!in_array($usageHours, $allowedHours, true)) {
    $usageHours = 2;
}

// Helper formatter khusus halaman laporan
function fmt_rp(float|int $amount): string
{
    return 'Rp ' . number_format((int) round($amount), 0, ',', '.');
}

function fmt_num(float|int $value, int $decimals = 1): string
{
    return number_format((float) $value, $decimals, ',', '.');
}

function fmt_duration_indo(int $seconds): string
{
    $sec = max(0, $seconds);
    $h   = intdiv($sec, 3600);
    $m   = intdiv($sec % 3600, 60);
    $s   = $sec % 60;
    if ($h > 0) {
        return sprintf('%dj %dm', $h, $m);
    }
    if ($m > 0) {
        return sprintf('%dm %dd', $m, $s);
    }
    return sprintf('%d dtk', $s);
}

// 1. Pembacaan terakhir & rentang rekaman data
$latest = $pdo->query(
    'SELECT voltage, current, power, kwh, frequency, pf, created_at
     FROM readings
     ORDER BY created_at DESC, id DESC
     LIMIT 1'
)->fetch() ?: null;

$metaStats = $pdo->query(
    'SELECT COUNT(*) AS total_rows, MIN(created_at) AS first_at, MAX(created_at) AS last_at
     FROM readings'
)->fetch() ?: ['total_rows' => 0, 'first_at' => null, 'last_at' => null];

$totalRows       = (int) ($metaStats['total_rows'] ?? 0);
$firstAt         = !empty($metaStats['first_at']) ? (int) $metaStats['first_at'] : null;
$lastAt          = !empty($metaStats['last_at']) ? (int) $metaStats['last_at'] : null;
$isOnline        = $latest !== null && ($now - (int) $latest['created_at']) <= ONLINE_TIMEOUT_SEC;
$currentPower    = $latest !== null ? (float) $latest['power'] : 0.0;
$currentAnomList = evaluate_anomalies($latest);

// 2. Ringkasan Konsumsi & Biaya Listrik (1 Jam, 1 Hari, 1 Minggu, 1 Bulan)
$periodDefs = [
    '1h' => ['label' => '1 Jam Terakhir',       'sec' => 3600,       'hours' => 1.0],
    '1d' => ['label' => '1 Hari (24 Jam)',      'sec' => 86400,      'hours' => 24.0],
    '1w' => ['label' => '1 Minggu (7 Hari)',    'sec' => 7 * 86400,  'hours' => 168.0],
    '1m' => ['label' => '1 Bulan (30 Hari)',    'sec' => 30 * 86400, 'hours' => 720.0],
];

$periodStmt = $pdo->prepare(
    'SELECT
        COALESCE(SUM(kwh_delta), 0) AS total_kwh,
        COALESCE(AVG(power), 0) AS avg_power,
        COALESCE(MAX(power), 0) AS peak_power,
        COUNT(*) AS sample_count
     FROM readings
     WHERE created_at >= :since'
);

$costSummary = [];
foreach ($periodDefs as $key => $meta) {
    $periodStmt->execute([':since' => $now - $meta['sec']]);
    $row        = $periodStmt->fetch() ?: [];
    $kwh        = (float) ($row['total_kwh'] ?? 0);
    $avgPower   = (float) ($row['avg_power'] ?? 0);
    $peakPower  = (float) ($row['peak_power'] ?? 0);
    $actualCost = $kwh * $tariff;
    $projCost   = ($currentPower / 1000.0) * $meta['hours'] * $tariff;

    $costSummary[$key] = [
        'label'         => $meta['label'],
        'kwh'           => $kwh,
        'avg_power'     => $avgPower,
        'peak_power'    => $peakPower,
        'actual_cost'   => $actualCost,
        'projected'     => $projCost,
        'sample_count'  => (int) ($row['sample_count'] ?? 0),
    ];
}

// 3. Audit Kualitas Kelistrikan & Rekap Anomali (30 Hari Terakhir)
$since30d = $now - (30 * 86400);
$qualityStmt = $pdo->prepare(
    'SELECT
        COUNT(*) AS samples,
        COALESCE(AVG(CASE WHEN voltage > 0 THEN voltage END), 0) AS avg_voltage,
        COALESCE(MIN(CASE WHEN voltage > 0 THEN voltage END), 0) AS min_voltage,
        COALESCE(MAX(voltage), 0) AS max_voltage,
        COALESCE(AVG(CASE WHEN frequency > 0 THEN frequency END), 0) AS avg_freq,
        COALESCE(AVG(CASE WHEN current > :pf_min_curr THEN pf END), AVG(pf), 0) AS avg_pf,
        COALESCE(MAX(current), 0) AS peak_current,
        COALESCE(MAX(power), 0) AS peak_power,
        SUM(CASE WHEN voltage > 0 AND voltage < :vmin THEN 1 ELSE 0 END) AS cnt_undervolt,
        SUM(CASE WHEN voltage > :vmax THEN 1 ELSE 0 END) AS cnt_overvolt,
        SUM(CASE WHEN current > :pf_min_curr2 AND pf < :pf_min THEN 1 ELSE 0 END) AS cnt_low_pf,
        SUM(CASE WHEN frequency > 0 AND (frequency < :fmin OR frequency > :fmax) THEN 1 ELSE 0 END) AS cnt_freq
     FROM readings
     WHERE created_at >= :since'
);
$qualityStmt->execute([
    ':pf_min_curr'  => THRESHOLD_PF_MIN_CURRENT,
    ':vmin'         => THRESHOLD_VOLTAGE_MIN,
    ':vmax'         => THRESHOLD_VOLTAGE_MAX,
    ':pf_min_curr2' => THRESHOLD_PF_MIN_CURRENT,
    ':pf_min'       => THRESHOLD_PF_MIN,
    ':fmin'         => THRESHOLD_FREQ_MIN,
    ':fmax'         => THRESHOLD_FREQ_MAX,
    ':since'        => $since30d,
]);
$quality = $qualityStmt->fetch() ?: [];

$qSamples      = (int) ($quality['samples'] ?? 0);
$avgVoltage    = (float) ($quality['avg_voltage'] ?? 0);
$minVoltage    = (float) ($quality['min_voltage'] ?? 0);
$maxVoltage    = (float) ($quality['max_voltage'] ?? 0);
$avgFreq       = (float) ($quality['avg_freq'] ?? 0);
$avgPf         = (float) ($quality['avg_pf'] ?? 0);
$peakCurrent   = (float) ($quality['peak_current'] ?? 0);
$peakPower30d  = (float) ($quality['peak_power'] ?? 0);
$cntUndervolt  = (int) ($quality['cnt_undervolt'] ?? 0);
$cntOvervolt   = (int) ($quality['cnt_overvolt'] ?? 0);
$cntLowPf      = (int) ($quality['cnt_low_pf'] ?? 0);
$cntFreq       = (int) ($quality['cnt_freq'] ?? 0);
$totalAnom30d  = $cntUndervolt + $cntOvervolt + $cntLowPf + $cntFreq;

// 4. Tabel Ranking Perangkat Terboros (Sesi Completed)
$sessionRows = $pdo->query(
    "SELECT id, device_name, notes, started_at, ended_at, avg_power, peak_power, avg_pf, total_kwh
     FROM device_sessions
     WHERE status = 'completed'
     ORDER BY avg_power DESC, id DESC"
)->fetchAll();

$ranking = [];
foreach ($sessionRows as $row) {
    $avgP     = (float) $row['avg_power'];
    $duration = max(0, (int) $row['ended_at'] - (int) $row['started_at']);
    $cost1h   = ($avgP / 1000.0) * 1.0 * $tariff;
    $costDay  = $cost1h * $usageHours;
    $costMon  = $costDay * 30.0;
    $ranking[] = [
        'device_name' => (string) $row['device_name'],
        'notes'       => trim((string) ($row['notes'] ?? '')),
        'duration'    => $duration,
        'avg_power'   => $avgP,
        'peak_power'  => (float) $row['peak_power'],
        'avg_pf'      => (float) $row['avg_pf'],
        'total_kwh'   => (float) $row['total_kwh'],
        'cost_1h'     => $cost1h,
        'cost_1d'     => $costDay,
        'cost_1m'     => $costMon,
    ];
}

// 5. Ringkasan & Saran (Fokus Per-Perangkat, Bahasa Sehari-hari)
$conclusions = [];

if ($totalRows === 0 && count($ranking) === 0) {
    $conclusions[] = 'Belum ada catatan listrik maupun alat yang dicek. Nyalakan alat meteran listrik dan mulai catat perangkat di menu Cek Alat agar laporan terisi.';
} else {
    // 5a. Alat paling boros (fokus utama Skema 1)
    if (count($ranking) > 0) {
        $top = $ranking[0];
        $msg = sprintf(
            'Dari %d alat yang sudah dicek, yang paling boros adalah %s dengan daya rata-rata %s W (tertinggi %s W). Biayanya sekitar %s per jam, atau %s per bulan jika dipakai %d jam/hari.',
            count($ranking),
            $top['device_name'],
            fmt_num($top['avg_power'], 1),
            fmt_num($top['peak_power'], 1),
            fmt_rp($top['cost_1h']),
            fmt_rp($top['cost_1m']),
            $usageHours
        );
        if (count($ranking) >= 2) {
            $lowest = $ranking[count($ranking) - 1];
            if ($lowest['avg_power'] > 0 && $top['avg_power'] > $lowest['avg_power']) {
                $ratio = $top['avg_power'] / $lowest['avg_power'];
                $msg .= sprintf(
                    ' Pemakaiannya sekitar %s kali lebih besar dibanding %s (%s W).',
                    fmt_num($ratio, 1),
                    $lowest['device_name'],
                    fmt_num($lowest['avg_power'], 1)
                );
            }
        }
        $conclusions[] = $msg;
    } else {
        $conclusions[] = 'Belum ada alat yang dicek. Colokkan satu alat ke meteran lalu gunakan menu "Cek Alat" agar urutan alat paling boros tampil di sini.';
    }

    // 5b. Kondisi listrik selama pengujian
    if ($qSamples > 0) {
        if ($totalAnom30d === 0) {
            $conclusions[] = sprintf(
                'Aliran listrik selama pengecekan aman dan stabil: tegangan rata-rata %s V (%s-%s V), frekuensi %s Hz, dan efisiensi %d%% tanpa catatan gangguan.',
                fmt_num($avgVoltage, 1),
                fmt_num($minVoltage, 1),
                fmt_num($maxVoltage, 1),
                fmt_num($avgFreq, 1),
                (int) round($avgPf * 100)
            );
        } else {
            $anomParts = [];
            if ($cntUndervolt > 0) {
                $anomParts[] = $cntUndervolt . ' kali listrik drop (< 200 V)';
            }
            if ($cntOvervolt > 0) {
                $anomParts[] = $cntOvervolt . ' kali tegangan terlalu tinggi (> 240 V)';
            }
            if ($cntLowPf > 0) {
                $anomParts[] = $cntLowPf . ' kali aliran kurang hemat (efisiensi < 80%)';
            }
            if ($cntFreq > 0) {
                $anomParts[] = $cntFreq . ' kali aliran kurang stabil';
            }
            $conclusions[] = sprintf(
                'Dalam 30 hari terakhir tercatat %d kali gangguan listrik (%s). Tegangan berada di kisaran %s-%s V dengan efisiensi rata-rata %d%%.',
                $totalAnom30d,
                implode(', ', $anomParts),
                fmt_num($minVoltage, 1),
                fmt_num($maxVoltage, 1),
                (int) round($avgPf * 100)
            );
        }

        // 5c. Catatan kumulatif meteran
        $cDay   = $costSummary['1d'];
        $cMonth = $costSummary['1m'];
        $conclusions[] = sprintf(
            'Total energi yang melewati alat meteran selama 24 jam terakhir %s kWh (%s), dan selama 30 hari terakhir %s kWh (%s) dengan tarif PLN %s/kWh.',
            fmt_num($cDay['kwh'], 3),
            fmt_rp($cDay['actual_cost']),
            fmt_num($cMonth['kwh'], 3),
            fmt_rp($cMonth['actual_cost']),
            fmt_rp($tariff)
        );
    }

    // 5d. Saran hemat
    $tips = [];
    if (count($ranking) > 0 && $ranking[0]['avg_power'] >= 500) {
        $tips[] = sprintf(
            'batasi lama pemakaian %s (%s W) supaya tagihan bulanan tidak cepat naik',
            $ranking[0]['device_name'],
            fmt_num($ranking[0]['avg_power'], 0)
        );
    }
    if ($cntUndervolt > 0 || $cntOvervolt > 0) {
        $tips[] = 'pakai stabilizer agar alat elektronik aman saat tegangan naik turun';
    }
    if ($cntLowPf > 0 || ($avgPf > 0 && $avgPf < 0.85)) {
        $tips[] = 'cek alat bermotor seperti kulkas atau pompa jika efisiensinya sering rendah';
    }
    if (empty($tips)) {
        $tips[] = 'cabut colokan alat yang sedang tidak dipakai agar tidak terus menyedot listrik';
    }
    $conclusions[] = 'Saran: ' . ucfirst(implode('; ', $tips)) . '.';
}

$printedAt = format_wib_indo($now);
$spanText  = ($firstAt !== null && $lastAt !== null)
    ? format_wib_indo($firstAt) . ' s.d. ' . format_wib_indo($lastAt) . ' WIB'
    : 'Belum ada catatan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Laporan Pemakaian Listrik - Smart Energy</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg-page: #FAF7EB;
      --surface-white: #FFFFFF;
      --surface-soft: #F6F9FC;
      --accent-primary: #52728C;
      --accent-hover: #3F5B72;
      --accent-tint: #E5F1FA;
      --border-light: #DCE5EE;
      --border-strong: #B6C9DA;
      --text-main: #111827;
      --text-muted: #4B5563;
      --status-ok: #1F7A4C;
      --status-ok-bg: #E7F5EC;
      --status-warn: #B4690E;
      --status-warn-bg: #FDF3DF;
      --status-danger: #B91C1C;
      --status-danger-bg: #FEECEC;
      --font-display: 'Fredoka', 'Nunito', 'Segoe UI', system-ui, sans-serif;
      --font-body: 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
    }

    *, *::before, *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      font-family: var(--font-body);
      background: var(--bg-page);
      color: var(--text-main);
      line-height: 1.5;
      padding: 20px 16px 40px;
      -webkit-font-smoothing: antialiased;
    }

    .tabular {
      font-variant-numeric: tabular-nums;
    }

    /* Toolbar Atas (Hanya tampil di layar, disembunyikan saat print PDF) */
    .report-toolbar {
      max-width: 900px;
      margin: 0 auto 18px;
      padding: 12px 16px;
      background: var(--surface-white);
      border: 1.5px solid var(--border-light);
      border-radius: 16px;
      box-shadow: 0 6px 18px rgba(82, 114, 140, 0.08);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
    }

    .toolbar-left {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .toolbar-tip {
      font-size: 0.8rem;
      color: var(--text-muted);
    }

    .toolbar-hours {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
    }

    .toolbar-hours-label {
      font-size: 0.78rem;
      font-weight: 700;
      color: var(--text-muted);
    }

    .hour-chip {
      display: inline-flex;
      align-items: center;
      padding: 4px 10px;
      border-radius: 999px;
      border: 1.5px solid var(--border-light);
      background: var(--bg-page);
      color: var(--text-muted);
      font-size: 0.75rem;
      font-weight: 700;
      text-decoration: none;
      transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease;
    }

    .hour-chip:hover {
      border-color: var(--accent-primary);
      color: var(--accent-primary);
    }

    .hour-chip.is-active {
      background: var(--accent-primary);
      border-color: var(--accent-primary);
      color: #FFFFFF;
    }

    .section-note {
      font-size: 0.78rem;
      color: var(--text-muted);
      margin: -4px 0 10px;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
      padding: 9px 16px;
      border-radius: 999px;
      border: 1.5px solid transparent;
      font-family: inherit;
      font-size: 0.86rem;
      font-weight: 700;
      text-decoration: none;
      cursor: pointer;
      transition: background-color 150ms ease, border-color 150ms ease, transform 150ms ease;
    }

    .btn-primary {
      background: var(--accent-primary);
      color: #FFFFFF;
    }

    .btn-primary:hover {
      background: var(--accent-hover);
      transform: translateY(-1px);
    }

    .btn-secondary {
      background: var(--accent-tint);
      color: var(--accent-primary);
      border-color: var(--border-strong);
    }

    .btn-secondary:hover {
      background: #D7E8F6;
    }

    /* Lembar Dokumen A4 */
    .report-sheet {
      max-width: 900px;
      margin: 0 auto;
      background: var(--surface-white);
      border: 1px solid var(--border-light);
      border-radius: 18px;
      box-shadow: 0 12px 30px rgba(17, 24, 39, 0.07);
      padding: 34px 36px;
    }

    /* Kop Laporan */
    .report-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 16px;
      padding-bottom: 16px;
      border-bottom: 2px solid var(--accent-primary);
      margin-bottom: 20px;
    }

    .report-kicker {
      font-size: 0.74rem;
      font-weight: 700;
      letter-spacing: 0.07em;
      text-transform: uppercase;
      color: var(--accent-primary);
      margin-bottom: 4px;
    }

    .report-title {
      font-family: var(--font-display);
      font-size: 1.55rem;
      font-weight: 700;
      color: var(--text-main);
      line-height: 1.2;
    }

    .report-subtitle {
      font-size: 0.84rem;
      color: var(--text-muted);
      margin-top: 4px;
    }

    .report-meta {
      text-align: right;
      font-size: 0.78rem;
      color: var(--text-muted);
      flex-shrink: 0;
    }

    .report-meta strong {
      color: var(--text-main);
    }

    .status-chip {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 0.72rem;
      font-weight: 700;
      margin-top: 6px;
    }

    .status-chip.is-online {
      background: var(--status-ok-bg);
      color: var(--status-ok);
    }

    .status-chip.is-offline {
      background: #F3F4F6;
      color: var(--text-muted);
    }

    /* Meta Strip */
    .meta-strip {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 10px;
      margin-bottom: 22px;
    }

    .meta-box {
      background: var(--surface-soft);
      border: 1px solid var(--border-light);
      border-radius: 10px;
      padding: 10px 12px;
    }

    .meta-box-label {
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--text-muted);
    }

    .meta-box-val {
      font-family: var(--font-display);
      font-size: 1.08rem;
      font-weight: 700;
      color: var(--text-main);
      margin-top: 2px;
    }

    .meta-box-sub {
      font-size: 0.72rem;
      color: var(--text-muted);
    }

    /* Section */
    .report-section {
      margin-bottom: 22px;
      break-inside: avoid;
    }

    .section-title {
      font-family: var(--font-display);
      font-size: 1.06rem;
      font-weight: 700;
      color: var(--accent-primary);
      margin-bottom: 10px;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .section-num {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 22px;
      height: 22px;
      border-radius: 6px;
      background: var(--accent-tint);
      color: var(--accent-primary);
      font-size: 0.78rem;
      font-weight: 700;
    }

    /* Tabel Laporan */
    .table-wrap {
      width: 100%;
      overflow-x: auto;
    }

    table.report-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.82rem;
    }

    .report-table thead {
      display: table-header-group;
    }

    .report-table th {
      background: var(--surface-soft);
      color: var(--accent-primary);
      font-weight: 700;
      text-align: left;
      padding: 8px 10px;
      border-top: 1.5px solid var(--border-strong);
      border-bottom: 1.5px solid var(--border-strong);
      white-space: nowrap;
    }

    .report-table td {
      padding: 8px 10px;
      border-bottom: 1px solid var(--border-light);
      vertical-align: top;
    }

    .report-table tr {
      break-inside: avoid;
    }

    .report-table th.num,
    .report-table td.num {
      text-align: right;
      white-space: nowrap;
    }

    .report-table tr.top-row td {
      background: #FFF7F7;
    }

    .rank-tag {
      display: inline-block;
      padding: 2px 7px;
      border-radius: 999px;
      font-size: 0.7rem;
      font-weight: 700;
      background: var(--accent-tint);
      color: var(--accent-primary);
      white-space: nowrap;
    }

    .rank-tag.is-top {
      background: var(--status-danger-bg);
      color: var(--status-danger);
    }

    .device-note-sub {
      display: block;
      font-size: 0.72rem;
      color: var(--text-muted);
      margin-top: 1px;
    }

    /* Grid Kualitas & Anomali */
    .quality-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
    }

    .quality-card {
      border: 1px solid var(--border-light);
      border-radius: 10px;
      padding: 12px 14px;
      background: var(--surface-white);
    }

    .quality-card h3 {
      font-size: 0.84rem;
      font-weight: 700;
      color: var(--text-main);
      margin-bottom: 8px;
    }

    .kv-list {
      list-style: none;
      display: flex;
      flex-direction: column;
      gap: 5px;
      font-size: 0.8rem;
    }

    .kv-list li {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding-bottom: 4px;
      border-bottom: 1px dashed #E5E7EB;
    }

    .kv-list li:last-child {
      border-bottom: none;
      padding-bottom: 0;
    }

    .badge-ok {
      color: var(--status-ok);
      font-weight: 700;
    }

    .badge-warn {
      color: var(--status-warn);
      font-weight: 700;
    }

    .badge-danger {
      color: var(--status-danger);
      font-weight: 700;
    }

    /* Kotak Kesimpulan Otomatis */
    .conclusion-box {
      background: var(--surface-soft);
      border: 1.5px solid var(--border-strong);
      border-left: 5px solid var(--accent-primary);
      border-radius: 10px;
      padding: 14px 16px;
    }

    .conclusion-list {
      padding-left: 18px;
      display: flex;
      flex-direction: column;
      gap: 7px;
      font-size: 0.84rem;
      color: var(--text-main);
    }

    .empty-note {
      padding: 12px;
      border: 1px dashed var(--border-strong);
      border-radius: 10px;
      font-size: 0.82rem;
      color: var(--text-muted);
      text-align: center;
    }

    .report-footer {
      margin-top: 24px;
      padding-top: 12px;
      border-top: 1px solid var(--border-light);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      flex-wrap: wrap;
      font-size: 0.74rem;
      color: var(--text-muted);
    }

    /* Responsive Mobile Preview */
    @media (max-width: 720px) {
      .report-sheet {
        padding: 20px 16px;
      }

      .report-header {
        flex-direction: column;
      }

      .report-meta {
        text-align: left;
      }

      .meta-strip,
      .quality-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }

    @media (max-width: 480px) {
      .meta-strip,
      .quality-grid {
        grid-template-columns: 1fr;
      }
    }

    /* Pengaturan Cetak PDF A4 */
    @page {
      size: A4 portrait;
      margin: 13mm;
    }

    @media print {
      html, body {
        background: #FFFFFF !important;
        color: #111827 !important;
        padding: 0 !important;
        margin: 0 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
      }

      .report-toolbar {
        display: none !important;
      }

      .report-sheet {
        max-width: none;
        width: 100%;
        border: none;
        border-radius: 0;
        box-shadow: none;
        padding: 0;
      }

      .report-section {
        margin-bottom: 16px;
      }

      .meta-strip {
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
      }

      .quality-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
      }

      .table-wrap {
        overflow: visible;
      }
    }
  </style>
</head>
<body>

  <!-- Action Toolbar (Disembunyikan otomatis saat dicetak / Save as PDF) -->
  <div class="report-toolbar" role="region" aria-label="Kontrol Cetak Laporan">
    <div class="toolbar-left">
      <a href="index.php" class="btn btn-secondary">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <line x1="19" y1="12" x2="5" y2="12"/>
          <polyline points="12 19 5 12 12 5"/>
        </svg>
        <span>Kembali ke Beranda</span>
      </a>
      <div class="toolbar-hours" aria-label="Simulasi pemakaian per hari">
        <span class="toolbar-hours-label">Simulasi pakai/hari:</span>
        <?php foreach ($allowedHours as $hOpt): ?>
          <a href="report.php?hours=<?= e((string) $hOpt) ?>" class="hour-chip <?= $usageHours === $hOpt ? 'is-active' : '' ?>">
            <?= e((string) $hOpt) ?> jam
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <button type="button" class="btn btn-primary" onclick="window.print()">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="6 9 6 2 18 2 18 9"/>
        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
        <rect x="6" y="14" width="12" height="8"/>
      </svg>
      <span>Simpan / Cetak PDF</span>
    </button>
  </div>

  <!-- Lembar Laporan Utama -->
  <article class="report-sheet">

    <header class="report-header">
      <div>
        <div class="report-kicker">Smart Energy</div>
        <h1 class="report-title">Laporan Pengecekan Alat Listrik</h1>
        <p class="report-subtitle">Rentang catatan: <?= e($spanText) ?> &bull; Simulasi pemakaian <?= e((string) $usageHours) ?> jam/hari</p>
      </div>
      <div class="report-meta tabular">
        <div>Dicetak: <strong><?= e($printedAt) ?> WIB</strong></div>
        <div>Tarif PLN: <strong><?= e(fmt_rp($tariff)) ?> / kWh</strong></div>
        <div class="status-chip <?= $isOnline ? 'is-online' : 'is-offline' ?>">
          <?= $isOnline ? 'Alat Terhubung' : 'Alat Terputus' ?>
        </div>
      </div>
    </header>

    <!-- Ringkasan Cepat (Fokus Per-Perangkat) -->
    <section class="meta-strip" aria-label="Ringkasan Utama">
      <div class="meta-box">
        <div class="meta-box-label">Alat Paling Boros</div>
        <div class="meta-box-val">
          <?= count($ranking) > 0 ? e($ranking[0]['device_name']) : '-' ?>
        </div>
        <div class="meta-box-sub tabular">
          <?= count($ranking) > 0
            ? e(fmt_num($ranking[0]['avg_power'], 1) . ' W • ' . fmt_rp($ranking[0]['cost_1m']) . '/bln')
            : 'Belum ada alat dicek' ?>
        </div>
      </div>
      <div class="meta-box">
        <div class="meta-box-label">Jumlah Alat Dicek</div>
        <div class="meta-box-val tabular"><?= e((string) count($ranking)) ?> Alat</div>
        <div class="meta-box-sub tabular"><?= e(number_format($totalRows, 0, ',', '.')) ?> catatan data</div>
      </div>
      <div class="meta-box">
        <div class="meta-box-label">Daya Terakhir</div>
        <div class="meta-box-val tabular"><?= e(fmt_num($currentPower, 1)) ?> W</div>
        <div class="meta-box-sub tabular">Biaya <?= e(fmt_rp(($currentPower / 1000.0) * $tariff)) ?>/jam</div>
      </div>
      <div class="meta-box">
        <div class="meta-box-label">Kondisi Aliran</div>
        <div class="meta-box-val">
          <?= $qSamples === 0 ? '-' : ($totalAnom30d === 0 ? 'Aman' : e($totalAnom30d . ' Gangguan')) ?>
        </div>
        <div class="meta-box-sub tabular">
          <?= $qSamples > 0
            ? e('Rata-rata ' . fmt_num($avgVoltage, 1) . ' V • PF ' . round($avgPf * 100) . '%')
            : 'Menunggu data sensor' ?>
        </div>
      </div>
    </section>

    <!-- Bagian 1: Urutan Alat Paling Boros (Fokus Utama Per-Perangkat) -->
    <section class="report-section">
      <h2 class="section-title"><span class="section-num">1</span> Urutan Alat Paling Boros</h2>
      <p class="section-note">Perkiraan biaya harian dan bulanan (30 hari) dihitung dengan asumsi tiap alat dipakai <strong><?= e((string) $usageHours) ?> jam/hari</strong>.</p>
      <?php if (empty($ranking)): ?>
        <div class="empty-note">
          Belum ada alat yang dicek. Colokkan satu alat listrik ke meteran lalu buka menu <strong>Cek Alat</strong> supaya tabel perbandingan tampil di sini.
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="report-table tabular">
            <thead>
              <tr>
                <th>Urutan</th>
                <th>Nama Alat</th>
                <th class="num">Lama Cek</th>
                <th class="num">Rata-rata</th>
                <th class="num">Tertinggi</th>
                <th class="num">PF</th>
                <th class="num">Per Jam</th>
                <th class="num">Per Hari (<?= e((string) $usageHours) ?>j)</th>
                <th class="num">Per Bulan</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($ranking as $idx => $dev): ?>
                <?php $rankNum = $idx + 1; ?>
                <tr class="<?= $rankNum === 1 ? 'top-row' : '' ?>">
                  <td>
                    <span class="rank-tag <?= $rankNum === 1 ? 'is-top' : '' ?>">
                      <?= $rankNum === 1 ? '#1 Paling Boros' : '#' . e((string) $rankNum) ?>
                    </span>
                  </td>
                  <td>
                    <strong><?= e($dev['device_name']) ?></strong>
                    <?php if ($dev['notes'] !== ''): ?>
                      <span class="device-note-sub"><?= e($dev['notes']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="num"><?= e(fmt_duration_indo($dev['duration'])) ?></td>
                  <td class="num"><strong><?= e(fmt_num($dev['avg_power'], 1)) ?> W</strong></td>
                  <td class="num"><?= e(fmt_num($dev['peak_power'], 1)) ?> W</td>
                  <td class="num"><?= e(fmt_num($dev['avg_pf'], 2)) ?></td>
                  <td class="num"><?= e(fmt_rp($dev['cost_1h'])) ?></td>
                  <td class="num"><?= e(fmt_rp($dev['cost_1d'])) ?></td>
                  <td class="num"><strong><?= e(fmt_rp($dev['cost_1m'])) ?></strong></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <!-- Bagian 2: Kondisi Aliran Listrik -->
    <section class="report-section">
      <h2 class="section-title"><span class="section-num">2</span> Kondisi Aliran Listrik (30 Hari Terakhir)</h2>
      <div class="quality-grid">
        <div class="quality-card">
          <h3>Rata-rata &amp; Angka Tertinggi</h3>
          <ul class="kv-list tabular">
            <li>
              <span>Tegangan (Min - Maks)</span>
              <strong><?= e(fmt_num($avgVoltage, 1)) ?> V (<?= e(fmt_num($minVoltage, 1)) ?> - <?= e(fmt_num($maxVoltage, 1)) ?> V)</strong>
            </li>
            <li>
              <span>Frekuensi Rata-rata</span>
              <strong><?= e(fmt_num($avgFreq, 1)) ?> Hz</strong>
            </li>
            <li>
              <span>Efisiensi (PF) Rata-rata</span>
              <strong><?= e(fmt_num($avgPf, 2)) ?> (<?= e((string) round($avgPf * 100)) ?>%)</strong>
            </li>
            <li>
              <span>Arus &amp; Daya Tertinggi</span>
              <strong><?= e(fmt_num($peakCurrent, 2)) ?> A &bull; <?= e(fmt_num($peakPower30d, 1)) ?> W</strong>
            </li>
          </ul>
        </div>

        <div class="quality-card">
          <h3>Catatan Gangguan (<?= e(number_format($qSamples, 0, ',', '.')) ?> Data)</h3>
          <ul class="kv-list tabular">
            <li>
              <span>Listrik Drop (&lt; 200 V)</span>
              <span class="<?= $cntUndervolt > 0 ? 'badge-warn' : 'badge-ok' ?>"><?= e((string) $cntUndervolt) ?> kali</span>
            </li>
            <li>
              <span>Tegangan Terlalu Tinggi (&gt; 240 V)</span>
              <span class="<?= $cntOvervolt > 0 ? 'badge-danger' : 'badge-ok' ?>"><?= e((string) $cntOvervolt) ?> kali</span>
            </li>
            <li>
              <span>Kurang Hemat (Efisiensi &lt; 80%)</span>
              <span class="<?= $cntLowPf > 0 ? 'badge-warn' : 'badge-ok' ?>"><?= e((string) $cntLowPf) ?> kali</span>
            </li>
            <li>
              <span>Aliran Kurang Stabil (&lt;49 / &gt;51 Hz)</span>
              <span class="<?= $cntFreq > 0 ? 'badge-warn' : 'badge-ok' ?>"><?= e((string) $cntFreq) ?> kali</span>
            </li>
            <li>
              <span>Kondisi Saat Ini</span>
              <span class="<?= count($currentAnomList) > 0 ? 'badge-danger' : 'badge-ok' ?>">
                <?= count($currentAnomList) > 0 ? e(count($currentAnomList) . ' Gangguan') : 'Aman' ?>
              </span>
            </li>
          </ul>
        </div>
      </div>
    </section>

    <!-- Bagian 3: Catatan Total Meteran -->
    <section class="report-section">
      <h2 class="section-title"><span class="section-num">3</span> Catatan Total Melewati Meteran</h2>
      <div class="table-wrap">
        <table class="report-table tabular">
          <thead>
            <tr>
              <th>Periode</th>
              <th class="num">Total kWh</th>
              <th class="num">Daya Rata-rata</th>
              <th class="num">Daya Tertinggi</th>
              <th class="num">Sudah Tercatat</th>
              <th class="num">Kalau Daya Terakhir Nyala Terus</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($costSummary as $item): ?>
              <tr>
                <td><strong><?= e($item['label']) ?></strong></td>
                <td class="num"><?= e(fmt_num($item['kwh'], 3)) ?> kWh</td>
                <td class="num"><?= e(fmt_num($item['avg_power'], 1)) ?> W</td>
                <td class="num"><?= e(fmt_num($item['peak_power'], 1)) ?> W</td>
                <td class="num"><strong><?= e(fmt_rp($item['actual_cost'])) ?></strong></td>
                <td class="num"><?= e(fmt_rp($item['projected'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Bagian 4: Ringkasan & Saran -->
    <section class="report-section">
      <h2 class="section-title"><span class="section-num">4</span> Ringkasan &amp; Saran</h2>
      <div class="conclusion-box">
        <ul class="conclusion-list">
          <?php foreach ($conclusions as $point): ?>
            <li><?= e($point) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>

    <footer class="report-footer">
      <span>Laporan dari <strong>Smart Energy</strong></span>
      <span class="tabular">Waktu cetak: <?= e($printedAt) ?> WIB</span>
    </footer>

  </article>
</body>
</html>
