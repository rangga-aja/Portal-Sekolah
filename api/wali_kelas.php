<?php
require_once __DIR__ . '/../config/database.php';

// RBAC Ketat: HANYA Guru yang sedang menjadi Wali Kelas aktif yang dapat mengakses endpoint ini!
$ctx = requireWaliKelasContext($conn);
$guru = $ctx['guru'];
$wali = $ctx['wali'];
$idGuru = (int)$guru['id_guru'];
$idKelas = (int)$wali['id_kelas'];
$idSem = (int)$wali['id_semester'];
$idTa = (int)$wali['id_tahun_ajaran'];

verifyCsrfToken();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

function assertSiswaInKelasBinaan(PDO $conn, int $idSiswa, int $idKelas): array {
    $row = dbFetchOne($conn, "SELECT * FROM siswa WHERE id_siswa = ? AND id_kelas = ? LIMIT 1", [$idSiswa, $idKelas]);
    if (!$row) {
        http_response_code(403);
        jsonResponse(false, 'Akses ditolak. Siswa bukan anggota kelas binaan Anda.');
    }
    return $row;
}

if ($action === 'overview') {
    $siswaList = dbFetchAll(
        $conn,
        "SELECT s.*, u.nama_akun, u.foto_profil,
                (SELECT COUNT(*) FROM tagihan_spp t WHERE t.id_siswa = s.id_siswa AND t.status_bayar = 'Belum Lunas') AS jml_tunggakan,
                (SELECT COALESCE(SUM(total_tagihan), 0) FROM tagihan_spp t WHERE t.id_siswa = s.id_siswa AND t.status_bayar = 'Belum Lunas') AS total_tunggakan,
                (SELECT COALESCE(SUM(total_tagihan), 0) FROM tagihan_spp t WHERE t.id_siswa = s.id_siswa AND t.status_bayar = 'Lunas') AS total_lunas
         FROM siswa s
         JOIN users u ON u.id_user = s.id_user
         WHERE s.id_kelas = ?
         ORDER BY s.nama_lengkap ASC",
        [$idKelas]
    );

    $absRows = dbFetchAll(
        $conn,
        "SELECT d.id_siswa,
                COUNT(*) AS total_hari,
                COALESCE(SUM(CASE WHEN d.has_h > 0 THEN 1 ELSE 0 END), 0) AS hadir,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t > 0 THEN 1 ELSE 0 END), 0) AS terlambat,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s > 0 THEN 1 ELSE 0 END), 0) AS sakit,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i > 0 THEN 1 ELSE 0 END), 0) AS izin,
                COALESCE(SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i = 0 AND d.has_a > 0 THEN 1 ELSE 0 END), 0) AS alpa
         FROM (
            SELECT da.id_siswa, sa.tanggal,
                   MAX(CASE WHEN da.status = 'H' THEN 1 ELSE 0 END) AS has_h,
                   MAX(CASE WHEN da.status = 'T' THEN 1 ELSE 0 END) AS has_t,
                   MAX(CASE WHEN da.status = 'S' THEN 1 ELSE 0 END) AS has_s,
                   MAX(CASE WHEN da.status = 'I' THEN 1 ELSE 0 END) AS has_i,
                   MAX(CASE WHEN da.status = 'A' THEN 1 ELSE 0 END) AS has_a
            FROM detail_absensi da
            JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
            WHERE sa.id_kelas = ? AND sa.id_semester = ?
            GROUP BY da.id_siswa, sa.tanggal
         ) d
         GROUP BY d.id_siswa",
        [$idKelas, $idSem]
    );
    $absMap = [];
    foreach ($absRows as $a) {
        $absMap[(int)$a['id_siswa']] = $a;
    }

    $nilaiAll = dbFetchAll(
        $conn,
        "SELECT n.*, s.nis, s.nama_lengkap, m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru
         FROM nilai_siswa n
         JOIN penugasan_guru pg ON pg.id_penugasan = n.id_penugasan
         JOIN siswa s ON s.id_siswa = n.id_siswa
         JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
         JOIN guru g ON g.id_guru = pg.id_guru
         WHERE pg.id_kelas = ? AND n.id_semester = ?
         ORDER BY s.nama_lengkap ASC, m.nama_mapel ASC",
        [$idKelas, $idSem]
    );

    $catatan = dbFetchAll(
        $conn,
        "SELECT c.*, s.nama_lengkap, s.nis
         FROM catatan_siswa c
         JOIN siswa s ON s.id_siswa = c.id_siswa
         WHERE c.id_kelas = ? AND c.id_semester = ?
         ORDER BY c.tanggal DESC, c.id_catatan DESC",
        [$idKelas, $idSem]
    );

    $prestasi = dbFetchAll(
        $conn,
        "SELECT p.*, s.nama_lengkap, s.nis
         FROM prestasi_siswa p
         JOIN siswa s ON s.id_siswa = p.id_siswa
         WHERE p.id_kelas = ? AND p.id_semester = ?
         ORDER BY p.tanggal DESC, p.id_prestasi DESC",
        [$idKelas, $idSem]
    );

    $pelanggaran = dbFetchAll(
        $conn,
        "SELECT p.*, s.nama_lengkap, s.nis
         FROM pelanggaran_siswa p
         JOIN siswa s ON s.id_siswa = p.id_siswa
         WHERE p.id_kelas = ? AND p.id_semester = ?
         ORDER BY p.tanggal DESC, p.id_pelanggaran DESC",
        [$idKelas, $idSem]
    );

    $raporRows = dbFetchAll($conn, "SELECT * FROM rapor WHERE id_kelas = ? AND id_semester = ?", [$idKelas, $idSem]);
    $raporMap = [];
    foreach ($raporRows as $r) {
        $raporMap[(int)$r['id_siswa']] = $r;
    }

    foreach ($siswaList as &$sw) {
        $sid = (int)$sw['id_siswa'];
        $ab = $absMap[$sid] ?? ['total_hari' => 0, 'hadir' => 0, 'terlambat' => 0, 'sakit' => 0, 'izin' => 0, 'alpa' => 0];
        $sw['absensi'] = $ab;
        $totH = (int)$ab['total_hari'];
        $sw['persen_hadir_real'] = $totH > 0 ? round((((int)$ab['hadir'] + (int)$ab['terlambat']) / $totH) * 100, 1) : (float)$sw['persen_kehadiran'];
        $sw['rapor'] = $raporMap[$sid] ?? null;
    }
    unset($sw);

    jsonResponse(true, 'Data Kelas Binaan dimuat.', [
        'wali'        => $wali,
        'siswa'       => $siswaList,
        'nilai_all'   => $nilaiAll,
        'catatan'     => $catatan,
        'prestasi'    => $prestasi,
        'pelanggaran' => $pelanggaran,
    ]);
}

