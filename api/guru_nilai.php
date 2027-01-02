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

    $rows = dbFetchAll(
        $conn,
        "SELECT s.id_siswa, s.nis, s.nama_lengkap,
                n.id_nilai, n.nilai_tugas, n.nilai_kuis, n.nilai_uh, n.nilai_praktikum,
                n.nilai_uts, n.nilai_uas, n.nilai_akhir, n.nilai_remedial, n.nilai_final,
                n.kkm, n.status_ketuntasan, n.catatan_perkembangan, n.status_publikasi, n.published_at
         FROM siswa s
         LEFT JOIN nilai_siswa n ON n.id_siswa = s.id_siswa AND n.id_penugasan = ?
         WHERE s.id_kelas = ?
         ORDER BY s.nama_lengkap ASC",
        [$id_penugasan, (int)$pg['id_kelas']]
    );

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

    $conn->beginTransaction();
    try {
        $up = $conn->prepare(
            "INSERT INTO kategori_penilaian (id_penugasan, nama_kategori, bobot, kkm)
             VALUES (?, ?, ?, ?)
             ON CONFLICT (id_penugasan, nama_kategori)
             DO UPDATE SET bobot = EXCLUDED.bobot, kkm = EXCLUDED.kkm"
        );
        foreach ($weights as $kat => $bobot) {
            dbBindAndExecute($up, [$id_penugasan, $kat, $bobot, $kkm]);
        }

        $exRows = dbFetchAll($conn, "SELECT * FROM nilai_siswa WHERE id_penugasan = ?", [$id_penugasan]);
        $reUpd = $conn->prepare("UPDATE nilai_siswa SET nilai_akhir = ?, nilai_final = ?, kkm = ?, status_ketuntasan = ? WHERE id_nilai = ?");
        foreach ($exRows as $r) {
            $calc = computeGradeResult($r, $weights, $kkm, $r['nilai_remedial'] !== null ? (float)$r['nilai_remedial'] : null);
            dbBindAndExecute($reUpd, [$calc['nilai_akhir'], $calc['nilai_final'], $kkm, $calc['status_ketuntasan'], (int)$r['id_nilai']]);
        }

        $conn->commit();
        jsonResponse(true, 'Bobot penilaian & KKM berhasil diperbarui.');
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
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

    $validSiswa = [];
    foreach (dbFetchAll($conn, "SELECT id_siswa, id_user FROM siswa WHERE id_kelas = ?", [(int)$pg['id_kelas']]) as $s) {
        $validSiswa[(int)$s['id_siswa']] = (int)$s['id_user'];
    }

    $parseScore = function ($val): ?float {
        if ($val === null || trim((string)$val) === '') {
            return null;
        }
        if (!is_numeric($val)) {
            throw new RuntimeException('Nilai harus berupa angka 0 sampai 100.');
        }
        $f = round((float)$val, 2);
        if ($f < 0 || $f > 100) {
            throw new RuntimeException('Nilai harus berada di rentang 0 sampai 100.');
        }
        return $f;
    };

    $conn->beginTransaction();
    try {
        $sql = "INSERT INTO nilai_siswa
                (id_penugasan, id_siswa, id_semester, nilai_tugas, nilai_kuis, nilai_uh, nilai_praktikum, nilai_uts, nilai_uas,
                 nilai_akhir, nilai_remedial, nilai_final, kkm, status_ketuntasan, catatan_perkembangan, status_publikasi, published_at, updated_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT (id_penugasan, id_siswa) DO UPDATE SET
                  nilai_tugas = EXCLUDED.nilai_tugas,
                  nilai_kuis = EXCLUDED.nilai_kuis,
                  nilai_uh = EXCLUDED.nilai_uh,
                  nilai_praktikum = EXCLUDED.nilai_praktikum,
                  nilai_uts = EXCLUDED.nilai_uts,
                  nilai_uas = EXCLUDED.nilai_uas,
                  nilai_akhir = EXCLUDED.nilai_akhir,
                  nilai_remedial = EXCLUDED.nilai_remedial,
                  nilai_final = EXCLUDED.nilai_final,
                  kkm = EXCLUDED.kkm,
                  status_ketuntasan = EXCLUDED.status_ketuntasan,
                  catatan_perkembangan = EXCLUDED.catatan_perkembangan,
                  status_publikasi = EXCLUDED.status_publikasi,
                  published_at = CASE WHEN EXCLUDED.status_publikasi = 'Dipublikasikan'
                                      THEN COALESCE(nilai_siswa.published_at, NOW())
                                      ELSE nilai_siswa.published_at END,
                  updated_by = EXCLUDED.updated_by";
        $stmt = $conn->prepare($sql);
        $pubTime = ($mode === 'Dipublikasikan') ? date('Y-m-d H:i:s') : null;
        $saved = 0;

        foreach ($rows as $r) {
            $sid = (int)($r['id_siswa'] ?? 0);
            if (!isset($validSiswa[$sid])) {
                continue;
            }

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

            dbBindAndExecute($stmt, [
                $id_penugasan,
                $sid,
                (int)$pg['id_semester'],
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
                $idUser,
            ]);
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
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        jsonResponse(false, $e->getMessage());
    }
}

if ($action === 'export_csv') {
    $id_penugasan = (int)($_GET['id_penugasan'] ?? 0);
    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);

    $stmt = dbExecute(
        $conn,
        "SELECT s.nis, s.nama_lengkap, n.nilai_tugas, n.nilai_kuis, n.nilai_uh, n.nilai_praktikum,
                n.nilai_uts, n.nilai_uas, n.nilai_akhir, n.nilai_remedial, n.nilai_final,
                n.kkm, n.status_ketuntasan, n.status_publikasi, n.catatan_perkembangan
         FROM siswa s
         LEFT JOIN nilai_siswa n ON n.id_siswa = s.id_siswa AND n.id_penugasan = ?
         WHERE s.id_kelas = ?
         ORDER BY s.nama_lengkap ASC",
        [$id_penugasan, (int)$pg['id_kelas']]
    );

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Laporan_Nilai_' . preg_replace('/\W+/', '_', $pg['nama_kelas'] . '_' . $pg['kode_mapel']) . '_' . date('Ymd') . '.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Sekolah', 'Kelas', 'Mata Pelajaran', 'Guru', 'NIS', 'Nama Siswa', 'Tugas', 'Kuis', 'UH', 'Praktikum', 'UTS/STS', 'UAS/SAS', 'Nilai Akhir', 'Remedial', 'Nilai Final', 'KKM', 'Ketuntasan', 'Status Publikasi', 'Catatan']);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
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
