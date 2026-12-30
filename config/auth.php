<?php
/**
 * Lapisan Keamanan, RBAC, CSRF, & Helper Akademik SMKS Raksana 1 Medan
 */

function getCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if ($expected === '' || !is_string($sent) || !hash_equals($expected, $sent)) {
        http_response_code(403);
        jsonResponse(false, 'Token keamanan (CSRF) tidak valid atau sesi kedaluwarsa. Muat ulang halaman dan coba lagi.');
    }
}

function requireLogin(): int {
    if (empty($_SESSION['id_user'])) {
        http_response_code(401);
        jsonResponse(false, 'Sesi berakhir. Silakan login kembali.');
    }
    return (int)$_SESSION['id_user'];
}

function requireRole(array $allowedRoles): string {
    requireLogin();
    $role = (string)($_SESSION['role'] ?? '');
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        jsonResponse(false, 'Akses ditolak. Anda tidak memiliki hak akses untuk tindakan ini.');
    }
    return $role;
}

function getActivePeriod(mysqli $conn): array {
    $sql = "SELECT ta.id_tahun_ajaran, ta.nama_tahun, ta.tanggal_mulai, ta.tanggal_selesai,
                   s.id_semester, s.nama_semester
            FROM tahun_ajaran ta
            JOIN semester s ON s.id_tahun_ajaran = ta.id_tahun_ajaran
            WHERE ta.status_aktif = 1 AND s.status_aktif = 1
            ORDER BY ta.id_tahun_ajaran DESC, s.id_semester DESC
            LIMIT 1";
    $row = $conn->query($sql)->fetch_assoc();
    if ($row) {
        return $row;
    }
    $fallback = $conn->query("SELECT ta.id_tahun_ajaran, ta.nama_tahun, ta.tanggal_mulai, ta.tanggal_selesai,
                                     s.id_semester, s.nama_semester
                              FROM tahun_ajaran ta
                              JOIN semester s ON s.id_tahun_ajaran = ta.id_tahun_ajaran
                              ORDER BY ta.id_tahun_ajaran DESC, s.id_semester ASC LIMIT 1")->fetch_assoc();
    return $fallback ?: [
        'id_tahun_ajaran' => 1,
        'nama_tahun'      => SCHOOL_ACADEMIC_YEAR,
        'id_semester'     => 1,
        'nama_semester'   => 'Ganjil',
    ];
}

function getGuruByUser(mysqli $conn, int $idUser): ?array {
    $stmt = $conn->prepare("SELECT * FROM guru WHERE id_user = ? LIMIT 1");
    $stmt->bind_param("i", $idUser);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}

function getActiveWaliKelas(mysqli $conn, int $idGuru, ?int $idSemester = null): ?array {
    if ($idSemester === null) {
        $period = getActivePeriod($conn);
        $idSemester = (int)$period['id_semester'];
    }
    $stmt = $conn->prepare("SELECT pwk.*, k.tingkat, k.jurusan, k.nama_kelas, k.nominal_spp_pokok, k.nominal_praktikum,
                                   ta.nama_tahun, sem.nama_semester
                            FROM penugasan_wali_kelas pwk
                            JOIN kelas k ON k.id_kelas = pwk.id_kelas
                            JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = pwk.id_tahun_ajaran
                            JOIN semester sem ON sem.id_semester = pwk.id_semester
                            WHERE pwk.id_guru = ? AND pwk.id_semester = ? AND pwk.status_aktif = 1
                            LIMIT 1");
    $stmt->bind_param("ii", $idGuru, $idSemester);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}

function requireGuruContext(mysqli $conn): array {
    requireRole(['guru']);
    $idUser = (int)$_SESSION['id_user'];
    $guru = getGuruByUser($conn, $idUser);
    if (!$guru || (int)$guru['status_aktif'] !== 1) {
        http_response_code(403);
        jsonResponse(false, 'Data guru tidak ditemukan atau berstatus nonaktif.');
    }
    return $guru;
}

function requireWaliKelasContext(mysqli $conn): array {
    $guru = requireGuruContext($conn);
    $wali = getActiveWaliKelas($conn, (int)$guru['id_guru']);
    if (!$wali) {
        http_response_code(403);
        jsonResponse(false, 'Akses ditolak. Fitur ini khusus untuk Guru yang sedang ditunjuk sebagai Wali Kelas aktif.');
    }
    return ['guru' => $guru, 'wali' => $wali];
}

function requireGuruPenugasan(mysqli $conn, int $idGuru, int $idPenugasan): array {
    $stmt = $conn->prepare("SELECT pg.*, k.nama_kelas, k.jurusan, k.tingkat, m.kode_mapel, m.nama_mapel, m.kkm,
                                   ta.nama_tahun, sem.nama_semester
                            FROM penugasan_guru pg
                            JOIN kelas k ON k.id_kelas = pg.id_kelas
                            JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
                            JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = pg.id_tahun_ajaran
                            JOIN semester sem ON sem.id_semester = pg.id_semester
                            WHERE pg.id_penugasan = ? AND pg.id_guru = ? AND pg.status_aktif = 1
                            LIMIT 1");
    $stmt->bind_param("ii", $idPenugasan, $idGuru);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        http_response_code(403);
        jsonResponse(false, 'Akses ditolak. Penugasan mengajar tidak ditemukan atau bukan milik Anda.');
    }
    return $row;
}

function getSiswaByUser(mysqli $conn, int $idUser): ?array {
    $stmt = $conn->prepare("SELECT s.*, k.tingkat, k.jurusan, k.nama_kelas, k.nominal_spp_pokok, k.nominal_praktikum
                            FROM siswa s
                            JOIN kelas k ON k.id_kelas = s.id_kelas
                            WHERE s.id_user = ? LIMIT 1");
    $stmt->bind_param("i", $idUser);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}

function sendNotification(mysqli $conn, int $idUserTujuan, string $pengirim, string $kategori, string $judul, string $pesan): void {
    $allowedKat = ['Akademik', 'SPP', 'Tugas', 'Nilai', 'Umum'];
    if (!in_array($kategori, $allowedKat, true)) {
        $kategori = 'Umum';
    }
    $stmt = $conn->prepare("INSERT INTO notifikasi (id_user_tujuan, pengirim, kategori, judul, pesan) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $idUserTujuan, $pengirim, $kategori, $judul, $pesan);
    $stmt->execute();
}

function validateAndStoreAttachment(array $file, string $subdir, int $maxMb = 5): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Gagal mengunggah lampiran. Kode galat upload: ' . (int)($file['error'] ?? -1));
    }
    $maxBytes = $maxMb * 1024 * 1024;
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        throw new RuntimeException("Ukuran file lampiran maksimal {$maxMb}MB.");
    }

    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    $allowedExtMime = [
        'pdf'  => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
    ];
    if (!isset($allowedExtMime[$ext])) {
        throw new RuntimeException('Format file tidak didukung. Gunakan PDF, DOCX, PPTX, JPG, PNG, atau WEBP.');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = (string)finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, $allowedExtMime[$ext], true)) {
        throw new RuntimeException('Isi file tidak cocok dengan ekstensi yang dipilih (' . $mime . ').');
    }

    $safeSub = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
    $targetDir = __DIR__ . '/../uploads/akademik/' . $safeSub . '/';
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }
    $storedName = $safeSub . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $targetDir . $storedName)) {
        throw new RuntimeException('Gagal menyimpan file lampiran ke server.');
    }

    $origName = preg_replace('/[^\w.\-\s()]/u', '_', basename((string)$file['name']));
    return [
        'stored'   => $safeSub . '/' . $storedName,
        'original' => substr($origName, 0, 200),
    ];
}

