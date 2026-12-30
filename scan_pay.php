<?php
require_once __DIR__ . '/config/database.php';

$tokens = explode(',', (string)($_GET['token'] ?? ''));
$success = false;
$detail = null;
$statusMsg = 'Kode QR tidak valid atau kedaluwarsa. Silakan pilih ulang tagihan pada portal.';
if (count($tokens) <= 24 && !in_array('', $tokens, true)) {
    $conn->begin_transaction();
    try {
        $marks = implode(',', array_fill(0, count($tokens), '?'));
        $stmt = $conn->prepare("SELECT t.*, s.nis, s.nama_lengkap, k.nama_kelas, k.jurusan
            FROM tagihan_spp t JOIN siswa s ON t.id_siswa=s.id_siswa
            JOIN kelas k ON s.id_kelas=k.id_kelas
            WHERE t.qr_token IN ($marks) ORDER BY t.id_tagihan FOR UPDATE");
        $stmt->bind_param(str_repeat('s', count($tokens)), ...$tokens);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (count($rows) !== count($tokens) || count(array_unique(array_column($rows, 'id_siswa'))) !== 1) {
            throw new DomainException($statusMsg);
        }
        if (count(array_unique(array_column($rows, 'status_bayar'))) !== 1) {
            throw new DomainException('Sebagian tagihan sudah lunas. Muat ulang portal dan pilih kembali bulan yang belum lunas.');
        }
        $detail = $rows[0];
        if ($detail['status_bayar'] === 'Lunas') {
            $statusMsg = 'Tagihan pilihan sudah tercatat lunas sebelumnya.';
        } else {
            $upd = $conn->prepare("UPDATE tagihan_spp SET status_bayar='Lunas' WHERE id_tagihan=?");
            $ins = $conn->prepare("INSERT INTO pembayaran (no_kuitansi, id_tagihan, tanggal_bayar, metode_bayar, jumlah_bayar, verifikator, keterangan)
                VALUES (?, ?, NOW(), 'QRIS Scan Mobile (Auto-Verify)', ?, 'Sistem QR Gateway', ?)");
            foreach ($rows as $row) {
                $id = $row['id_tagihan'];
                $receipt = 'KWT/' . date('Y/m/') . str_pad($id, 4, '0', STR_PAD_LEFT);
                $note = 'Pembayaran SPP via QR - ' . $row['bulan'];
                $upd->bind_param('i', $id);
                $upd->execute();
                $ins->bind_param('sids', $receipt, $id, $row['total_tagihan'], $note);
                $ins->execute();
            }
            $statusMsg = 'Pembayaran berhasil diverifikasi. Kuitansi resmi tersedia untuk setiap bulan di portal.';
        }
        $detail['bulan'] = implode(', ', array_column($rows, 'bulan'));
        $detail['kode_tagihan'] = implode(', ', array_column($rows, 'kode_tagihan'));
        $detail['total_tagihan'] = array_sum(array_column($rows, 'total_tagihan'));
        $conn->commit();
        $success = true;
    } catch (Throwable $e) {
        $conn->rollback();
        $statusMsg = $e instanceof DomainException ? $e->getMessage() : 'Pembayaran gagal diproses. Silakan coba kembali.';
    }
}
if (!$success) {
    http_response_code(409);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Pembayaran QR - <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= htmlspecialchars(SCHOOL_FAVICON) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/theme.css">
</head>
<body class="min-h-screen flex flex-col items-center justify-center p-4">
    <main class="max-w-md w-full bg-white rounded-2xl overflow-hidden border border-slate-200" style="box-shadow: var(--shadow-elevated);">
        <!-- Header Identitas Resmi Sekolah -->
        <header class="surface-navy px-6 py-4 flex items-center gap-3 border-b-4" style="border-color: var(--raksana-gold);">
            <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="Lambang Resmi SMKS Raksana 1 Medan" width="44" height="44" fetchpriority="high" class="w-11 h-11 object-contain shrink-0">
            <div class="text-left min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-wider" style="color: var(--raksana-gold);"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?></p>
                <h1 class="text-sm font-extrabold text-white truncate"><?= htmlspecialchars(SCHOOL_NAME) ?></h1>
                <p class="text-[11px] text-slate-300 truncate">Layanan Verifikasi Pembayaran SPP</p>
            </div>
        </header>

        <div class="p-6 sm:p-7 text-center">
            <?php if ($success && $detail): ?>
                <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-3.5 badge-paid">
                    <svg class="w-9 h-9" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path>
                    </svg>
                </div>
                <span class="inline-block px-3 py-1 text-xs badge-paid mb-2">TRANSAKSI QR TERVERIFIKASI</span>
                <h2 class="text-xl sm:text-2xl font-extrabold text-slate-900 mb-1.5">Pembayaran Lunas</h2>
                <p class="text-sm text-slate-600 mb-5"><?= htmlspecialchars($statusMsg) ?></p>

                <div class="rounded-xl p-4 text-left space-y-2.5 border border-slate-200 bg-slate-50 text-xs sm:text-sm mb-5">
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-600 shrink-0">Kode Tagihan</span>
                        <span class="font-bold text-slate-900 text-right break-all tabular-nums"><?= htmlspecialchars($detail['kode_tagihan']) ?></span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-600 shrink-0">Nama Siswa</span>
                        <span class="font-bold text-slate-900 text-right"><?= htmlspecialchars($detail['nama_lengkap']) ?></span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-600 shrink-0">NIS / Kelas</span>
                        <span class="font-semibold text-slate-800 text-right tabular-nums"><?= htmlspecialchars($detail['nis']) ?> • <?= htmlspecialchars($detail['nama_kelas']) ?></span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-600 shrink-0">Kompetensi</span>
                        <span class="font-semibold text-slate-800 text-right"><?= htmlspecialchars($detail['jurusan']) ?></span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span class="text-slate-600 shrink-0">Periode SPP</span>
                        <span class="font-semibold text-slate-800 text-right"><?= htmlspecialchars($detail['bulan']) ?></span>
                    </div>
                    <div class="border-t border-slate-200 pt-2.5 flex justify-between items-center gap-3">
                        <span class="text-slate-700 font-bold">Total Dibayar</span>
                        <span class="text-lg font-extrabold tabular-nums" style="color: var(--status-paid-text);"><?= rupiah($detail['total_tagihan']) ?></span>
                    </div>
                </div>

                <p class="text-xs text-slate-600 mb-4">
                    Status tagihan pada layar portal <strong><?= htmlspecialchars(SCHOOL_SHORT_NAME) ?></strong> otomatis berubah menjadi <strong>LUNAS</strong>.
                </p>
                <a href="index.php" class="btn-primary inline-flex items-center justify-center px-5 py-2.5 text-xs w-full">
                    Kembali ke Beranda Portal
                </a>
            <?php else: ?>
                <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-3.5 badge-unpaid">
                    <svg class="w-8 h-8" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </div>
                <span class="inline-block px-3 py-1 text-xs badge-unpaid mb-2">VERIFIKASI DITOLAK</span>
                <h2 class="text-xl font-extrabold text-slate-900 mb-1.5">Pembayaran Tidak Dapat Diproses</h2>
                <p class="text-sm text-slate-600 mb-5"><?= htmlspecialchars($statusMsg) ?></p>
                <a href="index.php" class="btn-secondary inline-flex items-center justify-center px-5 py-2.5 text-xs w-full">
                    Kembali ke Portal SPP
                </a>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
