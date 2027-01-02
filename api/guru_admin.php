<?php
require_once __DIR__ . '/../config/database.php';

requireRole(['super_admin']);
verifyCsrfToken();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$defaultPassHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'; // 123456

if ($action === 'list_overview') {
    $period = getActivePeriod($conn);
    $idSem = (int)($_GET['id_semester'] ?? $period['id_semester']);

    $tahunList = dbFetchAll($conn, "SELECT * FROM tahun_ajaran ORDER BY status_aktif DESC, id_tahun_ajaran DESC");
    $semesterList = dbFetchAll(
        $conn,
        "SELECT s.*, ta.nama_tahun
         FROM semester s
         JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = s.id_tahun_ajaran
         ORDER BY ta.id_tahun_ajaran DESC, s.id_semester ASC"
    );
    $kelasList = dbFetchAll(
        $conn,
        "SELECT * FROM kelas
         ORDER BY CASE tingkat WHEN 'X' THEN 1 WHEN 'XI' THEN 2 WHEN 'XII' THEN 3 ELSE 4 END, nama_kelas ASC"
    );
    $mapelList = dbFetchAll($conn, "SELECT * FROM mata_pelajaran ORDER BY kelompok ASC, nama_mapel ASC");

    $guruList = dbFetchAll(
        $conn,
        "SELECT g.*, u.nomor_induk, u.nama_akun, u.foto_profil, u.status_aktif AS user_aktif,
                (SELECT STRING_AGG(DISTINCT m.nama_mapel, ', ')
                 FROM penugasan_guru pg JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
                 WHERE pg.id_guru = g.id_guru AND pg.id_semester = ? AND pg.status_aktif = TRUE) AS mapel_diampu,
                (SELECT STRING_AGG(DISTINCT k.nama_kelas, ', ' ORDER BY k.nama_kelas)
                 FROM penugasan_guru pg JOIN kelas k ON k.id_kelas = pg.id_kelas
                 WHERE pg.id_guru = g.id_guru AND pg.id_semester = ? AND pg.status_aktif = TRUE) AS kelas_diajar,
                (SELECT k.nama_kelas
                 FROM penugasan_wali_kelas pwk JOIN kelas k ON k.id_kelas = pwk.id_kelas
                 WHERE pwk.id_guru = g.id_guru AND pwk.id_semester = ? AND pwk.status_aktif = TRUE LIMIT 1) AS kelas_wali,
                (SELECT pwk.id_kelas
                 FROM penugasan_wali_kelas pwk
                 WHERE pwk.id_guru = g.id_guru AND pwk.id_semester = ? AND pwk.status_aktif = TRUE LIMIT 1) AS id_kelas_wali
         FROM guru g
         JOIN users u ON u.id_user = g.id_user
         ORDER BY g.status_aktif DESC, g.nama_lengkap ASC",
        [$idSem, $idSem, $idSem, $idSem]
    );

    $penugasanGuru = dbFetchAll(
        $conn,
        "SELECT pg.*, g.nama_lengkap AS nama_guru, g.nip, m.kode_mapel, m.nama_mapel, k.nama_kelas, k.jurusan,
                ta.nama_tahun, sem.nama_semester
         FROM penugasan_guru pg
         JOIN guru g ON g.id_guru = pg.id_guru
         JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
         JOIN kelas k ON k.id_kelas = pg.id_kelas
         JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = pg.id_tahun_ajaran
         JOIN semester sem ON sem.id_semester = pg.id_semester
         WHERE pg.id_semester = ?
         ORDER BY pg.status_aktif DESC, k.nama_kelas ASC, m.nama_mapel ASC",
        [$idSem]
    );

    $waliList = dbFetchAll(
        $conn,
        "SELECT pwk.*, g.nama_lengkap AS nama_guru, g.nip, k.nama_kelas, k.jurusan,
                ta.nama_tahun, sem.nama_semester
         FROM penugasan_wali_kelas pwk
         JOIN guru g ON g.id_guru = pwk.id_guru
         JOIN kelas k ON k.id_kelas = pwk.id_kelas
         JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = pwk.id_tahun_ajaran
         JOIN semester sem ON sem.id_semester = pwk.id_semester
         ORDER BY pwk.status_aktif DESC, ta.id_tahun_ajaran DESC, sem.id_semester DESC, k.nama_kelas ASC"
    );

    $jadwalList = dbFetchAll(
        $conn,
        "SELECT j.*, g.nama_lengkap AS nama_guru, m.kode_mapel, m.nama_mapel, k.nama_kelas,
                ta.nama_tahun, sem.nama_semester
         FROM jadwal_pelajaran j
         JOIN guru g ON g.id_guru = j.id_guru
         JOIN mata_pelajaran m ON m.id_mapel = j.id_mapel
         JOIN kelas k ON k.id_kelas = j.id_kelas
         JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = j.id_tahun_ajaran
         JOIN semester sem ON sem.id_semester = j.id_semester
         WHERE j.id_semester = ? AND j.status_aktif = TRUE
         ORDER BY CASE j.hari
                    WHEN 'Senin' THEN 1 WHEN 'Selasa' THEN 2 WHEN 'Rabu' THEN 3
                    WHEN 'Kamis' THEN 4 WHEN 'Jumat' THEN 5 WHEN 'Sabtu' THEN 6 ELSE 7 END,
                  j.jam_mulai ASC, k.nama_kelas ASC",
        [$idSem]
    );

    jsonResponse(true, 'Data master guru & akademik dimuat.', [
        'active_period'  => $period,
        'selected_sem'   => $idSem,
        'tahun_ajaran'   => $tahunList,
        'semester'       => $semesterList,
        'kelas'          => $kelasList,
        'mata_pelajaran' => $mapelList,
        'guru'           => $guruList,
        'penugasan_guru' => $penugasanGuru,
        'wali_kelas'     => $waliList,
        'jadwal'         => $jadwalList,
    ]);
}

