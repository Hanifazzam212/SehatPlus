
<?php

require_once dirname(__DIR__) . '/config/session.php';

// Pastikan hanya admin yang sudah login bisa mengakses halaman.
if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin' ||
    empty($_SESSION['admin_id'])
) {
    header('Location: login.php');
    exit;
}
