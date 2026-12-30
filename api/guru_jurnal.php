<?php
require_once __DIR__ . '/../config/database.php';

$guru = requireGuruContext($conn);
$idGuru = (int)$guru['id_guru'];
verifyCsrfToken();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$period = getActivePeriod($conn);

if ($action === 'list') {
    $id_penugasan = (int)($_GET['id_penugasan'] ?? 0);

    $jStmt = $conn->prepare("
        SELECT j.*, k.nama_kelas, m.kode_mapel, m.nama_mapel
        FROM jadwal_pelajaran j
        JOIN kelas k ON k.id_kelas = j.id_kelas
        JOIN mata_pelajaran m ON m.id_mapel = j.id_mapel
        WHERE j.id_guru = ? AND j.id_semester = ? AND j.status_aktif = 1
        ORDER BY FIELD(j.hari,'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), j.jam_mulai ASC
    ");
    $jStmt->bind_param("ii", $idGuru, $period['id_semester']);
    $jStmt->execute();
    $jadwal = $jStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $where = "jm.id_guru = ?";
    $types = "i";
    $params = [$idGuru];
    if ($id_penugasan > 0) {
        $where .= " AND jm.id_penugasan = ?";
        $types .= "i";
        $params[] = $id_penugasan;
    }

    $jurSql = "SELECT jm.*, k.nama_kelas, m.kode_mapel, m.nama_mapel,
                      sa.tanggal AS abs_tanggal, sa.jam_pelajaran AS abs_jam
               FROM jurnal_mengajar jm
               JOIN kelas k ON k.id_kelas = jm.id_kelas
               JOIN mata_pelajaran m ON m.id_mapel = jm.id_mapel
               LEFT JOIN sesi_absensi sa ON sa.id_sesi = jm.id_sesi_absensi
               WHERE $where
               ORDER BY jm.tanggal DESC, jm.id_jurnal DESC
               LIMIT 100";
    $st = $conn->prepare($jurSql);
    $st->bind_param($types, ...$params);
    $st->execute();
    $jurnal = $st->get_result()->fetch_all(MYSQLI_ASSOC);

    // Daftar sesi absensi guru untuk ditautkan pada form jurnal
    $sStmt = $conn->prepare("
        SELECT sa.id_sesi, sa.id_penugasan, sa.tanggal, sa.jam_pelajaran, sa.pertemuan_ke, k.nama_kelas, m.nama_mapel
        FROM sesi_absensi sa
        JOIN kelas k ON k.id_kelas = sa.id_kelas
        JOIN mata_pelajaran m ON m.id_mapel = sa.id_mapel
        WHERE sa.id_guru = ?
        ORDER BY sa.tanggal DESC, sa.id_sesi DESC LIMIT 60
    ");
    $sStmt->bind_param("i", $idGuru);
    $sStmt->execute();
    $sesiList = $sStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    jsonResponse(true, 'Jadwal & jurnal mengajar dimuat.', [
        'jadwal'       => $jadwal,
        'jurnal'       => $jurnal,
        'sesi_absensi' => $sesiList,
    ]);
}

if ($action === 'save_jurnal') {
    $id_jurnal = (int)($_POST['id_jurnal'] ?? 0);
    $id_penugasan = (int)($_POST['id_penugasan'] ?? 0);
    $id_sesi = (int)($_POST['id_sesi_absensi'] ?? 0);
    $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
    $pertemuan = max(1, (int)($_POST['pertemuan_ke'] ?? 1));
    $materi = trim($_POST['materi_diajarkan'] ?? '');
    $kegiatan = trim($_POST['kegiatan_pembelajaran'] ?? '');
    $kendala = trim($_POST['catatan_kendala'] ?? '');
    $status = in_array($_POST['status_pelaksanaan'] ?? 'Terlaksana', ['Terlaksana', 'Tertunda', 'Diganti'], true) ? $_POST['status_pelaksanaan'] : 'Terlaksana';

    if ($materi === '' || $kegiatan === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        jsonResponse(false, 'Tanggal, materi yang diajarkan, dan kegiatan pembelajaran wajib diisi.');
    }

    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);
    $sesiParam = null;
    if ($id_sesi > 0) {
        $cekS = $conn->prepare("SELECT id_sesi FROM sesi_absensi WHERE id_sesi = ? AND id_guru = ? AND id_penugasan = ?");
        $cekS->bind_param("iii", $id_sesi, $idGuru, $id_penugasan);
        $cekS->execute();
        if ($cekS->get_result()->num_rows > 0) {
            $sesiParam = $id_sesi;
        }
    } else {
        // Coba tautkan otomatis jika ada sesi absensi pada penugasan dan tanggal yang sama
        $autoS = $conn->prepare("SELECT id_sesi FROM sesi_absensi WHERE id_penugasan = ? AND tanggal = ? LIMIT 1");
        $autoS->bind_param("is", $id_penugasan, $tanggal);
        $autoS->execute();
        if ($as = $autoS->get_result()->fetch_assoc()) {
            $sesiParam = (int)$as['id_sesi'];
        }
    }

    if ($id_jurnal > 0) {
        $upd = $conn->prepare("UPDATE jurnal_mengajar SET id_penugasan=?, id_kelas=?, id_mapel=?, id_sesi_absensi=?, tanggal=?, pertemuan_ke=?, materi_diajarkan=?, kegiatan_pembelajaran=?, catatan_kendala=?, status_pelaksanaan=? WHERE id_jurnal=? AND id_guru=?");
        $upd->bind_param("iiiisissssii", $id_penugasan, $pg['id_kelas'], $pg['id_mapel'], $sesiParam, $tanggal, $pertemuan, $materi, $kegiatan, $kendala, $status, $id_jurnal, $idGuru);
        $upd->execute();
        jsonResponse(true, 'Jurnal mengajar berhasil diperbarui.');
    } else {
        $ins = $conn->prepare("INSERT INTO jurnal_mengajar (id_penugasan, id_guru, id_kelas, id_mapel, id_sesi_absensi, tanggal, pertemuan_ke, materi_diajarkan, kegiatan_pembelajaran, catatan_kendala, status_pelaksanaan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param("iiiiisissss", $id_penugasan, $idGuru, $pg['id_kelas'], $pg['id_mapel'], $sesiParam, $tanggal, $pertemuan, $materi, $kegiatan, $kendala, $status);
        $ins->execute();
        jsonResponse(true, 'Jurnal mengajar berhasil disimpan.', ['id_jurnal' => $conn->insert_id]);
    }
}

if ($action === 'delete_jurnal') {
    $id_jurnal = (int)($_POST['id_jurnal'] ?? 0);
    $del = $conn->prepare("DELETE FROM jurnal_mengajar WHERE id_jurnal = ? AND id_guru = ?");
    $del->bind_param("ii", $id_jurnal, $idGuru);
    $del->execute();
    jsonResponse(true, 'Jurnal mengajar dihapus.');
}

if ($action === 'export_csv') {
    $st = $conn->prepare("
        SELECT jm.tanggal, jm.pertemuan_ke, k.nama_kelas, m.nama_mapel, jm.materi_diajarkan,
               jm.kegiatan_pembelajaran, jm.catatan_kendala, jm.status_pelaksanaan,
               IF(jm.id_sesi_absensi IS NULL, 'Belum Terhubung', CONCAT('Sesi #', jm.id_sesi_absensi)) AS tautan_absensi
        FROM jurnal_mengajar jm
        JOIN kelas k ON k.id_kelas = jm.id_kelas
        JOIN mata_pelajaran m ON m.id_mapel = jm.id_mapel
        WHERE jm.id_guru = ?
        ORDER BY jm.tanggal DESC, jm.id_jurnal DESC
    ");
    $st->bind_param("i", $idGuru);
    $st->execute();
    $res = $st->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Laporan_Mengajar_SMKS_Raksana1_' . date('Ymd_His') . '.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Sekolah', 'Guru', 'Tanggal', 'Pertemuan', 'Kelas', 'Mata Pelajaran', 'Materi Diajarkan', 'Kegiatan Pembelajaran', 'Catatan/Kendala', 'Status', 'Sesi Absensi']);
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [
            SCHOOL_NAME, $guru['nama_lengkap'], $r['tanggal'], $r['pertemuan_ke'],
            $r['nama_kelas'], $r['nama_mapel'], $r['materi_diajarkan'],
            $r['kegiatan_pembelajaran'], $r['catatan_kendala'] ?? '', $r['status_pelaksanaan'], $r['tautan_absensi']
        ]);
    }
    fclose($out);
    exit;
}

jsonResponse(false, 'Endpoint Jurnal Mengajar tidak dikenali.');
?>
