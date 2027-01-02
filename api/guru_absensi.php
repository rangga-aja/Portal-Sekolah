<?php
require_once __DIR__ . '/../config/database.php';

$guru = requireGuruContext($conn);
$idGuru = (int)$guru['id_guru'];
$idUser = (int)$_SESSION['id_user'];
verifyCsrfToken();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$period = getActivePeriod($conn);

if ($action === 'load_session') {
    $id_sesi = (int)($_GET['id_sesi'] ?? 0);
    $id_penugasan = (int)($_GET['id_penugasan'] ?? 0);
    $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
    $jam = trim($_GET['jam_pelajaran'] ?? 'Jam 1-2');

    $existingSesi = null;
    if ($id_sesi > 0) {
        $existingSesi = dbFetchOne($conn, "SELECT * FROM sesi_absensi WHERE id_sesi = ? AND id_guru = ? LIMIT 1", [$id_sesi, $idGuru]);
        if (!$existingSesi) {
            http_response_code(403);
            jsonResponse(false, 'Sesi absensi tidak ditemukan atau bukan milik Anda.');
        }
        $id_penugasan = (int)$existingSesi['id_penugasan'];
    }

    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);

    if (!$existingSesi) {
        $existingSesi = dbFetchOne(
            $conn,
            "SELECT * FROM sesi_absensi WHERE id_kelas = ? AND id_mapel = ? AND tanggal = ? AND jam_pelajaran = ? LIMIT 1",
            [(int)$pg['id_kelas'], (int)$pg['id_mapel'], $tanggal, $jam]
        );
    }

    $students = dbFetchAll(
        $conn,
        "SELECT id_siswa, nis, nama_lengkap, jenis_kelamin FROM siswa WHERE id_kelas = ? ORDER BY nama_lengkap ASC",
        [(int)$pg['id_kelas']]
    );

    $details = [];
    $logs = [];
    if ($existingSesi) {
        $detailRows = dbFetchAll($conn, "SELECT * FROM detail_absensi WHERE id_sesi = ?", [(int)$existingSesi['id_sesi']]);
        foreach ($detailRows as $d) {
            $details[(int)$d['id_siswa']] = $d;
        }

        $logs = dbFetchAll(
            $conn,
            "SELECT ra.*, s.nama_lengkap, u.nama_akun AS pengubah
             FROM riwayat_absensi ra
             JOIN siswa s ON s.id_siswa = ra.id_siswa
             JOIN users u ON u.id_user = ra.diubah_oleh
             WHERE ra.id_sesi = ?
             ORDER BY ra.diubah_pada DESC
             LIMIT 30",
            [(int)$existingSesi['id_sesi']]
        );
    }

    $mRow = dbFetchOne($conn, "SELECT COALESCE(MAX(pertemuan_ke), 0) AS maks FROM sesi_absensi WHERE id_penugasan = ?", [$id_penugasan]);
    $nextMeeting = (int)($mRow['maks'] ?? 0) + 1;

    foreach ($students as &$st) {
        $d = $details[(int)$st['id_siswa']] ?? null;
        $st['status'] = $d ? $d['status'] : 'H';
        $st['keterangan'] = $d ? ($d['keterangan'] ?? '') : '';
    }
    unset($st);

    jsonResponse(true, 'Daftar siswa siap diisi.', [
        'penugasan'    => $pg,
        'sesi'         => $existingSesi,
        'next_meeting' => $existingSesi ? (int)$existingSesi['pertemuan_ke'] : $nextMeeting,
        'students'     => $students,
        'riwayat_ubah' => $logs,
    ]);
}

