
<?php
require_once dirname(__DIR__) . '/includes/admin-auth.php';
require_once dirname(__DIR__) . '/config/database.php';

$pageTitle = 'Kelola Antrean';
$active = 'antrean';
$role = 'admin';
$displayName = $_SESSION['admin_name'] ?? 'Admin';

$appointments = $db->selectCollection('appointments');

// Token keamanan CSRF
if (empty($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

$flash = $_SESSION['admin_queue_flash'] ?? [];
unset($_SESSION['admin_queue_flash']);

$message = is_array($flash) ? ($flash['message'] ?? '') : '';
$messageType = is_array($flash) ? ($flash['type'] ?? '') : '';

// Proses perubahan status antrean
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    !hash_equals($_SESSION['csrf_admin'], $token)
) {
           $message = 'Permintaan tidak valid. Silakan muat ulang halaman.';
        $messageType = 'error';

    } else {
$appointmentId = $_POST['appointment_id'] ?? '';
$newStatus = $_POST['status'] ?? '';

if (is_string($appointmentId)) {
    $appointmentId = trim($appointmentId);
}

if (!is_string($appointmentId) || !is_string($newStatus)) {
    $appointmentId = '';
    $newStatus = '';
}


               $allowedStatuses = [
            'menunggu',
            'diproses',
            'selesai',
            'dibatalkan'
        ];

        // Validasi ObjectId MongoDB
        $objectId = null;

        try {
            $objectId = new MongoDB\BSON\ObjectId($appointmentId);
        } catch (Throwable $e) {
            $objectId = null;
        }

        if (
            $objectId === null ||
            !in_array($newStatus, $allowedStatuses, true)
        ) {
            $message = 'Data perubahan antrean tidak valid.';
            $messageType = 'error';

        } else {

            try {
                $result = $appointments->updateOne(
                    ['_id' => $objectId],
                    [
                        '$set' => [
                            'status' => $newStatus,
                            'updated_at' => new MongoDB\BSON\UTCDateTime()
                        ]
                    ]
                );

                if ($result->getMatchedCount() > 0) {
                    $message = 'Status antrean berhasil diperbarui.';
                    $messageType = 'success';
                } else {
                    $message = 'Data antrean tidak ditemukan.';
                    $messageType = 'error';
                }

            } catch (Throwable $e) {
                error_log('Update antrean error: ' . $e->getMessage());
                $message = 'Gagal memperbarui status antrean.';
                $messageType = 'error';
            }
        }
    }
}

// Pola Post/Redirect/Get mencegah pengiriman ulang saat halaman di-refresh.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['admin_queue_flash'] = [
        'message' => $message,
        'type' => $messageType
    ];

    header('Location: antrean.php');
    exit;
}

// Mengambil data antrean
$queueList = $appointments->find(
    [],
    [
        'sort' => [
            'visit_date' => 1,
            'created_at' => 1
        ]
    ]
)->toArray();

// Menghitung jumlah antrean
$totalQueue = count($queueList);
$waitingCount = 0;
$processingCount = 0;
$completedCount = 0;
$cancelledCount = 0;

foreach ($queueList as $queue) {
    $status = $queue->status ?? 'menunggu';

    if ($status === 'menunggu') {
        $waitingCount++;
    } elseif ($status === 'diproses') {
        $processingCount++;
    } elseif ($status === 'selesai') {
        $completedCount++;
    } elseif ($status === 'dibatalkan') {
        $cancelledCount++;
    }
}

