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

function assertSiswaInKelasBinaan(mysqli $conn, int $idSiswa, int $idKelas): array {
    $st = $conn->prepare("SELECT * FROM siswa WHERE id_siswa = ? AND id_kelas = ? LIMIT 1");
    $st->bind_param("ii", $idSiswa, $idKelas);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row) {
        http_response_code(403);
        jsonResponse(false, 'Akses ditolak. Siswa bukan anggota kelas binaan Anda.');
    }
    return $row;
}

if ($action === 'overview') {
    // 1. Data siswa kelas binaan + kontak ortu + ringkasan SPP (read-only)
    $stSiswa = $conn->prepare("
        SELECT s.*, u.nama_akun, u.foto_profil,
               (SELECT COUNT(*) FROM tagihan_spp t WHERE t.id_siswa = s.id_siswa AND t.status_bayar = 'Belum Lunas') AS jml_tunggakan,
               (SELECT COALESCE(SUM(total_tagihan),0) FROM tagihan_spp t WHERE t.id_siswa = s.id_siswa AND t.status_bayar = 'Belum Lunas') AS total_tunggakan,
               (SELECT COALESCE(SUM(total_tagihan),0) FROM tagihan_spp t WHERE t.id_siswa = s.id_siswa AND t.status_bayar = 'Lunas') AS total_lunas
        FROM siswa s
        JOIN users u ON u.id_user = s.id_user
        WHERE s.id_kelas = ?
        ORDER BY s.nama_lengkap ASC
    ");
    $stSiswa->bind_param("i", $idKelas);
    $stSiswa->execute();
    $siswaList = $stSiswa->get_result()->fetch_all(MYSQLI_ASSOC);

    // 2. Rekap absensi harian unik seluruh mapel per siswa kelas binaan
    $stAbs = $conn->prepare("
        SELECT d.id_siswa,
               COUNT(*) AS total_hari,
               SUM(CASE WHEN d.has_h > 0 THEN 1 ELSE 0 END) AS hadir,
               SUM(CASE WHEN d.has_h = 0 AND d.has_t > 0 THEN 1 ELSE 0 END) AS terlambat,
               SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s > 0 THEN 1 ELSE 0 END) AS sakit,
               SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i > 0 THEN 1 ELSE 0 END) AS izin,
               SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i = 0 AND d.has_a > 0 THEN 1 ELSE 0 END) AS alpa
        FROM (
            SELECT da.id_siswa, sa.tanggal,
                   MAX(da.status='H') AS has_h, MAX(da.status='T') AS has_t,
                   MAX(da.status='S') AS has_s, MAX(da.status='I') AS has_i, MAX(da.status='A') AS has_a
            FROM detail_absensi da
            JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
            WHERE sa.id_kelas = ? AND sa.id_semester = ?
            GROUP BY da.id_siswa, sa.tanggal
        ) d
        GROUP BY d.id_siswa
    ");
    $stAbs->bind_param("ii", $idKelas, $idSem);
    $stAbs->execute();
    $absMap = [];
    foreach ($stAbs->get_result()->fetch_all(MYSQLI_ASSOC) as $a) {
        $absMap[(int)$a['id_siswa']] = $a;
    }

    // 3. Rekap nilai seluruh mapel pada semester aktif
    $stNil = $conn->prepare("
        SELECT n.*, s.nis, s.nama_lengkap, m.kode_mapel, m.nama_mapel, g.nama_lengkap AS nama_guru
        FROM nilai_siswa n
        JOIN penugasan_guru pg ON pg.id_penugasan = n.id_penugasan
        JOIN siswa s ON s.id_siswa = n.id_siswa
        JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
        JOIN guru g ON g.id_guru = pg.id_guru
        WHERE pg.id_kelas = ? AND n.id_semester = ?
        ORDER BY s.nama_lengkap ASC, m.nama_mapel ASC
    ");
    $stNil->bind_param("ii", $idKelas, $idSem);
    $stNil->execute();
    $nilaiAll = $stNil->get_result()->fetch_all(MYSQLI_ASSOC);

    // 4. Catatan, Prestasi, Pelanggaran
    $stCat = $conn->prepare("SELECT c.*, s.nama_lengkap, s.nis FROM catatan_siswa c JOIN siswa s ON s.id_siswa=c.id_siswa WHERE c.id_kelas=? AND c.id_semester=? ORDER BY c.tanggal DESC, c.id_catatan DESC");
    $stCat->bind_param("ii", $idKelas, $idSem);
    $stCat->execute();
    $catatan = $stCat->get_result()->fetch_all(MYSQLI_ASSOC);

    $stPres = $conn->prepare("SELECT p.*, s.nama_lengkap, s.nis FROM prestasi_siswa p JOIN siswa s ON s.id_siswa=p.id_siswa WHERE p.id_kelas=? AND p.id_semester=? ORDER BY p.tanggal DESC, p.id_prestasi DESC");
    $stPres->bind_param("ii", $idKelas, $idSem);
    $stPres->execute();
    $prestasi = $stPres->get_result()->fetch_all(MYSQLI_ASSOC);

    $stPel = $conn->prepare("SELECT p.*, s.nama_lengkap, s.nis FROM pelanggaran_siswa p JOIN siswa s ON s.id_siswa=p.id_siswa WHERE p.id_kelas=? AND p.id_semester=? ORDER BY p.tanggal DESC, p.id_pelanggaran DESC");
    $stPel->bind_param("ii", $idKelas, $idSem);
    $stPel->execute();
    $pelanggaran = $stPel->get_result()->fetch_all(MYSQLI_ASSOC);

    // 5. Status rapor kelas binaan
    $stRap = $conn->prepare("SELECT * FROM rapor WHERE id_kelas = ? AND id_semester = ?");
    $stRap->bind_param("ii", $idKelas, $idSem);
    $stRap->execute();
    $raporMap = [];
    foreach ($stRap->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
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

    if ($isi === '') jsonResponse(false, 'Isi catatan wajib diisi.');
    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    $ins = $conn->prepare("INSERT INTO catatan_siswa (id_siswa, id_kelas, id_guru, id_semester, jenis, isi, status_publikasi, tanggal) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $ins->bind_param("iiiissss", $id_siswa, $idKelas, $idGuru, $idSem, $jenis, $isi, $pub, $tanggal);
    $ins->execute();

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

    if ($judul === '') jsonResponse(false, 'Judul prestasi wajib diisi.');
    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    $ins = $conn->prepare("INSERT INTO prestasi_siswa (id_siswa, id_kelas, id_guru, id_semester, judul_prestasi, tingkat, tanggal, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $ins->bind_param("iiiissss", $id_siswa, $idKelas, $idGuru, $idSem, $judul, $tingkat, $tanggal, $ket);
    $ins->execute();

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

    if ($jenis === '') jsonResponse(false, 'Jenis pelanggaran wajib diisi.');
    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    $ins = $conn->prepare("INSERT INTO pelanggaran_siswa (id_siswa, id_kelas, id_guru, id_semester, jenis_pelanggaran, kategori, poin, tindak_lanjut, tanggal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $ins->bind_param("iiiississ", $id_siswa, $idKelas, $idGuru, $idSem, $jenis, $kategori, $poin, $tindak, $tanggal);
    $ins->execute();

    sendNotification($conn, (int)$sw['id_user'], $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')', 'Akademik', 'Pemberitahuan Kedisiplinan (' . $kategori . ')', "Tercatat pelanggaran: {$jenis} ({$poin} poin). Tindak lanjut: " . ($tindak ?: 'Pembinaan wali kelas'));
    jsonResponse(true, 'Catatan pelanggaran siswa berhasil dicatat.');
}

if ($action === 'generate_rapor') {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $catatanWali = trim($_POST['catatan_wali'] ?? '');
    $statusRapor = ($_POST['status_rapor'] ?? 'Draft') === 'Dipublikasikan' ? 'Dipublikasikan' : 'Draft';

    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    // Ambil seluruh nilai siswa semester ini
    $nStmt = $conn->prepare("
        SELECT pg.id_mapel, n.kkm, COALESCE(n.nilai_final, n.nilai_akhir, 0) AS nilai_akhir,
               n.status_ketuntasan, n.catatan_perkembangan, m.nama_mapel
        FROM nilai_siswa n
        JOIN penugasan_guru pg ON pg.id_penugasan = n.id_penugasan
        JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
        WHERE n.id_siswa = ? AND n.id_semester = ? AND COALESCE(n.nilai_final, n.nilai_akhir) IS NOT NULL
    ");
    $nStmt->bind_param("ii", $id_siswa, $idSem);
    $nStmt->execute();
    $grades = $nStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Hitung absensi harian unik semester ini
    $abStmt = $conn->prepare("
        SELECT
          SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s > 0 THEN 1 ELSE 0 END) AS sakit,
          SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i > 0 THEN 1 ELSE 0 END) AS izin,
          SUM(CASE WHEN d.has_h = 0 AND d.has_t = 0 AND d.has_s = 0 AND d.has_i = 0 AND d.has_a > 0 THEN 1 ELSE 0 END) AS alpa
        FROM (
            SELECT sa.tanggal, MAX(da.status='H') AS has_h, MAX(da.status='T') AS has_t,
                   MAX(da.status='S') AS has_s, MAX(da.status='I') AS has_i, MAX(da.status='A') AS has_a
            FROM detail_absensi da
            JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi
            WHERE da.id_siswa = ? AND sa.id_semester = ?
            GROUP BY sa.tanggal
        ) d
    ");
    $abStmt->bind_param("ii", $id_siswa, $idSem);
    $abStmt->execute();
    $ab = $abStmt->get_result()->fetch_assoc() ?: ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
    $sakit = (int)($ab['sakit'] ?? 0);
    $izin = (int)($ab['izin'] ?? 0);
    $alpa = (int)($ab['alpa'] ?? 0);

    $avg = 0.0;
    if (count($grades) > 0) {
        $avg = round(array_sum(array_map(fn($g) => (float)$g['nilai_akhir'], $grades)) / count($grades), 2);
    }

    $conn->begin_transaction();
    try {
        $pubAt = $statusRapor === 'Dipublikasikan' ? date('Y-m-d H:i:s') : null;
        $upR = $conn->prepare("
            INSERT INTO rapor (id_siswa, id_kelas, id_tahun_ajaran, id_semester, id_wali_guru, rata_rata, total_sakit, total_izin, total_alpa, catatan_wali, status_rapor, published_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              id_wali_guru=VALUES(id_wali_guru), rata_rata=VALUES(rata_rata),
              total_sakit=VALUES(total_sakit), total_izin=VALUES(total_izin), total_alpa=VALUES(total_alpa),
              catatan_wali=VALUES(catatan_wali), status_rapor=VALUES(status_rapor),
              published_at=IF(VALUES(status_rapor)='Dipublikasikan', COALESCE(published_at, NOW()), published_at)
        ");
        $upR->bind_param("iiiiidiiisss", $id_siswa, $idKelas, $idTa, $idSem, $idGuru, $avg, $sakit, $izin, $alpa, $catatanWali, $statusRapor, $pubAt);
        $upR->execute();

        $rIdStmt = $conn->prepare("SELECT id_rapor FROM rapor WHERE id_siswa = ? AND id_semester = ?");
        $rIdStmt->bind_param("ii", $id_siswa, $idSem);
        $rIdStmt->execute();
        $idRapor = (int)$rIdStmt->get_result()->fetch_assoc()['id_rapor'];

        $upDr = $conn->prepare("
            INSERT INTO detail_rapor (id_rapor, id_mapel, kkm, nilai_akhir, predikat, status_ketuntasan, deskripsi)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              kkm=VALUES(kkm), nilai_akhir=VALUES(nilai_akhir), predikat=VALUES(predikat),
              status_ketuntasan=VALUES(status_ketuntasan), deskripsi=VALUES(deskripsi)
        ");
        foreach ($grades as $g) {
            $na = (float)$g['nilai_akhir'];
            $kkm = (float)$g['kkm'];
            $pred = $na >= 90 ? 'A' : ($na >= 80 ? 'B' : ($na >= $kkm ? 'C' : 'D'));
            $ket = $na >= $kkm ? 'Tuntas' : 'Perlu Remedial';
            $desc = $g['catatan_perkembangan'] ?: ($ket === 'Tuntas' ? 'Menunjukkan penguasaan kompetensi dengan baik.' : 'Memerlukan pendampingan dan remedial kompetensi.');
            $upDr->bind_param("iiddsss", $idRapor, $g['id_mapel'], $kkm, $na, $pred, $ket, $desc);
            $upDr->execute();
        }

        if ($avg > 0) {
            $uSw = $conn->prepare("UPDATE siswa SET rata_rata_rapor = ? WHERE id_siswa = ?");
            $uSw->bind_param("di", $avg, $id_siswa);
            $uSw->execute();
        }

        if ($statusRapor === 'Dipublikasikan') {
            sendNotification($conn, (int)$sw['id_user'], $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')', 'Akademik', 'Rapor Semester Dipublikasikan', "Rapor semester {$wali['nama_semester']} TA {$wali['nama_tahun']} telah dipublikasikan dengan rata-rata {$avg}.");
        }

        $conn->commit();
        jsonResponse(true, "Rapor {$sw['nama_lengkap']} berhasil disusun ({$statusRapor}).", ['id_rapor' => $idRapor]);
    } catch (Throwable $e) {
        $conn->rollback();
        jsonResponse(false, 'Gagal menyusun rapor: ' . $e->getMessage());
    }
}

if ($action === 'get_rapor_detail') {
    $id_siswa = (int)($_GET['id_siswa'] ?? 0);
    $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);

    $rStmt = $conn->prepare("SELECT r.*, ta.nama_tahun, sem.nama_semester, g.nama_lengkap AS nama_wali, g.nip AS nip_wali
                             FROM rapor r
                             JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = r.id_tahun_ajaran
                             JOIN semester sem ON sem.id_semester = r.id_semester
                             JOIN guru g ON g.id_guru = r.id_wali_guru
                             WHERE r.id_siswa = ? AND r.id_semester = ? LIMIT 1");
    $rStmt->bind_param("ii", $id_siswa, $idSem);
    $rStmt->execute();
    $rapor = $rStmt->get_result()->fetch_assoc();
    if (!$rapor) jsonResponse(false, 'Rapor siswa ini belum disusun. Klik Susun Rapor terlebih dahulu.');

    $dStmt = $conn->prepare("SELECT dr.*, m.kode_mapel, m.nama_mapel, m.kelompok
                             FROM detail_rapor dr JOIN mata_pelajaran m ON m.id_mapel = dr.id_mapel
                             WHERE dr.id_rapor = ? ORDER BY m.kelompok ASC, m.nama_mapel ASC");
    $dStmt->bind_param("i", $rapor['id_rapor']);
    $dStmt->execute();
    $details = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);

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
    if ($pesan === '') jsonResponse(false, 'Isi pemberitahuan tidak boleh kosong.');

    $pengirim = $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')';
    if ($id_siswa > 0) {
        $sw = assertSiswaInKelasBinaan($conn, $id_siswa, $idKelas);
        sendNotification($conn, (int)$sw['id_user'], $pengirim, 'Akademik', $judul, $pesan);
        jsonResponse(true, "Pemberitahuan akademik berhasil dikirim ke {$sw['nama_lengkap']}.");
    } else {
        $st = $conn->prepare("SELECT id_user FROM siswa WHERE id_kelas = ?");
        $st->bind_param("i", $idKelas);
        $st->execute();
        $cnt = 0;
        foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            sendNotification($conn, (int)$row['id_user'], $pengirim, 'Akademik', $judul, $pesan);
            $cnt++;
        }
        jsonResponse(true, "Pemberitahuan akademik berhasil dikirim ke seluruh siswa kelas {$wali['nama_kelas']} ($cnt akun).");
    }
}

jsonResponse(false, 'Endpoint Kelas Binaan tidak dikenali.');
?>
