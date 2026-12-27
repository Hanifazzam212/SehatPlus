<?php
declare(strict_types=1);

session_start();
require_once dirname(__DIR__) . '/config/database.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = getDB();

if ($method === 'GET') {
    $stmt = $pdo->query(
        'SELECT id, name, polyclinic, schedule_day, quota
         FROM doctors
         WHERE deleted_at IS NULL
         ORDER BY polyclinic ASC, name ASC'
    );
    jsonResponse(200, ['data' => $stmt->fetchAll()]);
}

if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'admin') {
    jsonResponse(403, ['message' => 'Akses khusus admin klinik.']);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}

if ($method === 'POST') {
    $name = trim((string)($input['name'] ?? ''));
    $polyclinic = trim((string)($input['polyclinic'] ?? ''));
    $scheduleDay = trim((string)($input['schedule_day'] ?? ''));
    $quota = filter_var($input['quota'] ?? 0, FILTER_VALIDATE_INT);

    if (mb_strlen($name) < 3 || mb_strlen($polyclinic) < 3 || $scheduleDay === '' || $quota === false || $quota < 1) {
        jsonResponse(400, ['message' => 'Nama dokter, poli, jadwal, dan kuota (>= 1) wajib valid.']);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO doctors (name, polyclinic, schedule_day, quota)
         VALUES (:name, :polyclinic, :schedule_day, :quota)'
    );
    $stmt->execute([
        'name' => $name,
        'polyclinic' => $polyclinic,
        'schedule_day' => $scheduleDay,
        'quota' => $quota,
    ]);

    jsonResponse(201, ['message' => 'Jadwal dokter ditambahkan.', 'id' => (int)$pdo->lastInsertId()]);
}

$id = filter_var($_GET['id'] ?? ($input['id'] ?? 0), FILTER_VALIDATE_INT);
if ($id === false || $id < 1) {
    jsonResponse(400, ['message' => 'ID dokter tidak valid.']);
}

if ($method === 'PUT') {
    $stmt = $pdo->prepare('SELECT * FROM doctors WHERE id = :id AND deleted_at IS NULL LIMIT 1');
    $stmt->execute(['id' => $id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        jsonResponse(404, ['message' => 'Dokter tidak ditemukan.']);
    }

    $name = trim((string)($input['name'] ?? $existing['name']));
    $polyclinic = trim((string)($input['polyclinic'] ?? $existing['polyclinic']));
    $scheduleDay = trim((string)($input['schedule_day'] ?? $existing['schedule_day']));
    $quota = array_key_exists('quota', $input)
        ? filter_var($input['quota'], FILTER_VALIDATE_INT)
        : (int)$existing['quota'];

    if (mb_strlen($name) < 3 || mb_strlen($polyclinic) < 3 || $scheduleDay === '' || $quota === false || $quota < 1) {
        jsonResponse(400, ['message' => 'Data pembaruan dokter tidak valid.']);
    }

    $update = $pdo->prepare(
        'UPDATE doctors
         SET name = :name, polyclinic = :polyclinic, schedule_day = :schedule_day, quota = :quota
         WHERE id = :id'
    );
    $update->execute([
        'name' => $name,
        'polyclinic' => $polyclinic,
        'schedule_day' => $scheduleDay,
        'quota' => $quota,
        'id' => $id,
    ]);

    jsonResponse(200, ['message' => 'Jadwal dokter diperbarui.']);
}

if ($method === 'DELETE') {
    $stmt = $pdo->prepare(
        'UPDATE doctors SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL'
    );
    $stmt->execute(['id' => $id]);
    if ($stmt->rowCount() === 0) {
        jsonResponse(404, ['message' => 'Dokter tidak ditemukan atau sudah diarsipkan.']);
    }
    jsonResponse(200, ['message' => 'Dokter diarsipkan (soft delete).']);
}

jsonResponse(405, ['message' => 'Method tidak diizinkan.']);