if ($action === 'save_session') {
    $id_sesi = (int)($_POST['id_sesi'] ?? 0);
    $id_penugasan = (int)($_POST['id_penugasan'] ?? 0);
    $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
    $jam = trim($_POST['jam_pelajaran'] ?? '');
    $pertemuan = max(1, (int)($_POST['pertemuan_ke'] ?? 1));
    $catatan = trim($_POST['catatan'] ?? '');
    $rowsJson = $_POST['rows_json'] ?? '[]';
    $rows = json_decode($rowsJson, true);

    if ($jam === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !is_array($rows) || count($rows) === 0) {
        jsonResponse(false, 'Tanggal, jam pelajaran, dan daftar kehadiran siswa wajib diisi.');
    }

    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);
    $validStatus = ['H', 'S', 'I', 'A', 'T'];

    $validSiswa = [];
    foreach (dbFetchAll($conn, "SELECT id_siswa FROM siswa WHERE id_kelas = ?", [(int)$pg['id_kelas']]) as $s) {
        $validSiswa[(int)$s['id_siswa']] = true;
    }

    $conn->beginTransaction();
    try {
        if ($id_sesi > 0) {
            $own = dbFetchOne($conn, "SELECT id_sesi FROM sesi_absensi WHERE id_sesi = ? AND id_guru = ? FOR UPDATE", [$id_sesi, $idGuru]);
            if (!$own) {
                throw new Exception('Akses ditolak untuk mengubah sesi absensi ini.');
            }
            dbExecute(
                $conn,
                "UPDATE sesi_absensi SET tanggal = ?, jam_pelajaran = ?, pertemuan_ke = ?, catatan = ? WHERE id_sesi = ?",
                [$tanggal, $jam, $pertemuan, $catatan !== '' ? $catatan : null, $id_sesi]
            );
        } else {
            $cek = dbFetchOne(
                $conn,
                "SELECT id_sesi FROM sesi_absensi WHERE id_kelas = ? AND id_mapel = ? AND tanggal = ? AND jam_pelajaran = ? LIMIT 1",
                [(int)$pg['id_kelas'], (int)$pg['id_mapel'], $tanggal, $jam]
            );
            if ($cek) {
                throw new Exception('Absensi untuk kelas, mata pelajaran, tanggal, dan jam pelajaran tersebut sudah tercatat. Gunakan mode Edit untuk memperbarui.');
            }
            $sRow = dbFetchOne(
                $conn,
                "INSERT INTO sesi_absensi (id_penugasan, id_guru, id_kelas, id_mapel, id_tahun_ajaran, id_semester, tanggal, jam_pelajaran, pertemuan_ke, catatan)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 RETURNING id_sesi",
                [$id_penugasan, $idGuru, (int)$pg['id_kelas'], (int)$pg['id_mapel'], (int)$pg['id_tahun_ajaran'], (int)$pg['id_semester'], $tanggal, $jam, $pertemuan, $catatan !== '' ? $catatan : null]
            );
            $id_sesi = (int)$sRow['id_sesi'];
        }

        $getOld = $conn->prepare("SELECT id_detail_absensi, status, keterangan FROM detail_absensi WHERE id_sesi = ? AND id_siswa = ?");
        $insD = $conn->prepare("INSERT INTO detail_absensi (id_sesi, id_siswa, status, keterangan, updated_by) VALUES (?, ?, ?, ?, ?)");
        $updD = $conn->prepare("UPDATE detail_absensi SET status = ?, keterangan = ?, updated_by = ? WHERE id_detail_absensi = ?");
        $insLog = $conn->prepare(
            "INSERT INTO riwayat_absensi (id_detail_absensi, id_sesi, id_siswa, status_lama, status_baru, keterangan_lama, keterangan_baru, diubah_oleh)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $saved = 0;
        foreach ($rows as $item) {
            $sid = (int)($item['id_siswa'] ?? 0);
            $st = strtoupper(trim((string)($item['status'] ?? 'H')));
            $ket = trim((string)($item['keterangan'] ?? ''));
            if (!isset($validSiswa[$sid]) || !in_array($st, $validStatus, true)) {
                continue;
            }
            dbBindAndExecute($getOld, [$id_sesi, $sid]);
            $old = $getOld->fetch(PDO::FETCH_ASSOC);
            if ($old) {
                if ($old['status'] !== $st || (string)($old['keterangan'] ?? '') !== $ket) {
                    dbBindAndExecute($updD, [$st, $ket, $idUser, (int)$old['id_detail_absensi']]);
                    $oldKet = (string)($old['keterangan'] ?? '');
                    dbBindAndExecute($insLog, [(int)$old['id_detail_absensi'], $id_sesi, $sid, $old['status'], $st, $oldKet, $ket, $idUser]);
                }
            } else {
                dbBindAndExecute($insD, [$id_sesi, $sid, $st, $ket, $idUser]);
            }
            $saved++;
        }

        $conn->commit();
        jsonResponse(true, "Absensi berhasil disimpan untuk $saved siswa.", ['id_sesi' => $id_sesi]);
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        jsonResponse(false, $e->getMessage());
    }
}

