
<?php
require_once dirname(__DIR__) . '/includes/admin-auth.php';
require_once dirname(__DIR__) . '/config/database.php';

$pageTitle = 'Data Dokter';
$active = 'dokter';
$role = 'admin';
$displayName = $_SESSION['admin_name'] ?? 'Admin';

$doctors = $db->selectCollection('doctors');

if (empty($_SESSION['doctor_csrf'])) {
    $_SESSION['doctor_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['doctor_csrf'];
$message = $_SESSION['doctor_message'] ?? '';
$error = $_SESSION['doctor_error'] ?? '';

unset($_SESSION['doctor_message'], $_SESSION['doctor_error']);

function doctorE($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function doctorRedirect() {
    header('Location: dokter.php');
    exit;
}

function doctorValidId($id) {
    return is_string($id) && preg_match('/^[a-f0-9]{24}$/i', $id);
}

function doctorValidateInput($data) {
    $name = trim($data['name']);
    $specialization = trim($data['specialization']);
    $clinic = trim($data['clinic']);
    $phone = trim($data['phone']);
    $email = strtolower(trim($data['email']));
    $schedule = trim($data['schedule']);

    if (strlen($schedule) > 100) {
        throw new Exception('Jadwal praktik terlalu panjang.');
    }

    if (
        $name === '' ||
        $specialization === '' ||
        $clinic === '' ||
        $phone === '' ||
        $email === ''
    ) {
        throw new Exception('Semua kolom wajib diisi.');
    }

    if (
        strlen($name) > 100 ||
        strlen($specialization) > 100 ||
        strlen($phone) > 20 ||
        strlen($email) > 150
    ) {
        throw new Exception('Salah satu kolom melebihi batas karakter.');
    }

    $allowedClinics = [
        'Poliklinik Umum',
        'Poliklinik Gigi'
    ];

    if (!in_array($clinic, $allowedClinics, true)) {
        throw new Exception('Pilihan klinik tidak valid.');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Format email tidak valid.');
    }

    return [
        'name' => $name,
        'specialization' => $specialization,
        'clinic' => $clinic,
        'phone' => $phone,
        'email' => $email,
        'schedule' => $schedule
    ];
}

// PROSES CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrf, $submittedToken)
    ) {
        $_SESSION['doctor_error'] =
            'Permintaan tidak valid. Silakan coba kembali.';
        doctorRedirect();
    }

    try {
        $action = $_POST['action'] ?? '';

        if (!is_string($action)) {
            throw new Exception('Aksi tidak valid.');
        }

        // TAMBAH DOKTER
        if ($action === 'create') {

            $rawData = [];

            foreach (
                ['name', 'specialization', 'clinic', 'phone', 'email', 'schedule']
                as $field
            ) {
                $rawData[$field] = $_POST[$field] ?? '';

                if (!is_string($rawData[$field])) {
                    throw new Exception('Format data tidak valid.');
                }
            }

            $data = doctorValidateInput($rawData);

            $existing = $doctors->countDocuments([
                'email' => $data['email'],
                'is_deleted' => ['$ne' => true]
            ]);

            if ($existing > 0) {
                throw new Exception('Email dokter sudah digunakan.');
            }

            $doctors->insertOne([
                'name' => $data['name'],
                'specialization' => $data['specialization'],
                'clinic' => $data['clinic'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'schedule' => $data['schedule'],
                'status' => 'aktif',
                'is_deleted' => false,
                'deleted_at' => null,
                'created_at' => new MongoDB\BSON\UTCDateTime()
            ]);

            $_SESSION['doctor_message'] =
                'Dokter berhasil ditambahkan.';

            doctorRedirect();
        }

        // EDIT DOKTER
        elseif ($action === 'update') {

            $id = $_POST['id'] ?? '';

            if (!doctorValidId($id)) {
                throw new Exception('ID dokter tidak valid.');
            }

            $rawData = [];

            foreach (
                ['name', 'specialization', 'clinic', 'phone', 'email', 'schedule']
                as $field
            ) {
                $rawData[$field] = $_POST[$field] ?? '';

                if (!is_string($rawData[$field])) {
                    throw new Exception('Format data tidak valid.');
                }
            }

            $data = doctorValidateInput($rawData);
            $objectId = new MongoDB\BSON\ObjectId($id);

            $existing = $doctors->findOne([
                'email' => $data['email'],
                '_id' => ['$ne' => $objectId],
                'is_deleted' => ['$ne' => true]
            ]);

            if ($existing) {
                throw new Exception('Email sudah digunakan dokter lain.');
            }

            $result = $doctors->updateOne(
                [
                    '_id' => $objectId,
                    'is_deleted' => ['$ne' => true]
                ],
                [
                    '$set' => [
                        'name' => $data['name'],
                        'specialization' => $data['specialization'],
                        'clinic' => $data['clinic'],
                        'phone' => $data['phone'],
                        'email' => $data['email'],
                        'schedule' => $data['schedule']
                    ]
                ]
            );

            if ($result->getMatchedCount() === 0) {
                throw new Exception('Data dokter tidak ditemukan.');
            }

            $_SESSION['doctor_message'] =
                'Data dokter berhasil diperbarui.';

            doctorRedirect();
        }

        // UBAH STATUS DOKTER
        elseif ($action === 'toggle') {

            $id = $_POST['id'] ?? '';

            if (!doctorValidId($id)) {
                throw new Exception('ID dokter tidak valid.');
            }

            $objectId = new MongoDB\BSON\ObjectId($id);

            $doctor = $doctors->findOne([
                '_id' => $objectId,
                'is_deleted' => ['$ne' => true]
            ]);

            if (!$doctor) {
                throw new Exception('Dokter tidak ditemukan.');
            }

            $currentStatus = $doctor->status ?? 'aktif';

            if (!in_array($currentStatus, ['aktif', 'nonaktif'], true)) {
                throw new Exception('Status dokter tidak valid.');
            }

            $newStatus = $currentStatus === 'aktif'
                ? 'nonaktif'
                : 'aktif';

            $doctors->updateOne(
                [
                    '_id' => $objectId,
                    'is_deleted' => ['$ne' => true]
                ],
                [
                    '$set' => [
                        'status' => $newStatus
                    ]
                ]
            );

            $_SESSION['doctor_message'] =
                'Status dokter berhasil diubah.';

            doctorRedirect();
        }

        // HAPUS DOKTER DENGAN SOFT DELETE
        elseif ($action === 'delete') {

            $id = $_POST['id'] ?? '';

            if (!doctorValidId($id)) {
                throw new Exception('ID dokter tidak valid.');
            }

            $objectId = new MongoDB\BSON\ObjectId($id);

            $result = $doctors->updateOne(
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

            if ($result->getMatchedCount() === 0) {
                throw new Exception(
                    'Data dokter tidak ditemukan atau sudah dihapus.'
                );
            }

            $_SESSION['doctor_message'] =
                'Dokter berhasil dihapus (soft delete).';

            doctorRedirect();
        }

        // PULIHKAN DOKTER
        elseif ($action === 'restore') {

            $id = $_POST['id'] ?? '';

            if (!doctorValidId($id)) {
                throw new Exception('ID dokter tidak valid.');
            }

            $filter = [
                '_id' => new MongoDB\BSON\ObjectId($id),
                'is_deleted' => true
            ];

            $deleted = $doctors->findOne($filter);

            if (!$deleted) {
                throw new Exception('Data dokter terhapus tidak ditemukan.');
            }

            // Cegah email ganda
            $sameEmail = $doctors->countDocuments([
                'email' => $deleted->email,
                'is_deleted' => ['$ne' => true]
            ]);

            if ($sameEmail > 0) {
                throw new Exception('Email sudah dipakai dokter lain.');
            }

            $doctors->updateOne($filter, [
                '$set' => ['is_deleted' => false, 'deleted_at' => null]
            ]);

            $_SESSION['doctor_message'] = 'Dokter berhasil dipulihkan.';

            doctorRedirect();
        }

        else {
            throw new Exception('Aksi tidak dikenal.');
        }

    } catch (Throwable $e) {

        error_log('SehatPlus dokter error: ' . $e->getMessage());

        $_SESSION['doctor_error'] =
            $e instanceof Exception
                ? $e->getMessage()
                : 'Terjadi kesalahan database. Silakan coba kembali.';

        doctorRedirect();
    }
}

// PENCARIAN DAN PAGINATION
$searchInput = $_GET['search'] ?? '';

$search = is_string($searchInput)
    ? trim($searchInput)
    : '';

$search = substr($search, 0, 100);

$limit = 10;

$pageInput = $_GET['page'] ?? '1';

$page = (
    is_string($pageInput) &&
    ctype_digit($pageInput)
)
    ? max(1, (int)$pageInput)
    : 1;

$filter = [
    'is_deleted' => ['$ne' => true]
];

if ($search !== '') {
    $regex = new MongoDB\BSON\Regex(
        preg_quote($search),
        'i'
    );

    $filter = [
        '$and' => [
            ['is_deleted' => ['$ne' => true]],
            [
                '$or' => [
                    ['name' => $regex],
                    ['specialization' => $regex],
                    ['clinic' => $regex],
                    ['phone' => $regex],
                    ['email' => $regex]
                ]
            ]
        ]
    ];
}

$totalDoctors = $doctors->countDocuments([
    'is_deleted' => ['$ne' => true]
]);

$filteredDoctors = $doctors->countDocuments($filter);

$totalPages = max(
    1,
    (int)ceil($filteredDoctors / $limit)
);

$page = min($page, $totalPages);
$skip = ($page - 1) * $limit;

$doctorList = $doctors->find(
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

// MODE EDIT
$editDoctor = null;

if (isset($_GET['edit']) && is_string($_GET['edit'])) {

    $editId = $_GET['edit'];

    if (doctorValidId($editId)) {
        $editDoctor = $doctors->findOne([
            '_id' => new MongoDB\BSON\ObjectId($editId),
            'is_deleted' => ['$ne' => true]
        ]);
    }
}

$deletedList = $doctors->find(
    ['is_deleted' => true],
    ['sort' => ['deleted_at' => -1]]
)->toArray();

$activeDoctors = $doctors->countDocuments([
    'status' => 'aktif',
    'is_deleted' => ['$ne' => true]
]);

$startNumber = $skip + 1;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Dokter | SehatPlus</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .doctor-summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-bottom: 22px;
        }

        .doctor-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #edf0f6;
            box-shadow: var(--shadow);
        }

        .doctor-card h3 {
            font-size: 12px;
            color: var(--muted);
            margin: 0 0 10px;
        }

        .doctor-card .number {
            font-size: 26px;
            font-weight: 800;
            color: var(--navy);
        }

        .doctor-form {
            margin-bottom: 22px;
        }

        .doctor-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin: 20px 0;
        }

        .doctor-form-grid input,
        .doctor-form-grid select {
            width: 100%;
        }

        .doctor-search {
            display: flex;
            gap: 10px;
            margin: 20px 0;
            max-width: 650px;
        }

        .doctor-search input {
            flex: 1;
            min-width: 0;
            height: 42px;
            padding: 0 14px;
            border: 1px solid #cbd7e8;
            border-radius: 9px;
        }

        .doctor-search button,
        .doctor-button {
            border: 0;
            border-radius: 8px;
            padding: 10px 15px;
            background: var(--blue);
            color: white;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .doctor-table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        .doctor-table th,
        .doctor-table td {
            padding: 14px 12px;
            border-bottom: 1px solid var(--line);
            text-align: left;
            font-size: 12px;
            vertical-align: middle;
        }

        .doctor-table th {
            background: #f8faff;
            color: var(--muted);
            white-space: nowrap;
        }

        .doctor-name {
            font-weight: 700;
            color: var(--navy);
        }

        .doctor-status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .status-active {
            background: #dcfce7;
            color: #15803d;
        }

        .status-inactive {
            background: #fee2e2;
            color: #b91c1c;
        }

        .doctor-actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .doctor-actions form {
            display: inline;
        }

        .doctor-actions button,
        .doctor-actions a {
            padding: 7px 10px;
            border: 0;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .edit-button {
            background: #e0ecff;
            color: #1755a5;
        }

        .toggle-button {
            background: #fff1d6;
            color: #986000;
        }

        .delete-button {
            background: #fee2e2;
            color: #b91c1c;
        }

        .doctor-alert {
            padding: 13px 16px;
            margin-bottom: 18px;
            border-radius: 9px;
            font-size: 13px;
        }

        .doctor-success {
            background: #dcfce7;
            color: #166534;
        }

        .doctor-error {
            background: #fee2e2;
            color: #991b1b;
        }

        .doctor-empty {
            text-align: center !important;
            padding: 30px !important;
            color: var(--muted);
        }

        .doctor-pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .doctor-pagination a,
        .doctor-pagination span {
            display: inline-flex;
            min-width: 34px;
            height: 34px;
            justify-content: center;
            align-items: center;
            padding: 0 10px;
            border: 1px solid #dce4ef;
            border-radius: 7px;
            color: var(--blue);
            text-decoration: none;
            font-size: 12px;
        }

        .doctor-pagination .current {
            background: var(--blue);
            color: white;
        }

        .cancel-button {
            display: inline-block;
            margin-left: 10px;
            color: var(--muted);
            font-size: 12px;
            text-decoration: none;
        }

        @media (max-width: 650px) {
            .doctor-summary,
            .doctor-form-grid {
                grid-template-columns: 1fr;
            }

            .doctor-search {
                flex-wrap: wrap;
            }

            .doctor-search input {
                flex-basis: 100%;
            }
        }
    </style>
</head>

<body class="app-page">

<div class="app-layout">

    <?php require dirname(__DIR__) . '/includes/sidebar-admin.php'; ?>

    <main class="main-area">

        <?php require dirname(__DIR__) . '/includes/header.php'; ?>

        <div class="page-content">

            <div class="page-title">
                <span class="title-icon">&#128104;&#8205;&#9877;</span>
                <div>
                    <h1>Data Dokter</h1>
                    <p class="muted">
                        Kelola informasi dokter dan layanan poliklinik.
                    </p>
                </div>
            </div>

            <?php if ($message !== ''): ?>
                <div class="doctor-alert doctor-success">
                    <?= doctorE($message) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="doctor-alert doctor-error">
                    <?= doctorE($error) ?>
                </div>
            <?php endif; ?>

            <div class="doctor-summary">

                <div class="doctor-card">
                    <h3>Total Dokter</h3>
                    <div class="number">
                        <?= number_format($totalDoctors, 0, ',', '.') ?>
                    </div>
                </div>

                <div class="doctor-card">
                    <h3>Dokter Aktif</h3>
                    <div class="number">
                        <?= number_format($activeDoctors, 0, ',', '.') ?>
                    </div>
                </div>

            </div>

            <!-- FORM TAMBAH / EDIT -->
            <div class="panel doctor-form">

                <h2>
                    <?= $editDoctor ? 'Edit Data Dokter' : 'Tambah Dokter Baru' ?>
                </h2>

                <p class="muted">
                    Isi informasi dokter dengan lengkap.
                </p>

                <form method="POST">

                    <input type="hidden" name="csrf_token"
                        value="<?= doctorE($csrf) ?>">

                    <input type="hidden" name="action"
                        value="<?= $editDoctor ? 'update' : 'create' ?>">

                    <?php if ($editDoctor): ?>
                        <input type="hidden" name="id"
                            value="<?= doctorE((string)$editDoctor->_id) ?>">
                    <?php endif; ?>

                    <div class="doctor-form-grid">

                        <div>
                            <label for="name">Nama Dokter</label>
                            <input
                                type="text"
                                id="name"
                                name="name"
                                maxlength="100"
                                required
                                value="<?= doctorE($editDoctor->name ?? '') ?>"
                                placeholder="Contoh: dr. Andi Pratama"
                            >
                        </div>

                        <div>
                            <label for="specialization">Spesialisasi</label>
                            <input
                                type="text"
                                id="specialization"
                                name="specialization"
                                maxlength="100"
                                required
                                value="<?= doctorE($editDoctor->specialization ?? '') ?>"
                                placeholder="Contoh: Dokter Umum"
                            >
                        </div>

                        <div>
                            <label for="clinic">Poliklinik</label>
                            <select id="clinic" name="clinic" required>
                                <option value="">Pilih Poliklinik</option>

                                <?php
                                $clinics = [
                                    'Poliklinik Umum',
                                    'Poliklinik Gigi'
                                ];
                                ?>

                                <?php foreach ($clinics as $clinicOption): ?>
                                    <option
                                        value="<?= doctorE($clinicOption) ?>"
                                        <?= ($editDoctor->clinic ?? '') === $clinicOption ? 'selected' : '' ?>
                                    >
                                        <?= doctorE($clinicOption) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div>
                            <label for="phone">Nomor Telepon</label>
                            <input
                                type="tel"
                                id="phone"
                                name="phone"
                                maxlength="20"
                                required
                                value="<?= doctorE($editDoctor->phone ?? '') ?>"
                                placeholder="08xxxxxxxxxx"
                            >
                        </div>

                        <div>
                            <label for="email">Email Dokter</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                maxlength="150"
                                required
                                value="<?= doctorE($editDoctor->email ?? '') ?>"
                                placeholder="dokter@email.com"
                            >
                        </div>

                        <div>
                            <label for="schedule">Jadwal Praktik</label>
                            <input
                                type="text"
                                id="schedule"
                                name="schedule"
                                maxlength="100"
                                value="<?= doctorE($editDoctor->schedule ?? '') ?>"
                                placeholder="Senin-Jumat, 08.00-12.00"
                            >
                        </div>

                    </div>

                    <button type="submit" class="doctor-button">
                        <?= $editDoctor ? 'Simpan Perubahan' : 'Tambah Dokter' ?>
                    </button>

                    <?php if ($editDoctor): ?>
                        <a href="dokter.php" class="cancel-button">
                            Batal Edit
                        </a>
                    <?php endif; ?>

                </form>

            </div>

            <!-- DAFTAR DOKTER -->
            <div class="panel">

                <h2>Daftar Dokter</h2>

                <p class="muted">
                    Daftar dokter yang belum dihapus dari sistem SehatPlus.
                </p>

                <form method="GET" class="doctor-search">

                    <input
                        type="text"
                        name="search"
                        placeholder="Cari nama, spesialisasi, poliklinik, email..."
                        value="<?= doctorE($search) ?>"
                    >

                    <button type="submit">Cari</button>

                    <?php if ($search !== ''): ?>
                        <a href="dokter.php" class="doctor-button">
                            Reset
                        </a>
                    <?php endif; ?>

                </form>

                <p class="muted" style="font-size:12px;margin-bottom:15px;">
                    Menampilkan <?= count($doctorList) ?>
                    dari <?= $filteredDoctors ?> dokter.
                </p>

                <div class="table-wrap">

                    <table class="doctor-table">

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Nama Dokter</th>
                                <th>Spesialisasi</th>
                                <th>Poliklinik</th>
                                <th>Telepon</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (!empty($doctorList)): ?>

                            <?php foreach ($doctorList as $index => $doctor): ?>

                                <tr>

                                    <td>
                                        <?= $startNumber + $index ?>
                                    </td>

                                    <td>
                                        <span class="doctor-name">
                                            <?= doctorE($doctor->name ?? '-') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= doctorE($doctor->specialization ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= doctorE($doctor->clinic ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= doctorE($doctor->phone ?? '-') ?>
                                    </td>

                                    <td>
                                        <?= doctorE($doctor->email ?? '-') ?>
                                    </td>

                                    <td>
                                        <?php
                                        $isActive = ($doctor->status ?? 'aktif') === 'aktif';
                                        ?>

                                        <span class="doctor-status <?= $isActive ? 'status-active' : 'status-inactive' ?>">
                                            <?= $isActive ? 'Aktif' : 'Nonaktif' ?>
                                        </span>
                                    </td>

                                    <td>

                                        <div class="doctor-actions">

                                            <a
                                                href="dokter.php?edit=<?= doctorE((string)$doctor->_id) ?>"
                                                class="edit-button"
                                            >
                                                Edit
                                            </a>

                                            <form method="POST">

                                                <input type="hidden"
                                                    name="csrf_token"
                                                    value="<?= doctorE($csrf) ?>">

                                                <input type="hidden"
                                                    name="action"
                                                    value="toggle">

                                                <input type="hidden"
                                                    name="id"
                                                    value="<?= doctorE((string)$doctor->_id) ?>">

                                                <button type="submit"
                                                    class="toggle-button">
                                                    <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                                </button>

                                            </form>

                                            <form method="POST"
                                                onsubmit="return confirm('Yakin ingin menghapus dokter ini?')">

                                                <input type="hidden"
                                                    name="csrf_token"
                                                    value="<?= doctorE($csrf) ?>">

                                                <input type="hidden"
                                                    name="action"
                                                    value="delete">

                                                <input type="hidden"
                                                    name="id"
                                                    value="<?= doctorE((string)$doctor->_id) ?>">

                                                <button type="submit"
                                                    class="delete-button">
                                                    Hapus
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="8" class="doctor-empty">
                                    <?php if ($search !== ''): ?>
                                        Dokter dengan kata kunci
                                        "<?= doctorE($search) ?>"
                                        tidak ditemukan.
                                    <?php else: ?>
                                        Belum ada dokter terdaftar.
                                        Silakan tambahkan dokter terlebih dahulu.
                                    <?php endif; ?>
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PAGINATION -->
                <?php if ($totalPages > 1): ?>

                    <div class="doctor-pagination">

                        <span>
                            Halaman <?= $page ?> dari <?= $totalPages ?>
                        </span>

                        <div style="display:flex;gap:6px;">

                            <?php if ($page > 1): ?>
                                <a href="?search=<?= urlencode($search) ?>&page=<?= $page - 1 ?>">
                                    &laquo;
                                </a>
                            <?php endif; ?>

                            <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            ?>

                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                <?php if ($i === $page): ?>
                                    <span class="current"><?= $i ?></span>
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
                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

            <!-- DOKTER TERHAPUS -->
            <div class="panel">
                <h2>Dokter Terhapus</h2>

                <?php if (empty($deletedList)): ?>
                    <p class="muted">Belum ada dokter yang dihapus.</p>
                <?php endif; ?>

                <?php foreach ($deletedList as $item): ?>
                    <div class="doctor-actions" style="margin-bottom:10px;">
                        <span>
                            <?= doctorE($item->name ?? '-') ?>
                            (<?= doctorE($item->specialization ?? '-') ?>)
                        </span>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= doctorE($csrf) ?>">
                            <input type="hidden" name="action" value="restore">
                            <input type="hidden" name="id" value="<?= doctorE((string)$item->_id) ?>">
                            <button type="submit">Pulihkan</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>

        </div>

        <?php require dirname(__DIR__) . '/includes/footer.php'; ?>

    </main>

</div>

<script src="../assets/js/script.js"></script>

</body>
</html>
