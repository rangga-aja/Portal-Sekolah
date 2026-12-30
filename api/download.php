<?php
require_once __DIR__ . '/../config/database.php';

$idUser = requireLogin();
$role = (string)($_SESSION['role'] ?? '');
$type = $_GET['type'] ?? '';
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0 || !in_array($type, ['tugas', 'materi', 'jawaban'], true)) {
    http_response_code(400);
    die('Permintaan unduhan tidak valid.');
}

$relPath = null;
$downloadName = null;

if ($type === 'tugas') {
    $st = $conn->prepare("SELECT t.lampiran_file, t.lampiran_nama, t.id_kelas, t.id_guru FROM tugas t WHERE t.id_tugas = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row || empty($row['lampiran_file'])) { http_response_code(404); die('Lampiran tugas tidak ditemukan.'); }

    if ($role === 'siswa_ortu') {
        $sw = getSiswaByUser($conn, $idUser);
        if (!$sw || (int)$sw['id_kelas'] !== (int)$row['id_kelas']) { http_response_code(403); die('Akses ditolak.'); }
    } elseif ($role === 'guru') {
        $g = getGuruByUser($conn, $idUser);
        if (!$g || (int)$g['id_guru'] !== (int)$row['id_guru']) { http_response_code(403); die('Akses ditolak.'); }
    } elseif ($role !== 'super_admin') {
        http_response_code(403); die('Akses ditolak.');
    }
    $relPath = $row['lampiran_file'];
    $downloadName = $row['lampiran_nama'] ?: basename($relPath);
} elseif ($type === 'materi') {
    $st = $conn->prepare("SELECT mp.lampiran_file, mp.lampiran_nama, mp.id_kelas, mp.id_guru FROM materi_pembelajaran mp WHERE mp.id_materi = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row || empty($row['lampiran_file'])) { http_response_code(404); die('Lampiran materi tidak ditemukan.'); }

    if ($role === 'siswa_ortu') {
        $sw = getSiswaByUser($conn, $idUser);
        if (!$sw || (int)$sw['id_kelas'] !== (int)$row['id_kelas']) { http_response_code(403); die('Akses ditolak.'); }
    } elseif ($role === 'guru') {
        $g = getGuruByUser($conn, $idUser);
        if (!$g || (int)$g['id_guru'] !== (int)$row['id_guru']) { http_response_code(403); die('Akses ditolak.'); }
    } elseif ($role !== 'super_admin') {
        http_response_code(403); die('Akses ditolak.');
    }
    $relPath = $row['lampiran_file'];
    $downloadName = $row['lampiran_nama'] ?: basename($relPath);
} elseif ($type === 'jawaban') {
    $st = $conn->prepare("SELECT pt.file_jawaban, pt.nama_file_asli, pt.id_siswa, t.id_guru, s.id_user AS siswa_user
                          FROM pengumpulan_tugas pt
                          JOIN tugas t ON t.id_tugas = pt.id_tugas
                          JOIN siswa s ON s.id_siswa = pt.id_siswa
                          WHERE pt.id_pengumpulan = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row || empty($row['file_jawaban'])) { http_response_code(404); die('File jawaban tidak ditemukan.'); }

    if ($role === 'siswa_ortu') {
        if ((int)$row['siswa_user'] !== $idUser) { http_response_code(403); die('Akses ditolak.'); }
    } elseif ($role === 'guru') {
        $g = getGuruByUser($conn, $idUser);
        if (!$g || (int)$g['id_guru'] !== (int)$row['id_guru']) { http_response_code(403); die('Akses ditolak.'); }
    } elseif ($role !== 'super_admin') {
        http_response_code(403); die('Akses ditolak.');
    }
    $relPath = $row['file_jawaban'];
    $downloadName = $row['nama_file_asli'] ?: basename($relPath);
}

$baseDir = realpath(__DIR__ . '/../uploads/akademik');
$fullPath = realpath($baseDir . DIRECTORY_SEPARATOR . str_replace(['..', '\\'], ['', '/'], (string)$relPath));
if (!$fullPath || strpos($fullPath, $baseDir) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    die('File tidak ditemukan di penyimpanan.');
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $fullPath) ?: 'application/octet-stream';
finfo_close($finfo);

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($downloadName)) . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
?>