if ($action === 'rekap') {
    $id_kelas = (int)($_GET['id_kelas'] ?? 0);
    $id_mapel = (int)($_GET['id_mapel'] ?? 0);
    $id_siswa = (int)($_GET['id_siswa'] ?? 0);
    $bulan = trim($_GET['bulan'] ?? '');
    $tanggal = trim($_GET['tanggal'] ?? '');

    $where = "sa.id_guru = ?";
    $params = [$idGuru];

    if ($id_kelas > 0) {
        $where .= " AND sa.id_kelas = ?";
        $params[] = $id_kelas;
    }
    if ($id_mapel > 0) {
        $where .= " AND sa.id_mapel = ?";
        $params[] = $id_mapel;
    }
    if ($bulan !== '' && preg_match('/^\d{4}-\d{2}$/', $bulan)) {
        $where .= " AND TO_CHAR(sa.tanggal, 'YYYY-MM') = ?";
        $params[] = $bulan;
    }
    if ($tanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $where .= " AND sa.tanggal = ?";
        $params[] = $tanggal;
    }

    $sessions = dbFetchAll(
        $conn,
        "SELECT sa.*, k.nama_kelas, m.kode_mapel, m.nama_mapel,
                COALESCE(SUM(CASE WHEN da.status = 'H' THEN 1 ELSE 0 END), 0) AS jml_h,
                COALESCE(SUM(CASE WHEN da.status = 'S' THEN 1 ELSE 0 END), 0) AS jml_s,
                COALESCE(SUM(CASE WHEN da.status = 'I' THEN 1 ELSE 0 END), 0) AS jml_i,
                COALESCE(SUM(CASE WHEN da.status = 'A' THEN 1 ELSE 0 END), 0) AS jml_a,
                COALESCE(SUM(CASE WHEN da.status = 'T' THEN 1 ELSE 0 END), 0) AS jml_t,
                COUNT(da.id_detail_absensi) AS total_siswa
         FROM sesi_absensi sa
         JOIN kelas k ON k.id_kelas = sa.id_kelas
         JOIN mata_pelajaran m ON m.id_mapel = sa.id_mapel
         LEFT JOIN detail_absensi da ON da.id_sesi = sa.id_sesi
         WHERE $where
         GROUP BY sa.id_sesi, k.nama_kelas, m.kode_mapel, m.nama_mapel
         ORDER BY sa.tanggal DESC, sa.id_sesi DESC
         LIMIT 100",
        $params
    );

    $whereS = $where;
    $paramsS = $params;
    if ($id_siswa > 0) {
        $whereS .= " AND da.id_siswa = ?";
        $paramsS[] = $id_siswa;
    }

    $perSiswa = dbFetchAll(
        $conn,
        "SELECT s.id_siswa, s.nis, s.nama_lengkap, k.nama_kelas,
                COUNT(da.id_detail_absensi) AS total_sesi,
                COALESCE(SUM(CASE WHEN da.status = 'H' THEN 1 ELSE 0 END), 0) AS sesi_h,
                COALESCE(SUM(CASE WHEN da.status = 'T' THEN 1 ELSE 0 END), 0) AS sesi_t,
                COALESCE(SUM(CASE WHEN da.status = 'S' THEN 1 ELSE 0 END), 0) AS sesi_s,
                COALESCE(SUM(CASE WHEN da.status = 'I' THEN 1 ELSE 0 END), 0) AS sesi_i,
                COALESCE(SUM(CASE WHEN da.status = 'A' THEN 1 ELSE 0 END), 0) AS sesi_a
         FROM detail_absensi da
         JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
         JOIN siswa s ON s.id_siswa = da.id_siswa
         JOIN kelas k ON k.id_kelas = s.id_kelas
         WHERE $whereS
         GROUP BY s.id_siswa, s.nis, s.nama_lengkap, k.nama_kelas
         ORDER BY k.nama_kelas ASC, s.nama_lengkap ASC",
        $paramsS
    );

    $dailyRows = dbFetchAll(
        $conn,
        "SELECT d.id_siswa,
                COUNT(*) AS total_hari,
                COALESCE(SUM(CASE WHEN d.has_h > 0 THEN 1 ELSE 0 END), 0) AS hari_hadir,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t > 0 THEN 1 ELSE 0 END), 0) AS hari_terlambat,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s > 0 THEN 1 ELSE 0 END), 0) AS hari_sakit,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i > 0 THEN 1 ELSE 0 END), 0) AS hari_izin,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i = 0 AND d.has_a > 0 THEN 1 ELSE 0 END), 0) AS hari_alpa
         FROM (
            SELECT da.id_siswa, sa.tanggal,
                   MAX(CASE WHEN da.status = 'H' THEN 1 ELSE 0 END) AS has_h,
                   MAX(CASE WHEN da.status = 'T' THEN 1 ELSE 0 END) AS has_t,
                   MAX(CASE WHEN da.status = 'S' THEN 1 ELSE 0 END) AS has_s,
                   MAX(CASE WHEN da.status = 'I' THEN 1 ELSE 0 END) AS has_i,
                   MAX(CASE WHEN da.status = 'A' THEN 1 ELSE 0 END) AS has_a
            FROM detail_absensi da
            JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
            WHERE $whereS
            GROUP BY da.id_siswa, sa.tanggal
         ) d
         GROUP BY d.id_siswa",
        $paramsS
    );

    $dailyMap = [];
    foreach ($dailyRows as $dm) {
        $dailyMap[(int)$dm['id_siswa']] = $dm;
    }

    foreach ($perSiswa as &$ps) {
        $dm = $dailyMap[(int)$ps['id_siswa']] ?? ['total_hari' => 0, 'hari_hadir' => 0, 'hari_terlambat' => 0, 'hari_sakit' => 0, 'hari_izin' => 0, 'hari_alpa' => 0];
        $ps = array_merge($ps, $dm);
        $totSesi = (int)$ps['total_sesi'];
        $ps['persen_sesi'] = $totSesi > 0 ? round((((int)$ps['sesi_h'] + (int)$ps['sesi_t']) / $totSesi) * 100, 1) : 0;
        $totHari = (int)$ps['total_hari'];
        $ps['persen_harian'] = $totHari > 0 ? round((((int)$ps['hari_hadir'] + (int)$ps['hari_terlambat']) / $totHari) * 100, 1) : 0;
    }
    unset($ps);

    jsonResponse(true, 'Rekap absensi dimuat.', [
        'sessions'  => $sessions,
        'per_siswa' => $perSiswa,
    ]);
}

