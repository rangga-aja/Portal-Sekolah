<?php
require_once __DIR__ . '/../config/database.php';

requireRole(['super_admin']);
verifyCsrfToken();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$defaultPassHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'; // "123456"

// 1. TAMBAH AKUN BARU (SISWA/ORTU, WALI KELAS, ATAU ADMIN TU) + NAMA AKUN HAK AKSES
if ($action === 'create_account') {
    $role_baru = $_POST['role_baru'] ?? '';
    $nomor_induk = trim($_POST['nomor_induk'] ?? '');
    $nama_akun = trim($_POST['nama_akun'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $jk = $_POST['jenis_kelamin'] ?? 'L';
    $tmp_lahir = trim($_POST['tempat_lahir'] ?? 'Medan');
    $tgl_lahir = $_POST['tanggal_lahir'] ?? '2008-01-01';
    $agama = trim($_POST['agama'] ?? 'Islam');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $alamat = trim($_POST['alamat_lengkap'] ?? '');
    $password_raw = trim($_POST['password'] ?? '123456');

    if ($nomor_induk === '' || $nama_akun === '' || $nama_lengkap === '' || $role_baru === '') {
        jsonResponse(false, 'Nomor Induk (NIS/NIP), Nama Akun Hak Akses, dan Nama Lengkap wajib diisi.');
    }

    // Cek duplikasi NIS/NIP
    $cek = $conn->prepare("SELECT id_user FROM users WHERE nomor_induk = ?");
    $cek->bind_param("s", $nomor_induk);
    $cek->execute();
    if ($cek->get_result()->num_rows > 0) {
        jsonResponse(false, "Nomor Induk ($nomor_induk) sudah terdaftar pada sistem!");
    }

    $passHash = ($password_raw === '123456') ? $defaultPassHash : password_hash($password_raw, PASSWORD_DEFAULT);

    $conn->begin_transaction();
    try {
        $insU = $conn->prepare("INSERT INTO users (nomor_induk, nama_akun, password, role, status_aktif) VALUES (?, ?, ?, ?, 1)");
        $insU->bind_param("ssss", $nomor_induk, $nama_akun, $passHash, $role_baru);
        $insU->execute();
        $new_id_user = $conn->insert_id;

        if ($role_baru === 'siswa_ortu') {
            $id_kelas = (int)($_POST['id_kelas'] ?? 1);
            $nisn = trim($_POST['nisn'] ?? ('00' . rand(10000000, 99999999)));
            $anak_ke = (int)($_POST['anak_ke'] ?? 1);
            $tahun_masuk = (int)($_POST['tahun_masuk'] ?? 2026);
            $nama_ayah = trim($_POST['nama_ayah'] ?? '');
            $pek_ayah = trim($_POST['pekerjaan_ayah'] ?? 'Wiraswasta');
            $nama_ibu = trim($_POST['nama_ibu'] ?? '');
            $pek_ibu = trim($_POST['pekerjaan_ibu'] ?? 'Ibu Rumah Tangga');
            $hp_ortu = trim($_POST['no_hp_ortu'] ?? $no_hp);
            $email_ortu = trim($_POST['email_ortu'] ?? $email);

            $insS = $conn->prepare("INSERT INTO siswa (id_user, id_kelas, nis, nisn, nik_siswa, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, anak_ke, tahun_masuk, no_hp_siswa, email_siswa, alamat_lengkap, nama_ayah, pekerjaan_ayah, nama_ibu, pekerjaan_ibu, no_hp_ortu, email_ortu) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $insS->bind_param("iissssssssiisssssssss", $new_id_user, $id_kelas, $nomor_induk, $nisn, $nik, $nama_lengkap, $jk, $tmp_lahir, $tgl_lahir, $agama, $anak_ke, $tahun_masuk, $no_hp, $email, $alamat, $nama_ayah, $pek_ayah, $nama_ibu, $pek_ibu, $hp_ortu, $email_ortu);
            $insS->execute();
            $new_id_siswa = $conn->insert_id;

            $period = getActivePeriod($conn);
            $insR = $conn->prepare("INSERT IGNORE INTO riwayat_kelas_siswa (id_siswa, id_kelas, id_tahun_ajaran, status_kenaikan) VALUES (?, ?, ?, 'Aktif')");
            $insR->bind_param("iii", $new_id_siswa, $id_kelas, $period['id_tahun_ajaran']);
            $insR->execute();
        } elseif ($role_baru === 'guru') {
            $nuptk = trim($_POST['nuptk'] ?? '');
            $bidang = trim($_POST['bidang_keahlian'] ?? ($_POST['mata_pelajaran'] ?? 'Guru Mata Pelajaran'));
            $gol = trim($_POST['golongan_pangkat'] ?? 'Penata / III-c');
            $pend = trim($_POST['pendidikan_terakhir'] ?? 'S1 Pendidikan');

            $insG = $conn->prepare("INSERT INTO guru (id_user, nip, nuptk, nama_lengkap, nik, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, bidang_keahlian, golongan_pangkat, pendidikan_terakhir, no_hp, email, alamat_lengkap, status_aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
            $insG->bind_param("issssssssssssss", $new_id_user, $nomor_induk, $nuptk, $nama_lengkap, $nik, $jk, $tmp_lahir, $tgl_lahir, $agama, $bidang, $gol, $pend, $no_hp, $email, $alamat);
            $insG->execute();
            $new_id_guru = $conn->insert_id;

            // Opsional: jika Super Admin langsung menunjuk kelas binaan saat membuat akun guru
            $id_kelas_wali = (int)($_POST['id_kelas_wali'] ?? 0);
            if ($id_kelas_wali > 0) {
                $period = getActivePeriod($conn);
                $cekW = $conn->prepare("SELECT id_penugasan_wali FROM penugasan_wali_kelas WHERE id_kelas = ? AND id_semester = ? AND status_aktif = 1");
                $cekW->bind_param("ii", $id_kelas_wali, $period['id_semester']);
                $cekW->execute();
                if ($cekW->get_result()->num_rows > 0) {
                    throw new Exception("Kelas tersebut sudah memiliki Wali Kelas aktif pada periode berjalan.");
                }
                $insW = $conn->prepare("INSERT INTO penugasan_wali_kelas (id_guru, id_kelas, id_tahun_ajaran, id_semester, status_aktif, catatan) VALUES (?, ?, ?, ?, 1, 'Penunjukan saat pendaftaran guru')");
                $insW->bind_param("iiii", $new_id_guru, $id_kelas_wali, $period['id_tahun_ajaran'], $period['id_semester']);
                $insW->execute();
            }
        } elseif ($role_baru === 'admin_tu') {
            $jabatanInput = trim($_POST['jabatan'] ?? '');
            if ($jabatanInput === '') {
                $jabatanInput = trim($_POST['mata_pelajaran'] ?? '');
            }
            $jabatan = $jabatanInput !== '' ? $jabatanInput : 'Staf Tata Usaha & Administrasi SPP';
            $gol = trim($_POST['golongan_pangkat'] ?? 'Penata / III-c');
            $pend = trim($_POST['pendidikan_terakhir'] ?? 'S1 Akuntansi');

            $insA = $conn->prepare("INSERT INTO admin_tu (id_user, nip, nama_lengkap, nik, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, jabatan, golongan_pangkat, pendidikan_terakhir, no_hp, email, alamat_lengkap) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $insA->bind_param("isssssssssssss", $new_id_user, $nomor_induk, $nama_lengkap, $nik, $jk, $tmp_lahir, $tgl_lahir, $agama, $jabatan, $gol, $pend, $no_hp, $email, $alamat);
            $insA->execute();
        } else {
            throw new Exception("Role hak akses tidak valid.");
        }

        $conn->commit();
        jsonResponse(true, "Akun baru ($nama_akun) dengan Nomor Induk $nomor_induk berhasil dibuat!");
    } catch (Exception $e) {
        $conn->rollback();
        jsonResponse(false, "Gagal membuat akun: " . $e->getMessage());
    }
}

// 2. EDIT NAMA AKUN HAK AKSES, NOMOR INDUK & STATUS AKTIF
if ($action === 'update_account_meta') {
    $id_user = (int)($_POST['id_user'] ?? 0);
    $nama_akun = trim($_POST['nama_akun'] ?? '');
    $status_aktif = (int)($_POST['status_aktif'] ?? 1);

    if ($id_user <= 0 || $nama_akun === '') {
        jsonResponse(false, 'Data akun tidak lengkap.');
    }

    $upd = $conn->prepare("UPDATE users SET nama_akun = ?, status_aktif = ? WHERE id_user = ?");
    $upd->bind_param("sii", $nama_akun, $status_aktif, $id_user);
    $upd->execute();

    $updG = $conn->prepare("UPDATE guru SET status_aktif = ? WHERE id_user = ?");
    $updG->bind_param("ii", $status_aktif, $id_user);
    $updG->execute();

    jsonResponse(true, 'Nama akun & status hak akses berhasil diperbarui.');
}

// 3. RESET PASSWORD KE DEFAULT (123456)
if ($action === 'reset_password') {
    $id_user = (int)($_POST['id_user'] ?? 0);
    $upd = $conn->prepare("UPDATE users SET password = ? WHERE id_user = ?");
    $upd->bind_param("si", $defaultPassHash, $id_user);
    $upd->execute();

    jsonResponse(true, 'Password akun berhasil direset menjadi default: 123456');
}

// 4. HAPUS AKUN PENGGUNA
if ($action === 'delete_account') {
    $id_user = (int)($_POST['id_user'] ?? 0);
    if ($id_user === (int)$_SESSION['id_user']) {
        jsonResponse(false, 'Anda tidak dapat menghapus akun Anda sendiri yang sedang login.');
    }
    $del = $conn->prepare("DELETE FROM users WHERE id_user = ?");
    $del->bind_param("i", $id_user);
    $del->execute();

    jsonResponse(true, 'Akun pengguna beserta data terkait berhasil dihapus.');
}

// 5. TAMBAH PENGUMUMAN SEKOLAH
if ($action === 'create_announcement') {
    $judul = trim($_POST['judul'] ?? '');
    $kategori = in_array($_POST['kategori'] ?? '', ['Keuangan', 'Akademik', 'Kegiatan'], true) ? $_POST['kategori'] : 'Keuangan';
    $target_jenjang = 'SMK';
    $isi = trim($_POST['isi'] ?? '');

    if ($judul === '' || $isi === '') {
        jsonResponse(false, 'Judul dan isi pengumuman wajib diisi.');
    }

    $u = $conn->query("SELECT nama_akun FROM users WHERE id_user = " . (int)$_SESSION['id_user'])->fetch_assoc();
    $penulis = $u['nama_akun'] ?? 'Administrator ' . SCHOOL_SHORT_NAME;

    $ins = $conn->prepare("INSERT INTO pengumuman (judul, kategori, target_jenjang, isi, penulis, tanggal_posting) VALUES (?, ?, ?, ?, ?, CURDATE())");
    $ins->bind_param("sssss", $judul, $kategori, $target_jenjang, $isi, $penulis);
    $ins->execute();

    jsonResponse(true, 'Pengumuman resmi ' . SCHOOL_SHORT_NAME . ' berhasil diterbitkan.');
}

// 6. HAPUS PENGUMUMAN SEKOLAH
if ($action === 'delete_announcement') {
    $id_pengumuman = (int)($_POST['id_pengumuman'] ?? 0);
    $del = $conn->prepare("DELETE FROM pengumuman WHERE id_pengumuman = ?");
    $del->bind_param("i", $id_pengumuman);
    $del->execute();
    jsonResponse(true, 'Pengumuman berhasil dihapus.');
}

// 7. TAMBAH / UPDATE KELAS & TARIF SPP SMKS RAKSANA 1 MEDAN (TKJ, TBSM, TITL, TKR)
if ($action === 'save_kelas') {
    $id_kelas = (int)($_POST['id_kelas'] ?? 0);
    $jenjang = 'SMK';
    $tingkat = strtoupper(trim($_POST['tingkat'] ?? 'X'));
    $jurusanRaw = trim($_POST['jurusan'] ?? '');
    $nama_kelas = trim($_POST['nama_kelas'] ?? '');
    $spp_pokok = max(0, (float)($_POST['nominal_spp_pokok'] ?? 405000));
    $praktikum = max(0, (float)($_POST['nominal_praktikum'] ?? 0));

    if (!in_array($tingkat, SCHOOL_LEVELS, true)) {
        jsonResponse(false, 'Tingkat kelas harus X, XI, atau XII.');
    }

    $majorCode = resolveMajorCode($jurusanRaw);
    if ($majorCode === null) {
        jsonResponse(false, 'Jurusan tidak valid. Pilih salah satu kompetensi keahlian resmi: TKJ, TBSM, TITL, atau TKR.');
    }
    $jurusan = formatMajorLabel($majorCode);

    if ($nama_kelas === '') {
        jsonResponse(false, 'Nama Kelas (Rombel) wajib diisi, contoh: ' . $tingkat . ' ' . $majorCode . ' 1.');
    }

    if ($id_kelas > 0) {
        $upd = $conn->prepare("UPDATE kelas SET jenjang=?, tingkat=?, jurusan=?, nama_kelas=?, nominal_spp_pokok=?, nominal_praktikum=? WHERE id_kelas=?");
        $upd->bind_param("ssssddi", $jenjang, $tingkat, $jurusan, $nama_kelas, $spp_pokok, $praktikum, $id_kelas);
        $upd->execute();
        jsonResponse(true, 'Data kelas ' . $nama_kelas . ' beserta tarif SPP & praktikum berhasil diperbarui.');
    } else {
        $ins = $conn->prepare("INSERT INTO kelas (jenjang, tingkat, jurusan, nama_kelas, nominal_spp_pokok, nominal_praktikum) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->bind_param("ssssdd", $jenjang, $tingkat, $jurusan, $nama_kelas, $spp_pokok, $praktikum);
        $ins->execute();
        jsonResponse(true, 'Kelas baru ' . $nama_kelas . ' (' . $majorCode . ') beserta tarif SPP & praktikum berhasil ditambahkan.');
    }
}

jsonResponse(false, 'Endpoint Admin Master tidak dikenali.');
?>
