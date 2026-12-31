
<?php
require_once dirname(__DIR__) . '/includes/admin-auth.php';
require_once dirname(__DIR__) . '/config/database.php';

$pageTitle = 'Data Pasien';
$active = 'pasien';
$role = 'admin';
$displayName = $_SESSION['admin_name'] ?? 'Admin';

$patients = $db->selectCollection('patients');

// Token CSRF untuk tindakan Soft Delete.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Proses Soft Delete pasien menggunakan HTTP POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'soft_delete') {
    $token = $_POST['csrf_token'] ?? '';
    $patientId = $_POST['patient_id'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('Permintaan tidak valid. Silakan muat ulang halaman.');
    }

    try {
        if (!is_string($patientId) || !preg_match('/^[a-f0-9]{24}$/i', $patientId)) {
            throw new InvalidArgumentException('ID pasien tidak valid.');
        }

        $objectId = new MongoDB\BSON\ObjectId($patientId);
        $result = $patients->updateOne(
            [
                '_id' => $objectId,
                'is_deleted' => ['$ne' => true]
            ],
            [
                '$set' => [
                    'is_deleted' => true,
                    'deleted_at' => new MongoDB\BSON\UTCDateTime(),
                    'status' => 'nonaktif'
                ]
            ]
        );

        $redirectSearch = $_POST['search'] ?? '';
        $redirectSearch = is_string($redirectSearch) ? $redirectSearch : '';
        $redirect = 'pasien.php?deleted=' . ($result->getModifiedCount() === 1 ? '1' : '0');
        if ($redirectSearch !== '') {
            $redirect .= '&search=' . urlencode($redirectSearch);
        }

        header('Location: ' . $redirect);
        exit;
    } catch (Throwable $exception) {
        error_log('SehatPlus patient soft delete error: ' . $exception->getMessage());
        http_response_code(400);
        exit('Data pasien gagal diperbarui. Silakan kembali dan coba lagi.');
    }
}

// Pengaturan pencarian
$searchInput = $_GET['search'] ?? '';

$search = is_string($searchInput)
    ? trim($searchInput)
    : '';

// Batasi panjang kata kunci pencarian
if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}

// Pengaturan pagination
$limit = 10;

$pageInput = $_GET['page'] ?? '1';

$page = (
    is_string($pageInput) &&
    ctype_digit($pageInput)
)
    ? max(1, (int) $pageInput)
    : 1;

// Filter pencarian MongoDB
$filter = ['is_deleted' => ['$ne' => true]];

if ($search !== '') {
    $regex = new MongoDB\BSON\Regex(
        preg_quote($search),
        'i'
    );

    $filter = [
        'is_deleted' => ['$ne' => true],
        '$or' => [
            ['name' => $regex],
            ['nik' => $regex],
            ['email' => $regex],
            ['phone' => $regex],
            ['medical_record_number' => $regex]
        ]
    ];
}

// Menghitung jumlah seluruh pasien
$totalPatients = $patients->countDocuments(['is_deleted' => ['$ne' => true]]);

// Menghitung jumlah hasil pencarian
$filteredPatients = $patients->countDocuments($filter);

// Menghitung jumlah halaman
$totalPages = max(1, (int) ceil($filteredPatients / $limit));

// Memastikan halaman tidak melebihi batas
$page = min($page, $totalPages);

$skip = ($page - 1) * $limit;

// Mengambil data pasien
$patientList = $patients->find(
    $filter,
    [
        'sort' => [
            'created_at' => -1,
            '_id' => -1
        ],
        'skip' => $skip,
        'limit' => $limit
    ]
)->toArray();

// Fungsi keamanan output
function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Format tanggal pendaftaran
function formatTanggal($value) {
    if (!$value) {
        return '-';
    }

    try {
        if ($value instanceof MongoDB\BSON\UTCDateTime) {
            $date = $value->toDateTime();
        } elseif ($value instanceof DateTimeInterface) {
            $date = DateTime::createFromInterface($value);
        } else {
            return '-';
        }

        $date->setTimezone(
            new DateTimeZone('Asia/Jakarta')
        );

        return $date->format('d-m-Y H:i');

    } catch (Throwable $e) {
        return '-';
    }
}

