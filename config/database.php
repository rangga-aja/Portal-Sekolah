<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/school.php';
require_once __DIR__ . '/auth.php';

$DB_HOST = getenv('DB_HOST') ?: 'localhost';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
$DB_NAME = getenv('DB_NAME') ?: 'db_portal_spp_smasmk';
$DB_PORT = (int)(getenv('DB_PORT') ?: 3306);
$DB_SOCKET = getenv('DB_SOCKET') ?: (getenv('CLOUD_SQL_CONNECTION_NAME') ? '/cloudsql/' . getenv('CLOUD_SQL_CONNECTION_NAME') : '');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    if ($DB_SOCKET !== '') {
        $conn = new mysqli(null, $DB_USER, $DB_PASS, $DB_NAME, null, $DB_SOCKET);
    } else {
        $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME, $DB_PORT);
    }
    $conn->set_charset('utf8mb4');
} catch (Exception $e) {
    http_response_code(500);
    die("Koneksi database gagal: " . $e->getMessage() . "<br>Pastikan file <b>database/db_portal_spp_smasmk.sql</b> sudah diimpor ke database.");
}

function getBaseUrl() {
    $isHttps = (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $protocol = $isHttps ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];
    $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    if (substr($scriptDir, -4) === '/api') {
        $scriptDir = substr($scriptDir, 0, -4);
    }
    return $protocol . $host . $scriptDir;
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function jsonResponse($status, $message, $data = []) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}
?>
