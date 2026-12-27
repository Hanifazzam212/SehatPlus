<?php
declare(strict_types=1);

session_start();
require_once dirname(__DIR__) . '/config/database.php';

if (empty($_SESSION['user'])) {
    jsonResponse(401, ['message' => 'Silakan login terlebih dahulu.']);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$user = $_SESSION['user'];
$isAdmin = (($user['role'] ?? '') === 'admin');
$pdo = getDB();

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}

if ($method === 'GET') {
    $archived = (($_GET['archived'] ?? '0') === '1') && $isAdmin;
    $where = $archived ? 'WHERE r.deleted_at IS NOT NULL' : 'WHERE r.deleted_at IS NULL';
    $params = [];

    if (!$isAdmin) {
        $where .= ' AND r.user_id = :user_id';
        $params['user_id'] = (int)$user['id'];
    }

    $sql = "SELECT r.id, r.user_id, r.doctor_id, r.visit_date, r.service_name,
                   r.queue_number, r.status, r.deleted_at, r.created_at,
                   u.name AS patient_name, u.nik_or_rm,
                   d.name AS doctor_name, d.polyclinic
            FROM registrations r
            JOIN users u ON u.id = r.user_id
            JOIN doctors d ON d.id = r.doctor_id
            {$where}
            ORDER BY r.visit_date DESC, r.queue_number ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Ringkasan statistik untuk dashboard & mockup SehatPlus
    $summary = [
        'total' => count($rows),
        'waiting' => 0,
        'called' => 0,
        'done' => 0,
        'current_queue' => null,
    ];
    foreach ($rows as $row) {
        $st = (string)$row['status'];
        if (isset($summary[$st])) {
            $summary[$st]++;
        }
        if ($st === 'called' && $summary['current_queue'] === null) {
            $summary['current_queue'] = (int)$row['queue_number'];
        }
    }

    jsonResponse(200, ['data' => $rows, 'summary' => $summary]);
}

if ($method === 'POST') {
    $doctorId = filter_var($input['doctor_id'] ?? 0, FILTER_VALIDATE_INT);
    $visitDate = trim((string)($input['visit_date'] ?? ''));
    $serviceName = trim((string)($input['service_name'] ?? ''));

    $dateValid = (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $visitDate);
    if ($doctorId === false || $doctorId < 1 || !$dateValid || mb_strlen($serviceName) < 3) {
        jsonResponse(400, ['message' => 'Dokter, tanggal (YYYY-MM-DD), dan layanan wajib valid.']);
    }

    $docStmt = $pdo->prepare('SELECT id, quota FROM doctors WHERE id = :id AND deleted_at IS NULL LIMIT 1');
    $docStmt->execute(['id' => $doctorId]);
    $doctor = $docStmt->fetch();
    if (!$doctor) {
        jsonResponse(404, ['message' => 'Jadwal dokter tidak ditemukan.']);
    }

    $qStmt = $pdo->prepare(
        'SELECT COALESCE(MAX(queue_number), 0) AS max_q
         FROM registrations
         WHERE doctor_id = :doctor_id AND visit_date = :visit_date AND deleted_at IS NULL'
    );
    $qStmt->execute(['doctor_id' => $doctorId, 'visit_date' => $visitDate]);
    $nextQueue = (int)$qStmt->fetchColumn() + 1;

    if ($nextQueue > (int)$doctor['quota']) {
        jsonResponse(409, ['message' => 'Kuota antrean pada tanggal tersebut sudah penuh.']);
    }

    $ins = $pdo->prepare(
        'INSERT INTO registrations (user_id, doctor_id, visit_date, service_name, queue_number)
         VALUES (:user_id, :doctor_id, :visit_date, :service_name, :queue_number)'
    );
    $ins->execute([
        'user_id' => (int)$user['id'],
        'doctor_id' => $doctorId,
        'visit_date' => $visitDate,
        'service_name' => $serviceName,
        'queue_number' => $nextQueue,
    ]);

    jsonResponse(201, [
        'message' => 'Pendaftaran berhasil.',
        'id' => (int)$pdo->lastInsertId(),
        'queue_number' => $nextQueue,
    ]);
}

$id = filter_var($_GET['id'] ?? ($input['id'] ?? 0), FILTER_VALIDATE_INT);
if ($id === false || $id < 1) {
    jsonResponse(400, ['message' => 'ID pendaftaran tidak valid.']);
}

if ($method === 'PUT') {
    $stmt = $pdo->prepare('SELECT * FROM registrations WHERE id = :id AND deleted_at IS NULL LIMIT 1');
    $stmt->execute(['id' => $id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        jsonResponse(404, ['message' => 'Data pendaftaran tidak ditemukan.']);
    }
    if (!$isAdmin && (int)$existing['user_id'] !== (int)$user['id']) {
        jsonResponse(403, ['message' => 'Tidak berhak mengubah data ini.']);
    }

    $visitDate = trim((string)($input['visit_date'] ?? $existing['visit_date']));
    $serviceName = trim((string)($input['service_name'] ?? $existing['service_name']));
    $allowedStatus = ['waiting', 'called', 'done'];
    $status = (string)$existing['status'];

    if ($isAdmin && isset($input['status']) && in_array($input['status'], $allowedStatus, true)) {
        $status = (string)$input['status'];
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $visitDate) || mb_strlen($serviceName) < 3) {
        jsonResponse(400, ['message' => 'Tanggal atau layanan tidak valid.']);
    }

    $upd = $pdo->prepare(
        'UPDATE registrations
         SET visit_date = :visit_date, service_name = :service_name, status = :status
         WHERE id = :id'
    );
    $upd->execute([
        'visit_date' => $visitDate,
        'service_name' => $serviceName,
        'status' => $status,
        'id' => $id,
    ]);

    jsonResponse(200, ['message' => 'Data pendaftaran diperbarui.']);
}

if ($method === 'PATCH') {
    if (!$isAdmin) {
        jsonResponse(403, ['message' => 'Akses khusus admin untuk memulihkan arsip.']);
    }
    $stmt = $pdo->prepare(
        'UPDATE registrations SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL'
    );
    $stmt->execute(['id' => $id]);
    if ($stmt->rowCount() === 0) {
        jsonResponse(404, ['message' => 'Data arsip tidak ditemukan.']);
    }
    jsonResponse(200, ['message' => 'Data pendaftaran dipulihkan.']);
}

if ($method === 'DELETE') {
    $stmt = $pdo->prepare('SELECT user_id FROM registrations WHERE id = :id AND deleted_at IS NULL LIMIT 1');
    $stmt->execute(['id' => $id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        jsonResponse(404, ['message' => 'Data tidak ditemukan atau sudah diarsipkan.']);
    }
    if (!$isAdmin && (int)$existing['user_id'] !== (int)$user['id']) {
        jsonResponse(403, ['message' => 'Tidak berhak membatalkan pendaftaran ini.']);
    }

    // Soft delete: tidak menghapus baris dari database
    $del = $pdo->prepare('UPDATE registrations SET deleted_at = NOW() WHERE id = :id');
    $del->execute(['id' => $id]);

    jsonResponse(200, ['message' => 'Pendaftaran dipindahkan ke arsip (soft delete).']);
}

jsonResponse(405, ['message' => 'Method tidak diizinkan.']);
