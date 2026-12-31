
<?php
require_once dirname(__DIR__) . '/includes/admin-auth.php';
require_once dirname(__DIR__) . '/config/database.php';

date_default_timezone_set('Asia/Jakarta');

$pageTitle = 'Laporan';
$active = 'laporan';
$role = 'admin';
$displayName = $_SESSION['admin_name'] ?? 'Admin';

$patients = $db->selectCollection('patients');
$doctors = $db->selectCollection('doctors');
$appointments = $db->selectCollection('appointments');

// Fungsi keamanan output
function reportE($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Validasi tanggal dari parameter GET.
function reportValidDate($date) {
    if (!is_string($date) || $date === '') {
        return false;
    }

    $object = DateTime::createFromFormat('!Y-m-d', $date);

    return $object !== false && $object->format('Y-m-d') === $date;
}

// Mencegah CSV Formula Injection saat file dibuka di aplikasi spreadsheet.
function reportCsvSafe($value) {
    if ($value === null) {
        return '-';
    }

    if (!is_scalar($value)) {
        $value = (string) json_encode($value, JSON_UNESCAPED_UNICODE);
    } else {
        $value = (string) $value;
    }

    // Awalan berbahaya dapat dieksekusi sebagai formula oleh spreadsheet.
    if (preg_match('/^[\\x00-\\x20]*[=+\\-@]/u', $value)) {
        return "'" . $value;
    }

    return $value;
}

// Filter laporan
$today = date('Y-m-d');
$firstDay = date('Y-m-01');

$startDateInput = $_GET['start_date'] ?? $firstDay;
$endDateInput = $_GET['end_date'] ?? $today;
$clinicInput = $_GET['clinic'] ?? '';

$startDate = is_string($startDateInput) ? $startDateInput : '';
$endDate = is_string($endDateInput) ? $endDateInput : '';
$selectedClinic = is_string($clinicInput) ? trim($clinicInput) : '';

$allowedClinics = [
    'Poliklinik Umum',
    'Poliklinik Gigi'
];

$error = '';

if (!reportValidDate($startDate)) {
    $startDate = $firstDay;
    $error = 'Tanggal awal tidak valid.';
}

if (!reportValidDate($endDate)) {
    $endDate = $today;
    $error = 'Tanggal akhir tidak valid.';
}

if ($startDate > $endDate) {
    $error = 'Tanggal awal tidak boleh melebihi tanggal akhir.';
    $startDate = $firstDay;
    $endDate = $today;
}

if (
    $selectedClinic !== '' &&
    !in_array($selectedClinic, $allowedClinics, true)
) {
    $selectedClinic = '';
    $error = 'Pilihan poliklinik tidak valid.';
}

// Membuat filter MongoDB
$filter = [
    'visit_date' => [
        '$gte' => $startDate,
        '$lte' => $endDate
    ]
];

if ($selectedClinic !== '') {
    $filter['clinic'] = $selectedClinic;
}

// Statistik utama: abaikan data pasien/dokter yang sudah di-soft-delete.
// $ne true tetap mencakup dokumen lama yang belum memiliki field is_deleted.
$visibleRecordsFilter = ['is_deleted' => ['$ne' => true]];

$totalPatients = $patients->countDocuments($visibleRecordsFilter);
$totalDoctors = $doctors->countDocuments($visibleRecordsFilter);
$activeDoctors = $doctors->countDocuments([
    'status' => 'aktif',
    'is_deleted' => ['$ne' => true]
]);

$totalAppointments = $appointments->countDocuments($filter);

$waitingCount = $appointments->countDocuments(
    array_merge($filter, ['status' => 'menunggu'])
);

$processingCount = $appointments->countDocuments(
    array_merge($filter, ['status' => 'diproses'])
);

$completedCount = $appointments->countDocuments(
    array_merge($filter, ['status' => 'selesai'])
);

$cancelledCount = $appointments->countDocuments(
    array_merge($filter, ['status' => 'dibatalkan'])
);

// Statistik per poliklinik
$clinicSummary = [];

foreach ($allowedClinics as $clinicName) {
    $clinicFilter = $filter;
    $clinicFilter['clinic'] = $clinicName;

    $clinicSummary[$clinicName] = $appointments->countDocuments(
        $clinicFilter
    );
}

$maxClinic = max(1, max($clinicSummary));

// Ekspor laporan CSV
$exportInput = $_GET['export'] ?? '';
if (is_string($exportInput) && $exportInput === 'csv') {

    $exportRows = $appointments->find(
        $filter,
        [
            'sort' => [
                'visit_date' => -1,
                'created_at' => -1
            ]
        ]
    );

    header('Content-Type: text/csv; charset=UTF-8');
    header(
        'Content-Disposition: attachment; filename="laporan_sehatplus_'
        . date('Ymd_His') . '.csv"'
    );

    $output = fopen('php://output', 'w');

    // BOM agar karakter Indonesia terbaca di Excel
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Nomor Antrean',
        'Nama Pasien',
        'Nomor Rekam Medis',
        'Poliklinik',
        'Dokter',
        'Tanggal Kunjungan',
        'Keluhan',
        'Status'
    ]);

    foreach ($exportRows as $row) {
        fputcsv($output, [
            reportCsvSafe($row->queue_number ?? '-'),
            reportCsvSafe($row->patient_name ?? '-'),
            reportCsvSafe($row->medical_record_number ?? '-'),
            reportCsvSafe($row->clinic ?? '-'),
            reportCsvSafe($row->doctor ?? '-'),
            reportCsvSafe($row->visit_date ?? '-'),
            reportCsvSafe($row->complaint ?? '-'),
            reportCsvSafe($row->status ?? '-')
        ]);
    }

    fclose($output);
    exit;
}

