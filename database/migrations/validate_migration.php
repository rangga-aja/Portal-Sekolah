<?php
/**
 * Script Validasi Migrasi: MySQL vs PostgreSQL (CLI ONLY)
 * Sistem Informasi SMKS RAKSANA 1 MEDAN
 *
 * Penggunaan:
 *   php database/migrations/validate_migration.php
 *   php database/migrations/validate_migration.php --target=portal_sekolah
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Akses ditolak. Script validasi hanya boleh dijalankan melalui CLI.');
}

define('SKIP_AUTO_DB_CONNECT', true);
require_once __DIR__ . '/../../config/database.php';

$options = getopt('', ['target::']);
$targetDb = $options['target'] ?? (envValue('DB_DATABASE', 'portal_sekolah') ?: 'portal_sekolah');

$mysqlHost = envValue('MYSQL_HOST', '127.0.0.1') ?: '127.0.0.1';
$mysqlPort = (int)(envValue('MYSQL_PORT', '3306') ?: '3306');
$mysqlDb   = envValue('MYSQL_DATABASE', 'db_portal_spp_smasmk') ?: 'db_portal_spp_smasmk';
$mysqlUser = envValue('MYSQL_USERNAME', 'root') ?: 'root';
$mysqlPass = envValue('MYSQL_PASSWORD', '') ?? '';

$pgOwnerUser = envValue('DB_MIGRATION_USERNAME', 'postgres') ?: 'postgres';
$pgOwnerPass = envValue('DB_MIGRATION_PASSWORD', '') ?? '';

$errors = [];

try {
    $mysql = new PDO(
        "mysql:host={$mysqlHost};port={$mysqlPort};dbname={$mysqlDb};charset=utf8mb4",
        $mysqlUser,
        $mysqlPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $pg = createPgsqlConnection([
        'database' => $targetDb,
        'username' => $pgOwnerUser,
        'password' => $pgOwnerPass,
    ]);

    echo "=== VALIDASI MIGRASI MYSQL ($mysqlDb) VS POSTGRESQL ($targetDb) ===\n\n";

    // 1. Perbandingan daftar tabel
    $mysqlTables = $mysql->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    sort($mysqlTables);
    $pgTables = $pg->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);

    echo "1. JUMLAH TABEL: MySQL=" . count($mysqlTables) . " | PostgreSQL=" . count($pgTables) . "\n";
    if ($mysqlTables !== $pgTables) {
        $errors[] = 'Daftar tabel MySQL dan PostgreSQL tidak identik.';
    }

    // 2. Perbandingan jumlah baris & kesesuaian Primary Key setiap tabel
    echo "\n2. PERBANDINGAN JUMLAH BARIS SETIAP TABEL\n";
    echo "| Nama Tabel | MySQL | PostgreSQL | Selisih | Status |\n";
    echo "|------------|-------|------------|---------|--------|\n";

    $totalMy = 0;
    $totalPg = 0;
    foreach ($mysqlTables as $tbl) {
        $cMy = (int)$mysql->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
        $cPg = (int)$pg->query("SELECT COUNT(*) FROM public.\"{$tbl}\"")->fetchColumn();
        $diff = $cPg - $cMy;
        $totalMy += $cMy;
        $totalPg += $cPg;

        // Cek kesesuaian PK jika tabel punya data
        $pkOk = true;
        $pkCol = $pg->query("
            SELECT a.attname
            FROM pg_index i
            JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey)
            WHERE i.indrelid = 'public.\"{$tbl}\"'::regclass AND i.indisprimary
            LIMIT 1
        ")->fetchColumn();

        if ($pkCol && $cMy > 0) {
            $myIds = array_map('intval', $mysql->query("SELECT `{$pkCol}` FROM `{$tbl}` ORDER BY `{$pkCol}` ASC")->fetchAll(PDO::FETCH_COLUMN));
            $pgIds = array_map('intval', $pg->query("SELECT \"{$pkCol}\" FROM public.\"{$tbl}\" ORDER BY \"{$pkCol}\" ASC")->fetchAll(PDO::FETCH_COLUMN));
            if ($myIds !== $pgIds) {
                $pkOk = false;
                $errors[] = "Primary key tabel {$tbl} tidak identik.";
            }
        }

        $status = ($diff === 0 && $pkOk) ? 'MATCH' : 'MISMATCH';
        if ($status !== 'MATCH') {
            $errors[] = "Ketidaksesuaian jumlah/PK pada tabel {$tbl}: MySQL={$cMy}, PG={$cPg}.";
        }
        printf("| %-22s | %5d | %10d | %7d | %-6s |\n", $tbl, $cMy, $cPg, $diff, $status);
    }
    printf("| %-22s | %5d | %10d | %7d | %-6s |\n", '**TOTAL**', $totalMy, $totalPg, $totalPg - $totalMy, ($totalMy === $totalPg ? 'MATCH' : 'FAIL'));

    // 3. Validasi Hash Password Pengguna (byte-for-byte)
    echo "\n3. VALIDASI PASSWORD HASH & ROLE PENGGUNA\n";
    $myUsers = $mysql->query("SELECT id_user, nomor_induk, password, role, foto_profil, status_aktif FROM users ORDER BY id_user")->fetchAll(PDO::FETCH_ASSOC);
    $pgUsers = $pg->query("SELECT id_user, nomor_induk, password, role, foto_profil, status_aktif FROM public.users ORDER BY id_user")->fetchAll(PDO::FETCH_ASSOC);
    $passMatch = 0;
    foreach ($myUsers as $i => $mu) {
        $pu = $pgUsers[$i] ?? null;
        if (
            !$pu ||
            (int)$mu['id_user'] !== (int)$pu['id_user'] ||
            $mu['nomor_induk'] !== $pu['nomor_induk'] ||
            $mu['password'] !== $pu['password'] ||
            $mu['role'] !== $pu['role'] ||
            $mu['foto_profil'] !== $pu['foto_profil'] ||
            ((int)$mu['status_aktif'] === 1) !== ((bool)$pu['status_aktif'])
        ) {
            $errors[] = "Data user id={$mu['id_user']} ({$mu['nomor_induk']}) tidak identik.";
        } else {
            $passMatch++;
        }
    }
    echo "   Password hash, role, foto profil & status_aktif cocok: {$passMatch}/" . count($myUsers) . " akun\n";

    // 4. Validasi Nominal Keuangan SPP & Pembayaran
    echo "\n4. VALIDASI TRANSAKSI KEUANGAN (NUMERIC EXACT)\n";
    $myFin = $mysql->query("
        SELECT COUNT(*) AS cnt,
               COALESCE(SUM(total_tagihan), 0) AS total_all,
               COALESCE(SUM(CASE WHEN status_bayar='Lunas' THEN total_tagihan ELSE 0 END), 0) AS total_lunas,
               COALESCE(SUM(CASE WHEN status_bayar<>'Lunas' THEN total_tagihan ELSE 0 END), 0) AS total_tunggakan
        FROM tagihan_spp
    ")->fetch(PDO::FETCH_ASSOC);
    $pgFin = $pg->query("
        SELECT COUNT(*) AS cnt,
               COALESCE(SUM(total_tagihan), 0)::NUMERIC(14,2) AS total_all,
               COALESCE(SUM(CASE WHEN status_bayar='Lunas' THEN total_tagihan ELSE 0 END), 0)::NUMERIC(14,2) AS total_lunas,
               COALESCE(SUM(CASE WHEN status_bayar<>'Lunas' THEN total_tagihan ELSE 0 END), 0)::NUMERIC(14,2) AS total_tunggakan
        FROM public.tagihan_spp
    ")->fetch(PDO::FETCH_ASSOC);

    $myPay = $mysql->query("SELECT COUNT(*) AS cnt, COUNT(DISTINCT no_kuitansi) AS kwt, COALESCE(SUM(jumlah_bayar), 0) AS total_bayar FROM pembayaran")->fetch(PDO::FETCH_ASSOC);
    $pgPay = $pg->query("SELECT COUNT(*) AS cnt, COUNT(DISTINCT no_kuitansi) AS kwt, COALESCE(SUM(jumlah_bayar), 0)::NUMERIC(14,2) AS total_bayar FROM public.pembayaran")->fetch(PDO::FETCH_ASSOC);

    $finPairs = [
        ['Jumlah Tagihan SPP', (string)$myFin['cnt'], (string)$pgFin['cnt']],
        ['Total Nominal Tagihan', number_format((float)$myFin['total_all'], 2, '.', ''), number_format((float)$pgFin['total_all'], 2, '.', '')],
        ['Total Pembayaran Lunas (Tagihan)', number_format((float)$myFin['total_lunas'], 2, '.', ''), number_format((float)$pgFin['total_lunas'], 2, '.', '')],
        ['Total Tunggakan (Belum Lunas)', number_format((float)$myFin['total_tunggakan'], 2, '.', ''), number_format((float)$pgFin['total_tunggakan'], 2, '.', '')],
        ['Jumlah Kuitansi Pembayaran', (string)$myPay['cnt'], (string)$pgPay['cnt']],
        ['Total Nominal Pembayaran', number_format((float)$myPay['total_bayar'], 2, '.', ''), number_format((float)$pgPay['total_bayar'], 2, '.', '')],
    ];
    foreach ($finPairs as [$lbl, $vMy, $vPg]) {
        $ok = ($vMy === $vPg);
        if (!$ok) {
            $errors[] = "Selisih keuangan pada {$lbl}: MySQL={$vMy}, PG={$vPg}.";
        }
        printf("   %-35s : MySQL=%-14s | PG=%-14s | %s\n", $lbl, $vMy, $vPg, $ok ? 'OK' : 'MISMATCH');
    }

    // 5. Validasi Konsistensi Tanggal & Waktu (Asia/Jakarta)
    echo "\n5. VALIDASI KONSISTENSI TIMESTAMP (Asia/Jakarta)\n";
    $myDates = $mysql->query("SELECT id_pembayaran, DATE_FORMAT(tanggal_bayar, '%Y-%m-%d %H:%i:%s') AS ts FROM pembayaran ORDER BY id_pembayaran")->fetchAll(PDO::FETCH_KEY_PAIR);
    $pgDates = $pg->query("SELECT id_pembayaran, TO_CHAR(tanggal_bayar AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI:SS') AS ts FROM public.pembayaran ORDER BY id_pembayaran")->fetchAll(PDO::FETCH_KEY_PAIR);
    $tsOk = ($myDates === $pgDates);
    if (!$tsOk) {
        $errors[] = 'Timestamp tanggal_bayar pembayaran tidak cocok antara MySQL dan PostgreSQL.';
    }
    echo "   pembayaran.tanggal_bayar (Asia/Jakarta): " . ($tsOk ? 'MATCH (' . count($pgDates) . ' transaksi)' : 'MISMATCH') . "\n";

    // 6. Validasi Sinkronisasi IDENTITY / Sequence
    echo "\n6. VALIDASI SINKRONISASI IDENTITY SEQUENCE\n";
    $seqChecks = $pg->query("
        SELECT c.table_name, c.column_name
        FROM information_schema.columns c
        WHERE c.table_schema = 'public' AND c.is_identity = 'YES'
        ORDER BY c.table_name
    ")->fetchAll(PDO::FETCH_ASSOC);
    $seqOkCount = 0;
    foreach ($seqChecks as $sc) {
        $tbl = $sc['table_name'];
        $col = $sc['column_name'];
        $seqName = $pg->query("SELECT pg_get_serial_sequence('public.\"{$tbl}\"', '{$col}')")->fetchColumn();
        $maxId = $pg->query("SELECT MAX(\"{$col}\") FROM public.\"{$tbl}\"")->fetchColumn();
        $seqState = $pg->query("SELECT last_value, is_called FROM {$seqName}")->fetch(PDO::FETCH_ASSOC);
        if ($maxId !== null && ((int)$seqState['last_value'] < (int)$maxId || !$seqState['is_called'])) {
            $errors[] = "Sequence {$seqName} tidak sinkron (last_value={$seqState['last_value']}, max_id={$maxId}).";
        } else {
            $seqOkCount++;
        }
    }
    echo "   Sequence sinkron: {$seqOkCount}/" . count($seqChecks) . " tabel\n";

    // 7. Validasi Foreign Key & Trigger updated_at
    $fkMy = (int)$mysql->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = '{$mysqlDb}' AND CONSTRAINT_TYPE = 'FOREIGN KEY'")->fetchColumn();
    $fkPg = (int)$pg->query("SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = 'public' AND constraint_type = 'FOREIGN KEY'")->fetchColumn();
    $trgPg = (int)$pg->query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = 'public'")->fetchColumn();
    echo "\n7. VALIDASI STRUKTUR RELASI & TRIGGER\n";
    echo "   Foreign Keys: MySQL={$fkMy} | PostgreSQL={$fkPg}\n";
    if ($fkMy !== $fkPg) {
        $errors[] = "Jumlah Foreign Key berbeda: MySQL={$fkMy}, PG={$fkPg}.";
    }
    echo "   Trigger updated_at aktif di PostgreSQL: {$trgPg} (target: 6)\n";
    if ($trgPg !== 6) {
        $errors[] = "Jumlah trigger updated_at tidak sesuai (ditemukan {$trgPg}, seharusnya 6).";
    }

    // 8. Validasi Keamanan Least-Privilege & RLS
    echo "\n8. VALIDASI KEAMANAN RLS & ROLE LEAST-PRIVILEGE\n";
    $rlsDisabled = $pg->query("
        SELECT c.relname
        FROM pg_class c
        JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind = 'r' AND c.relrowsecurity = FALSE
    ")->fetchAll(PDO::FETCH_COLUMN);
    if (count($rlsDisabled) > 0) {
        $errors[] = 'RLS belum aktif pada tabel: ' . implode(', ', $rlsDisabled);
    }
    echo "   RLS aktif di seluruh 33 tabel public: " . (count($rlsDisabled) === 0 ? 'YES (33/33)' : 'FAIL') . "\n";

    // Uji koneksi role aplikasi `portal_app_backend`
    $appPg = createPgsqlConnection(['database' => $targetDb]);
    $appUserCount = (int)$appPg->query("SELECT COUNT(*) FROM public.users")->fetchColumn();
    echo "   Akses role least-privilege (dengan app.backend_auth): {$appUserCount} users terbaca\n";
    if ($appUserCount !== count($myUsers)) {
        $errors[] = "Role portal_app_backend hanya membaca {$appUserCount} dari " . count($myUsers) . " users.";
    }

    // Uji default-deny: reset app.backend_auth -> harus mengembalikan 0 baris!
    $appPg->exec("SELECT set_config('app.backend_auth', '', false)");
    $blockedCount = (int)$appPg->query("SELECT COUNT(*) FROM public.users")->fetchColumn();
    echo "   Proteksi RLS tanpa konteks backend (default-deny): {$blockedCount} baris terbaca (wajib 0)\n";
    if ($blockedCount !== 0) {
        $errors[] = "RLS default-deny gagal: terbaca {$blockedCount} baris tanpa app.backend_auth!";
    }

    echo "\n===============================================================\n";
    if (count($errors) === 0) {
        echo "STATUS VALIDASI: LULUS 100% (0 SELISIH, 0 GALAT INTEGRITAS)\n";
        exit(0);
    } else {
        echo "STATUS VALIDASI: GAGAL (" . count($errors) . " temuan)\n";
        foreach ($errors as $err) {
            echo "  - {$err}\n";
        }
        exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR VALIDASI] " . $e->getMessage() . "\n");
    exit(1);
}
