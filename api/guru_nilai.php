<?php
require_once __DIR__ . '/../config/database.php';

$guru = requireGuruContext($conn);
$idGuru = (int)$guru['id_guru'];
$idUser = (int)$_SESSION['id_user'];
verifyCsrfToken();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'load_grades') {
    $id_penugasan = (int)($_GET['id_penugasan'] ?? 0);
    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);
    $cfg = getPenugasanWeightsAndKkm($conn, $id_penugasan, (float)$pg['kkm']);

    $stmt = $conn->prepare("
        SELECT s.id_siswa, s.nis, s.nama_lengkap,
               n.id_nilai, n.nilai_tugas, n.nilai_kuis, n.nilai_uh, n.nilai_praktikum,
               n.nilai_uts, n.nilai_uas, n.nilai_akhir, n.nilai_remedial, n.nilai_final,
               n.kkm, n.status_ketuntasan, n.catatan_perkembangan, n.status_publikasi, n.published_at
        FROM siswa s
        LEFT JOIN nilai_siswa n ON n.id_siswa = s.id_siswa AND n.id_penugasan = ?
        WHERE s.id_kelas = ?
        ORDER BY s.nama_lengkap ASC
    ");
    $stmt->bind_param("ii", $id_penugasan, $pg['id_kelas']);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    jsonResponse(true, 'Data nilai dimuat.', [
        'penugasan' => $pg,
        'weights'   => $cfg['weights'],
        'kkm'       => $cfg['kkm'],
        'students'  => $rows,
    ]);
}

if ($action === 'save_weights') {
    $id_penugasan = (int)($_POST['id_penugasan'] ?? 0);
    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);

    $kkm = (float)($_POST['kkm'] ?? 75);
    if ($kkm < 0 || $kkm > 100) {
        jsonResponse(false, 'KKM harus berada di antara 0 sampai 100.');
    }

    $weights = [
        'Tugas'          => (float)($_POST['bobot_tugas'] ?? 15),
        'Kuis'           => (float)($_POST['bobot_kuis'] ?? 10),
        'Ulangan Harian' => (float)($_POST['bobot_uh'] ?? 20),
        'Praktikum'      => (float)($_POST['bobot_praktikum'] ?? 15),
        'UTS/STS'        => (float)($_POST['bobot_uts'] ?? 20),
        'UAS/SAS'        => (float)($_POST['bobot_uas'] ?? 20),
    ];
    $sum = array_sum($weights);
    if (abs($sum - 100.0) > 0.01) {
        jsonResponse(false, "Total bobot penilaian harus tepat 100% (saat ini: {$sum}%).");
    }

    $conn->begin_transaction();
    try {
        $up = $conn->prepare("INSERT INTO kategori_penilaian (id_penugasan, nama_kategori, bobot, kkm) VALUES (?, ?, ?, ?)
                              ON DUPLICATE KEY UPDATE bobot = VALUES(bobot), kkm = VALUES(kkm)");
        foreach ($weights as $kat => $bobot) {
            $up->bind_param("isdd", $id_penugasan, $kat, $bobot, $kkm);
            $up->execute();
        }

        // Hitung ulang nilai eksisting untuk penugasan ini
        $ex = $conn->prepare("SELECT * FROM nilai_siswa WHERE id_penugasan = ?");
        $ex->bind_param("i", $id_penugasan);
        $ex->execute();
        $reUpd = $conn->prepare("UPDATE nilai_siswa SET nilai_akhir=?, nilai_final=?, kkm=?, status_ketuntasan=? WHERE id_nilai=?");
        foreach ($ex->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $calc = computeGradeResult($r, $weights, $kkm, $r['nilai_remedial'] !== null ? (float)$r['nilai_remedial'] : null);
            $reUpd->bind_param("dddsi", $calc['nilai_akhir'], $calc['nilai_final'], $kkm, $calc['status_ketuntasan'], $r['id_nilai']);
            $reUpd->execute();
        }

        $conn->commit();
        jsonResponse(true, 'Bobot penilaian & KKM berhasil diperbarui.');
    } catch (Throwable $e) {
        $conn->rollback();
        jsonResponse(false, 'Gagal menyimpan bobot penilaian.');
    }
}