if ($action === 'save_catatan') {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $jenis = in_array($_POST['jenis'] ?? 'Catatan Wali Kelas', ['Perilaku', 'Akademik', 'Catatan Wali Kelas'], true) ? $_POST['jenis'] : 'Catatan Wali Kelas';
    $isi = trim($_POST['isi'] ?? '');
    $pub = ($_POST['status_publikasi'] ?? 'Dipublikasikan') === 'Draft' ? 'Draft' : 'Dipublikasikan';
    $tanggal = !empty($_POST['tanggal']) ? trim((string)$_POST['tanggal']) : date('Y-m-d');

    if ($isi === '') {
        jsonResponse(false, 'Isi catatan wajib diisi.');
    }
    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    dbExecute(
        $conn,
        "INSERT INTO catatan_siswa (id_siswa, id_kelas, id_guru, id_semester, jenis, isi, status_publikasi, tanggal)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        [$id_siswa, $idKelas, $idGuru, $idSem, $jenis, $isi, $pub, $tanggal]
    );

    if ($pub === 'Dipublikasikan') {
        sendNotification($conn, (int)$sw['id_user'], $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')', 'Akademik', $jenis . ' Baru', $isi);
    }
    jsonResponse(true, 'Catatan siswa berhasil disimpan.');
}

if ($action === 'save_prestasi') {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $judul = trim($_POST['judul_prestasi'] ?? '');
    $tingkat = in_array($_POST['tingkat'] ?? 'Sekolah', ['Sekolah', 'Kecamatan', 'Kota', 'Provinsi', 'Nasional', 'Internasional'], true) ? $_POST['tingkat'] : 'Sekolah';
    $tanggal = !empty($_POST['tanggal']) ? trim((string)$_POST['tanggal']) : date('Y-m-d');
    $ket = trim($_POST['keterangan'] ?? '');

    if ($judul === '') {
        jsonResponse(false, 'Judul prestasi wajib diisi.');
    }
    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    dbExecute(
        $conn,
        "INSERT INTO prestasi_siswa (id_siswa, id_kelas, id_guru, id_semester, judul_prestasi, tingkat, tanggal, keterangan)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        [$id_siswa, $idKelas, $idGuru, $idSem, $judul, $tingkat, $tanggal, $ket !== '' ? $ket : null]
    );

    sendNotification($conn, (int)$sw['id_user'], $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')', 'Akademik', 'Prestasi Tercatat: ' . $judul, "Selamat atas prestasi tingkat {$tingkat}: {$judul}.");
    jsonResponse(true, 'Catatan prestasi siswa berhasil disimpan.');
}

