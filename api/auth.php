<?php
declare(strict_types=1);

session_start();
require_once dirname(__DIR__) . '/config/database.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'GET' && $action === 'me') {
    if (empty($_SESSION['user'])) {
        jsonResponse(401, ['message' => 'Belum login.']);
    }
    jsonResponse(200, ['user' => $_SESSION['user']]);
}

if ($method === 'POST' && $action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    jsonResponse(200, ['message' => 'Logout berhasil.']);
}

if ($method !== 'POST') {
    jsonResponse(405, ['message' => 'Method tidak diizinkan.']);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}

$pdo = getDB();

if ($action === 'register') {
    $nikOrRm = trim((string)($input['nik_or_rm'] ?? ''));
    $name = trim((string)($input['name'] ?? ''));
    $password = (string)($input['password'] ?? '');

    if (mb_strlen($nikOrRm) < 5 || mb_strlen($name) < 3 || mb_strlen($password) < 6) {
        jsonResponse(400, ['message' => 'NIK/No. RM min 5 karakter, nama min 3, password min 6.']);
    }

    $check = $pdo->prepare('SELECT id FROM users WHERE nik_or_rm = :nik LIMIT 1');
    $check->execute(['nik' => $nikOrRm]);
    if ($check->fetch()) {
        jsonResponse(409, ['message' => 'NIK / No. RM sudah terdaftar.']);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare(
        'INSERT INTO users (nik_or_rm, name, password_hash, role) VALUES (:nik, :name, :hash, "patient")'
    );
    $stmt->execute([
        'nik' => $nikOrRm,
        'name' => $name,
        'hash' => $hash,
    ]);

    $user = [
        'id' => (int)$pdo->lastInsertId(),
        'nik_or_rm' => $nikOrRm,
        'name' => $name,
        'role' => 'patient',
    ];
    $_SESSION['user'] = $user;
    jsonResponse(201, ['message' => 'Registrasi berhasil.', 'user' => $user]);
}

if ($action === 'login') {
    $nikOrRm = trim((string)($input['nik_or_rm'] ?? ''));
    $password = (string)($input['password'] ?? '');

    if ($nikOrRm === '' || $password === '') {
        jsonResponse(400, ['message' => 'NIK/No. RM dan password wajib diisi.']);
    }

    $stmt = $pdo->prepare(
        'SELECT id, nik_or_rm, name, password_hash, role FROM users WHERE nik_or_rm = :nik AND deleted_at IS NULL LIMIT 1'
    );
    $stmt->execute(['nik' => $nikOrRm]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, (string)$row['password_hash'])) {
        jsonResponse(401, ['message' => 'Kredensial tidak valid.']);
    }

    $user = [
        'id' => (int)$row['id'],
        'nik_or_rm' => (string)$row['nik_or_rm'],
        'name' => (string)$row['name'],
        'role' => (string)$row['role'],
    ];
    $_SESSION['user'] = $user;
    jsonResponse(200, ['message' => 'Login berhasil.', 'user' => $user]);
}

jsonResponse(400, ['message' => 'Action tidak dikenal.']);
