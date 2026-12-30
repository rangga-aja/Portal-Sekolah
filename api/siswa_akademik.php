<?php
require_once __DIR__ . '/../config/database.php';

requireRole(['siswa_ortu']);
verifyCsrfToken();

$idUser = (int)$_SESSION['id_user'];
$siswa = getSiswaByUser($conn, $idUser);
if (!$siswa) {
    jsonResponse(false, 'Data siswa tidak ditemukan.');
}

$idSiswa = (int)$siswa['id_siswa'];
$idKelas = (int)$siswa['id_kelas'];
$period = getActivePeriod($conn);
$idSem = (int)$period['id_semester'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'overview') {
    // Wali kelas aktif
    $wStmt = $conn->prepare("SELECT g.nama_lengkap, g.nip, g.no_hp, g.email
                             FROM penugasan_wali_kelas pwk JOIN guru g ON g.id_guru = pwk.id_guru
                             WHERE pwk.id_kelas = ? AND pwk.id_semester = ? AND pwk.status_aktif = 1 LIMIT 1");
    $wStmt->bind_param("ii", $idKelas, $idSem);
    $wStmt->execute();
    $waliInfo = $wStmt->get_result()->fetch_assoc();

    // Jadwal pelajaran kelas siswa + nama guru setiap mapel
    $jStmt = $conn->prepare("SELECT j.*, m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru
                             FROM jadwal_pelajaran j
                             JOIN mata_pelajaran m ON m.id_mapel = j.id_mapel
                             JOIN guru g ON g.id_guru = j.id_guru
                             WHERE j.id_kelas = ? AND j.id_semester = ? AND j.status_aktif = 1
                             ORDER BY FIELD(j.hari,'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'), j.jam_mulai ASC");
    $jStmt->bind_param("ii", $idKelas, $idSem);
    $jStmt->execute();
    $jadwal = $jStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Daftar guru mapel kelas siswa
    $gmStmt = $conn->prepare("SELECT m.kode_mapel, m.nama_mapel, m.kkm, g.nama_lengkap AS nama_guru
                              FROM penugasan_guru pg
                              JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
                              JOIN guru g ON g.id_guru = pg.id_guru
                              WHERE pg.id_kelas = ? AND pg.id_semester = ? AND pg.status_aktif = 1
                              ORDER BY m.nama_mapel ASC");
    $gmStmt->bind_param("ii", $idKelas, $idSem);
    $gmStmt->execute();
    $guruMapel = $gmStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Absensi saya (per sesi + rekap harian unik)
    $aStmt = $conn->prepare("SELECT sa.tanggal, sa.jam_pelajaran, sa.pertemuan_ke, m.nama_mapel, g.nama_lengkap AS nama_guru,
                                    da.status, da.keterangan
                             FROM detail_absensi da
                             JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
                             JOIN mata_pelajaran m ON m.id_mapel = sa.id_mapel
                             JOIN guru g ON g.id_guru = sa.id_guru
                             WHERE da.id_siswa = ? AND sa.id_semester = ?
                             ORDER BY sa.tanggal DESC, sa.id_sesi DESC LIMIT 100");
    $aStmt->bind_param("ii", $idSiswa, $idSem);
    $aStmt->execute();
    $absensiDetail = $aStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $dStmt = $conn->prepare("
        SELECT COUNT(*) AS total_hari,
               SUM(CASE WHEN d.has_h > 0 THEN 1 ELSE 0 END) AS hadir,
               SUM(CASE WHEN d.has_h = 0 AND d.has_t > 0 THEN 1 ELSE 0 END) AS terlambat,
               SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s > 0 THEN 1 ELSE 0 END) AS sakit,
               SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i > 0 THEN 1 ELSE 0 END) AS izin,
               SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i = 0 AND d.has_a > 0 THEN 1 ELSE 0 END) AS alpa
        FROM (
            SELECT sa.tanggal, MAX(da.status='H') AS has_h, MAX(da.status='T') AS has_t,
                   MAX(da.status='S') AS has_s, MAX(da.status='I') AS has_i, MAX(da.status='A') AS has_a
            FROM detail_absensi da JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
            WHERE da.id_siswa = ? AND sa.id_semester = ?
            GROUP BY sa.tanggal
        ) d
    ");
    $dStmt->bind_param("ii", $idSiswa, $idSem);
    $dStmt->execute();
    $absDaily = $dStmt->get_result()->fetch_assoc() ?: ['total_hari' => 0, 'hadir' => 0, 'terlambat' => 0, 'sakit' => 0, 'izin' => 0, 'alpa' => 0];
    $totH = (int)($absDaily['total_hari'] ?? 0);
    $absDaily['persen'] = $totH > 0 ? round((((int)$absDaily['hadir'] + (int)$absDaily['terlambat']) / $totH) * 100, 1) : (float)$siswa['persen_kehadiran'];

    // Nilai Akademik: HANYA yang sudah DIPUBLIKASIKAN (status_publikasi = 'Dipublikasikan')!
    $nStmt = $conn->prepare("SELECT n.nilai_tugas, n.nilai_kuis, n.nilai_uh, n.nilai_praktikum, n.nilai_uts, n.nilai_uas,
                                    n.nilai_akhir, n.nilai_remedial, n.nilai_final, n.kkm, n.status_ketuntasan,
                                    n.catatan_perkembangan, n.published_at, m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru
                             FROM nilai_siswa n
                             JOIN penugasan_guru pg ON pg.id_penugasan = n.id_penugasan
                             JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
                             JOIN guru g ON g.id_guru = pg.id_guru
                             WHERE n.id_siswa = ? AND n.id_semester = ? AND n.status_publikasi = 'Dipublikasikan'
                             ORDER BY m.nama_mapel ASC");
    $nStmt->bind_param("ii", $idSiswa, $idSem);
    $nStmt->execute();
    $nilaiPub = $nStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Tugas aktif kelas siswa + status pengumpulan & nilai jika publikasi_nilai = 1
    $tStmt = $conn->prepare("SELECT t.id_tugas, t.judul, t.deskripsi, t.lampiran_file, t.lampiran_nama, t.deadline,
                                    m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru,
                                    pt.id_pengumpulan, pt.catatan_siswa, pt.file_jawaban, pt.nama_file_asli, pt.waktu_kumpul,
                                    IF(pt.publikasi_nilai = 1, pt.nilai, NULL) AS nilai_tugas,
                                    IF(pt.publikasi_nilai = 1, pt.feedback_guru, NULL) AS feedback_guru,
                                    pt.status_nilai, pt.publikasi_nilai
                             FROM tugas t
                             JOIN mata_pelajaran m ON m.id_mapel = t.id_mapel
                             JOIN guru g ON g.id_guru = t.id_guru
                             LEFT JOIN pengumpulan_tugas pt ON pt.id_tugas = t.id_tugas AND pt.id_siswa = ?
                             WHERE t.id_kelas = ? AND t.status_aktif = 1
                             ORDER BY t.deadline ASC");
    $tStmt->bind_param("ii", $idSiswa, $idKelas);
    $tStmt->execute();
    $tugasList = $tStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Materi pembelajaran kelas siswa
    $mStmt = $conn->prepare("SELECT mp.id_materi, mp.judul, mp.deskripsi, mp.lampiran_file, mp.lampiran_nama, mp.created_at,
                                    m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru
                             FROM materi_pembelajaran mp
                             JOIN mata_pelajaran m ON m.id_mapel = mp.id_mapel
                             JOIN guru g ON g.id_guru = mp.id_guru
                             WHERE mp.id_kelas = ? AND mp.status_aktif = 1
                             ORDER BY mp.created_at DESC");
    $mStmt->bind_param("i", $idKelas);
    $mStmt->execute();
    $materiList = $mStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Rapor semester: HANYA yang sudah DIPUBLIKASIKAN!
    $rStmt = $conn->prepare("SELECT r.*, ta.nama_tahun, sem.nama_semester, g.nama_lengkap AS nama_wali, g.nip AS nip_wali
                             FROM rapor r
                             JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = r.id_tahun_ajaran
                             JOIN semester sem ON sem.id_semester = r.id_semester
                             JOIN guru g ON g.id_guru = r.id_wali_guru
                             WHERE r.id_siswa = ? AND r.status_rapor = 'Dipublikasikan'
                             ORDER BY r.id_semester DESC LIMIT 1");
    $rStmt->bind_param("i", $idSiswa);
    $rStmt->execute();
    $rapor = $rStmt->get_result()->fetch_assoc();
    $raporDetails = [];
    if ($rapor) {
        $rdStmt = $conn->prepare("SELECT dr.*, m.kode_mapel, m.nama_mapel, m.kelompok
                                  FROM detail_rapor dr JOIN mata_pelajaran m ON m.id_mapel = dr.id_mapel
                                  WHERE dr.id_rapor = ? ORDER BY m.kelompok ASC, m.nama_mapel ASC");
        $rdStmt->bind_param("i", $rapor['id_rapor']);
        $rdStmt->execute();
        $raporDetails = $rdStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    // Catatan Wali Kelas (hanya Dipublikasikan), Prestasi, Pelanggaran
    $cStmt = $conn->prepare("SELECT c.*, g.nama_lengkap AS nama_guru FROM catatan_siswa c JOIN guru g ON g.id_guru = c.id_guru WHERE c.id_siswa = ? AND c.status_publikasi = 'Dipublikasikan' ORDER BY c.tanggal DESC");
    $cStmt->bind_param("i", $idSiswa);
    $cStmt->execute();
    $catatan = $cStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $pStmt = $conn->prepare("SELECT * FROM prestasi_siswa WHERE id_siswa = ? ORDER BY tanggal DESC");
    $pStmt->bind_param("i", $idSiswa);
    $pStmt->execute();
    $prestasi = $pStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $pelStmt = $conn->prepare("SELECT * FROM pelanggaran_siswa WHERE id_siswa = ? ORDER BY tanggal DESC");
    $pelStmt->bind_param("i", $idSiswa);
    $pelStmt->execute();
    $pelanggaran = $pelStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Notifikasi terpadu milik user siswa
    $nfStmt = $conn->prepare("SELECT * FROM notifikasi WHERE id_user_tujuan = ? ORDER BY created_at DESC LIMIT 50");
    $nfStmt->bind_param("i", $idUser);
    $nfStmt->execute();
    $notifikasi = $nfStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    jsonResponse(true, 'Data akademik siswa dimuat.', [
        'period'         => $period,
        'wali_kelas'     => $waliInfo,
        'guru_mapel'     => $guruMapel,
        'jadwal'         => $jadwal,
        'absensi_daily'  => $absDaily,
        'absensi_detail' => $absensiDetail,
        'nilai'          => $nilaiPub,
        'tugas'          => $tugasList,
        'materi'         => $materiList,
        'rapor'          => $rapor,
        'rapor_details'  => $raporDetails,
        'catatan'        => $catatan,
        'prestasi'       => $prestasi,
        'pelanggaran'    => $pelanggaran,
        'notifikasi'     => $notifikasi,
    ]);
}

if ($action === 'mark_notifications_read') {
    $u1 = $conn->prepare("UPDATE notifikasi SET dibaca = 1 WHERE id_user_tujuan = ?");
    $u1->bind_param("i", $idUser);
    $u1->execute();
    $u2 = $conn->prepare("UPDATE notifikasi_pengingat SET dibaca = 1 WHERE id_siswa = ?");
    $u2->bind_param("i", $idSiswa);
    $u2->execute();
    jsonResponse(true, 'Semua notifikasi ditandai sudah dibaca.');
}

jsonResponse(false, 'Endpoint Akademik Siswa tidak dikenali.');
?>