if ($action === 'save_guru') {
    $id_guru = (int)($_POST['id_guru'] ?? 0);
    $nip = trim($_POST['nip'] ?? '');
    $nuptk = trim($_POST['nuptk'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $nama_akun = trim($_POST['nama_akun'] ?? $nama_lengkap);
    $nik = trim($_POST['nik'] ?? '');
    $jk = in_array($_POST['jenis_kelamin'] ?? 'L', ['L', 'P'], true) ? $_POST['jenis_kelamin'] : 'L';
    $tmp_lahir = trim($_POST['tempat_lahir'] ?? 'Medan');
    $tgl_lahir = !empty($_POST['tanggal_lahir']) ? trim((string)$_POST['tanggal_lahir']) : '1990-01-01';
    $agama = trim($_POST['agama'] ?? 'Islam');
    $bidang = trim($_POST['bidang_keahlian'] ?? '');
    $gol = trim($_POST['golongan_pangkat'] ?? '-');
    $pend = trim($_POST['pendidikan_terakhir'] ?? 'S1');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $alamat = trim($_POST['alamat_lengkap'] ?? '');
    $status_aktif = (int)($_POST['status_aktif'] ?? 1) === 1;
    $password_raw = trim($_POST['password'] ?? '123456');

    if ($nip === '' || $nama_lengkap === '') {
        jsonResponse(false, 'NIP/Nomor Induk dan Nama Lengkap guru wajib diisi.');
    }

    $uploadedPhoto = null;
    if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] === UPLOAD_ERR_OK) {
        if ($_FILES['foto_profil']['size'] > 2 * 1024 * 1024) {
            jsonResponse(false, 'Ukuran foto profil maksimal 2MB.');
        }
        $allowedImg = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $_FILES['foto_profil']['tmp_name']);
        finfo_close($finfo);
        if (!isset($allowedImg[$mime])) {
            jsonResponse(false, 'Format foto harus JPG, PNG, atau WEBP.');
        }
        $dir = __DIR__ . '/../uploads/profiles/';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $fname = 'profile_guru_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedImg[$mime];
        if (!move_uploaded_file($_FILES['foto_profil']['tmp_name'], $dir . $fname)) {
            jsonResponse(false, 'Gagal menyimpan foto profil guru.');
        }
        $uploadedPhoto = $fname;
    }

    $conn->beginTransaction();
    try {
        $nuptkVal = $nuptk !== '' ? $nuptk : null;
        if ($id_guru > 0) {
            $existing = dbFetchOne($conn, "SELECT id_user FROM guru WHERE id_guru = ?", [$id_guru]);
            if (!$existing) {
                throw new Exception('Data guru tidak ditemukan.');
            }
            $id_user = (int)$existing['id_user'];

            $cekDup = dbFetchOne($conn, "SELECT id_user FROM users WHERE nomor_induk = ? AND id_user <> ?", [$nip, $id_user]);
            if ($cekDup) {
                throw new Exception("NIP/Nomor Induk ($nip) sudah digunakan oleh akun lain.");
            }

            if ($uploadedPhoto !== null) {
                dbExecute(
                    $conn,
                    "UPDATE users SET nomor_induk = ?, nama_akun = ?, foto_profil = ?, status_aktif = ? WHERE id_user = ?",
                    [$nip, $nama_akun, $uploadedPhoto, $status_aktif, $id_user]
                );
            } else {
                dbExecute(
                    $conn,
                    "UPDATE users SET nomor_induk = ?, nama_akun = ?, status_aktif = ? WHERE id_user = ?",
                    [$nip, $nama_akun, $status_aktif, $id_user]
                );
            }

            dbExecute(
                $conn,
                "UPDATE guru
                 SET nip = ?, nuptk = ?, nama_lengkap = ?, nik = ?, jenis_kelamin = ?, tempat_lahir = ?, tanggal_lahir = ?,
                     agama = ?, bidang_keahlian = ?, golongan_pangkat = ?, pendidikan_terakhir = ?, no_hp = ?, email = ?,
                     alamat_lengkap = ?, status_aktif = ?
                 WHERE id_guru = ?",
                [$nip, $nuptkVal, $nama_lengkap, $nik, $jk, $tmp_lahir, $tgl_lahir, $agama, $bidang, $gol, $pend, $no_hp, $email, $alamat, $status_aktif, $id_guru]
            );
            $msg = "Data guru $nama_lengkap berhasil diperbarui.";
        } else {
            $cekDup = dbFetchOne($conn, "SELECT id_user FROM users WHERE nomor_induk = ?", [$nip]);
            if ($cekDup) {
                throw new Exception("NIP/Nomor Induk ($nip) sudah terdaftar di sistem.");
            }

            $passHash = ($password_raw === '' || $password_raw === '123456') ? $defaultPassHash : password_hash($password_raw, PASSWORD_DEFAULT);
            $uRow = dbFetchOne(
                $conn,
                "INSERT INTO users (nomor_induk, nama_akun, password, role, foto_profil, status_aktif)
                 VALUES (?, ?, ?, 'guru', ?, ?)
                 RETURNING id_user",
                [$nip, $nama_akun, $passHash, $uploadedPhoto, $status_aktif]
            );
            $id_user = (int)$uRow['id_user'];

            $gRow = dbFetchOne(
                $conn,
                "INSERT INTO guru (id_user, nip, nuptk, nama_lengkap, nik, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, bidang_keahlian, golongan_pangkat, pendidikan_terakhir, no_hp, email, alamat_lengkap, status_aktif)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 RETURNING id_guru",
                [$id_user, $nip, $nuptkVal, $nama_lengkap, $nik, $jk, $tmp_lahir, $tgl_lahir, $agama, $bidang, $gol, $pend, $no_hp, $email, $alamat, $status_aktif]
            );
            $id_guru = (int)$gRow['id_guru'];
            $msg = "Akun & data guru baru ($nama_lengkap) berhasil ditambahkan.";
        }
        $conn->commit();
        jsonResponse(true, $msg, ['id_guru' => $id_guru]);
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        jsonResponse(false, $e->getMessage());
    }
}

