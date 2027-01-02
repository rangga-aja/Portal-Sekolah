<?php
/**
 * Konfigurasi Koneksi Database Terpusat (PDO PostgreSQL - Lokal & Siap Supabase)
 * Sistem Informasi Akademik & Pembayaran SPP - SMKS RAKSANA 1 MEDAN
 */

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Muat variabel environment dari berkas .env tanpa menimpa env sistem/container.
 */
function loadProjectEnv(string $envPath): void {
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));
        if ($key === '') {
            continue;
        }
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }
        if (getenv($key) === false) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
        }
    }
}

function envValue(string $key, ?string $default = null): ?string {
    $val = getenv($key);
    if ($val === false) {
        return $default;
    }
    return $val;
}

loadProjectEnv(__DIR__ . '/../.env');

$APP_TIMEZONE = envValue('APP_TIMEZONE', 'Asia/Jakarta') ?: 'Asia/Jakarta';
date_default_timezone_set($APP_TIMEZONE);

require_once __DIR__ . '/school.php';
require_once __DIR__ . '/auth.php';

/**
 * Buat koneksi PDO PostgreSQL yang kompatibel dengan PostgreSQL lokal
 * maupun Supabase PostgreSQL (Direct Connection & Connection Pooler).
 */
function createPgsqlConnection(array $overrides = []): PDO {
    if (!extension_loaded('pdo_pgsql')) {
        throw new RuntimeException('Ekstensi PHP pdo_pgsql belum aktif. Aktifkan extension=pdo_pgsql pada php.ini dan restart Apache.');
    }

    $host = $overrides['host'] ?? (envValue('DB_HOST', '127.0.0.1') ?: '127.0.0.1');
    $port = (int)($overrides['port'] ?? (envValue('DB_PORT', '5432') ?: '5432'));
    $dbName = $overrides['database'] ?? (envValue('DB_DATABASE', 'portal_sekolah') ?: 'portal_sekolah');
    $user = $overrides['username'] ?? (envValue('DB_USERNAME', 'portal_app_backend') ?: 'portal_app_backend');
    $pass = $overrides['password'] ?? (envValue('DB_PASSWORD', '') ?? '');
    $sslMode = $overrides['sslmode'] ?? (envValue('DB_SSLMODE', 'prefer') ?: 'prefer');
    $schema = preg_replace('/[^a-zA-Z0-9_]/', '', $overrides['schema'] ?? (envValue('DB_SCHEMA', 'public') ?: 'public'));
    if ($schema === '') {
        $schema = 'public';
    }
    $timezone = $overrides['timezone'] ?? (envValue('APP_TIMEZONE', 'Asia/Jakarta') ?: 'Asia/Jakarta');
    $poolerMode = strtolower((string)($overrides['pooler_mode'] ?? (envValue('DB_POOLER_MODE', 'direct') ?: 'direct')));

    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
        $host,
        $port,
        $dbName,
        $sslMode
    );

    // Pass the CA explicitly because Apache and libpq can use different environments.
    $ca = envValue('PGSSLROOTCERT', '');
    if ($ca && in_array($sslMode, ['verify-ca', 'verify-full'], true)) {
        if (!is_readable($ca) || strpbrk($ca, ";'\r\n") !== false) {
            throw new RuntimeException('Sertifikat CA PostgreSQL tidak dapat dibaca.');
        }
        $dsn .= ";sslrootcert='" . str_replace('\\', '/', $ca) . "'";
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => ($poolerMode === 'transaction'),
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ];

    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET TIME ZONE " . $pdo->quote($timezone));
    $pdo->exec("SET search_path TO " . $schema);
    // Konteks autentikasi server-side untuk RLS policy role least-privilege portal_app_backend
    $pdo->exec("SELECT set_config('app.backend_auth', 'portal_php_session', false)");

    return $pdo;
}

/**
 * Helper binding parameter PDO PostgreSQL yang aman untuk boolean, int, null, dan string.
 * Mencegah galat PostgreSQL ketika PHP false dikonversi ke string kosong oleh execute([...]).
 */
function dbBindAndExecute(PDOStatement $stmt, array $params = []): PDOStatement {
    foreach (array_values($params) as $idx => $val) {
        $pos = $idx + 1;
        if ($val === null) {
            $stmt->bindValue($pos, null, PDO::PARAM_NULL);
        } elseif (is_bool($val)) {
            $stmt->bindValue($pos, $val, PDO::PARAM_BOOL);
        } elseif (is_int($val)) {
            $stmt->bindValue($pos, $val, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($pos, (string)$val, PDO::PARAM_STR);
        }
    }
    $stmt->execute();
    return $stmt;
}

function dbFetchOne(PDO $conn, string $sql, array $params = []): ?array {
    $stmt = $conn->prepare($sql);
    dbBindAndExecute($stmt, $params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row !== false ? $row : null;
}

function dbFetchAll(PDO $conn, string $sql, array $params = []): array {
    $stmt = $conn->prepare($sql);
    dbBindAndExecute($stmt, $params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function dbExecute(PDO $conn, string $sql, array $params = []): PDOStatement {
    $stmt = $conn->prepare($sql);
    return dbBindAndExecute($stmt, $params);
}

/**
 * Normalisasi boolean native PostgreSQL (true/false) menjadi 1/0 dalam payload data JSON
 * agar tetap 100% kompatibel dengan filter & kontrol form frontend yang sudah ada.
 */
function normalizePgPayload($value) {
    if (is_bool($value)) {
        return $value ? 1 : 0;
    }
    if (is_array($value)) {
        foreach ($value as $k => $v) {
            $value[$k] = normalizePgPayload($v);
        }
    }
    return $value;
}

if (!defined('SKIP_AUTO_DB_CONNECT')) {
    try {
        $pdo = createPgsqlConnection();
        $conn = $pdo;
    } catch (Throwable $e) {
        http_response_code(500);
        $isDebug = strtolower((string)envValue('APP_ENV', 'local')) === 'local';
        $detail = $isDebug ? '<br><small>' . htmlspecialchars($e->getMessage()) . '</small>' : '';
        die("Koneksi database PostgreSQL gagal. Pastikan layanan PostgreSQL lokal aktif dan konfigurasi <b>.env</b> sudah sesuai." . $detail);
    }
}

function getBaseUrl(): string {
    if (empty($_SERVER['HTTP_HOST'])) {
        return rtrim((string)(envValue('APP_URL', 'http://localhost/portal-sekolah') ?: 'http://localhost/portal-sekolah'), '/');
    }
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

function rupiah($angka): string {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function jsonResponse(bool $status, string $message, $data = []): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'  => $status,
        'message' => $message,
        'data'    => normalizePgPayload($data),
    ]);
    exit;
}
