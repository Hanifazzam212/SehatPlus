
<?php
header('Content-Type: application/json; charset=utf-8');

$path = $_GET['path'] ?? '';

if (
    !is_string($path) ||
    !preg_match(
        '/^(provinces|regencies\/[0-9.]+|districts\/[0-9.]+|villages\/[0-9.]+)$/',
        $path
    )
) {
    http_response_code(400);
    echo json_encode(['error' => 'Endpoint tidak valid.']);
    exit;
}

$url = 'https://wilayah.id/api/' . $path . '.json';

$response = false;
$status = 0;
$error = '';

if (function_exists('curl_init')) {
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 SehatPlus/1.0',
        CURLOPT_HTTPHEADER => [
            'Accept: application/json'
        ]
    ]);

    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    curl_close($ch);
}

if ($response === false) {
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 25,
            'ignore_errors' => true,
            'header' =>
                "User-Agent: Mozilla/5.0 SehatPlus/1.0\r\n" .
                "Accept: application/json\r\n"
        ]
    ]);

    $response = @file_get_contents($url, false, $context);

    if (isset($http_response_header[0])) {
        preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches);
        $status = isset($matches[1]) ? (int) $matches[1] : 0;
    }
}

$data = is_string($response)
    ? json_decode($response, true)
    : null;

if (
    $response === false ||
    $status < 200 ||
    $status >= 300 ||
    !is_array($data) ||
    !isset($data['data']) ||
    !is_array($data['data'])
) {
    http_response_code(502);

    echo json_encode([
        'error' => 'Gagal mengambil data wilayah.',
        'http_status' => $status,
        'detail' => $error
    ]);

    exit;
}

echo json_encode($data, JSON_UNESCAPED_UNICODE);