// Nomor awal tabel
$startNumber = $skip + 1;
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Pasien | SehatPlus</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .patient-summary {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .patient-summary-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #edf0f6;
            box-shadow: var(--shadow);
        }

        .patient-summary-card h3 {
            font-size: 12px;
            color: var(--muted);
            margin: 0 0 10px;
        }

        .patient-summary-card .number {
            font-size: 26px;
            font-weight: 800;
            color: var(--navy);
        }

        .patient-search {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            max-width: 600px;
        }

        .patient-search input {
            flex: 1;
            min-width: 0;
            height: 42px;
            border: 1px solid #cbd7e8;
            border-radius: 9px;
            padding: 0 14px;
            outline: none;
            background: white;
            font-size: 12px;
        }

        .patient-search input:focus {
            border-color: var(--blue);
            box-shadow: 0 0 0 3px #1763d11a;
        }

        .patient-search button {
            border: 0;
            background: var(--blue);
            color: white;
            padding: 0 18px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .patient-search button:hover {
            background: #104fae;
        }

        .patient-search .reset-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 14px;
            border: 1px solid #b7c9e3;
            border-radius: 9px;
            color: var(--blue);
            background: white;
            font-size: 12px;
            font-weight: 700;
        }

        .patient-table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        .patient-table th,
        .patient-table td {
            padding: 14px 12px;
            border-bottom: 1px solid var(--line);
            text-align: left;
            vertical-align: middle;
        }

        .patient-table th {
            background: #f8faff;
            color: var(--muted);
            font-size: 11px;
            white-space: nowrap;
        }

        .patient-table td {
            font-size: 12px;
        }

        .patient-name {
            font-weight: 700;
            color: var(--navy);
        }

        .patient-mrn {
            color: var(--blue);
            font-weight: 700;
            white-space: nowrap;
        }

        .patient-email {
            color: var(--muted);
        }

        .patient-count-info {
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 15px;
        }

        .patient-empty {
            text-align: center;
            padding: 35px;
            color: var(--muted);
        }

        .patient-pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .pagination-info {
            font-size: 12px;
            color: var(--muted);
        }

        .pagination-links {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .pagination-links a,
        .pagination-links span {
            min-width: 34px;
            height: 34px;
            display: inline-flex;
            justify-content: center;
            align-items: center;
            padding: 0 10px;
            border-radius: 7px;
            border: 1px solid #dce4ef;
            background: white;
            color: var(--blue);
            font-size: 12px;
            font-weight: 700;
        }

        .pagination-links a:hover,
        .pagination-links .current {
            background: var(--blue);
            border-color: var(--blue);
            color: white;
        }

        .pagination-links .disabled {
            color: #aab5c4;
            background: #f5f7fa;
        }

        @media (max-width: 650px) {
            .patient-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .patient-summary-card {
                padding: 14px;
            }

            .patient-search {
                flex-wrap: wrap;
            }

            .patient-search input {
                flex-basis: 100%;
            }

            .patient-search button {
                height: 40px;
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

                <div class="title-icon">♟</div>

                <div>
                    <h1>Data Pasien</h1>
                    <p class="muted">
                        Kelola dan lihat informasi seluruh pasien terdaftar.
                    </p>
                </div>

            </div>

            <!-- RINGKASAN PASIEN -->
            <div class="patient-summary">

                <div class="patient-summary-card">
                    <h3>Total Pasien Terdaftar</h3>

                    <div class="number">
                        <?= number_format($totalPatients, 0, ',', '.') ?>
                    </div>
                </div>

                <div class="patient-summary-card">
                    <h3>Hasil Pencarian</h3>

                    <div class="number">
                        <?= number_format($filteredPatients, 0, ',', '.') ?>
                    </div>
                </div>

            </div>

            <!-- PANEL DATA PASIEN -->
            <div class="panel">

                <h2>Daftar Pasien</h2>

                <p class="muted">
                    Informasi pasien aktif yang telah melakukan pendaftaran melalui SehatPlus.
                </p>

                <?php if (isset($_GET['deleted'])): ?>
                    <p class="muted" style="margin:10px 0;color:<?= $_GET['deleted'] === '1' ? '#16803c' : '#b42318' ?>;">
                        <?= $_GET['deleted'] === '1' ? 'Pasien berhasil dihapus dari daftar aktif.' : 'Pasien tidak ditemukan atau sudah dihapus.' ?>
                    </p>
                <?php endif; ?>

                <!-- FORM PENCARIAN -->
                <form method="GET" class="patient-search">

                    <input
                        type="text"
                        name="search"
                        placeholder="Cari nama, NIK, email, telepon, atau nomor rekam medis..."
                        value="<?= e($search) ?>"
                    >

                    <button type="submit">
                        Cari
                    </button>

                    <?php if ($search !== ''): ?>

                        <a href="pasien.php" class="reset-button">
                            Reset
                        </a>

                    <?php endif; ?>

                </form>

                <div class="patient-count-info">

                    Menampilkan
                    <strong><?= count($patientList) ?></strong>
                    dari
                    <strong><?= $filteredPatients ?></strong>
                    pasien yang ditemukan.

                </div>

                <!-- TABEL DATA PASIEN -->
                <div class="table-wrap">

                    <table class="patient-table">

                        <thead>

                            <tr>
                                <th>No.</th>
                                <th>Nama Pasien</th>
                                <th>Nomor Rekam Medis</th>
                                <th>NIK</th>
                                <th>Email</th>
                                <th>No. Telepon</th>
                                <th>Tanggal Daftar</th>
                                <th>Aksi</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if (!empty($patientList)): ?>

                            <?php foreach ($patientList as $index => $patient): ?>

                                <tr>

                                    <td>
                                        <?= $startNumber + $index ?>
                                    </td>

                                    <td>
                                        <span class="patient-name">
                                            <?= e($patient->name ?? '-') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="patient-mrn">
                                            <?= e($patient->medical_record_number ?? '-') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($patient->nik ?? '-') ?>
                                    </td>

                                    <td>
                                        <span class="patient-email">
                                            <?= e($patient->email ?? '-') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e($patient->phone ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= e(formatTanggal($patient->created_at ?? null)) ?>
                                    </td>

                                    <td>
                                        <form method="POST" onsubmit="return confirm('Yakin ingin menghapus pasien ini dari daftar aktif? Data tetap tersimpan di database.');">
                                            <input type="hidden" name="action" value="soft_delete">
                                            <input type="hidden" name="patient_id" value="<?= e((string) $patient->_id) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="search" value="<?= e($search) ?>">
                                            <button type="submit" style="border:0;border-radius:7px;padding:8px 12px;background:#dc3545;color:white;font-size:11px;font-weight:700;cursor:pointer;">
                                                Hapus
                                            </button>
                                        </form>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="8" class="patient-empty">

                                    <?php if ($search !== ''): ?>

                                        Tidak ditemukan pasien dengan kata kunci
                                        "<?= e($search) ?>".

                                    <?php else: ?>

                                        Belum ada data pasien yang terdaftar.

                                    <?php endif; ?>

                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PAGINATION -->
                <?php if ($totalPages > 1): ?>

                    <div class="patient-pagination">

                        <div class="pagination-info">
                            Halaman <?= $page ?> dari <?= $totalPages ?>
                        </div>

                        <div class="pagination-links">

                            <?php if ($page > 1): ?>

                                <a href="?search=<?= urlencode($search) ?>&page=<?= $page - 1 ?>">
                                    &laquo;
                                </a>

                            <?php else: ?>

                                <span class="disabled">&laquo;</span>

                            <?php endif; ?>

                            <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            ?>

                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                <?php if ($i === $page): ?>

                                    <span class="current">
                                        <?= $i ?>
                                    </span>

                                <?php else: ?>

                                    <a href="?search=<?= urlencode($search) ?>&page=<?= $i ?>">
                                        <?= $i ?>
                                    </a>

                                <?php endif; ?>

                            <?php endfor; ?>

                            <?php if ($page < $totalPages): ?>

                                <a href="?search=<?= urlencode($search) ?>&page=<?= $page + 1 ?>">
                                    &raquo;
                                </a>

                            <?php else: ?>

                                <span class="disabled">&raquo;</span>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

        </div>

        <!-- FOOTER -->
        <?php require dirname(__DIR__) . '/includes/footer.php'; ?>

    </main>

</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