// Fungsi keamanan output
function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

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
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Kelola Antrean | SehatPlus</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .queue-summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .queue-summary-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #edf0f6;
            box-shadow: var(--shadow);
        }

        .queue-summary-card h3 {
            font-size: 12px;
            color: var(--muted);
            margin: 0 0 10px;
        }

        .queue-summary-card .number {
            font-size: 26px;
            font-weight: 800;
            color: var(--navy);
        }

        .queue-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        .queue-table th,
        .queue-table td {
            padding: 14px 12px;
            border-bottom: 1px solid var(--line);
            text-align: left;
            vertical-align: middle;
        }

        .queue-table th {
            color: var(--muted);
            font-size: 11px;
            background: #f8faff;
        }

        .queue-table td {
            font-size: 12px;
        }

        /* Nomor antrean khusus tabel admin */
        .queue-table .queue-number-text {
            display: inline-block;
            background: transparent;
            color: var(--blue);
            font-weight: 800;
            font-size: 13px;
            padding: 0;
            margin: 0;
            border-radius: 0;
            min-height: 0;
            width: auto;
            height: auto;
        }

        /* Tampilan status */
        .queue-table .status {
            display: inline-block;
            font-size: 10px;
            padding: 6px 9px;
            border-radius: 20px;
            font-weight: 700;
            white-space: nowrap;
        }

        .queue-table .status.waiting {
            background: #fff4dc;
            color: #a66b00;
        }

        .queue-table .status.serving {
            background: #e2efff;
            color: #1763c9;
        }

        .queue-table .status.done {
            background: #e2f7ec;
            color: #18865c;
        }

        .queue-table .status.cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        /* Form perubahan status */
        .status-form {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .status-form select {
            min-width: 110px;
            padding: 9px;
            border: 1px solid #cbd7e8;
            border-radius: 8px;
            background: white;
            font-size: 11px;
            outline: none;
        }

        .status-form select:focus {
            border-color: var(--blue);
        }

        .status-form button {
            padding: 9px 12px;
            border: 0;
            border-radius: 8px;
            background: var(--blue);
            color: white;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }

        .status-form button:hover {
            background: #104fae;
        }

        /* Notifikasi */
        .alert-message {
            padding: 13px 16px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 13px;
            font-weight: 600;
        }

        .alert-message.success {
            background: #e2f7ec;
            color: #18865c;
        }

        .alert-message.error {
            background: #fee2e2;
            color: #991b1b;
        }

        .empty-table {
            text-align: center;
            padding: 35px;
            color: var(--muted);
        }

        @media (max-width: 900px) {
            .queue-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {
            .queue-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .queue-summary-card {
                padding: 14px;
            }
        }
    </style>
</head>

<body>

<div class="app-layout">

    <!-- SIDEBAR ADMIN -->
    <?php require dirname(__DIR__) . '/includes/sidebar-admin.php'; ?>

    <!-- KONTEN UTAMA -->
    <main class="main-area">

        <!-- HEADER -->
        <?php require dirname(__DIR__) . '/includes/header.php'; ?>

        <div class="page-content">

            <!-- JUDUL HALAMAN -->
            <div class="page-title">

                <div class="title-icon">▤</div>

                <div>
                    <h1>Kelola Antrean</h1>
                    <p class="muted">
                        Kelola pendaftaran dan status antrean pasien.
                    </p>
                </div>

            </div>

            <!-- NOTIFIKASI -->
            <?php if ($message !== ''): ?>

                <div class="alert-message <?= e($messageType) ?>">
                    <?= e($message) ?>
                </div>

            <?php endif; ?>

            <!-- RINGKASAN ANTREAN -->
            <div class="queue-summary">

                <div class="queue-summary-card">
                    <h3>Total Antrean</h3>
                    <div class="number"><?= $totalQueue ?></div>
                </div>

                <div class="queue-summary-card">
                    <h3>Menunggu</h3>
                    <div class="number"><?= $waitingCount ?></div>
                </div>

                <div class="queue-summary-card">
                    <h3>Diproses</h3>
                    <div class="number"><?= $processingCount ?></div>
                </div>

                <div class="queue-summary-card">
                    <h3>Selesai</h3>
                    <div class="number"><?= $completedCount ?></div>
                </div>

            </div>

            <!-- DAFTAR ANTREAN -->
            <div class="panel">

                <h2>Daftar Antrean Pasien</h2>

                <p class="muted">
                    Ubah status antrean sesuai perkembangan pelayanan pasien.
                </p>

                <div class="table-wrap">

                    <table class="queue-table">

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Nomor Antrean</th>
                                <th>Nama Pasien</th>
                                <th>No. Rekam Medis</th>
                                <th>Poliklinik</th>
                                <th>Dokter</th>
                                <th>Tanggal Kunjungan</th>
                                <th>Status</th>
                                <th>Ubah Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (!empty($queueList)): ?>

                            <?php foreach ($queueList as $index => $queue): ?>

                                <?php
                                $currentStatus = $queue->status ?? 'menunggu';

                                $statusLabel = $statusLabels[$currentStatus]
                                    ?? ucfirst($currentStatus);

                                $statusClass = $statusClasses[$currentStatus]
                                    ?? 'waiting';

                                $visitDate = '-';

                                if (!empty($queue->visit_date)) {
                                    $date = DateTime::createFromFormat(
                                        'Y-m-d',
                                        (string) $queue->visit_date
                                    );

                                    if ($date) {
                                        $visitDate = $date->format('d-m-Y');
                                    }
                                }
                                ?>

                                <tr>

                                    <td><?= $index + 1 ?></td>

                                    <td>
                                        <span class="queue-number-text">
                                            <?= e($queue->queue_number ?? '-') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($queue->patient_name ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= e($queue->medical_record_number ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= e($queue->clinic ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= e($queue->doctor ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= e($visitDate) ?>
                                    </td>

                                    <td>
                                        <span class="status <?= e($statusClass) ?>">
                                            <?= e($statusLabel) ?>
                                        </span>
                                    </td>

                                    <td>

                                        <form method="POST" class="status-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_admin']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="appointment_id"
                                                value="<?= e((string) $queue->_id) ?>"
                                            >

                                            <select name="status" required>

                                                <?php foreach ($statusLabels as $value => $label): ?>

                                                    <option
                                                        value="<?= e($value) ?>"
                                                        <?= $currentStatus === $value ? 'selected' : '' ?>
                                                    >
                                                        <?= e($label) ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                            <button type="submit">
                                                Simpan
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="9" class="empty-table">
                                    Belum ada data antrean pasien.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

        <!-- FOOTER -->
        <?php require dirname(__DIR__) . '/includes/footer.php'; ?>

    </main>

</div>

</body>
</html>
