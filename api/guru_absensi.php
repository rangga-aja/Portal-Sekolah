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
        $sStmt = $conn->prepare("SELECT * FROM sesi_absensi WHERE id_sesi = ? AND id_guru = ? LIMIT 1");
        $sStmt->bind_param("ii", $id_sesi, $idGuru);
        $sStmt->execute();
        $existingSesi = $sStmt->get_result()->fetch_assoc();
        if (!$existingSesi) {
            http_response_code(403);
            jsonResponse(false, 'Sesi absensi tidak ditemukan atau bukan milik Anda.');
        }
        $id_penugasan = (int)$existingSesi['id_penugasan'];
    }

    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);

    if (!$existingSesi) {
        $cek = $conn->prepare("SELECT * FROM sesi_absensi WHERE id_kelas = ? AND id_mapel = ? AND tanggal = ? AND jam_pelajaran = ? LIMIT 1");
        $cek->bind_param("iiss", $pg['id_kelas'], $pg['id_mapel'], $tanggal, $jam);
        $cek->execute();
        $existingSesi = $cek->get_result()->fetch_assoc();
    }

    $sisStmt = $conn->prepare("SELECT id_siswa, nis, nama_lengkap, jenis_kelamin FROM siswa WHERE id_kelas = ? ORDER BY nama_lengkap ASC");
    $sisStmt->bind_param("i", $pg['id_kelas']);
    $sisStmt->execute();
    $students = $sisStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $details = [];
    $logs = [];
    if ($existingSesi) {
        $dStmt = $conn->prepare("SELECT * FROM detail_absensi WHERE id_sesi = ?");
        $dStmt->bind_param("i", $existingSesi['id_sesi']);
        $dStmt->execute();
        foreach ($dStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $d) {
            $details[(int)$d['id_siswa']] = $d;
        }

        $lStmt = $conn->prepare("SELECT ra.*, s.nama_lengkap, u.nama_akun AS pengubah
                                 FROM riwayat_absensi ra
                                 JOIN siswa s ON s.id_siswa = ra.id_siswa
                                 JOIN users u ON u.id_user = ra.diubah_oleh
                                 WHERE ra.id_sesi = ? ORDER BY ra.diubah_pada DESC LIMIT 30");
        $lStmt->bind_param("i", $existingSesi['id_sesi']);
        $lStmt->execute();
        $logs = $lStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    // Hitung pertemuan berikutnya bila sesi baru
    $nextMeeting = 1;
    $mStmt = $conn->prepare("SELECT COALESCE(MAX(pertemuan_ke), 0) AS maks FROM sesi_absensi WHERE id_penugasan = ?");
    $mStmt->bind_param("i", $id_penugasan);
    $mStmt->execute();
    $nextMeeting = (int)$mStmt->get_result()->fetch_assoc()['maks'] + 1;

    foreach ($students as &$st) {
        $d = $details[(int)$st['id_siswa']] ?? null;
        $st['status'] = $d ? $d['status'] : 'H';
        $st['keterangan'] = $d ? ($d['keterangan'] ?? '') : '';
    }
    unset($st);

    jsonResponse(true, 'Daftar siswa siap diisi.', [
        'penugasan'     => $pg,
        'sesi'          => $existingSesi,
        'next_meeting'  => $existingSesi ? (int)$existingSesi['pertemuan_ke'] : $nextMeeting,
        'students'      => $students,
        'riwayat_ubah'  => $logs,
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

    // Ambil daftar siswa valid di kelas tersebut untuk mencegah manipulasi ID siswa
    $validSiswa = [];
    $sv = $conn->prepare("SELECT id_siswa FROM siswa WHERE id_kelas = ?");
    $sv->bind_param("i", $pg['id_kelas']);
    $sv->execute();
    foreach ($sv->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
        $validSiswa[(int)$s['id_siswa']] = true;
    }

    $conn->begin_transaction();
    try {
        if ($id_sesi > 0) {
            $own = $conn->prepare("SELECT id_sesi FROM sesi_absensi WHERE id_sesi = ? AND id_guru = ? FOR UPDATE");
            $own->bind_param("ii", $id_sesi, $idGuru);
            $own->execute();
            if ($own->get_result()->num_rows === 0) {
                throw new Exception('Akses ditolak untuk mengubah sesi absensi ini.');
            }
            $updS = $conn->prepare("UPDATE sesi_absensi SET tanggal=?, jam_pelajaran=?, pertemuan_ke=?, catatan=? WHERE id_sesi=?");
            $updS->bind_param("ssisi", $tanggal, $jam, $pertemuan, $catatan, $id_sesi);
            $updS->execute();
        } else {
            // Cegah duplikat sesi pembelajaran yang sama
            $cek = $conn->prepare("SELECT id_sesi FROM sesi_absensi WHERE id_kelas=? AND id_mapel=? AND tanggal=? AND jam_pelajaran=? LIMIT 1");
            $cek->bind_param("iiss", $pg['id_kelas'], $pg['id_mapel'], $tanggal, $jam);
            $cek->execute();
            if ($cek->get_result()->num_rows > 0) {
                throw new Exception('Absensi untuk kelas, mata pelajaran, tanggal, dan jam pelajaran tersebut sudah tercatat. Gunakan mode Edit untuk memperbarui.');
            }
            $insS = $conn->prepare("INSERT INTO sesi_absensi (id_penugasan, id_guru, id_kelas, id_mapel, id_tahun_ajaran, id_semester, tanggal, jam_pelajaran, pertemuan_ke, catatan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $insS->bind_param("iiiiiissis", $id_penugasan, $idGuru, $pg['id_kelas'], $pg['id_mapel'], $pg['id_tahun_ajaran'], $pg['id_semester'], $tanggal, $jam, $pertemuan, $catatan);
            $insS->execute();
            $id_sesi = $conn->insert_id;
        }

        $getOld = $conn->prepare("SELECT id_detail_absensi, status, keterangan FROM detail_absensi WHERE id_sesi = ? AND id_siswa = ?");
        $insD = $conn->prepare("INSERT INTO detail_absensi (id_sesi, id_siswa, status, keterangan, updated_by) VALUES (?, ?, ?, ?, ?)");
        $updD = $conn->prepare("UPDATE detail_absensi SET status=?, keterangan=?, updated_by=? WHERE id_detail_absensi=?");
        $insLog = $conn->prepare("INSERT INTO riwayat_absensi (id_detail_absensi, id_sesi, id_siswa, status_lama, status_baru, keterangan_lama, keterangan_baru, diubah_oleh) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

        $saved = 0;
        foreach ($rows as $item) {
            $sid = (int)($item['id_siswa'] ?? 0);
            $st = strtoupper(trim((string)($item['status'] ?? 'H')));
            $ket = trim((string)($item['keterangan'] ?? ''));
            if (!isset($validSiswa[$sid]) || !in_array($st, $validStatus, true)) {
                continue;
            }
            $getOld->bind_param("ii", $id_sesi, $sid);
            $getOld->execute();
            $old = $getOld->get_result()->fetch_assoc();
            if ($old) {
                if ($old['status'] !== $st || (string)($old['keterangan'] ?? '') !== $ket) {
                    $updD->bind_param("ssii", $st, $ket, $idUser, $old['id_detail_absensi']);
                    $updD->execute();
                    $oldKet = (string)($old['keterangan'] ?? '');
                    $insLog->bind_param("iiissssi", $old['id_detail_absensi'], $id_sesi, $sid, $old['status'], $st, $oldKet, $ket, $idUser);
                    $insLog->execute();
                }
            } else {
                $insD->bind_param("iissi", $id_sesi, $sid, $st, $ket, $idUser);
                $insD->execute();
            }
            $saved++;
        }

        $conn->commit();
        jsonResponse(true, "Absensi berhasil disimpan untuk $saved siswa.", ['id_sesi' => $id_sesi]);
    } catch (Throwable $e) {
        $conn->rollback();
        jsonResponse(false, $e->getMessage());
    }
}

if ($action === 'rekap') {
    $id_kelas = (int)($_GET['id_kelas'] ?? 0);
    $id_mapel = (int)($_GET['id_mapel'] ?? 0);
    $id_siswa = (int)($_GET['id_siswa'] ?? 0);
    $bulan = trim($_GET['bulan'] ?? ''); // format YYYY-MM
    $tanggal = trim($_GET['tanggal'] ?? '');

    $where = "sa.id_guru = ?";
    $types = "i";
    $params = [$idGuru];

    if ($id_kelas > 0) { $where .= " AND sa.id_kelas = ?"; $types .= "i"; $params[] = $id_kelas; }
    if ($id_mapel > 0) { $where .= " AND sa.id_mapel = ?"; $types .= "i"; $params[] = $id_mapel; }
    if ($bulan !== '' && preg_match('/^\d{4}-\d{2}$/', $bulan)) { $where .= " AND DATE_FORMAT(sa.tanggal, '%Y-%m') = ?"; $types .= "s"; $params[] = $bulan; }
    if ($tanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) { $where .= " AND sa.tanggal = ?"; $types .= "s"; $params[] = $tanggal; }

    // 1. Riwayat sesi per mata pelajaran
    $sesiSql = "SELECT sa.*, k.nama_kelas, m.kode_mapel, m.nama_mapel,
                       SUM(da.status='H') AS jml_h, SUM(da.status='S') AS jml_s,
                       SUM(da.status='I') AS jml_i, SUM(da.status='A') AS jml_a,
                       SUM(da.status='T') AS jml_t, COUNT(da.id_detail_absensi) AS total_siswa
                FROM sesi_absensi sa
                JOIN kelas k ON k.id_kelas = sa.id_kelas
                JOIN mata_pelajaran m ON m.id_mapel = sa.id_mapel
                LEFT JOIN detail_absensi da ON da.id_sesi = sa.id_sesi
                WHERE $where
                GROUP BY sa.id_sesi
                ORDER BY sa.tanggal DESC, sa.id_sesi DESC
                LIMIT 100";
    $st1 = $conn->prepare($sesiSql);
    $st1->bind_param($types, ...$params);
    $st1->execute();
    $sessions = $st1->get_result()->fetch_all(MYSQLI_ASSOC);

    // 2. Rekap per siswa (membedakan sesi mapel vs rekap harian unik per tanggal agar tidak double-count Alpa!)
    $whereS = $where;
    $typesS = $types;
    $paramsS = $params;
    if ($id_siswa > 0) { $whereS .= " AND da.id_siswa = ?"; $typesS .= "i"; $paramsS[] = $id_siswa; }

    $rekapSql = "SELECT s.id_siswa, s.nis, s.nama_lengkap, k.nama_kelas,
                        COUNT(da.id_detail_absensi) AS total_sesi,
                        SUM(da.status='H') AS sesi_h,
                        SUM(da.status='T') AS sesi_t,
                        SUM(da.status='S') AS sesi_s,
                        SUM(da.status='I') AS sesi_i,
                        SUM(da.status='A') AS sesi_a
                 FROM detail_absensi da
                 JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
                 JOIN siswa s ON s.id_siswa = da.id_siswa
                 JOIN kelas k ON k.id_kelas = s.id_kelas
                 WHERE $whereS
                 GROUP BY s.id_siswa
                 ORDER BY k.nama_kelas ASC, s.nama_lengkap ASC";
    $st2 = $conn->prepare($rekapSql);
    $st2->bind_param($typesS, ...$paramsS);
    $st2->execute();
    $perSiswa = $st2->get_result()->fetch_all(MYSQLI_ASSOC);

    // Rekap harian unik (1 siswa per 1 tanggal dihitung maksimal 1 hari, tidak double Alpa!)
    $dailySql = "SELECT d.id_siswa,
                        COUNT(*) AS total_hari,
                        SUM(CASE WHEN d.has_h > 0 THEN 1 ELSE 0 END) AS hari_hadir,
                        SUM(CASE WHEN d.has_h = 0 AND d.has_t > 0 THEN 1 ELSE 0 END) AS hari_terlambat,
                        SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s > 0 THEN 1 ELSE 0 END) AS hari_sakit,
                        SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i > 0 THEN 1 ELSE 0 END) AS hari_izin,
                        SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i = 0 AND d.has_a > 0 THEN 1 ELSE 0 END) AS hari_alpa
                 FROM (
                    SELECT da.id_siswa, sa.tanggal,
                           MAX(da.status='H') AS has_h, MAX(da.status='T') AS has_t,
                           MAX(da.status='S') AS has_s, MAX(da.status='I') AS has_i, MAX(da.status='A') AS has_a
                    FROM detail_absensi da
                    JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
                    WHERE $whereS
                    GROUP BY da.id_siswa, sa.tanggal
                 ) d
                 GROUP BY d.id_siswa";
    $st3 = $conn->prepare($dailySql);
    $st3->bind_param($typesS, ...$paramsS);
    $st3->execute();
    $dailyMap = [];
    foreach ($st3->get_result()->fetch_all(MYSQLI_ASSOC) as $dm) {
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
    $types = "i";
    $params = [$idGuru];
    if ($id_kelas > 0) { $where .= " AND sa.id_kelas = ?"; $types .= "i"; $params[] = $id_kelas; }
    if ($id_mapel > 0) { $where .= " AND sa.id_mapel = ?"; $types .= "i"; $params[] = $id_mapel; }
    if ($bulan !== '' && preg_match('/^\d{4}-\d{2}$/', $bulan)) { $where .= " AND DATE_FORMAT(sa.tanggal, '%Y-%m') = ?"; $types .= "s"; $params[] = $bulan; }

    $sql = "SELECT sa.tanggal, sa.jam_pelajaran, sa.pertemuan_ke, k.nama_kelas, m.nama_mapel,
                   s.nis, s.nama_lengkap, da.status, da.keterangan
            FROM detail_absensi da
            JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
            JOIN siswa s ON s.id_siswa = da.id_siswa
            JOIN kelas k ON k.id_kelas = sa.id_kelas
            JOIN mata_pelajaran m ON m.id_mapel = sa.id_mapel
            WHERE $where
            ORDER BY sa.tanggal DESC, k.nama_kelas ASC, s.nama_lengkap ASC";
    $st = $conn->prepare($sql);
    $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Laporan_Absensi_SMKS_Raksana1_' . date('Ymd_His') . '.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Sekolah', 'Guru', 'Tanggal', 'Jam Pelajaran', 'Pertemuan', 'Kelas', 'Mata Pelajaran', 'NIS', 'Nama Siswa', 'Status (H/S/I/A/T)', 'Keterangan']);
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [
            SCHOOL_NAME, $guru['nama_lengkap'], $r['tanggal'], $r['jam_pelajaran'], $r['pertemuan_ke'],
            $r['nama_kelas'], $r['nama_mapel'], $r['nis'], $r['nama_lengkap'], $r['status'], $r['keterangan'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}

jsonResponse(false, 'Endpoint Absensi Guru tidak dikenali.');
?>