if ($action === 'save_grades') {
    $id_penugasan = (int)($_POST['id_penugasan'] ?? 0);
    $mode = ($_POST['mode'] ?? 'Draft') === 'Dipublikasikan' ? 'Dipublikasikan' : 'Draft';
    $rows = json_decode($_POST['rows_json'] ?? '[]', true);
    if (!is_array($rows) || count($rows) === 0) {
        jsonResponse(false, 'Tidak ada data nilai untuk disimpan.');
    }

    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);
    $cfg = getPenugasanWeightsAndKkm($conn, $id_penugasan, (float)$pg['kkm']);
    $weights = $cfg['weights'];
    $kkm = (float)$cfg['kkm'];

    // Validasi siswa valid di kelas tersebut
    $validSiswa = [];
    $sv = $conn->prepare("SELECT id_siswa, id_user FROM siswa WHERE id_kelas = ?");
    $sv->bind_param("i", $pg['id_kelas']);
    $sv->execute();
    foreach ($sv->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
        $validSiswa[(int)$s['id_siswa']] = (int)$s['id_user'];
    }

    $parseScore = function ($val): ?float {
        if ($val === null || trim((string)$val) === '') return null;
        if (!is_numeric($val)) throw new RuntimeException('Nilai harus berupa angka 0 sampai 100.');
        $f = round((float)$val, 2);
        if ($f < 0 || $f > 100) throw new RuntimeException('Nilai harus berada di rentang 0 sampai 100.');
        return $f;
    };

    $conn->begin_transaction();
    try {
        $sql = "INSERT INTO nilai_siswa
                (id_penugasan, id_siswa, id_semester, nilai_tugas, nilai_kuis, nilai_uh, nilai_praktikum, nilai_uts, nilai_uas,
                 nilai_akhir, nilai_remedial, nilai_final, kkm, status_ketuntasan, catatan_perkembangan, status_publikasi, published_at, updated_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                  nilai_tugas=VALUES(nilai_tugas), nilai_kuis=VALUES(nilai_kuis), nilai_uh=VALUES(nilai_uh),
                  nilai_praktikum=VALUES(nilai_praktikum), nilai_uts=VALUES(nilai_uts), nilai_uas=VALUES(nilai_uas),
                  nilai_akhir=VALUES(nilai_akhir), nilai_remedial=VALUES(nilai_remedial), nilai_final=VALUES(nilai_final),
                  kkm=VALUES(kkm), status_ketuntasan=VALUES(status_ketuntasan), catatan_perkembangan=VALUES(catatan_perkembangan),
                  status_publikasi=VALUES(status_publikasi),
                  published_at=IF(VALUES(status_publikasi)='Dipublikasikan', COALESCE(published_at, NOW()), published_at),
                  updated_by=VALUES(updated_by)";
        $stmt = $conn->prepare($sql);
        $pubTime = ($mode === 'Dipublikasikan') ? date('Y-m-d H:i:s') : null;
        $saved = 0;

        foreach ($rows as $r) {
            $sid = (int)($r['id_siswa'] ?? 0);
            if (!isset($validSiswa[$sid])) continue;

            $scores = [
                'nilai_tugas'     => $parseScore($r['nilai_tugas'] ?? null),
                'nilai_kuis'      => $parseScore($r['nilai_kuis'] ?? null),
                'nilai_uh'        => $parseScore($r['nilai_uh'] ?? null),
                'nilai_praktikum' => $parseScore($r['nilai_praktikum'] ?? null),
                'nilai_uts'       => $parseScore($r['nilai_uts'] ?? null),
                'nilai_uas'       => $parseScore($r['nilai_uas'] ?? null),
            ];
            $remedial = $parseScore($r['nilai_remedial'] ?? null);
            $catatan = trim((string)($r['catatan_perkembangan'] ?? ''));

            $calc = computeGradeResult($scores, $weights, $kkm, $remedial);

            $stmt->bind_param(
                "iiiddddddddddssssi",
                $id_penugasan,
                $sid,
                $pg['id_semester'],
                $scores['nilai_tugas'],
                $scores['nilai_kuis'],
                $scores['nilai_uh'],
                $scores['nilai_praktikum'],
                $scores['nilai_uts'],
                $scores['nilai_uas'],
                $calc['nilai_akhir'],
                $remedial,
                $calc['nilai_final'],
                $kkm,
                $calc['status_ketuntasan'],
                $catatan,
                $mode,
                $pubTime,
                $idUser
            );
            $stmt->execute();
            $saved++;

            if ($mode === 'Dipublikasikan' && $calc['nilai_final'] !== null) {
                sendNotification(
                    $conn,
                    $validSiswa[$sid],
                    $guru['nama_lengkap'] . ' (Guru ' . $pg['nama_mapel'] . ')',
                    'Nilai',
                    'Nilai ' . $pg['nama_mapel'] . ' Dipublikasikan',
                    "Nilai akhir mata pelajaran {$pg['nama_mapel']} telah dipublikasikan: {$calc['nilai_final']} ({$calc['status_ketuntasan']})."
                );
            }
        }

        $conn->commit();
        $label = $mode === 'Dipublikasikan' ? 'disimpan & dipublikasikan ke Siswa/Orang Tua' : 'disimpan sebagai Draft (belum terlihat oleh Siswa)';
        jsonResponse(true, "Nilai untuk $saved siswa berhasil $label.");
    } catch (Throwable $e) {
        $conn->rollback();
        jsonResponse(false, $e->getMessage());
    }
}

