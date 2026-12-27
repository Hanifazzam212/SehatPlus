<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

loadEnv(dirname(__DIR__) . '/.env');

$lat = filter_var($_ENV['CLINIC_LAT'] ?? '-7.8664', FILTER_VALIDATE_FLOAT);
$lon = filter_var($_ENV['CLINIC_LON'] ?? '111.4696', FILTER_VALIDATE_FLOAT);

if ($lat === false || $lon === false) {
    $lat = -7.8664;
    $lon = 111.4696;
}

$url = sprintf(
    'https://api.open-meteo.com/v1/forecast?latitude=%s&longitude=%s&current=temperature_2m,weather_code',
    urlencode((string)$lat),
    urlencode((string)$lon)
);

$context = stream_context_create([
    'http' => [
        'timeout' => 8,
        'header' => "Accept: application/json\r\n",
    ],
]);

$raw = @file_get_contents($url, false, $context);
if ($raw === false) {
    jsonResponse(502, ['message' => 'Gagal mengambil data cuaca dari layanan eksternal.']);
}

$decoded = json_decode($raw, true);
if (!is_array($decoded) || !isset($decoded['current'])) {
    jsonResponse(502, ['message' => 'Format respons cuaca eksternal tidak valid.']);
}

jsonResponse(200, [
    'source' => 'Open-Meteo',
    'coordinates' => ['latitude' => $lat, 'longitude' => $lon],
    'current' => $decoded['current'],
]);
