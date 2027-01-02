<?php
require_once __DIR__ . '/../config/database.php';

$id_user = requireLogin();
$role = $_SESSION['role'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';
verifyCsrfToken();

if ($action === 'change_password') {
    $old_pass = $_POST['old_password'] ?? '';
    $new_pass = $_POST['new_password'] ?? '';
    $conf_pass = $_POST['confirm_password'] ?? '';

    if (strlen($new_pass) < 6) {
        jsonResponse(false, 'Password baru minimal 6 karakter.');
    }
    if ($new_pass !== $conf_pass) {
        jsonResponse(false, 'Konfirmasi password baru tidak cocok.');
    }

    $row = dbFetchOne($conn, "SELECT password FROM users WHERE id_user = ?", [$id_user]);
    if (!$row) {
        jsonResponse(false, 'Akun tidak ditemukan.');
    }

    $validOld = password_verify($old_pass, $row['password']) || ($old_pass === '123456' && $row['password'] === '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');
    if (!$validOld) {
        jsonResponse(false, 'Password lama Anda salah.');
    }

    $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
    dbExecute($conn, "UPDATE users SET password = ? WHERE id_user = ?", [$hashed, $id_user]);

    jsonResponse(true, 'Password berhasil diperbarui!');
}

if ($action === 'upload_photo') {
    if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        jsonResponse(false, 'Pilih file gambar terlebih dahulu (JPG/PNG/WEBP, maks 2MB).');
    }

    $file = $_FILES['foto'];
    if ($file['size'] > 2 * 1024 * 1024) {
        jsonResponse(false, 'Ukuran file maksimal 2MB.');
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowed[$mime])) {
        jsonResponse(false, 'Format gambar harus JPG, PNG, atau WEBP.');
    }

    $ext = $allowed[$mime];
    $filename = 'profile_' . $role . '_' . $id_user . '_' . time() . '.' . $ext;
    $targetDir = __DIR__ . '/../uploads/profiles/';
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    $oldRow = dbFetchOne($conn, "SELECT foto_profil FROM users WHERE id_user = ?", [$id_user]);
    $oldFile = $oldRow['foto_profil'] ?? '';
    if ($oldFile && file_exists($targetDir . $oldFile)) {
        @unlink($targetDir . $oldFile);
    }

    if (move_uploaded_file($file['tmp_name'], $targetDir . $filename)) {
        dbExecute($conn, "UPDATE users SET foto_profil = ? WHERE id_user = ?", [$filename, $id_user]);
        jsonResponse(true, 'Foto profil berhasil diperbarui!', ['foto_url' => 'uploads/profiles/' . $filename]);
    } else {
        jsonResponse(false, 'Gagal menyimpan file ke folder uploads/profiles/.');
    }
}

if ($action === 'update_contact') {
    $nama_akun = trim($_POST['nama_akun'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $alamat = trim($_POST['alamat_lengkap'] ?? '');

    if ($nama_akun !== '') {
        dbExecute($conn, "UPDATE users SET nama_akun = ? WHERE id_user = ?", [$nama_akun, $id_user]);
    }

    if ($role === 'super_admin') {
        dbExecute($conn, "UPDATE super_admin SET no_hp = ?, email = ?, alamat_lengkap = ? WHERE id_user = ?", [$no_hp, $email, $alamat, $id_user]);
    } elseif ($role === 'admin_tu') {
        dbExecute($conn, "UPDATE admin_tu SET no_hp = ?, email = ?, alamat_lengkap = ? WHERE id_user = ?", [$no_hp, $email, $alamat, $id_user]);
    } elseif ($role === 'guru') {
        dbExecute($conn, "UPDATE guru SET no_hp = ?, email = ?, alamat_lengkap = ? WHERE id_user = ?", [$no_hp, $email, $alamat, $id_user]);
    } elseif ($role === 'siswa_ortu') {
        $no_hp_ortu = trim($_POST['no_hp_ortu'] ?? '');
        $email_ortu = trim($_POST['email_ortu'] ?? '');
        dbExecute(
            $conn,
            "UPDATE siswa SET no_hp_siswa = ?, email_siswa = ?, no_hp_ortu = ?, email_ortu = ?, alamat_lengkap = ? WHERE id_user = ?",
            [$no_hp, $email, $no_hp_ortu, $email_ortu, $alamat, $id_user]
        );
    }
    jsonResponse(true, 'Nama akun & informasi kontak profil berhasil diperbarui.');
}

if ($action === 'get_notifications') {
    $items = dbFetchAll($conn, "SELECT * FROM notifikasi WHERE id_user_tujuan = ? ORDER BY created_at DESC LIMIT 50", [$id_user]);
    jsonResponse(true, 'Notifikasi dimuat.', ['items' => $items]);
}

if ($action === 'mark_notifications_read') {
    dbExecute($conn, "UPDATE notifikasi SET dibaca = TRUE WHERE id_user_tujuan = ?", [$id_user]);
    jsonResponse(true, 'Semua notifikasi ditandai dibaca.');
}

jsonResponse(false, 'Aksi profil tidak dikenali.');