if ($action === 'toggle_guru_status') {
    $id_guru = (int)($_POST['id_guru'] ?? 0);
    $status = (int)($_POST['status_aktif'] ?? 1) === 1;
    $row = dbFetchOne($conn, "SELECT id_user FROM guru WHERE id_guru = ?", [$id_guru]);
    if (!$row) {
        jsonResponse(false, 'Data guru tidak ditemukan.');
    }

    $conn->beginTransaction();
    try {
        dbExecute($conn, "UPDATE guru SET status_aktif = ? WHERE id_guru = ?", [$status, $id_guru]);
        dbExecute($conn, "UPDATE users SET status_aktif = ? WHERE id_user = ?", [$status, (int)$row['id_user']]);
        $conn->commit();
        jsonResponse(true, 'Status aktif guru berhasil diperbarui.');
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        jsonResponse(false, 'Gagal mengubah status guru.');
    }
}

if ($action === 'save_mapel') {
    $id_mapel = (int)($_POST['id_mapel'] ?? 0);
    $kode = strtoupper(trim($_POST['kode_mapel'] ?? ''));
    $nama = trim($_POST['nama_mapel'] ?? '');
    $kelompok = in_array($_POST['kelompok'] ?? 'Umum', ['Umum', 'Kejuruan', 'Muatan Lokal'], true) ? $_POST['kelompok'] : 'Umum';
    $jurusan = in_array($_POST['jurusan_target'] ?? 'SEMUA', ['SEMUA', 'TKJ', 'TBSM', 'TITL', 'TKR'], true) ? $_POST['jurusan_target'] : 'SEMUA';
    $kkm = (float)($_POST['kkm'] ?? 75);

    if ($kode === '' || $nama === '' || $kkm < 0 || $kkm > 100) {
        jsonResponse(false, 'Kode mapel, nama mata pelajaran, dan KKM (0-100) wajib valid.');
    }

    try {
        if ($id_mapel > 0) {
            dbExecute(
                $conn,
                "UPDATE mata_pelajaran SET kode_mapel = ?, nama_mapel = ?, kelompok = ?, jurusan_target = ?, kkm = ? WHERE id_mapel = ?",
                [$kode, $nama, $kelompok, $jurusan, $kkm, $id_mapel]
            );
            jsonResponse(true, "Mata pelajaran $nama berhasil diperbarui.");
        } else {
            $row = dbFetchOne(
                $conn,
                "INSERT INTO mata_pelajaran (kode_mapel, nama_mapel, kelompok, jurusan_target, kkm, status_aktif)
                 VALUES (?, ?, ?, ?, ?, TRUE)
                 RETURNING id_mapel",
                [$kode, $nama, $kelompok, $jurusan, $kkm]
            );
            jsonResponse(true, "Mata pelajaran $nama berhasil ditambahkan.", ['id_mapel' => (int)$row['id_mapel']]);
        }
    } catch (Throwable $e) {
        jsonResponse(false, 'Gagal menyimpan mata pelajaran. Pastikan kode mapel belum dipakai.');
    }
}