if ($action === 'save_pelanggaran') {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $jenis = trim($_POST['jenis_pelanggaran'] ?? '');
    $kategori = in_array($_POST['kategori'] ?? 'Ringan', ['Ringan', 'Sedang', 'Berat'], true) ? $_POST['kategori'] : 'Ringan';
    $poin = max(1, (int)($_POST['poin'] ?? 5));
    $tindak = trim($_POST['tindak_lanjut'] ?? '');
    $tanggal = !empty($_POST['tanggal']) ? trim((string)$_POST['tanggal']) : date('Y-m-d');

    if ($jenis === '') {
        jsonResponse(false, 'Jenis pelanggaran wajib diisi.');
    }
    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    dbExecute(
        $conn,
        "INSERT INTO pelanggaran_siswa (id_siswa, id_kelas, id_guru, id_semester, jenis_pelanggaran, kategori, poin, tindak_lanjut, tanggal)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$id_siswa, $idKelas, $idGuru, $idSem, $jenis, $kategori, $poin, $tindak !== '' ? $tindak : null, $tanggal]
    );

    sendNotification($conn, (int)$sw['id_user'], $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')', 'Akademik', 'Pemberitahuan Kedisiplinan (' . $kategori . ')', "Tercatat pelanggaran: {$jenis} ({$poin} poin). Tindak lanjut: " . ($tindak ?: 'Pembinaan wali kelas'));
    jsonResponse(true, 'Catatan pelanggaran siswa berhasil dicatat.');
}

if ($action === 'generate_rapor') {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $catatanWali = trim($_POST['catatan_wali'] ?? '');
    $statusRapor = ($_POST['status_rapor'] ?? 'Draft') === 'Dipublikasikan' ? 'Dipublikasikan' : 'Draft';

    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    $grades = dbFetchAll(
        $conn,
        "SELECT pg.id_mapel, n.kkm, COALESCE(n.nilai_final, n.nilai_akhir, 0) AS nilai_akhir,
                n.status_ketuntasan, n.catatan_perkembangan, m.nama_mapel
         FROM nilai_siswa n
         JOIN penugasan_guru pg ON pg.id_penugasan = n.id_penugasan
         JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
         WHERE n.id_siswa = ? AND n.id_semester = ? AND COALESCE(n.nilai_final, n.nilai_akhir) IS NOT NULL",
        [$id_siswa, $idSem]
    );

    $ab = dbFetchOne(
        $conn,
        "SELECT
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
        [$id_siswa, $idSem]
    ) ?: ['sakit' => 0, 'izin' => 0, 'alpa' => 0];

    $sakit = (int)($ab['sakit'] ?? 0);
    $izin = (int)($ab['izin'] ?? 0);
    $alpa = (int)($ab['alpa'] ?? 0);

    $avg = 0.0;
    if (count($grades) > 0) {
        $avg = round(array_sum(array_map(fn($g) => (float)$g['nilai_akhir'], $grades)) / count($grades), 2);
    }

    $conn->beginTransaction();
    try {
        $pubAt = $statusRapor === 'Dipublikasikan' ? date('Y-m-d H:i:s') : null;
        $rapRow = dbFetchOne(
            $conn,
            "INSERT INTO rapor (id_siswa, id_kelas, id_tahun_ajaran, id_semester, id_wali_guru, rata_rata, total_sakit, total_izin, total_alpa, catatan_wali, status_rapor, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (id_siswa, id_semester) DO UPDATE SET
               id_wali_guru = EXCLUDED.id_wali_guru,
               rata_rata = EXCLUDED.rata_rata,
               total_sakit = EXCLUDED.total_sakit,
               total_izin = EXCLUDED.total_izin,
               total_alpa = EXCLUDED.total_alpa,
               catatan_wali = EXCLUDED.catatan_wali,
               status_rapor = EXCLUDED.status_rapor,
               published_at = CASE WHEN EXCLUDED.status_rapor = 'Dipublikasikan'
                                   THEN COALESCE(rapor.published_at, NOW())
                                   ELSE rapor.published_at END
             RETURNING id_rapor",
            [$id_siswa, $idKelas, $idTa, $idSem, $idGuru, $avg, $sakit, $izin, $alpa, $catatanWali, $statusRapor, $pubAt]
        );
        $idRapor = (int)$rapRow['id_rapor'];

        $upDr = $conn->prepare(
            "INSERT INTO detail_rapor (id_rapor, id_mapel, kkm, nilai_akhir, predikat, status_ketuntasan, deskripsi)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (id_rapor, id_mapel) DO UPDATE SET
               kkm = EXCLUDED.kkm,
               nilai_akhir = EXCLUDED.nilai_akhir,
               predikat = EXCLUDED.predikat,
               status_ketuntasan = EXCLUDED.status_ketuntasan,
               deskripsi = EXCLUDED.deskripsi"
        );
        foreach ($grades as $g) {
            $na = (float)$g['nilai_akhir'];
            $kkm = (float)$g['kkm'];
            $pred = $na >= 90 ? 'A' : ($na >= 80 ? 'B' : ($na >= $kkm ? 'C' : 'D'));
            $ket = $na >= $kkm ? 'Tuntas' : 'Perlu Remedial';
            $desc = $g['catatan_perkembangan'] ?: ($ket === 'Tuntas' ? 'Menunjukkan penguasaan kompetensi dengan baik.' : 'Memerlukan pendampingan dan remedial kompetensi.');
            dbBindAndExecute($upDr, [$idRapor, (int)$g['id_mapel'], $kkm, $na, $pred, $ket, $desc]);
        }

        if ($avg > 0) {
            dbExecute($conn, "UPDATE siswa SET rata_rata_rapor = ? WHERE id_siswa = ?", [$avg, $id_siswa]);
        }

        if ($statusRapor === 'Dipublikasikan') {
            sendNotification($conn, (int)$sw['id_user'], $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')', 'Akademik', 'Rapor Semester Dipublikasikan', "Rapor semester {$wali['nama_semester']} TA {$wali['nama_tahun']} telah dipublikasikan dengan rata-rata {$avg}.");
        }

        $conn->commit();
        jsonResponse(true, "Rapor {$sw['nama_lengkap']} berhasil disusun ({$statusRapor}).", ['id_rapor' => $idRapor]);
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        jsonResponse(false, 'Gagal menyusun rapor: ' . $e->getMessage());
    }
}