if ($action === 'export_csv') {
    $id_penugasan = (int)($_GET['id_penugasan'] ?? 0);
    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);

    $stmt = $conn->prepare("
        SELECT s.nis, s.nama_lengkap, n.nilai_tugas, n.nilai_kuis, n.nilai_uh, n.nilai_praktikum,
               n.nilai_uts, n.nilai_uas, n.nilai_akhir, n.nilai_remedial, n.nilai_final,
               n.kkm, n.status_ketuntasan, n.status_publikasi, n.catatan_perkembangan
        FROM siswa s
        LEFT JOIN nilai_siswa n ON n.id_siswa = s.id_siswa AND n.id_penugasan = ?
        WHERE s.id_kelas = ?
        ORDER BY s.nama_lengkap ASC
    ");
    $stmt->bind_param("ii", $id_penugasan, $pg['id_kelas']);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Laporan_Nilai_' . preg_replace('/\W+/', '_', $pg['nama_kelas'] . '_' . $pg['kode_mapel']) . '_' . date('Ymd') . '.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Sekolah', 'Kelas', 'Mata Pelajaran', 'Guru', 'NIS', 'Nama Siswa', 'Tugas', 'Kuis', 'UH', 'Praktikum', 'UTS/STS', 'UAS/SAS', 'Nilai Akhir', 'Remedial', 'Nilai Final', 'KKM', 'Ketuntasan', 'Status Publikasi', 'Catatan']);
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [
            SCHOOL_NAME, $pg['nama_kelas'], $pg['nama_mapel'], $guru['nama_lengkap'],
            $r['nis'], $r['nama_lengkap'],
            $r['nilai_tugas'] ?? '-', $r['nilai_kuis'] ?? '-', $r['nilai_uh'] ?? '-', $r['nilai_praktikum'] ?? '-',
            $r['nilai_uts'] ?? '-', $r['nilai_uas'] ?? '-', $r['nilai_akhir'] ?? '-', $r['nilai_remedial'] ?? '-',
            $r['nilai_final'] ?? '-', $r['kkm'] ?? $pg['kkm'], $r['status_ketuntasan'] ?? 'Belum Dinilai',
            $r['status_publikasi'] ?? 'Draft', $r['catatan_perkembangan'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}

jsonResponse(false, 'Endpoint Penilaian Guru tidak dikenali.');
?>
