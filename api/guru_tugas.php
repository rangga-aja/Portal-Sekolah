<?php
require_once __DIR__ . '/../config/database.php';

$role = requireRole(['guru', 'siswa_ortu']);
verifyCsrfToken();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$idUser = (int)$_SESSION['id_user'];

// ==================== AKSI SISWA: KUMPULKAN TUGAS ====================
if ($action === 'submit_tugas') {
    if ($role !== 'siswa_ortu') {
        http_response_code(403);
        jsonResponse(false, 'Hanya akun Siswa yang dapat mengumpulkan tugas.');
    }
    $siswa = getSiswaByUser($conn, $idUser);
    if (!$siswa) jsonResponse(false, 'Data siswa tidak ditemukan.');

    $id_tugas = (int)($_POST['id_tugas'] ?? 0);
    $catatan = trim($_POST['catatan_siswa'] ?? '');

    $tStmt = $conn->prepare("SELECT * FROM tugas WHERE id_tugas = ? AND id_kelas = ? AND status_aktif = 1 LIMIT 1");
    $tStmt->bind_param("ii", $id_tugas, $siswa['id_kelas']);
    $tStmt->execute();
    $tugas = $tStmt->get_result()->fetch_assoc();
    if (!$tugas) {
        http_response_code(403);
        jsonResponse(false, 'Tugas tidak ditemukan, sudah dinonaktifkan, atau bukan untuk kelas Anda.');
    }

    $storedFile = null;
    $origName = null;
    if (isset($_FILES['file_jawaban']) && $_FILES['file_jawaban']['error'] !== UPLOAD_ERR_NO_FILE) {
        try {
            $up = validateAndStoreAttachment($_FILES['file_jawaban'], 'jawaban', 5);
            $storedFile = $up['stored'];
            $origName = $up['original'];
        } catch (Throwable $e) {
            jsonResponse(false, $e->getMessage());
        }
    } elseif ($catatan === '') {
        jsonResponse(false, 'Unggah file jawaban atau isi catatan jawaban terlebih dahulu.');
    }

    $sql = "INSERT INTO pengumpulan_tugas (id_tugas, id_siswa, catatan_siswa, file_jawaban, nama_file_asli, waktu_kumpul, status_nilai)
            VALUES (?, ?, ?, ?, ?, NOW(), 'Belum Dinilai')
            ON DUPLICATE KEY UPDATE
              catatan_siswa = VALUES(catatan_siswa),
              file_jawaban = COALESCE(VALUES(file_jawaban), file_jawaban),
              nama_file_asli = COALESCE(VALUES(nama_file_asli), nama_file_asli),
              waktu_kumpul = NOW()";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iisss", $id_tugas, $siswa['id_siswa'], $catatan, $storedFile, $origName);
    $stmt->execute();

    jsonResponse(true, 'Jawaban tugas berhasil dikumpulkan.');
}

// ==================== AKSI KHUSUS GURU ====================
$guru = requireGuruContext($conn);
$idGuru = (int)$guru['id_guru'];

if ($action === 'list_guru') {
    $id_penugasan = (int)($_GET['id_penugasan'] ?? 0);
    $where = "t.id_guru = ?";
    $types = "i";
    $params = [$idGuru];
    if ($id_penugasan > 0) {
        $where .= " AND t.id_penugasan = ?";
        $types .= "i";
        $params[] = $id_penugasan;
    }

    $tSql = "SELECT t.*, k.nama_kelas, m.kode_mapel, m.nama_mapel,
                    (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = t.id_kelas) AS total_siswa,
                    (SELECT COUNT(*) FROM pengumpulan_tugas pt WHERE pt.id_tugas = t.id_tugas) AS jml_kumpul,
                    (SELECT COUNT(*) FROM pengumpulan_tugas pt WHERE pt.id_tugas = t.id_tugas AND pt.status_nilai = 'Belum Dinilai') AS belum_dinilai
             FROM tugas t
             JOIN kelas k ON k.id_kelas = t.id_kelas
             JOIN mata_pelajaran m ON m.id_mapel = t.id_mapel
             WHERE $where
             ORDER BY t.status_aktif DESC, t.deadline DESC";
    $st1 = $conn->prepare($tSql);
    $st1->bind_param($types, ...$params);
    $st1->execute();
    $tugasList = $st1->get_result()->fetch_all(MYSQLI_ASSOC);

    $mWhere = str_replace('t.', 'mp.', $where);
    $mSql = "SELECT mp.*, k.nama_kelas, m.kode_mapel, m.nama_mapel
             FROM materi_pembelajaran mp
             JOIN kelas k ON k.id_kelas = mp.id_kelas
             JOIN mata_pelajaran m ON m.id_mapel = mp.id_mapel
             WHERE $mWhere
             ORDER BY mp.created_at DESC";
    $st2 = $conn->prepare($mSql);
    $st2->bind_param($types, ...$params);
    $st2->execute();
    $materiList = $st2->get_result()->fetch_all(MYSQLI_ASSOC);

    jsonResponse(true, 'Daftar tugas & materi dimuat.', [
        'tugas'  => $tugasList,
        'materi' => $materiList,
    ]);
}

