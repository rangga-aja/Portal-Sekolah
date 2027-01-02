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
    $waliInfo = dbFetchOne(
        $conn,
        "SELECT g.nama_lengkap, g.nip, g.no_hp, g.email
         FROM penugasan_wali_kelas pwk
         JOIN guru g ON g.id_guru = pwk.id_guru
         WHERE pwk.id_kelas = ? AND pwk.id_semester = ? AND pwk.status_aktif = TRUE
         LIMIT 1",
        [$idKelas, $idSem]
    );

    $jadwal = dbFetchAll(
        $conn,
        "SELECT j.*, m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru
         FROM jadwal_pelajaran j
         JOIN mata_pelajaran m ON m.id_mapel = j.id_mapel
         JOIN guru g ON g.id_guru = j.id_guru
         WHERE j.id_kelas = ? AND j.id_semester = ? AND j.status_aktif = TRUE
         ORDER BY CASE j.hari
                    WHEN 'Senin' THEN 1 WHEN 'Selasa' THEN 2 WHEN 'Rabu' THEN 3
                    WHEN 'Kamis' THEN 4 WHEN 'Jumat' THEN 5 WHEN 'Sabtu' THEN 6 ELSE 7 END,
                  j.jam_mulai ASC",
        [$idKelas, $idSem]
    );

    $guruMapel = dbFetchAll(
        $conn,
        "SELECT m.kode_mapel, m.nama_mapel, m.kkm, g.nama_lengkap AS nama_guru
         FROM penugasan_guru pg
         JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
         JOIN guru g ON g.id_guru = pg.id_guru
         WHERE pg.id_kelas = ? AND pg.id_semester = ? AND pg.status_aktif = TRUE
         ORDER BY m.nama_mapel ASC",
        [$idKelas, $idSem]
    );

    $absensiDetail = dbFetchAll(
        $conn,
        "SELECT sa.tanggal, sa.jam_pelajaran, sa.pertemuan_ke, m.nama_mapel, g.nama_lengkap AS nama_guru,
                da.status, da.keterangan
         FROM detail_absensi da
         JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
         JOIN mata_pelajaran m ON m.id_mapel = sa.id_mapel
         JOIN guru g ON g.id_guru = sa.id_guru
         WHERE da.id_siswa = ? AND sa.id_semester = ?
         ORDER BY sa.tanggal DESC, sa.id_sesi DESC
         LIMIT 100",
        [$idSiswa, $idSem]
    );

    $absDaily = dbFetchOne(
        $conn,
        "SELECT COUNT(*) AS total_hari,
                COALESCE(SUM(CASE WHEN d.has_h > 0 THEN 1 ELSE 0 END), 0) AS hadir,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t > 0 THEN 1 ELSE 0 END), 0) AS terlambat,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s > 0 THEN 1 ELSE 0 END), 0) AS sakit,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i > 0 THEN 1 ELSE 0 END), 0) AS izin,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i = 0 AND d.has_a > 0 THEN 1 ELSE 0 END), 0) AS alpa
         FROM (
            SELECT sa.tanggal,
                   MAX(CASE WHEN da.status = 'H' THEN 1 ELSE 0 END) AS has_h,
                   MAX(CASE WHEN da.status = 'T' THEN 1 ELSE 0 END) AS has_t,
                   MAX(CASE WHEN da.status = 'S' THEN 1 ELSE 0 END) AS has_s,
                   MAX(CASE WHEN da.status = 'I' THEN 1 ELSE 0 END) AS has_i,
                   MAX(CASE WHEN da.status = 'A' THEN 1 ELSE 0 END) AS has_a
            FROM detail_absensi da
            JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
            WHERE da.id_siswa = ? AND sa.id_semester = ?
            GROUP BY sa.tanggal
         ) d",
        [$idSiswa, $idSem]
    ) ?: ['total_hari' => 0, 'hadir' => 0, 'terlambat' => 0, 'sakit' => 0, 'izin' => 0, 'alpa' => 0];
    $totH = (int)($absDaily['total_hari'] ?? 0);
    $absDaily['persen'] = $totH > 0 ? round((((int)$absDaily['hadir'] + (int)$absDaily['terlambat']) / $totH) * 100, 1) : (float)$siswa['persen_kehadiran'];

    $nilaiPub = dbFetchAll(
        $conn,
        "SELECT n.nilai_tugas, n.nilai_kuis, n.nilai_uh, n.nilai_praktikum, n.nilai_uts, n.nilai_uas,
                n.nilai_akhir, n.nilai_remedial, n.nilai_final, n.kkm, n.status_ketuntasan,
                n.catatan_perkembangan, n.published_at, m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru
         FROM nilai_siswa n
         JOIN penugasan_guru pg ON pg.id_penugasan = n.id_penugasan
         JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
         JOIN guru g ON g.id_guru = pg.id_guru
         WHERE n.id_siswa = ? AND n.id_semester = ? AND n.status_publikasi = 'Dipublikasikan'
         ORDER BY m.nama_mapel ASC",
        [$idSiswa, $idSem]
    );

    $tugasList = dbFetchAll(
        $conn,
        "SELECT t.id_tugas, t.judul, t.deskripsi, t.lampiran_file, t.lampiran_nama, t.deadline,
                m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru,
                pt.id_pengumpulan, pt.catatan_siswa, pt.file_jawaban, pt.nama_file_asli, pt.waktu_kumpul,
                CASE WHEN pt.publikasi_nilai = TRUE THEN pt.nilai ELSE NULL END AS nilai_tugas,
                CASE WHEN pt.publikasi_nilai = TRUE THEN pt.feedback_guru ELSE NULL END AS feedback_guru,
                pt.status_nilai, pt.publikasi_nilai
         FROM tugas t
         JOIN mata_pelajaran m ON m.id_mapel = t.id_mapel
         JOIN guru g ON g.id_guru = t.id_guru
         LEFT JOIN pengumpulan_tugas pt ON pt.id_tugas = t.id_tugas AND pt.id_siswa = ?
         WHERE t.id_kelas = ? AND t.status_aktif = TRUE
         ORDER BY t.deadline ASC",
        [$idSiswa, $idKelas]
    );

    $materiList = dbFetchAll(
        $conn,
        "SELECT mp.id_materi, mp.judul, mp.deskripsi, mp.lampiran_file, mp.lampiran_nama, mp.created_at,
                m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru
         FROM materi_pembelajaran mp
         JOIN mata_pelajaran m ON m.id_mapel = mp.id_mapel
         JOIN guru g ON g.id_guru = mp.id_guru
         WHERE mp.id_kelas = ? AND mp.status_aktif = TRUE
         ORDER BY mp.created_at DESC",
        [$idKelas]
    );

    $rapor = dbFetchOne(
        $conn,
        "SELECT r.*, ta.nama_tahun, sem.nama_semester, g.nama_lengkap AS nama_wali, g.nip AS nip_wali
         FROM rapor r
         JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = r.id_tahun_ajaran
         JOIN semester sem ON sem.id_semester = r.id_semester
         JOIN guru g ON g.id_guru = r.id_wali_guru
         WHERE r.id_siswa = ? AND r.status_rapor = 'Dipublikasikan'
         ORDER BY r.id_semester DESC
         LIMIT 1",
        [$idSiswa]
    );
    $raporDetails = [];
    if ($rapor) {
        $raporDetails = dbFetchAll(
            $conn,
            "SELECT dr.*, m.kode_mapel, m.nama_mapel, m.kelompok
             FROM detail_rapor dr
             JOIN mata_pelajaran m ON m.id_mapel = dr.id_mapel
             WHERE dr.id_rapor = ?
             ORDER BY m.kelompok ASC, m.nama_mapel ASC",
            [(int)$rapor['id_rapor']]
        );
    }

    $catatan = dbFetchAll(
        $conn,
        "SELECT c.*, g.nama_lengkap AS nama_guru
         FROM catatan_siswa c
         JOIN guru g ON g.id_guru = c.id_guru
         WHERE c.id_siswa = ? AND c.status_publikasi = 'Dipublikasikan'
         ORDER BY c.tanggal DESC",
        [$idSiswa]
    );

    $prestasi = dbFetchAll($conn, "SELECT * FROM prestasi_siswa WHERE id_siswa = ? ORDER BY tanggal DESC", [$idSiswa]);
    $pelanggaran = dbFetchAll($conn, "SELECT * FROM pelanggaran_siswa WHERE id_siswa = ? ORDER BY tanggal DESC", [$idSiswa]);
    $notifikasi = dbFetchAll($conn, "SELECT * FROM notifikasi WHERE id_user_tujuan = ? ORDER BY created_at DESC LIMIT 50", [$idUser]);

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
    dbExecute($conn, "UPDATE notifikasi SET dibaca = TRUE WHERE id_user_tujuan = ?", [$idUser]);
    dbExecute($conn, "UPDATE notifikasi_pengingat SET dibaca = TRUE WHERE id_siswa = ?", [$idSiswa]);
    jsonResponse(true, 'Semua notifikasi ditandai sudah dibaca.');
}

jsonResponse(false, 'Endpoint Akademik Siswa tidak dikenali.');
