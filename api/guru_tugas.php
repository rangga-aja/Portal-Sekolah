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
    if (!$siswa) {
        jsonResponse(false, 'Data siswa tidak ditemukan.');
    }

    $id_tugas = (int)($_POST['id_tugas'] ?? 0);
    $catatan = trim($_POST['catatan_siswa'] ?? '');

    $tugas = dbFetchOne(
        $conn,
        "SELECT * FROM tugas WHERE id_tugas = ? AND id_kelas = ? AND status_aktif = TRUE LIMIT 1",
        [$id_tugas, (int)$siswa['id_kelas']]
    );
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

    dbExecute(
        $conn,
        "INSERT INTO pengumpulan_tugas (id_tugas, id_siswa, catatan_siswa, file_jawaban, nama_file_asli, waktu_kumpul, status_nilai)
         VALUES (?, ?, ?, ?, ?, NOW(), 'Belum Dinilai')
         ON CONFLICT (id_tugas, id_siswa) DO UPDATE SET
           catatan_siswa = EXCLUDED.catatan_siswa,
           file_jawaban = COALESCE(EXCLUDED.file_jawaban, pengumpulan_tugas.file_jawaban),
           nama_file_asli = COALESCE(EXCLUDED.nama_file_asli, pengumpulan_tugas.nama_file_asli),
           waktu_kumpul = NOW()",
        [$id_tugas, (int)$siswa['id_siswa'], $catatan, $storedFile, $origName]
    );

    jsonResponse(true, 'Jawaban tugas berhasil dikumpulkan.');
}

// ==================== AKSI KHUSUS GURU ====================
$guru = requireGuruContext($conn);
$idGuru = (int)$guru['id_guru'];

if ($action === 'list_guru') {
    $id_penugasan = (int)($_GET['id_penugasan'] ?? 0);
    $where = "t.id_guru = ?";
    $params = [$idGuru];
    if ($id_penugasan > 0) {
        $where .= " AND t.id_penugasan = ?";
        $params[] = $id_penugasan;
    }

    $tugasList = dbFetchAll(
        $conn,
        "SELECT t.*, k.nama_kelas, m.kode_mapel, m.nama_mapel,
                (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = t.id_kelas) AS total_siswa,
                (SELECT COUNT(*) FROM pengumpulan_tugas pt WHERE pt.id_tugas = t.id_tugas) AS jml_kumpul,
                (SELECT COUNT(*) FROM pengumpulan_tugas pt WHERE pt.id_tugas = t.id_tugas AND pt.status_nilai = 'Belum Dinilai') AS belum_dinilai
         FROM tugas t
         JOIN kelas k ON k.id_kelas = t.id_kelas
         JOIN mata_pelajaran m ON m.id_mapel = t.id_mapel
         WHERE $where
         ORDER BY t.status_aktif DESC, t.deadline DESC",
        $params
    );

    $mWhere = str_replace('t.', 'mp.', $where);
    $materiList = dbFetchAll(
        $conn,
        "SELECT mp.*, k.nama_kelas, m.kode_mapel, m.nama_mapel
         FROM materi_pembelajaran mp
         JOIN kelas k ON k.id_kelas = mp.id_kelas
         JOIN mata_pelajaran m ON m.id_mapel = mp.id_mapel
         WHERE $mWhere
         ORDER BY mp.created_at DESC",
        $params
    );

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
    if (strlen($deadline) === 16) {
        $deadline .= ':00';
    }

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
        $cek = dbFetchOne($conn, "SELECT id_tugas FROM tugas WHERE id_tugas = ? AND id_guru = ?", [$id_tugas, $idGuru]);
        if (!$cek) {
            http_response_code(403);
            jsonResponse(false, 'Tugas bukan milik Anda.');
        }
        if ($stored !== null) {
            dbExecute(
                $conn,
                "UPDATE tugas SET id_penugasan = ?, id_kelas = ?, id_mapel = ?, judul = ?, deskripsi = ?, deadline = ?, lampiran_file = ?, lampiran_nama = ? WHERE id_tugas = ?",
                [$id_penugasan, (int)$pg['id_kelas'], (int)$pg['id_mapel'], $judul, $deskripsi, $deadline, $stored, $orig, $id_tugas]
            );
        } else {
            dbExecute(
                $conn,
                "UPDATE tugas SET id_penugasan = ?, id_kelas = ?, id_mapel = ?, judul = ?, deskripsi = ?, deadline = ? WHERE id_tugas = ?",
                [$id_penugasan, (int)$pg['id_kelas'], (int)$pg['id_mapel'], $judul, $deskripsi, $deadline, $id_tugas]
            );
        }
        jsonResponse(true, 'Tugas berhasil diperbarui.');
    } else {
        $tRow = dbFetchOne(
            $conn,
            "INSERT INTO tugas (id_penugasan, id_guru, id_kelas, id_mapel, judul, deskripsi, lampiran_file, lampiran_nama, deadline, status_aktif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, TRUE)
             RETURNING id_tugas",
            [$id_penugasan, $idGuru, (int)$pg['id_kelas'], (int)$pg['id_mapel'], $judul, $deskripsi, $stored, $orig, $deadline]
        );
        $newId = (int)$tRow['id_tugas'];

        foreach (dbFetchAll($conn, "SELECT id_user FROM siswa WHERE id_kelas = ?", [(int)$pg['id_kelas']]) as $s) {
            sendNotification($conn, (int)$s['id_user'], $guru['nama_lengkap'], 'Tugas', 'Tugas Baru: ' . $judul, "Tugas mata pelajaran {$pg['nama_mapel']} telah diterbitkan. Batas pengumpulan: {$deadline}.");
        }
        jsonResponse(true, 'Tugas baru berhasil diterbitkan.', ['id_tugas' => $newId]);
    }
}