if ($action === 'delete_mapel') {
    $id_mapel = (int)($_POST['id_mapel'] ?? 0);
    try {
        dbExecute($conn, "DELETE FROM mata_pelajaran WHERE id_mapel = ?", [$id_mapel]);
        jsonResponse(true, 'Mata pelajaran berhasil dihapus.');
    } catch (Throwable $e) {
        jsonResponse(false, 'Mata pelajaran tidak dapat dihapus karena masih digunakan pada penugasan atau nilai.');
    }
}

if ($action === 'save_periode') {
    $nama_tahun = trim($_POST['nama_tahun'] ?? '');
    $tgl_mulai = $_POST['tanggal_mulai'] ?? '';
    $tgl_selesai = $_POST['tanggal_selesai'] ?? '';
    if (!preg_match('/^\d{4}\/\d{4}$/', $nama_tahun) || $tgl_mulai === '' || $tgl_selesai === '') {
        jsonResponse(false, 'Format tahun ajaran harus YYYY/YYYY (contoh: 2027/2028) dengan tanggal valid.');
    }
    $conn->beginTransaction();
    try {
        $taRow = dbFetchOne(
            $conn,
            "INSERT INTO tahun_ajaran (nama_tahun, tanggal_mulai, tanggal_selesai, status_aktif)
             VALUES (?, ?, ?, FALSE)
             RETURNING id_tahun_ajaran",
            [$nama_tahun, $tgl_mulai, $tgl_selesai]
        );
        $id_ta = (int)$taRow['id_tahun_ajaran'];

        $insS = $conn->prepare("INSERT INTO semester (id_tahun_ajaran, nama_semester, status_aktif) VALUES (?, ?, FALSE)");
        foreach (['Ganjil', 'Genap'] as $semName) {
            dbBindAndExecute($insS, [$id_ta, $semName]);
        }
        $conn->commit();
        jsonResponse(true, "Tahun ajaran $nama_tahun (Semester Ganjil & Genap) berhasil ditambahkan.");
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        jsonResponse(false, 'Gagal menambah tahun ajaran. Pastikan tahun ajaran belum terdaftar.');
    }
}

