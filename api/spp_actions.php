<?php
require_once __DIR__ . '/../config/database.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verifyCsrfToken();
}

if ($action === 'check_qr_status') {
    if (($_SESSION['role'] ?? '') !== 'siswa_ortu') jsonResponse(false, 'Akses ditolak.');
    $ids = explode(',', (string)($_GET['id_tagihan'] ?? ''));
    if (count($ids) > 24 || array_filter($ids, 'ctype_digit') !== $ids) {
        jsonResponse(false, 'Pilihan tagihan tidak valid.');
    }
    $list = implode(',', array_map('intval', $ids));
    $uid = (int)$_SESSION['id_user'];
    $row = $conn->query("SELECT COUNT(*) AS jumlah, SUM(t.status_bayar='Lunas') AS lunas
        FROM tagihan_spp t JOIN siswa s ON s.id_siswa=t.id_siswa
        WHERE s.id_user=$uid AND t.id_tagihan IN ($list)")->fetch_assoc();
    if ((int)$row['jumlah'] !== count($ids)) jsonResponse(false, 'Tagihan tidak ditemukan.');
    $paid = (int)$row['lunas'];
    jsonResponse(true, 'Status diperiksa', ['status_bayar' => $paid === count($ids) ? 'Lunas' : ($paid ? 'Sebagian' : 'Belum Lunas')]);
}

if ($action === 'confirm_payment') {
    if (!isset($_SESSION['id_user']) || !in_array($_SESSION['role'] ?? '', ['admin_tu','super_admin'], true)) {
        jsonResponse(false, 'Akses ditolak.');
    }
    $id_tagihan = (int)($_POST['id_tagihan'] ?? 0);
    $metode = trim($_POST['metode_bayar'] ?? 'Tunai Loket TU');

    $q = $conn->prepare("SELECT * FROM tagihan_spp WHERE id_tagihan = ?");
    $q->bind_param("i", $id_tagihan);
    $q->execute();
    $tagihan = $q->get_result()->fetch_assoc();

    if (!$tagihan) {
        jsonResponse(false, 'Tagihan tidak ditemukan.');
    }
    if ($tagihan['status_bayar'] === 'Lunas') {
        jsonResponse(true, 'Tagihan ini sudah berstatus Lunas.');
    }

    $u = $conn->query("SELECT nama_akun FROM users WHERE id_user = " . (int)$_SESSION['id_user'])->fetch_assoc();
    $verifikator = $u['nama_akun'] ?? 'Admin Tata Usaha';

    $no_kuitansi = 'KWT/' . date('Y/m/') . str_pad($id_tagihan, 4, '0', STR_PAD_LEFT);
    $ket = 'Pembayaran SPP Bulan ' . $tagihan['bulan'];

    $conn->begin_transaction();
    try {
        $upd = $conn->prepare("UPDATE tagihan_spp SET status_bayar = 'Lunas' WHERE id_tagihan = ?");
        $upd->bind_param("i", $id_tagihan);
        $upd->execute();

        $ins = $conn->prepare("INSERT INTO pembayaran (no_kuitansi, id_tagihan, tanggal_bayar, metode_bayar, jumlah_bayar, verifikator, keterangan) VALUES (?, ?, NOW(), ?, ?, ?, ?)");
        $ins->bind_param("sisdss", $no_kuitansi, $id_tagihan, $metode, $tagihan['total_tagihan'], $verifikator, $ket);
        $ins->execute();

        $conn->commit();
        jsonResponse(true, 'Pembayaran berhasil diverifikasi! Status berubah menjadi LUNAS.', ['no_kuitansi' => $no_kuitansi]);
    } catch (Exception $e) {
        $conn->rollback();
        jsonResponse(false, 'Gagal memproses pembayaran: ' . $e->getMessage());
    }
}

if ($action === 'create_bill') {
    if (!in_array($_SESSION['role'] ?? '', ['admin_tu', 'super_admin'])) {
        jsonResponse(false, 'Hanya Tata Usaha / Admin yang dapat membuat tagihan.');
    }

    $target = $_POST['target'] ?? '';
    $duration = $_POST['durasi'] ?? '1';
    $date = $_POST['jatuh_tempo'] ?? '';
    $first = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$first || $first->format('Y-m-d') !== $date || !in_array($duration, ['1','6','12'], true)) {
        jsonResponse(false, 'Tanggal atau durasi tidak valid.');
    }
    $filter = '';
    if (preg_match('/^kelas:([1-9][0-9]*)$/D', $target, $match)) {
        $filter = ' AND s.id_kelas = ' . (int)$match[1];
    } elseif (ctype_digit($target)) {
        $filter = ' AND s.id_siswa = ' . (int)$target;
    } elseif ($target !== 'all') {
        jsonResponse(false, 'Target tidak valid.');
    }

    $months = ['', 'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $periods = [];
    $month = $first->modify('first day of this month');
    for ($i = 0; $i < (int)$duration; $i++, $month = $month->modify('+1 month')) {
        $m = (int)$month->format('n');
        $year = (int)$month->format('Y');
        $start = $m >= 7 ? $year : $year - 1;
        $day = min((int)$first->format('j'), (int)$month->format('t'));
        $periods[] = ["$months[$m] $year", $start . '/' . ($start + 1), $month->setDate($year, $m, $day)->format('Y-m-d')];
    }

    $created = $skipped = 0;
    $conn->begin_transaction();
    try {
        // Lock recipients before checking periods so simultaneous submissions cannot duplicate bills.
        $students = $conn->query("SELECT s.id_siswa, k.nominal_spp_pokok, k.nominal_praktikum
            FROM siswa s JOIN kelas k ON s.id_kelas=k.id_kelas JOIN users u ON s.id_user=u.id_user
            WHERE u.status_aktif=1 $filter ORDER BY s.id_siswa FOR UPDATE");
        $check = $conn->prepare("SELECT bulan FROM tagihan_spp WHERE id_siswa=?");
        $ins = $conn->prepare("INSERT INTO tagihan_spp (kode_tagihan, id_siswa, bulan, tahun_ajaran, nominal_spp, nominal_praktikum, total_tagihan, jatuh_tempo, status_bayar, qr_token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Belum Lunas', ?)");
        while ($student = $students->fetch_assoc()) {
            $sid = (int)$student['id_siswa'];
            $check->bind_param('i', $sid);
            $check->execute();
            $existing = [];
            foreach ($check->get_result() as $row) {
                $existing[strtolower(trim($row['bulan']))] = true;
            }
            $spp = $student['nominal_spp_pokok'];
            $prak = $student['nominal_praktikum'];
            $total = $spp + $prak;
            foreach ($periods as [$bulan, $ajaran, $due]) {
                if (isset($existing[strtolower($bulan)])) {
                    $skipped++;
                    continue;
                }
                $kode = 'INV-' . substr($due, 0, 7) . '-' . $sid;
                $token = bin2hex(random_bytes(16));
                $ins->bind_param('sissdddss', $kode, $sid, $bulan, $ajaran, $spp, $prak, $total, $due, $token);
                $ins->execute();
                $created++;
            }
        }
        $conn->commit();
        jsonResponse(true, $students->num_rows ? "$created tagihan diterbitkan. $skipped sudah ada dan dilewati." : 'Tidak ada siswa aktif untuk target ini.');
    } catch (Throwable $e) {
        $conn->rollback();
        jsonResponse(false, 'Penerbitan dibatalkan. Periksa data kelas dan periode tagihan.');
    }
}

if ($action === 'send_reminder') {
    $ctx = requireWaliKelasContext($conn);
    $guru = $ctx['guru'];
    $wali = $ctx['wali'];
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $pesan = trim($_POST['pesan'] ?? '');

    if ($id_siswa <= 0 || $pesan === '') {
        jsonResponse(false, 'Pesan pengingat tidak boleh kosong.');
    }

    // Validasi IDOR: pastikan siswa benar-benar berada di kelas binaan wali kelas aktif
    $cekS = $conn->prepare("SELECT id_siswa, id_user FROM siswa WHERE id_siswa = ? AND id_kelas = ? LIMIT 1");
    $cekS->bind_param("ii", $id_siswa, $wali['id_kelas']);
    $cekS->execute();
    $siswaRow = $cekS->get_result()->fetch_assoc();
    if (!$siswaRow) {
        http_response_code(403);
        jsonResponse(false, 'Akses ditolak. Siswa tersebut bukan anggota kelas binaan Anda.');
    }

    $pengirim = $guru['nama_lengkap'] . ' (Wali Kelas ' . $wali['nama_kelas'] . ')';

    $conn->begin_transaction();
    try {
        $ins = $conn->prepare("INSERT INTO notifikasi_pengingat (id_siswa, pengirim, pesan) VALUES (?, ?, ?)");
        $ins->bind_param("iss", $id_siswa, $pengirim, $pesan);
        $ins->execute();

        sendNotification($conn, (int)$siswaRow['id_user'], $pengirim, 'SPP', 'Pengingat Pembayaran SPP', $pesan);
        $conn->commit();
        jsonResponse(true, 'Notifikasi pengingat SPP berhasil dikirim ke akun terpadu Siswa & Orang Tua.');
    } catch (Throwable $e) {
        $conn->rollback();
        jsonResponse(false, 'Gagal mengirim pengingat: ' . $e->getMessage());
    }
}

if ($action === 'get_receipt') {
    requireLogin();
    $roleNow = $_SESSION['role'] ?? '';
    $id_tagihan = (int)($_GET['id_tagihan'] ?? 0);
    $sql = "SELECT t.*, p.no_kuitansi, p.tanggal_bayar, p.metode_bayar, p.jumlah_bayar, p.verifikator,
            s.id_user AS siswa_id_user, s.id_kelas AS siswa_id_kelas,
            s.nis, s.nisn, s.nama_lengkap, s.nama_ayah, k.jenjang, k.nama_kelas, k.jurusan
            FROM tagihan_spp t
            JOIN pembayaran p ON p.id_tagihan = t.id_tagihan
            JOIN siswa s ON s.id_siswa = t.id_siswa
            JOIN kelas k ON k.id_kelas = s.id_kelas
            WHERE t.id_tagihan = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id_tagihan);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    if (!$data) {
        jsonResponse(false, 'Data kuitansi belum tersedia.');
    }
    // RBAC IDOR check: siswa hanya boleh melihat kuitansinya sendiri; guru biasa dilarang mengakses data keuangan!
    if ($roleNow === 'siswa_ortu' && (int)$data['siswa_id_user'] !== (int)$_SESSION['id_user']) {
        http_response_code(403);
        jsonResponse(false, 'Akses ditolak. Anda hanya dapat melihat kuitansi milik Anda sendiri.');
    }
    if ($roleNow === 'guru') {
        $guru = getGuruByUser($conn, (int)$_SESSION['id_user']);
        $wali = $guru ? getActiveWaliKelas($conn, (int)$guru['id_guru']) : null;
        if (!$wali || (int)$wali['id_kelas'] !== (int)$data['siswa_id_kelas']) {
            http_response_code(403);
            jsonResponse(false, 'Akses ditolak. Hanya Wali Kelas aktif yang dapat melihat status SPP kelas binaannya.');
        }
    }
    jsonResponse(true, 'Kuitansi ditemukan', $data);
}

if ($action === 'export_csv') {
    if (!in_array($_SESSION['role'] ?? '', ['admin_tu', 'super_admin'])) {
        die('Akses ditolak.');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Laporan_SPP_SMKS_Raksana1_Medan_' . date('Ymd_His') . '.csv');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Sekolah', 'Kode Tagihan', 'NIS', 'NISN', 'Nama Siswa', 'Kelas', 'Kompetensi Keahlian', 'Bulan', 'Tahun Ajaran', 'SPP Pokok', 'Biaya Praktikum', 'Total Tagihan', 'Status', 'No Kuitansi', 'Tanggal Bayar', 'Metode']);

    $sql = "SELECT t.*, s.nis, s.nisn, s.nama_lengkap, k.nama_kelas, k.jurusan, p.no_kuitansi, p.tanggal_bayar, p.metode_bayar
            FROM tagihan_spp t
            JOIN siswa s ON t.id_siswa = s.id_siswa
            JOIN kelas k ON s.id_kelas = k.id_kelas
            LEFT JOIN pembayaran p ON p.id_tagihan = t.id_tagihan
            ORDER BY t.id_tagihan DESC";
    $res = $conn->query($sql);
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [
            SCHOOL_NAME, $r['kode_tagihan'], $r['nis'], $r['nisn'], $r['nama_lengkap'],
            $r['nama_kelas'], $r['jurusan'], $r['bulan'], $r['tahun_ajaran'],
            $r['nominal_spp'], $r['nominal_praktikum'], $r['total_tagihan'],
            $r['status_bayar'], $r['no_kuitansi'] ?? '-', $r['tanggal_bayar'] ?? '-', $r['metode_bayar'] ?? '-'
        ]);
    }
    fclose($out);
    exit;
}

jsonResponse(false, 'Endpoint API tidak ditemukan.');
?>