if ($action === 'save_tugas') {
    $id_tugas = (int)($_POST['id_tugas'] ?? 0);
    $id_penugasan = (int)($_POST['id_penugasan'] ?? 0);
    $judul = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $deadline = str_replace('T', ' ', trim($_POST['deadline'] ?? ''));
    if (strlen($deadline) === 16) $deadline .= ':00';

    if ($judul === '' || $deskripsi === '' || $deadline === '') {
        jsonResponse(false, 'Judul, deskripsi, dan deadline tugas wajib diisi.');
    }
    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);

    $stored = null;
    $orig = null;
    if (isset($_FILES['lampiran']) && $_FILES['lampiran']['error'] !== UPLOAD_ERR_NO_FILE) {
        try {
            $up = validateAndStoreAttachment($_FILES['lampiran'], 'tugas', 5);
            $stored = $up['stored'];
            $orig = $up['original'];
        } catch (Throwable $e) {
            jsonResponse(false, $e->getMessage());
        }
    }

    if ($id_tugas > 0) {
        $cek = $conn->prepare("SELECT id_tugas FROM tugas WHERE id_tugas = ? AND id_guru = ?");
        $cek->bind_param("ii", $id_tugas, $idGuru);
        $cek->execute();
        if ($cek->get_result()->num_rows === 0) {
            http_response_code(403);
            jsonResponse(false, 'Tugas bukan milik Anda.');
        }
        if ($stored !== null) {
            $upd = $conn->prepare("UPDATE tugas SET id_penugasan=?, id_kelas=?, id_mapel=?, judul=?, deskripsi=?, deadline=?, lampiran_file=?, lampiran_nama=? WHERE id_tugas=?");
            $upd->bind_param("iiisssssi", $id_penugasan, $pg['id_kelas'], $pg['id_mapel'], $judul, $deskripsi, $deadline, $stored, $orig, $id_tugas);
        } else {
            $upd = $conn->prepare("UPDATE tugas SET id_penugasan=?, id_kelas=?, id_mapel=?, judul=?, deskripsi=?, deadline=? WHERE id_tugas=?");
            $upd->bind_param("iiisssi", $id_penugasan, $pg['id_kelas'], $pg['id_mapel'], $judul, $deskripsi, $deadline, $id_tugas);
        }
        $upd->execute();
        jsonResponse(true, 'Tugas berhasil diperbarui.');
    } else {
        $ins = $conn->prepare("INSERT INTO tugas (id_penugasan, id_guru, id_kelas, id_mapel, judul, deskripsi, lampiran_file, lampiran_nama, deadline, status_aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $ins->bind_param("iiiisssss", $id_penugasan, $idGuru, $pg['id_kelas'], $pg['id_mapel'], $judul, $deskripsi, $stored, $orig, $deadline);
        $ins->execute();
        $newId = $conn->insert_id;

        // Kirim notifikasi ke semua siswa di kelas tersebut
        $sList = $conn->prepare("SELECT id_user FROM siswa WHERE id_kelas = ?");
        $sList->bind_param("i", $pg['id_kelas']);
        $sList->execute();
        foreach ($sList->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
            sendNotification($conn, (int)$s['id_user'], $guru['nama_lengkap'], 'Tugas', 'Tugas Baru: ' . $judul, "Tugas mata pelajaran {$pg['nama_mapel']} telah diterbitkan. Batas pengumpulan: {$deadline}.");
        }
        jsonResponse(true, 'Tugas baru berhasil diterbitkan.', ['id_tugas' => $newId]);
    }
}

if ($action === 'toggle_tugas') {
    $id_tugas = (int)($_POST['id_tugas'] ?? 0);
    $status = (int)($_POST['status_aktif'] ?? 0) === 1 ? 1 : 0;
    $upd = $conn->prepare("UPDATE tugas SET status_aktif = ? WHERE id_tugas = ? AND id_guru = ?");
    $upd->bind_param("iii", $status, $id_tugas, $idGuru);
    $upd->execute();
    jsonResponse(true, $status ? 'Tugas diaktifkan kembali.' : 'Tugas dinonaktifkan.');
}