if ($action === 'activate_semester') {
    $id_semester = (int)($_POST['id_semester'] ?? 0);
    $row = dbFetchOne($conn, "SELECT id_tahun_ajaran FROM semester WHERE id_semester = ?", [$id_semester]);
    if (!$row) {
        jsonResponse(false, 'Semester tidak ditemukan.');
    }

    $conn->beginTransaction();
    try {
        $conn->exec("UPDATE tahun_ajaran SET status_aktif = FALSE");
        $conn->exec("UPDATE semester SET status_aktif = FALSE");
        dbExecute($conn, "UPDATE tahun_ajaran SET status_aktif = TRUE WHERE id_tahun_ajaran = ?", [(int)$row['id_tahun_ajaran']]);
        dbExecute($conn, "UPDATE semester SET status_aktif = TRUE WHERE id_semester = ?", [$id_semester]);
        $conn->commit();
        jsonResponse(true, 'Periode tahun ajaran & semester aktif berhasil diperbarui.');
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        jsonResponse(false, 'Gagal mengaktifkan semester.');
    }
}

if ($action === 'save_penugasan_guru') {
    $id_guru = (int)($_POST['id_guru'] ?? 0);
    $id_mapel = (int)($_POST['id_mapel'] ?? 0);
    $kelasIds = $_POST['id_kelas'] ?? [];
    if (!is_array($kelasIds)) {
        $kelasIds = [(int)$kelasIds];
    }
    $kelasIds = array_values(array_unique(array_filter(array_map('intval', $kelasIds), fn($v) => $v > 0)));
    $period = getActivePeriod($conn);
    $id_semester = (int)($_POST['id_semester'] ?? $period['id_semester']);

    $semData = dbFetchOne($conn, "SELECT id_tahun_ajaran FROM semester WHERE id_semester = ?", [$id_semester]);
    if (!$semData || $id_guru <= 0 || $id_mapel <= 0 || count($kelasIds) === 0) {
        jsonResponse(false, 'Pilih Guru, Mata Pelajaran, minimal satu Kelas, dan Periode Semester.');
    }
    $id_ta = (int)$semData['id_tahun_ajaran'];

    $added = 0;
    $skipped = 0;
    $conn->beginTransaction();
    try {
        $ins = $conn->prepare(
            "INSERT INTO penugasan_guru (id_guru, id_mapel, id_kelas, id_tahun_ajaran, id_semester, status_aktif)
             VALUES (?, ?, ?, ?, ?, TRUE)
             ON CONFLICT (id_guru, id_mapel, id_kelas, id_tahun_ajaran, id_semester) DO NOTHING"
        );
        foreach ($kelasIds as $kid) {
            dbBindAndExecute($ins, [$id_guru, $id_mapel, $kid, $id_ta, $id_semester]);
            if ($ins->rowCount() > 0) {
                $added++;
            } else {
                $skipped++;
            }
        }
        $conn->commit();
        jsonResponse(true, "$added penugasan mengajar disimpan" . ($skipped > 0 ? " ($skipped sudah ada)." : "."));
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        jsonResponse(false, 'Gagal menyimpan penugasan mengajar: ' . $e->getMessage());
    }
}

