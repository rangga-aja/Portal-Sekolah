<?php
/**
 * Script Migrasi Data: MySQL/MariaDB -> PostgreSQL (CLI ONLY)
 * Sistem Informasi SMKS RAKSANA 1 MEDAN
 *
 * Penggunaan:
 *   php database/migrations/migrate_mysql_to_postgresql.php
 *   php database/migrations/migrate_mysql_to_postgresql.php --target=portal_sekolah_test --reset
 *
 * Catatan Keamanan:
 * - Hanya dapat dijalankan melalui CLI (ditolak bila diakses melalui browser).
 * - Tidak mengubah atau menghapus data apa pun di database MySQL sumber.
 * - Tidak menambahkan data dummy.
 * - Mempertahankan seluruh ID asli, hash password, nominal keuangan, dan referensi upload.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Akses ditolak. Script migrasi hanya boleh dijalankan melalui CLI.');
}

define('SKIP_AUTO_DB_CONNECT', true);
require_once __DIR__ . '/../../config/database.php';

$options = getopt('', ['target::', 'reset']);
$targetDb = $options['target'] ?? (envValue('DB_DATABASE', 'portal_sekolah') ?: 'portal_sekolah');
$doReset = array_key_exists('reset', $options);

// Daftar 33 tabel dalam urutan topologis foreign key (induk -> anak)
$orderedTables = [
    // Level 0
    'users',
    'kelas',
    'tahun_ajaran',
    'mata_pelajaran',
    'pengumuman',
    // Level 1
    'semester',
    'super_admin',
    'admin_tu',
    'guru',
    'wali_kelas',
    'siswa',
    'notifikasi',
    // Level 2
    'riwayat_kelas_siswa',
    'penugasan_guru',
    'penugasan_wali_kelas',
    'tagihan_spp',
    'notifikasi_pengingat',
    'catatan_siswa',
    'prestasi_siswa',
    'pelanggaran_siswa',
    'rapor',
    // Level 3
    'pembayaran',
    'jadwal_pelajaran',
    'sesi_absensi',
    'kategori_penilaian',
    'nilai_siswa',
    'tugas',
    'materi_pembelajaran',
    'detail_rapor',
    // Level 4
    'detail_absensi',
    'jurnal_mengajar',
    'pengumpulan_tugas',
    // Level 5
    'riwayat_absensi',
];

// Kolom virtual MySQL yang diganti partial unique index di PostgreSQL
$skipColumns = [
    'penugasan_wali_kelas' => ['active_kelas_guard', 'active_guru_guard'],
];

// Kolom TINYINT(1) MySQL yang dikonversi ke BOOLEAN native PostgreSQL
$booleanColumns = [
    'users'                => ['status_aktif'],
    'guru'                 => ['status_aktif'],
    'tahun_ajaran'         => ['status_aktif'],
    'semester'             => ['status_aktif'],
    'mata_pelajaran'       => ['status_aktif'],
    'penugasan_guru'       => ['status_aktif'],
    'penugasan_wali_kelas' => ['status_aktif'],
    'jadwal_pelajaran'     => ['status_aktif'],
    'tugas'                => ['status_aktif'],
    'pengumpulan_tugas'    => ['publikasi_nilai'],
    'materi_pembelajaran'  => ['status_aktif'],
    'notifikasi'           => ['dibaca'],
    'notifikasi_pengingat' => ['dibaca'],
];

$mysqlHost = envValue('MYSQL_HOST', '127.0.0.1') ?: '127.0.0.1';
$mysqlPort = (int)(envValue('MYSQL_PORT', '3306') ?: '3306');
$mysqlDb   = envValue('MYSQL_DATABASE', 'db_portal_spp_smasmk') ?: 'db_portal_spp_smasmk';
$mysqlUser = envValue('MYSQL_USERNAME', 'root') ?: 'root';
$mysqlPass = envValue('MYSQL_PASSWORD', '') ?? '';

$pgUser = envValue('DB_MIGRATION_USERNAME', envValue('DB_USERNAME', 'postgres')) ?: 'postgres';
$pgPass = envValue('DB_MIGRATION_PASSWORD', envValue('DB_PASSWORD', '')) ?? '';

echo "=== MIGRASI MYSQL ($mysqlDb) -> POSTGRESQL ($targetDb) ===\n";

try {
    $mysql = new PDO(
        "mysql:host={$mysqlHost};port={$mysqlPort};dbname={$mysqlDb};charset=utf8mb4",
        $mysqlUser,
        $mysqlPass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $pg = createPgsqlConnection([
        'database' => $targetDb,
        'username' => $pgUser,
        'password' => $pgPass,
    ]);

    // Verifikasi seluruh tabel MySQL tercakup di daftar migrasi
    $mysqlTables = $mysql->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_diff($mysqlTables, $orderedTables);
    if (count($missing) > 0) {
        throw new RuntimeException('Terdapat tabel MySQL yang belum terdaftar pada urutan migrasi: ' . implode(', ', $missing));
    }

    $pg->beginTransaction();

    if ($doReset) {
        echo "Mode --reset aktif: mengosongkan tabel target PostgreSQL ($targetDb) sebelum migrasi...\n";
        $reverseTables = array_reverse($orderedTables);
        foreach ($reverseTables as $tbl) {
            $pg->exec("DELETE FROM public.\"{$tbl}\"");
        }
    } else {
        // Cegah migrasi ganda pada target yang sudah terisi tanpa --reset
        $existingUsers = (int)$pg->query("SELECT COUNT(*) FROM public.users")->fetchColumn();
        if ($existingUsers > 0) {
            throw new RuntimeException("Database target '$targetDb' sudah berisi data ($existingUsers users). Jalankan dengan --reset jika ingin mengulang migrasi pada database target ini.");
        }
    }

    $totalMigrated = 0;

    foreach ($orderedTables as $table) {
        $rows = $mysql->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        $count = count($rows);

        if ($count === 0) {
            printf("  %-26s : %4d baris (kosong)\n", $table, 0);
            continue;
        }

        $excluded = $skipColumns[$table] ?? [];
        $boolCols = $booleanColumns[$table] ?? [];
        $cols = array_values(array_diff(array_keys($rows[0]), $excluded));

        $colList = implode(', ', array_map(fn($c) => '"' . $c . '"', $cols));
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $insertSql = "INSERT INTO public.\"{$table}\" ({$colList}) VALUES ({$placeholders})";
        $stmt = $pg->prepare($insertSql);

        foreach ($rows as $row) {
            foreach ($cols as $idx => $col) {
                $pos = $idx + 1;
                $val = $row[$col];
                if ($val === null) {
                    $stmt->bindValue($pos, null, PDO::PARAM_NULL);
                } elseif (in_array($col, $boolCols, true)) {
                    $stmt->bindValue($pos, ((int)$val) === 1, PDO::PARAM_BOOL);
                } else {
                    $stmt->bindValue($pos, $val);
                }
            }
            $stmt->execute();
        }

        $totalMigrated += $count;
        printf("  %-26s : %4d baris berhasil dipindahkan\n", $table, $count);
    }

    // Sinkronisasi seluruh IDENTITY / SEQUENCE PostgreSQL dengan MAX(id)
    $seqSql = file_get_contents(__DIR__ . '/../postgresql/04_sequences.sql');
    if ($seqSql === false) {
        throw new RuntimeException('File database/postgresql/04_sequences.sql tidak ditemukan.');
    }
    $pg->exec($seqSql);
    echo "Sinkronisasi seluruh PostgreSQL IDENTITY/sequence selesai.\n";

    $pg->commit();
    echo "=== MIGRASI SELESAI: " . count($orderedTables) . " tabel, {$totalMigrated} total baris ===\n";
    exit(0);
} catch (Throwable $e) {
    if (isset($pg) && $pg instanceof PDO && $pg->inTransaction()) {
        $pg->rollBack();
    }
    fwrite(STDERR, "[GAGAL] Migrasi dibatalkan (rollback): " . $e->getMessage() . "\n");
    exit(1);
}