if ($action === 'list_submissions') {
    $id_tugas = (int)($_GET['id_tugas'] ?? 0);
    $tStmt = $conn->prepare("SELECT t.*, k.nama_kelas, m.nama_mapel FROM tugas t JOIN kelas k ON k.id_kelas=t.id_kelas JOIN mata_pelajaran m ON m.id_mapel=t.id_mapel WHERE t.id_tugas = ? AND t.id_guru = ? LIMIT 1");
    $tStmt->bind_param("ii", $id_tugas, $idGuru);
    $tStmt->execute();
    $tugas = $tStmt->get_result()->fetch_assoc();
    if (!$tugas) {
        http_response_code(403);
        jsonResponse(false, 'Tugas tidak ditemukan atau bukan milik Anda.');
    }

    $stmt = $conn->prepare("
        SELECT s.id_siswa, s.nis, s.nama_lengkap,
               pt.id_pengumpulan, pt.catatan_siswa, pt.file_jawaban, pt.nama_file_asli,
               pt.waktu_kumpul, pt.nilai, pt.feedback_guru, pt.status_nilai, pt.publikasi_nilai
        FROM siswa s
        LEFT JOIN pengumpulan_tugas pt ON pt.id_siswa = s.id_siswa AND pt.id_tugas = ?
        WHERE s.id_kelas = ?
        ORDER BY (pt.id_pengumpulan IS NULL) ASC, s.nama_lengkap ASC
    ");
    $stmt->bind_param("ii", $id_tugas, $tugas['id_kelas']);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    jsonResponse(true, 'Daftar pengumpulan tugas dimuat.', ['tugas' => $tugas, 'submissions' => $rows]);
}

if ($action === 'grade_submission') {
    $id_pengumpulan = (int)($_POST['id_pengumpulan'] ?? 0);
    $nilai = $_POST['nilai'] ?? '';
    $feedback = trim($_POST['feedback_guru'] ?? '');
    $publikasi = (int)($_POST['publikasi_nilai'] ?? 1) === 1 ? 1 : 0;

    if (!is_numeric($nilai) || (float)$nilai < 0 || (float)$nilai > 100) {
        jsonResponse(false, 'Nilai tugas harus berada di rentang 0 sampai 100.');
    }
    $nilaiF = round((float)$nilai, 2);

    $cek = $conn->prepare("SELECT pt.id_pengumpulan, s.id_user, t.judul, m.nama_mapel
                           FROM pengumpulan_tugas pt
                           JOIN tugas t ON t.id_tugas = pt.id_tugas
                           JOIN mata_pelajaran m ON m.id_mapel = t.id_mapel
                           JOIN siswa s ON s.id_siswa = pt.id_siswa
                           WHERE pt.id_pengumpulan = ? AND t.id_guru = ? LIMIT 1");
    $cek->bind_param("ii", $id_pengumpulan, $idGuru);
    $cek->execute();
    $info = $cek->get_result()->fetch_assoc();
    if (!$info) {
        http_response_code(403);
        jsonResponse(false, 'Data pengumpulan tidak ditemukan atau bukan milik Anda.');
    }

    $upd = $conn->prepare("UPDATE pengumpulan_tugas SET nilai=?, feedback_guru=?, status_nilai='Dinilai', publikasi_nilai=?, dinilai_pada=NOW() WHERE id_pengumpulan=?");
    $upd->bind_param("dsii", $nilaiF, $feedback, $publikasi, $id_pengumpulan);
    $upd->execute();

    if ($publikasi === 1) {
        sendNotification($conn, (int)$info['id_user'], $guru['nama_lengkap'], 'Nilai', 'Nilai Tugas: ' . $info['judul'], "Tugas {$info['judul']} ({$info['nama_mapel']}) telah dinilai: {$nilaiF}. Feedback: " . ($feedback ?: '-'));
    }
    jsonResponse(true, 'Nilai & feedback tugas berhasil disimpan.');
}

if ($action === 'save_materi') {
    $id_penugasan = (int)($_POST['id_penugasan'] ?? 0);
    $judul = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    if ($judul === '' || $deskripsi === '') {
        jsonResponse(false, 'Judul dan deskripsi materi pembelajaran wajib diisi.');
    }
    $pg = requireGuruPenugasan($conn, $idGuru, $id_penugasan);

    $stored = null;
    $orig = null;
    if (isset($_FILES['lampiran']) && $_FILES['lampiran']['error'] !== UPLOAD_ERR_NO_FILE) {
        try {
            $up = validateAndStoreAttachment($_FILES['lampiran'], 'materi', 5);
            $stored = $up['stored'];
            $orig = $up['original'];
        } catch (Throwable $e) {
            jsonResponse(false, $e->getMessage());
        }
    }

    $ins = $conn->prepare("INSERT INTO materi_pembelajaran (id_penugasan, id_guru, id_kelas, id_mapel, judul, deskripsi, lampiran_file, lampiran_nama, status_aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
    $ins->bind_param("iiiissss", $id_penugasan, $idGuru, $pg['id_kelas'], $pg['id_mapel'], $judul, $deskripsi, $stored, $orig);
    $ins->execute();
    jsonResponse(true, 'Materi pembelajaran berhasil dibagikan ke kelas.');
}

if ($action === 'delete_materi') {
    $id_materi = (int)($_POST['id_materi'] ?? 0);
    $del = $conn->prepare("DELETE FROM materi_pembelajaran WHERE id_materi = ? AND id_guru = ?");
    $del->bind_param("ii", $id_materi, $idGuru);
    $del->execute();
    jsonResponse(true, 'Materi pembelajaran dihapus.');
}

jsonResponse(false, 'Endpoint Tugas & Materi tidak dikenali.');
?>