if ($action === 'delete_penugasan_guru') {
    $id_penugasan = (int)($_POST['id_penugasan'] ?? 0);
    try {
        dbExecute($conn, "DELETE FROM penugasan_guru WHERE id_penugasan = ?", [$id_penugasan]);
        jsonResponse(true, 'Penugasan mengajar dihapus.');
    } catch (Throwable $e) {
        jsonResponse(false, 'Penugasan tidak dapat dihapus karena sudah memiliki data absensi/nilai. Nonaktifkan saja.');
    }
}

if ($action === 'save_wali_kelas') {
    $id_guru = (int)($_POST['id_guru'] ?? 0);
    $id_kelas = (int)($_POST['id_kelas'] ?? 0);
    $catatan = trim($_POST['catatan'] ?? '');
    $period = getActivePeriod($conn);
    $id_semester = (int)($_POST['id_semester'] ?? $period['id_semester']);

    $semData = dbFetchOne($conn, "SELECT id_tahun_ajaran FROM semester WHERE id_semester = ?", [$id_semester]);
    if (!$semData || $id_guru <= 0 || $id_kelas <= 0) {
        jsonResponse(false, 'Pilih Guru dan Kelas Binaan yang valid.');
    }
    $id_ta = (int)$semData['id_tahun_ajaran'];

    $rK = dbFetchOne(
        $conn,
        "SELECT g.nama_lengkap
         FROM penugasan_wali_kelas pwk
         JOIN guru g ON g.id_guru = pwk.id_guru
         WHERE pwk.id_kelas = ? AND pwk.id_semester = ? AND pwk.status_aktif = TRUE",
        [$id_kelas, $id_semester]
    );
    if ($rK) {
        jsonResponse(false, "Kelas ini sudah memiliki Wali Kelas aktif ({$rK['nama_lengkap']}). Nonaktifkan penugasan lama terlebih dahulu untuk mengganti.");
    }

    $rG = dbFetchOne(
        $conn,
        "SELECT k.nama_kelas
         FROM penugasan_wali_kelas pwk
         JOIN kelas k ON k.id_kelas = pwk.id_kelas
         WHERE pwk.id_guru = ? AND pwk.id_semester = ? AND pwk.status_aktif = TRUE",
        [$id_guru, $id_semester]
    );
    if ($rG) {
        jsonResponse(false, "Guru tersebut sudah menjadi Wali Kelas aktif untuk kelas {$rG['nama_kelas']} pada periode ini.");
    }

    dbExecute(
        $conn,
        "INSERT INTO penugasan_wali_kelas (id_guru, id_kelas, id_tahun_ajaran, id_semester, status_aktif, catatan)
         VALUES (?, ?, ?, ?, TRUE, ?)",
        [$id_guru, $id_kelas, $id_ta, $id_semester, $catatan !== '' ? $catatan : null]
    );
    jsonResponse(true, 'Penugasan Wali Kelas aktif berhasil disimpan.');
}

if ($action === 'nonaktifkan_wali_kelas') {
    $id_pw = (int)($_POST['id_penugasan_wali'] ?? 0);
    dbExecute($conn, "UPDATE penugasan_wali_kelas SET status_aktif = FALSE WHERE id_penugasan_wali = ?", [$id_pw]);
    jsonResponse(true, 'Penugasan wali kelas dinonaktifkan. Riwayat penugasan tetap tersimpan.');
}