if ($action === 'toggle_tugas') {
    $id_tugas = (int)($_POST['id_tugas'] ?? 0);
    $status = (int)($_POST['status_aktif'] ?? 0) === 1;
    dbExecute($conn, "UPDATE tugas SET status_aktif = ? WHERE id_tugas = ? AND id_guru = ?", [$status, $id_tugas, $idGuru]);
    jsonResponse(true, $status ? 'Tugas diaktifkan kembali.' : 'Tugas dinonaktifkan.');
}

if ($action === 'list_submissions') {
    $id_tugas = (int)($_GET['id_tugas'] ?? 0);
    $tugas = dbFetchOne(
        $conn,
        "SELECT t.*, k.nama_kelas, m.nama_mapel
         FROM tugas t
         JOIN kelas k ON k.id_kelas = t.id_kelas
         JOIN mata_pelajaran m ON m.id_mapel = t.id_mapel
         WHERE t.id_tugas = ? AND t.id_guru = ?
         LIMIT 1",
        [$id_tugas, $idGuru]
    );
    if (!$tugas) {
        http_response_code(403);
        jsonResponse(false, 'Tugas tidak ditemukan atau bukan milik Anda.');
    }

    $rows = dbFetchAll(
        $conn,
        "SELECT s.id_siswa, s.nis, s.nama_lengkap,
                pt.id_pengumpulan, pt.catatan_siswa, pt.file_jawaban, pt.nama_file_asli,
                pt.waktu_kumpul, pt.nilai, pt.feedback_guru, pt.status_nilai, pt.publikasi_nilai
         FROM siswa s
         LEFT JOIN pengumpulan_tugas pt ON pt.id_siswa = s.id_siswa AND pt.id_tugas = ?
         WHERE s.id_kelas = ?
         ORDER BY CASE WHEN pt.id_pengumpulan IS NULL THEN 1 ELSE 0 END ASC, s.nama_lengkap ASC",
        [$id_tugas, (int)$tugas['id_kelas']]
    );

    jsonResponse(true, 'Daftar pengumpulan tugas dimuat.', ['tugas' => $tugas, 'submissions' => $rows]);
}

if ($action === 'grade_submission') {
    $id_pengumpulan = (int)($_POST['id_pengumpulan'] ?? 0);
    $nilai = $_POST['nilai'] ?? '';
    $feedback = trim($_POST['feedback_guru'] ?? '');
    $publikasi = (int)($_POST['publikasi_nilai'] ?? 1) === 1;

    if (!is_numeric($nilai) || (float)$nilai < 0 || (float)$nilai > 100) {
        jsonResponse(false, 'Nilai tugas harus berada di rentang 0 sampai 100.');
    }
    $nilaiF = round((float)$nilai, 2);

    $info = dbFetchOne(
        $conn,
        "SELECT pt.id_pengumpulan, s.id_user, t.judul, m.nama_mapel
         FROM pengumpulan_tugas pt
         JOIN tugas t ON t.id_tugas = pt.id_tugas
         JOIN mata_pelajaran m ON m.id_mapel = t.id_mapel
         JOIN siswa s ON s.id_siswa = pt.id_siswa
         WHERE pt.id_pengumpulan = ? AND t.id_guru = ?
         LIMIT 1",
        [$id_pengumpulan, $idGuru]
    );
    if (!$info) {
        http_response_code(403);
        jsonResponse(false, 'Data pengumpulan tidak ditemukan atau bukan milik Anda.');
    }

    dbExecute(
        $conn,
        "UPDATE pengumpulan_tugas SET nilai = ?, feedback_guru = ?, status_nilai = 'Dinilai', publikasi_nilai = ?, dinilai_pada = NOW() WHERE id_pengumpulan = ?",
        [$nilaiF, $feedback, $publikasi, $id_pengumpulan]
    );

    if ($publikasi) {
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

    dbExecute(
        $conn,
        "INSERT INTO materi_pembelajaran (id_penugasan, id_guru, id_kelas, id_mapel, judul, deskripsi, lampiran_file, lampiran_nama, status_aktif)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, TRUE)",
        [$id_penugasan, $idGuru, (int)$pg['id_kelas'], (int)$pg['id_mapel'], $judul, $deskripsi, $stored, $orig]
    );
    jsonResponse(true, 'Materi pembelajaran berhasil dibagikan ke kelas.');
}

if ($action === 'delete_materi') {
    $id_materi = (int)($_POST['id_materi'] ?? 0);
    dbExecute($conn, "DELETE FROM materi_pembelajaran WHERE id_materi = ? AND id_guru = ?", [$id_materi, $idGuru]);
    jsonResponse(true, 'Materi pembelajaran dihapus.');
}

jsonResponse(false, 'Endpoint Tugas & Materi tidak dikenali.');