function getDefaultGradeWeights(): array {
    return [
        'Tugas'          => 15.0,
        'Kuis'           => 10.0,
        'Ulangan Harian' => 20.0,
        'Praktikum'      => 15.0,
        'UTS/STS'        => 20.0,
        'UAS/SAS'        => 20.0,
    ];
}

function getPenugasanWeightsAndKkm(mysqli $conn, int $idPenugasan, float $fallbackKkm = 75.0): array {
    $weights = getDefaultGradeWeights();
    $kkm = $fallbackKkm;
    $stmt = $conn->prepare("SELECT nama_kategori, bobot, kkm FROM kategori_penilaian WHERE id_penugasan = ?");
    $stmt->bind_param("i", $idPenugasan);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $weights[$r['nama_kategori']] = (float)$r['bobot'];
        $kkm = (float)$r['kkm'];
    }
    return ['weights' => $weights, 'kkm' => $kkm];
}

function computeGradeResult(array $scores, array $weights, float $kkm, ?float $remedial = null): array {
    $map = [
        'Tugas'          => $scores['nilai_tugas'] ?? null,
        'Kuis'           => $scores['nilai_kuis'] ?? null,
        'Ulangan Harian' => $scores['nilai_uh'] ?? null,
        'Praktikum'      => $scores['nilai_praktikum'] ?? null,
        'UTS/STS'        => $scores['nilai_uts'] ?? null,
        'UAS/SAS'        => $scores['nilai_uas'] ?? null,
    ];
    $weightedSum = 0.0;
    $usedWeight = 0.0;
    foreach ($map as $label => $val) {
        if ($val !== null && $val !== '') {
            $w = (float)($weights[$label] ?? 0);
            $weightedSum += ((float)$val) * $w;
            $usedWeight += $w;
        }
    }
    if ($usedWeight <= 0) {
        return [
            'nilai_akhir'       => null,
            'nilai_final'       => null,
            'status_ketuntasan' => 'Belum Dinilai',
            'predikat'          => '-',
        ];
    }
    $akhir = round($weightedSum / $usedWeight, 2);
    $final = $akhir;
    if ($remedial !== null && $remedial !== '') {
        $remVal = (float)$remedial;
        if ($akhir < $kkm && $remVal > $akhir) {
            $final = round(min($remVal, max($kkm, $akhir)), 2);
            if ($remVal >= $kkm) {
                $final = round(max($kkm, $akhir), 2);
            }
        }
    }
    $status = $final >= $kkm ? 'Tuntas' : 'Perlu Remedial';
    $predikat = $final >= 90 ? 'A' : ($final >= 80 ? 'B' : ($final >= $kkm ? 'C' : 'D'));
    return [
        'nilai_akhir'       => $akhir,
        'nilai_final'       => $final,
        'status_ketuntasan' => $status,
        'predikat'          => $predikat,
    ];
}
?>