if ($action === 'get_rapor_detail') {
    $id_siswa = (int)($_GET['id_siswa'] ?? 0);
    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    $rapor = dbFetchOne(
        $conn,
        "SELECT r.*, ta.nama_tahun, sem.nama_semester, g.nama_lengkap AS nama_wali, g.nip AS nip_wali
         FROM rapor r
         JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = r.id_tahun_ajaran
         JOIN semester sem ON sem.id_semester = r.id_semester
         JOIN guru g ON g.id_guru = r.id_wali_guru
         WHERE r.id_siswa = ? AND r.id_semester = ?
         LIMIT 1",
        [$id_siswa, $idSem]
    );
    if (!$rapor) {
        jsonResponse(false, 'Rapor siswa ini belum disusun. Klik Susun Rapor terlebih dahulu.');
    }

    $details = dbFetchAll(
        $conn,
        "SELECT dr.*, m.kode_mapel, m.nama_mapel, m.kelompok
         FROM detail_rapor dr
         JOIN mata_pelajaran m ON m.id_mapel = dr.id_mapel
         WHERE dr.id_rapor = ?
         ORDER BY m.kelompok ASC, m.nama_mapel ASC",
        [(int)$rapor['id_rapor']]
    );

    jsonResponse(true, 'Detail rapor dimuat.', [
        'siswa'   => $sw,
        'wali'    => $wali,
        'rapor'   => $rapor,
        'details' => $details,
    ]);
}

if ($action === 'send_academic_notice') {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $judul = trim($_POST['judul'] ?? 'Pemberitahuan Akademik Wali Kelas');
    $pesan = trim($_POST['pesan'] ?? '');
    if ($pesan === '') {
        jsonResponse(false, 'Isi pemberitahuan tidak boleh kosong.');
    }

    $pengirim = $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')';
    if ($id_siswa > 0) {
        $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);
        sendNotification($conn, (int)$sw['id_user'], $pengirim, 'Akademik', $judul, $pesan);
        jsonResponse(true, "Pemberitahuan akademik berhasil dikirim ke {$sw['nama_lengkap']}.");
    } else {
        $rows = dbFetchAll($conn, "SELECT id_user FROM siswa WHERE id_kelas = ?", [$idKelas]);
        $cnt = 0;
        foreach ($rows as $row) {
            sendNotification($conn, (int)$row['id_user'], $pengirim, 'Akademik', $judul, $pesan);
            $cnt++;
        }
        jsonResponse(true, "Pemberitahuan akademik berhasil dikirim ke seluruh siswa kelas {$wali['nama_kelas']} ($cnt akun).");
    }
}

jsonResponse(false, 'Endpoint Kelas Binaan tidak dikenali.');