if ($action === 'save_jadwal') {
    $id_jadwal = (int)($_POST['id_jadwal'] ?? 0);
    $id_penugasan = (int)($_POST['id_penugasan'] ?? 0);
    $hari = $_POST['hari'] ?? '';
    $jam_mulai = trim($_POST['jam_mulai'] ?? '');
    $jam_selesai = trim($_POST['jam_selesai'] ?? '');
    $ruangan = trim($_POST['ruangan'] ?? '');

    $validDays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    if ($id_penugasan <= 0 || !in_array($hari, $validDays, true) || $jam_mulai === '' || $jam_selesai === '' || $ruangan === '') {
        jsonResponse(false, 'Lengkapi Penugasan Guru, Hari, Jam Mulai, Jam Selesai, dan Ruangan.');
    }
    if ($jam_mulai >= $jam_selesai) {
        jsonResponse(false, 'Jam selesai harus lebih akhir dari jam mulai.');
    }

    $pg = dbFetchOne($conn, "SELECT * FROM penugasan_guru WHERE id_penugasan = ? AND status_aktif = TRUE", [$id_penugasan]);
    if (!$pg) {
        jsonResponse(false, 'Penugasan mengajar tidak ditemukan.');
    }

    $clash = dbFetchOne(
        $conn,
        "SELECT j.id_jadwal, j.id_guru, j.id_kelas, j.ruangan, j.jam_mulai, j.jam_selesai,
                g.nama_lengkap AS nama_guru, k.nama_kelas, m.nama_mapel
         FROM jadwal_pelajaran j
         JOIN guru g ON g.id_guru = j.id_guru
         JOIN kelas k ON k.id_kelas = j.id_kelas
         JOIN mata_pelajaran m ON m.id_mapel = j.id_mapel
         WHERE j.id_semester = ? AND j.hari = ? AND j.status_aktif = TRUE
           AND j.id_jadwal <> ?
           AND (j.jam_mulai < ?::time AND j.jam_selesai > ?::time)
           AND (j.id_guru = ? OR j.id_kelas = ? OR LOWER(j.ruangan) = LOWER(?))
         LIMIT 1",
        [(int)$pg['id_semester'], $hari, $id_jadwal, $jam_selesai, $jam_mulai, (int)$pg['id_guru'], (int)$pg['id_kelas'], $ruangan]
    );
    if ($clash) {
        $reason = [];
        if ((int)$clash['id_guru'] === (int)$pg['id_guru']) {
            $reason[] = "Guru {$clash['nama_guru']}";
        }
        if ((int)$clash['id_kelas'] === (int)$pg['id_kelas']) {
            $reason[] = "Kelas {$clash['nama_kelas']}";
        }
        if (strtolower($clash['ruangan']) === strtolower($ruangan)) {
            $reason[] = "Ruangan {$clash['ruangan']}";
        }
        jsonResponse(false, 'Jadwal bentrok pada ' . implode(', ', $reason) . " ($hari {$clash['jam_mulai']}-{$clash['jam_selesai']}, {$clash['nama_mapel']}).");
    }

    if ($id_jadwal > 0) {
        dbExecute(
            $conn,
            "UPDATE jadwal_pelajaran
             SET id_penugasan = ?, id_guru = ?, id_kelas = ?, id_mapel = ?, id_tahun_ajaran = ?, id_semester = ?,
                 hari = ?, jam_mulai = ?, jam_selesai = ?, ruangan = ?
             WHERE id_jadwal = ?",
            [$id_penugasan, (int)$pg['id_guru'], (int)$pg['id_kelas'], (int)$pg['id_mapel'], (int)$pg['id_tahun_ajaran'], (int)$pg['id_semester'], $hari, $jam_mulai, $jam_selesai, $ruangan, $id_jadwal]
        );
        jsonResponse(true, 'Jadwal pelajaran berhasil diperbarui.');
    } else {
        dbExecute(
            $conn,
            "INSERT INTO jadwal_pelajaran (id_penugasan, id_guru, id_kelas, id_mapel, id_tahun_ajaran, id_semester, hari, jam_mulai, jam_selesai, ruangan, status_aktif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, TRUE)",
            [$id_penugasan, (int)$pg['id_guru'], (int)$pg['id_kelas'], (int)$pg['id_mapel'], (int)$pg['id_tahun_ajaran'], (int)$pg['id_semester'], $hari, $jam_mulai, $jam_selesai, $ruangan]
        );
        jsonResponse(true, 'Jadwal pelajaran berhasil ditambahkan.');
    }
}

if ($action === 'delete_jadwal') {
    $id_jadwal = (int)($_POST['id_jadwal'] ?? 0);
    dbExecute($conn, "DELETE FROM jadwal_pelajaran WHERE id_jadwal = ?", [$id_jadwal]);
    jsonResponse(true, 'Jadwal pelajaran dihapus.');
}

jsonResponse(false, 'Endpoint Manajemen Guru & Akademik tidak dikenali.');