if ($action === 'export_csv') {
    $id_kelas = (int)($_GET['id_kelas'] ?? 0);
    $id_mapel = (int)($_GET['id_mapel'] ?? 0);
    $bulan = trim($_GET['bulan'] ?? '');

    $where = "sa.id_guru = ?";
    $params = [$idGuru];
    if ($id_kelas > 0) {
        $where .= " AND sa.id_kelas = ?";
        $params[] = $id_kelas;
    }
    if ($id_mapel > 0) {
        $where .= " AND sa.id_mapel = ?";
        $params[] = $id_mapel;
    }
    if ($bulan !== '' && preg_match('/^\d{4}-\d{2}$/', $bulan)) {
        $where .= " AND TO_CHAR(sa.tanggal, 'YYYY-MM') = ?";
        $params[] = $bulan;
    }

    $stmt = dbExecute(
        $conn,
        "SELECT sa.tanggal, sa.jam_pelajaran, sa.pertemuan_ke, k.nama_kelas, m.nama_mapel,
                s.nis, s.nama_lengkap, da.status, da.keterangan
         FROM detail_absensi da
         JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
         JOIN siswa s ON s.id_siswa = da.id_siswa
         JOIN kelas k ON k.id_kelas = sa.id_kelas
         JOIN mata_pelajaran m ON m.id_mapel = sa.id_mapel
         WHERE $where
         ORDER BY sa.tanggal DESC, k.nama_kelas ASC, s.nama_lengkap ASC",
        $params
    );

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Laporan_Absensi_SMKS_Raksana1_' . date('Ymd_His') . '.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Sekolah', 'Guru', 'Tanggal', 'Jam Pelajaran', 'Pertemuan', 'Kelas', 'Mata Pelajaran', 'NIS', 'Nama Siswa', 'Status (H/S/I/A/T)', 'Keterangan']);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($out, [
            SCHOOL_NAME, $guru['nama_lengkap'], $r['tanggal'], $r['jam_pelajaran'], $r['pertemuan_ke'],
            $r['nama_kelas'], $r['nama_mapel'], $r['nis'], $r['nama_lengkap'], $r['status'], $r['keterangan'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}

jsonResponse(false, 'Endpoint Absensi Guru tidak dikenali.');