// Mengambil daftar laporan
$reportList = $appointments->find(
    $filter,
    [
        'sort' => [
            'visit_date' => -1,
            'created_at' => -1
        ],
        'limit' => 100
    ]
)->toArray();

// Label status
$statusLabels = [
    'menunggu' => 'Menunggu',
    'diproses' => 'Diproses',
    'selesai' => 'Selesai',
    'dibatalkan' => 'Dibatalkan'
];

$statusClasses = [
    'menunggu' => 'waiting',
    'diproses' => 'serving',
    'selesai' => 'done',
    'dibatalkan' => 'cancelled'
];

// Link ekspor mempertahankan filter
$exportParams = http_build_query([
    'start_date' => $startDate,
    'end_date' => $endDate,
    'clinic' => $selectedClinic,
    'export' => 'csv'
]);

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan | SehatPlus Admin</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .report-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .report-card {
            background: white;
            border: 1px solid #edf0f6;
            border-radius: 12px;
            padding: 19px;
            box-shadow: var(--shadow);
        }

        .report-card span {
            display: block;
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 10px;
        }

        .report-card strong {
            display: block;
            color: var(--navy);
            font-size: 27px;
            font-weight: 800;
        }

        .report-card small {
            display: block;
            color: var(--muted);
            font-size: 11px;
            margin-top: 7px;
        }

        .report-filter {
            display: flex;
            align-items: end;
            flex-wrap: wrap;
            gap: 13px;
            margin-bottom: 22px;
        }

        .report-filter .filter-field {
            flex: 1;
            min-width: 160px;
        }

        .report-filter label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 7px;
        }

        .report-filter input,
        .report-filter select {
            width: 100%;
            padding: 11px;
            border: 1px solid #dce3ed;
            border-radius: 8px;
            background: white;
            font-size: 12px;
        }

        .report-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .report-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 15px;
            border: none;
            border-radius: 8px;
            background: var(--blue);
            color: white;
            text-decoration: none;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .report-button.secondary {
            background: #eaf1fb;
            color: var(--navy);
        }

        .report-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }

        .clinic-chart {
            margin-top: 20px;
        }

        .clinic-chart-item {
            margin-bottom: 20px;
        }

        .clinic-chart-heading {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .clinic-chart-track {
            height: 12px;
            border-radius: 20px;
            background: #edf1f7;
            overflow: hidden;
        }

        .clinic-chart-bar {
            height: 100%;
            border-radius: 20px;
            background: #2875d7;
        }

        .status {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status.waiting {
            background: #fff4dc;
            color: #a66b00;
        }

        .status.serving {
            background: #e2efff;
            color: #1763c9;
        }

        .status.done {
            background: #e2f7ec;
            color: #18865c;
        }

        .status.cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
        }

        .report-table th,
        .report-table td {
            padding: 13px 11px;
            text-align: left;
            border-bottom: 1px solid var(--line);
            font-size: 12px;
        }

        .report-table th {
            background: #f8faff;
            color: var(--muted);
            font-size: 11px;
        }

        .report-empty {
            padding: 30px;
            text-align: center;
            color: var(--muted);
        }

        .report-notice {
            padding: 12px 15px;
            margin-bottom: 18px;
            border-radius: 8px;
            background: #fff4dc;
            color: #956000;
            font-size: 12px;
        }

        @media (max-width: 950px) {
            .report-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {
            .report-grid {
                grid-template-columns: 1fr;
            }

            .report-filter {
                align-items: stretch;
            }
        }

        @media print {
            .sidebar,
            .report-filter,
            .report-actions,
            .main-header,
            .app-footer {
                display: none !important;
            }

            .main-area {
                margin: 0 !important;
                width: 100% !important;
            }

            .page-content {
                padding: 0 !important;
            }

            body {
                background: white !important;
            }

            .panel,
            .report-card {
                box-shadow: none !important;
                break-inside: avoid;
            }
        }
    </style>
</head>

<body class="app-page">

<div class="app-layout">

    <?php include '../includes/sidebar-admin.php'; ?>

    <main class="main-area">

        <?php include '../includes/header.php'; ?>

        <div class="page-content">

            <div class="page-title">
                <span class="title-icon">▣</span>

                <div>
                    <h1>Laporan Klinik</h1>
                    <p class="muted">
                        Ringkasan dan laporan aktivitas pelayanan SehatPlus.
                    </p>
                </div>
            </div>

            <?php if ($error !== ''): ?>
                <div class="report-notice">
                    <?= reportE($error) ?>
                </div>
            <?php endif; ?>

            <!-- FILTER LAPORAN -->
            <div class="panel">

                <h2>Filter Laporan</h2>

                <form method="GET" class="report-filter">

                    <div class="filter-field">
                        <label for="start_date">Tanggal Awal</label>
                        <input
                            type="date"
                            id="start_date"
                            name="start_date"
                            value="<?= reportE($startDate) ?>"
                            required
                        >
                    </div>

                    <div class="filter-field">
                        <label for="end_date">Tanggal Akhir</label>
                        <input
                            type="date"
                            id="end_date"
                            name="end_date"
                            value="<?= reportE($endDate) ?>"
                            required
                        >
                    </div>

                    <div class="filter-field">
                        <label for="clinic">Poliklinik</label>

                        <select id="clinic" name="clinic">
                            <option value="">Semua Poliklinik</option>

                            <?php foreach ($allowedClinics as $clinicName): ?>
                                <option
                                    value="<?= reportE($clinicName) ?>"
                                    <?= $selectedClinic === $clinicName ? 'selected' : '' ?>
                                >
                                    <?= reportE($clinicName) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="report-actions">
                        <button type="submit" class="report-button">
                            Terapkan
                        </button>

                        <a href="laporan.php" class="report-button secondary">
                            Reset
                        </a>
                    </div>

                </form>

            </div>

            <!-- STATISTIK UTAMA -->
            <div class="report-stats">

                <div class="report-card">
                    <span>Total Pasien</span>
                    <strong><?= number_format($totalPatients) ?></strong>
                    <small>Seluruh pasien terdaftar</small>
                </div>

                <div class="report-card">
                    <span>Total Dokter</span>
                    <strong><?= number_format($totalDoctors) ?></strong>
                    <small><?= number_format($activeDoctors) ?> dokter aktif</small>
                </div>

                <div class="report-card">
                    <span>Total Pendaftaran</span>
                    <strong><?= number_format($totalAppointments) ?></strong>
                    <small>Sesuai periode dan filter</small>
                </div>

                <div class="report-card">
                    <span>Antrean Selesai</span>
                    <strong><?= number_format($completedCount) ?></strong>
                    <small>Pemeriksaan telah selesai</small>
                </div>

            </div>

            <!-- STATISTIK STATUS -->
            <div class="report-grid">

                <section class="panel">

                    <h2>Status Antrean</h2>

                    <div class="queue-summary">

                        <div class="queue-summary-card">
                            <h3>Menunggu</h3>
                            <div class="number">
                                <?= number_format($waitingCount) ?>
                            </div>
                        </div>

                        <div class="queue-summary-card">
                            <h3>Diproses</h3>
                            <div class="number">
                                <?= number_format($processingCount) ?>
                            </div>
                        </div>

                        <div class="queue-summary-card">
                            <h3>Selesai</h3>
                            <div class="number">
                                <?= number_format($completedCount) ?>
                            </div>
                        </div>

                        <div class="queue-summary-card">
                            <h3>Dibatalkan</h3>
                            <div class="number">
                                <?= number_format($cancelledCount) ?>
                            </div>
                        </div>

                    </div>

                </section>

                <!-- GRAFIK POLIKLINIK -->
                <section class="panel">

                    <h2>Pendaftaran per Poliklinik</h2>

                    <div class="clinic-chart">

                        <?php foreach ($clinicSummary as $clinicName => $total): ?>

                            <?php
                            $width = $total > 0
                                ? min(100, max(2, ($total / $maxClinic) * 100))
                                : 0;
                            ?>

                            <div class="clinic-chart-item">

                                <div class="clinic-chart-heading">
                                    <b><?= reportE($clinicName) ?></b>
                                    <span><?= number_format($total) ?> pendaftaran</span>
                                </div>

                                <div class="clinic-chart-track">
                                    <div
                                        class="clinic-chart-bar"
                                        style="width: <?= $width ?>%"
                                    ></div>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </section>

            </div>

            <!-- TABEL LAPORAN -->
            <section class="panel">

                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:15px;">

                    <div>
                        <h2>Riwayat Pendaftaran</h2>

                        <p class="muted">
                            Menampilkan maksimal 100 data terbaru sesuai filter.
                        </p>
                    </div>

                    <div class="report-actions">
                        <a
                            href="laporan.php?<?= reportE($exportParams) ?>"
                            class="report-button"
                        >
                            Ekspor CSV
                        </a>

                        <button
                            type="button"
                            class="report-button secondary"
                            onclick="window.print()"
                        >
                            Cetak Laporan
                        </button>
                    </div>

                </div>

                <div class="table-wrap">

                    <table class="report-table">

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Nomor Antrean</th>
                                <th>Nama Pasien</th>
                                <th>Poliklinik</th>
                                <th>Dokter</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (!empty($reportList)): ?>

                                <?php foreach ($reportList as $index => $item): ?>

                                    <?php
                                    $status = $item->status ?? 'menunggu';

                                    $statusLabel = $statusLabels[$status]
                                        ?? ucfirst($status);

                                    $statusClass = $statusClasses[$status]
                                        ?? 'waiting';

                                    $formattedDate = '-';

                                    if (!empty($item->visit_date)) {
                                        $date = DateTime::createFromFormat(
                                            'Y-m-d',
                                            (string)$item->visit_date
                                        );

                                        if ($date) {
                                            $formattedDate = $date->format('d-m-Y');
                                        }
                                    }
                                    ?>

                                    <tr>
                                        <td><?= $index + 1 ?></td>

                                        <td>
                                            <b><?= reportE($item->queue_number ?? '-') ?></b>
                                        </td>

                                        <td>
                                            <?= reportE($item->patient_name ?? '-') ?>
                                        </td>

                                        <td>
                                            <?= reportE($item->clinic ?? '-') ?>
                                        </td>

                                        <td>
                                            <?= reportE($item->doctor ?? '-') ?>
                                        </td>

                                        <td>
                                            <?= reportE($formattedDate) ?>
                                        </td>

                                        <td>
                                            <span class="status <?= reportE($statusClass) ?>">
                                                <?= reportE($statusLabel) ?>
                                            </span>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="7" class="report-empty">
                                        Belum ada pendaftaran pada periode ini.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </div>

        <?php include '../includes/footer.php'; ?>

    </main>

</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
