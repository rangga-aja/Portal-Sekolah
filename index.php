<?php
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php");
    exit;
}

$id_user = (int)$_SESSION['id_user'];
$role = $_SESSION['role'] ?? '';

$uStmt = $conn->prepare("SELECT * FROM users WHERE id_user = ?");
$uStmt->bind_param("i", $id_user);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

$fotoUrl = !empty($user['foto_profil']) ? 'uploads/profiles/' . htmlspecialchars($user['foto_profil']) : '';
$namaAkun = $user['nama_akun'];

$profil = [];
$roleLabel = '';
$displayName = '';
$subLabel = '';
$siswaMajorCode = 'TKJ';

if ($role === 'super_admin') {
    $q = $conn->prepare("SELECT * FROM super_admin WHERE id_user = ?");
    $q->bind_param("i", $id_user);
    $q->execute();
    $profil = $q->get_result()->fetch_assoc() ?: [];
    $roleLabel = 'Super Admin Sekolah';
    $displayName = $profil['nama_lengkap'] ?? $namaAkun;
    $subLabel = 'NIP: ' . ($profil['nip'] ?? $user['nomor_induk']) . ' • ' . $namaAkun;
} elseif ($role === 'admin_tu') {
    $q = $conn->prepare("SELECT * FROM admin_tu WHERE id_user = ?");
    $q->bind_param("i", $id_user);
    $q->execute();
    $profil = $q->get_result()->fetch_assoc() ?: [];
    $roleLabel = 'Admin Tata Usaha / Bendahara SPP';
    $displayName = $profil['nama_lengkap'] ?? $namaAkun;
    $subLabel = 'NIP: ' . ($profil['nip'] ?? $user['nomor_induk']) . ' • ' . $namaAkun;
} elseif ($role === 'wali_kelas') {
    $q = $conn->prepare("SELECT w.*, k.tingkat, k.jurusan, k.nama_kelas
                         FROM wali_kelas w JOIN kelas k ON w.id_kelas = k.id_kelas
                         WHERE w.id_user = ?");
    $q->bind_param("i", $id_user);
    $q->execute();
    $profil = $q->get_result()->fetch_assoc() ?: [];
    $roleLabel = 'Wali Kelas ' . ($profil['nama_kelas'] ?? '');
    $displayName = $profil['nama_lengkap'] ?? $namaAkun;
    $subLabel = 'NIP: ' . ($profil['nip'] ?? $user['nomor_induk']) . ' • ' . $namaAkun;
} elseif ($role === 'siswa_ortu') {
    $q = $conn->prepare("SELECT s.*, k.tingkat, k.jurusan, k.nama_kelas, k.nominal_spp_pokok, k.nominal_praktikum,
                         w.nama_lengkap AS nama_wali, w.nip AS nip_wali, w.no_hp AS hp_wali
                         FROM siswa s
                         JOIN kelas k ON s.id_kelas = k.id_kelas
                         LEFT JOIN wali_kelas w ON w.id_kelas = k.id_kelas
                         WHERE s.id_user = ?");
    $q->bind_param("i", $id_user);
    $q->execute();
    $profil = $q->get_result()->fetch_assoc() ?: [];
    $roleLabel = 'Siswa & Orang Tua';
    $displayName = $profil['nama_lengkap'] ?? $namaAkun;
    $subLabel = 'NIS: ' . ($profil['nis'] ?? $user['nomor_induk']) . ' • Kelas ' . ($profil['nama_kelas'] ?? '-');
    $siswaMajorCode = resolveMajorCode($profil['jurusan'] ?? '') ?? 'TKJ';
}

$officialMajors = getOfficialMajors();
$tagihanList = [];
$notifList = [];
$siswaBinaan = [];
$allTagihanAdmin = [];
$allSiswaList = [];
$allUsersList = [];
$unpaidCount = 0;

$allKelasList = $conn->query("SELECT * FROM kelas ORDER BY FIELD(tingkat, 'X', 'XI', 'XII'), nama_kelas ASC")->fetch_all(MYSQLI_ASSOC);
$pengumumanList = $conn->query("SELECT * FROM pengumuman ORDER BY tanggal_posting DESC, id_pengumuman DESC")->fetch_all(MYSQLI_ASSOC);

if ($role === 'siswa_ortu' && !empty($profil['id_siswa'])) {
    $sid = (int)$profil['id_siswa'];
    $tagihanList = $conn->query("SELECT t.*, p.no_kuitansi, p.tanggal_bayar, p.metode_bayar
                                 FROM tagihan_spp t LEFT JOIN pembayaran p ON p.id_tagihan = t.id_tagihan
                                 WHERE t.id_siswa = $sid ORDER BY t.jatuh_tempo DESC, t.id_tagihan DESC")->fetch_all(MYSQLI_ASSOC);
    $notifList = $conn->query("SELECT * FROM notifikasi_pengingat WHERE id_siswa = $sid ORDER BY created_at DESC")->fetch_all(MYSQLI_ASSOC);
    $unpaidCount = count(array_filter($tagihanList, fn($t) => $t['status_bayar'] === 'Belum Lunas'));
} elseif ($role === 'wali_kelas' && !empty($profil['id_kelas'])) {
    $kid = (int)$profil['id_kelas'];
    $siswaBinaan = $conn->query("SELECT s.*, u.nama_akun, u.foto_profil,
                                 (SELECT COUNT(*) FROM tagihan_spp t WHERE t.id_siswa = s.id_siswa AND t.status_bayar = 'Belum Lunas') AS jml_tunggakan,
                                 (SELECT COALESCE(SUM(total_tagihan),0) FROM tagihan_spp t WHERE t.id_siswa = s.id_siswa AND t.status_bayar = 'Belum Lunas') AS total_tunggakan
                                 FROM siswa s JOIN users u ON s.id_user = u.id_user
                                 WHERE s.id_kelas = $kid ORDER BY s.nama_lengkap ASC")->fetch_all(MYSQLI_ASSOC);
} elseif ($role === 'admin_tu') {
    $allTagihanAdmin = $conn->query("SELECT t.*, s.nis, s.nisn, s.nama_lengkap, s.nama_ayah, k.nama_kelas, k.jurusan, p.no_kuitansi, p.metode_bayar
                                     FROM tagihan_spp t
                                     JOIN siswa s ON t.id_siswa = s.id_siswa
                                     JOIN kelas k ON s.id_kelas = k.id_kelas
                                     LEFT JOIN pembayaran p ON p.id_tagihan = t.id_tagihan
                                     ORDER BY t.status_bayar ASC, t.id_tagihan DESC")->fetch_all(MYSQLI_ASSOC);
    $allSiswaList = $conn->query("SELECT s.id_siswa, s.nis, s.nama_lengkap, k.nama_kelas, k.jurusan FROM siswa s JOIN kelas k ON s.id_kelas = k.id_kelas ORDER BY s.nama_lengkap ASC")->fetch_all(MYSQLI_ASSOC);
} elseif ($role === 'super_admin') {
    $allUsersList = $conn->query("
        SELECT u.*,
            COALESCE(sa.nama_lengkap, tu.nama_lengkap, wk.nama_lengkap, sw.nama_lengkap) AS nama_asli,
            COALESCE(sa.jabatan, tu.jabatan, CONCAT('Wali Kelas ', kw.nama_kelas), CONCAT('Siswa Kelas ', ks.nama_kelas, ' (Ortu: ', sw.nama_ayah, ')')) AS keterangan_unit,
            COALESCE(sa.no_hp, tu.no_hp, wk.no_hp, sw.no_hp_ortu) AS kontak_hp
        FROM users u
        LEFT JOIN super_admin sa ON sa.id_user = u.id_user
        LEFT JOIN admin_tu tu ON tu.id_user = u.id_user
        LEFT JOIN wali_kelas wk ON wk.id_user = u.id_user
        LEFT JOIN kelas kw ON kw.id_kelas = wk.id_kelas
        LEFT JOIN siswa sw ON sw.id_user = u.id_user
        LEFT JOIN kelas ks ON ks.id_kelas = sw.id_kelas
        ORDER BY FIELD(u.role, 'super_admin', 'admin_tu', 'wali_kelas', 'siswa_ortu'), u.id_user ASC
    ")->fetch_all(MYSQLI_ASSOC);
    $allSiswaList = $conn->query("SELECT s.id_siswa, s.nis, s.nama_lengkap, k.nama_kelas, k.jurusan FROM siswa s JOIN kelas k ON s.id_kelas = k.id_kelas ORDER BY s.nama_lengkap ASC")->fetch_all(MYSQLI_ASSOC);
}

$baseUrl = getBaseUrl();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Informasi &amp; Pembayaran SPP - <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= htmlspecialchars(SCHOOL_FAVICON) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" defer></script>
    <link rel="stylesheet" href="assets/css/theme.css">
</head>
<body class="antialiased">

<!-- Toast Feedback Global -->
<div id="toastBanner" role="status" aria-live="polite" class="hidden fixed top-4 right-4 z-[70] max-w-sm px-4 py-3 rounded-xl border text-xs font-bold shadow-lg"></div>

<div class="min-h-screen flex">
    <!-- OVERLAY DRAWER MOBILE -->
    <div id="sidebarOverlay" onclick="closeSidebar()" aria-hidden="true" class="hidden fixed inset-0 bg-slate-950/60 z-30 lg:hidden"></div>

    <!-- SIDEBAR NAVIGASI UTAMA -->
    <aside id="sidebar" aria-label="Menu Samping Portal" class="w-72 surface-navy flex flex-col fixed inset-y-0 left-0 z-40 transform -translate-x-full lg:translate-x-0 transition-transform duration-200 border-r" style="border-color: var(--raksana-navy-border);">
        <div class="p-5 border-b flex items-center justify-between gap-2" style="border-color: var(--raksana-navy-border);">
            <div class="flex items-center gap-3 min-w-0">
                <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="Lambang Resmi SMKS Raksana 1 Medan" width="44" height="44" fetchpriority="high" class="w-11 h-11 object-contain shrink-0">
                <div class="min-w-0">
                    <p class="font-extrabold text-white text-sm tracking-wide leading-tight truncate">SMKS RAKSANA 1</p>
                    <p class="text-[11px] text-slate-300 truncate">Medan • NPSN <?= htmlspecialchars(SCHOOL_NPSN) ?></p>
                </div>
            </div>
            <button type="button" onclick="closeSidebar()" aria-label="Tutup menu navigasi" class="lg:hidden w-11 h-11 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10">
                <i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i>
            </button>
        </div>

        <!-- Identitas Akun Aktif -->
        <div class="px-5 py-3.5 surface-navy-card border-x-0 border-t-0">
            <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--raksana-gold);"><?= htmlspecialchars($roleLabel) ?></span>
            <span class="text-xs font-bold text-white block truncate mt-0.5"><?= htmlspecialchars($namaAkun) ?></span>
        </div>

        <!-- Grup Navigasi -->
        <nav aria-label="Navigasi Utama" class="flex-1 p-4 space-y-5 overflow-y-auto">
            <div class="space-y-1">
                <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-300 mb-1.5">Layanan Utama</p>
                <button type="button" onclick="switchTab('dashboard')" id="nav-dashboard" class="nav-item sidebar-nav-btn is-active">
                    <i data-lucide="layout-dashboard" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Beranda Portal</span>
                </button>

                <?php if ($role === 'super_admin'): ?>
                    <button type="button" onclick="switchTab('kelola_akun')" id="nav-kelola_akun" class="nav-item sidebar-nav-btn">
                        <i data-lucide="users" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>Kelola Akun &amp; Hak Akses</span>
                    </button>
                    <button type="button" onclick="switchTab('kelola_info')" id="nav-kelola_info" class="nav-item sidebar-nav-btn">
                        <i data-lucide="layers" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>Kelas, Tarif &amp; Pengumuman</span>
                    </button>
                <?php elseif ($role === 'siswa_ortu'): ?>
                    <button type="button" onclick="switchTab('spp')" id="nav-spp" class="nav-item sidebar-nav-btn justify-between">
                        <span class="flex items-center gap-3">
                            <i data-lucide="wallet" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Pembayaran SPP</span>
                        </span>
                        <?php if ($unpaidCount > 0): ?>
                            <span class="px-2 py-0.5 text-[11px] font-extrabold rounded tabular-nums" style="background-color: var(--raksana-gold); color: #0F172A;"><?= $unpaidCount ?></span>
                        <?php endif; ?>
                    </button>
                    <button type="button" onclick="switchTab('akademik')" id="nav-akademik" class="nav-item sidebar-nav-btn">
                        <i data-lucide="book-open-check" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>Akademik &amp; Presensi</span>
                    </button>
                <?php elseif ($role === 'wali_kelas'): ?>
                    <button type="button" onclick="switchTab('spp')" id="nav-spp" class="nav-item sidebar-nav-btn">
                        <i data-lucide="clipboard-list" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>Rekap SPP Kelas Binaan</span>
                    </button>
                <?php elseif ($role === 'admin_tu'): ?>
                    <button type="button" onclick="switchTab('spp')" id="nav-spp" class="nav-item sidebar-nav-btn">
                        <i data-lucide="receipt" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>Manajemen Pembayaran SPP</span>
                    </button>
                <?php endif; ?>
            </div>

            <div class="space-y-1">
                <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-300 mb-1.5">Informasi &amp; Akun</p>
                <button type="button" onclick="switchTab('pengumuman')" id="nav-pengumuman" class="nav-item sidebar-nav-btn">
                    <i data-lucide="megaphone" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Papan Pengumuman</span>
                </button>
                <button type="button" onclick="switchTab('profil')" id="nav-profil" class="nav-item sidebar-nav-btn">
                    <i data-lucide="user-cog" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Profil &amp; Keamanan Akun</span>
                </button>
            </div>
        </nav>

        <div class="p-4 border-t space-y-3" style="border-color: var(--raksana-navy-border);">
            <div class="text-[11px] text-slate-300 leading-snug px-1">
                <p class="font-bold text-white"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?></p>
                <p>Jl. Gajah Mada No. 20, Medan</p>
            </div>
            <a href="api/auth.php?action=logout" class="w-full min-h-[44px] flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs transition">
                <i data-lucide="log-out" aria-hidden="true" class="w-4 h-4"></i>
                <span>Keluar dari Portal</span>
            </a>
        </div>
    </aside>

    <!-- AREA KONTEN UTAMA -->
    <div class="flex-1 lg:ml-72 flex flex-col min-w-0 min-h-screen">
        <!-- TOP NAVBAR -->
        <header class="bg-white border-b border-slate-200 sticky top-0 z-20 px-4 sm:px-8 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" id="mobileMenuBtn" onclick="openSidebar()" aria-controls="sidebar" aria-expanded="false" class="lg:hidden min-h-[44px] px-3 py-2 rounded-lg border border-slate-300 text-slate-800 font-bold text-xs inline-flex items-center gap-2 hover:bg-slate-50">
                    <i data-lucide="menu" aria-hidden="true" class="w-5 h-5"></i>
                    <span>Menu</span>
                </button>
                <div class="min-w-0">
                    <h1 id="pageTitle" class="text-base sm:text-lg font-extrabold text-slate-900 truncate">Beranda Portal</h1>
                    <p class="text-xs text-slate-600 hidden sm:block truncate"><?= htmlspecialchars(SCHOOL_NAME) ?> • Tahun Ajaran <?= htmlspecialchars(SCHOOL_ACADEMIC_YEAR) ?></p>
                </div>
            </div>

            <!-- Menu Profil Pengguna -->
            <div class="relative shrink-0">
                <button type="button" id="profileMenuBtn" onclick="toggleProfileDropdown()" aria-haspopup="menu" aria-expanded="false" class="min-h-[44px] flex items-center gap-2.5 pl-3 pr-2.5 py-1.5 rounded-xl border border-slate-300 hover:border-slate-400 bg-slate-50 hover:bg-white transition">
                    <div class="text-right hidden md:block max-w-[200px]">
                        <div class="text-xs font-bold text-slate-900 leading-tight truncate"><?= htmlspecialchars($namaAkun) ?></div>
                        <div class="text-[11px] text-slate-600 truncate"><?= htmlspecialchars($roleLabel) ?></div>
                    </div>
                    <div class="w-9 h-9 rounded-full text-white font-bold flex items-center justify-center overflow-hidden border border-slate-200 shrink-0" style="background-color: var(--raksana-navy);">
                        <?php if ($fotoUrl): ?>
                            <img src="<?= $fotoUrl ?>" alt="Foto Profil <?= htmlspecialchars($displayName) ?>" width="36" height="36" class="w-full h-full object-cover">
                        <?php else: ?>
                            <span><?= strtoupper(substr($displayName, 0, 1)) ?></span>
                        <?php endif; ?>
                    </div>
                    <i data-lucide="chevron-down" aria-hidden="true" class="w-4 h-4 text-slate-600"></i>
                </button>

                <div id="profileDropdown" role="menu" class="hidden absolute right-0 mt-2 w-72 bg-white rounded-xl shadow-xl border border-slate-200 py-2 z-50">
                    <div class="px-4 py-3 border-b border-slate-200">
                        <p class="text-xs font-bold text-slate-900 truncate"><?= htmlspecialchars($namaAkun) ?></p>
                        <p class="text-[11px] font-bold mt-0.5" style="color: var(--raksana-blue);"><?= htmlspecialchars($roleLabel) ?></p>
                        <p class="text-[11px] text-slate-600 mt-0.5 tabular-nums">ID Login: <?= htmlspecialchars($user['nomor_induk']) ?></p>
                    </div>
                    <button type="button" role="menuitem" onclick="switchTab('profil'); closeProfileDropdown();" class="w-full min-h-[42px] text-left px-4 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50 flex items-center gap-2.5">
                        <i data-lucide="user-circle" aria-hidden="true" class="w-4 h-4" style="color: var(--raksana-blue);"></i>
                        <span>Lihat &amp; Ubah Biodata / Foto</span>
                    </button>
                    <button type="button" role="menuitem" onclick="openPasswordModal(); closeProfileDropdown();" class="w-full min-h-[42px] text-left px-4 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50 flex items-center gap-2.5">
                        <i data-lucide="key-round" aria-hidden="true" class="w-4 h-4 text-amber-700"></i>
                        <span>Ganti Kata Sandi Akun</span>
                    </button>
                    <div class="border-t border-slate-200 mt-1 pt-1">
                        <a role="menuitem" href="api/auth.php?action=logout" class="w-full min-h-[42px] text-left px-4 py-2 text-xs font-bold text-rose-700 hover:bg-rose-50 flex items-center gap-2.5">
                            <i data-lucide="log-out" aria-hidden="true" class="w-4 h-4"></i>
                            <span>Keluar dari Sistem</span>
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <!-- KONTEN UTAMA -->
        <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto space-y-6">

            <!-- ========================================================= -->
            <!-- TAB 1: BERANDA PORTAL                                     -->
            <!-- ========================================================= -->
            <section id="tab-dashboard" class="tab-section space-y-6">
                <div class="raksana-banner p-5 sm:p-7 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-6">
                    <div class="flex items-start gap-4 min-w-0">
                        <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="Lambang Resmi Yayasan Pendidikan Raksana" width="60" height="60" class="hidden sm:block w-14 h-14 object-contain shrink-0 mt-0.5">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2 mb-2">
                                <span class="px-2.5 py-0.5 rounded text-[11px] font-extrabold" style="background-color: var(--raksana-gold); color: #0F172A;">
                                    <?= htmlspecialchars($roleLabel) ?>
                                </span>
                                <span class="text-xs text-slate-300 font-medium truncate"><?= htmlspecialchars(SCHOOL_NAME) ?></span>
                            </div>
                            <h2 class="text-xl sm:text-2xl font-extrabold text-white mb-1.5">Selamat Datang, <?= htmlspecialchars($displayName) ?></h2>
                            <p class="text-xs sm:text-sm text-slate-200 leading-relaxed">
                                <?php if ($role === 'super_admin'): ?>
                                    Kelola akun Staf Tata Usaha, Guru Wali Kelas, Siswa &amp; Orang Tua, pengumuman resmi, serta tarif SPP pada empat kompetensi keahlian <strong><?= htmlspecialchars(SCHOOL_NAME) ?></strong>.
                                <?php elseif ($role === 'admin_tu'): ?>
                                    Pusat layanan penerbitan tagihan SPP, verifikasi pembayaran loket, cetak kuitansi resmi, dan laporan keuangan <strong><?= htmlspecialchars(SCHOOL_NAME) ?></strong>.
                                <?php elseif ($role === 'wali_kelas'): ?>
                                    Wali Kelas Binaan <strong><?= htmlspecialchars($profil['nama_kelas']) ?></strong> • Kompetensi Keahlian <strong><?= htmlspecialchars($profil['jurusan']) ?></strong>.
                                <?php else: ?>
                                    Akun Terpadu Siswa &amp; Orang Tua (Bapak/Wali: <?= htmlspecialchars($profil['nama_ayah']) ?>) • Kelas <strong><?= htmlspecialchars($profil['nama_kelas']) ?></strong> (<?= htmlspecialchars($profil['jurusan']) ?>).
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>

                    <?php if ($role === 'super_admin'): ?>
                        <div class="flex flex-wrap gap-2.5 shrink-0 w-full lg:w-auto">
                            <button type="button" onclick="switchTab('kelola_akun')" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center justify-center gap-2 flex-1 lg:flex-initial">
                                <i data-lucide="users" aria-hidden="true" class="w-4 h-4"></i>
                                <span>Kelola Akun</span>
                            </button>
                            <button type="button" onclick="switchTab('kelola_info')" class="px-4 py-2.5 min-h-[44px] rounded-lg font-extrabold text-xs inline-flex items-center justify-center gap-2 flex-1 lg:flex-initial transition" style="background-color: var(--raksana-gold); color: #0F172A;">
                                <i data-lucide="layers" aria-hidden="true" class="w-4 h-4"></i>
                                <span>Kelas &amp; Tarif SPP</span>
                            </button>
                        </div>
                    <?php else: ?>
                        <button type="button" onclick="switchTab('spp')" class="px-5 py-2.5 min-h-[44px] rounded-lg font-extrabold text-xs inline-flex items-center justify-center gap-2 shrink-0 w-full lg:w-auto transition" style="background-color: var(--raksana-gold); color: #0F172A;">
                            <i data-lucide="arrow-right-circle" aria-hidden="true" class="w-4 h-4"></i>
                            <span>Buka Pembayaran SPP</span>
                        </button>
                    <?php endif; ?>
                </div>

                <!-- Kartu Ringkasan Data Sesuai Hak Akses -->
                <?php if ($role === 'super_admin'):
                    $cntTu = count(array_filter($allUsersList, fn($u) => $u['role'] === 'admin_tu'));
                    $cntWali = count(array_filter($allUsersList, fn($u) => $u['role'] === 'wali_kelas'));
                    $cntSiswa = count(array_filter($allUsersList, fn($u) => $u['role'] === 'siswa_ortu'));
                ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Staf Tata Usaha / Bendahara</p>
                            <p class="text-2xl font-extrabold text-slate-900 mt-1.5 tabular-nums"><?= $cntTu ?> Akun</p>
                            <p class="text-xs text-slate-600 mt-1">Autentikasi menggunakan NIP</p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Guru Wali Kelas</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--raksana-blue);"><?= $cntWali ?> Akun</p>
                            <p class="text-xs text-slate-600 mt-1">Terhubung ke rombel binaan</p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Akun Siswa &amp; Orang Tua</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-paid-text);"><?= $cntSiswa ?> Akun</p>
                            <p class="text-xs text-slate-600 mt-1">Autentikasi menggunakan NIS</p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Rombel Aktif (TKJ/TBSM/TITL/TKR)</p>
                            <p class="text-2xl font-extrabold text-slate-900 mt-1.5 tabular-nums"><?= count($allKelasList) ?> Kelas</p>
                            <p class="text-xs text-slate-600 mt-1">4 kompetensi keahlian resmi</p>
                        </div>
                    </div>

                <?php elseif ($role === 'siswa_ortu'):
                    $totalTunggakan = 0;
                    $totalLunas = 0;
                    foreach ($tagihanList as $t) {
                        if ($t['status_bayar'] === 'Belum Lunas') {
                            $totalTunggakan += (float)$t['total_tagihan'];
                        } else {
                            $totalLunas += (float)$t['total_tagihan'];
                        }
                    }
                ?>
                    <?php if (count($notifList) > 0): ?>
                        <div class="rounded-xl p-4 space-y-2.5 badge-warn">
                            <div class="flex items-center gap-2 font-extrabold text-xs uppercase tracking-wide">
                                <i data-lucide="bell-ring" aria-hidden="true" class="w-4 h-4"></i>
                                <span>Pesan Pengingat dari Wali Kelas</span>
                            </div>
                            <?php foreach ($notifList as $n): ?>
                                <div class="bg-white p-3.5 rounded-lg border border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div>
                                        <p class="text-xs font-bold text-slate-900"><?= htmlspecialchars($n['pengirim']) ?></p>
                                        <p class="text-xs text-slate-700 mt-0.5 font-normal"><?= htmlspecialchars($n['pesan']) ?></p>
                                    </div>
                                    <button type="button" onclick="switchTab('spp')" class="btn-warn px-3.5 py-2 text-xs shrink-0">Lihat Tagihan</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Tunggakan SPP Saat Ini</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: <?= $totalTunggakan > 0 ? 'var(--status-unpaid-text)' : 'var(--status-paid-text)' ?>;">
                                <?= rupiah($totalTunggakan) ?>
                            </p>
                            <p class="text-xs text-slate-600 mt-1"><?= $totalTunggakan > 0 ? $unpaidCount . ' bulan menunggu pembayaran' : 'Seluruh tagihan telah lunas' ?></p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Total SPP Terbayar</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-paid-text);"><?= rupiah($totalLunas) ?></p>
                            <p class="text-xs text-slate-600 mt-1">Tahun Ajaran <?= htmlspecialchars(SCHOOL_ACADEMIC_YEAR) ?></p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Rata-Rata Nilai Rapor</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--raksana-blue);"><?= htmlspecialchars($profil['rata_rata_rapor']) ?></p>
                            <p class="text-xs text-slate-600 mt-1">Kelas <?= htmlspecialchars($profil['nama_kelas']) ?></p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Persentase Kehadiran</p>
                            <p class="text-2xl font-extrabold text-slate-900 mt-1.5 tabular-nums"><?= htmlspecialchars($profil['persen_kehadiran']) ?>%</p>
                            <p class="text-xs text-slate-600 mt-1">Semester berjalan</p>
                        </div>
                    </div>

                <?php elseif ($role === 'wali_kelas'):
                    $jmlSiswa = count($siswaBinaan);
                    $jmlMenunggak = count(array_filter($siswaBinaan, fn($s) => (int)$s['jml_tunggakan'] > 0));
                ?>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Siswa Perwalian Aktif</p>
                            <p class="text-2xl font-extrabold text-slate-900 mt-1.5 tabular-nums"><?= $jmlSiswa ?> Siswa</p>
                            <p class="text-xs font-bold mt-1" style="color: var(--raksana-blue);">Kelas <?= htmlspecialchars($profil['nama_kelas']) ?> • <?= htmlspecialchars($profil['jurusan']) ?></p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Siswa Lunas Penuh</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-paid-text);"><?= $jmlSiswa - $jmlMenunggak ?> Siswa</p>
                            <p class="text-xs text-slate-600 mt-1">Tidak memiliki tunggakan</p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Siswa Memiliki Tunggakan</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-warn-text);"><?= $jmlMenunggak ?> Siswa</p>
                            <p class="text-xs text-slate-600 mt-1">Kirim pengingat dari menu Rekap SPP</p>
                        </div>
                    </div>

                <?php elseif ($role === 'admin_tu'):
                    $pemasukan = 0;
                    $piutang = 0;
                    foreach ($allTagihanAdmin as $t) {
                        if ($t['status_bayar'] === 'Lunas') {
                            $pemasukan += (float)$t['total_tagihan'];
                        } else {
                            $piutang += (float)$t['total_tagihan'];
                        }
                    }
                ?>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Pemasukan SPP Terverifikasi</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-paid-text);"><?= rupiah($pemasukan) ?></p>
                            <p class="text-xs text-slate-600 mt-1">Seluruh kompetensi keahlian</p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Tagihan Belum Terbayar</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-unpaid-text);"><?= rupiah($piutang) ?></p>
                            <p class="text-xs text-slate-600 mt-1">Menunggu pembayaran siswa/orang tua</p>
                        </div>
                        <div class="raksana-card p-5">
                            <p class="text-xs font-bold text-slate-600">Total Siswa Terdaftar</p>
                            <p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--raksana-blue);"><?= count($allSiswaList) ?> Siswa</p>
                            <p class="text-xs text-slate-600 mt-1">Akun terpadu siswa &amp; orang tua</p>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Pengumuman Resmi & Profil Ringkas Sekolah -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <div class="lg:col-span-8 raksana-card p-6">
                        <div class="flex items-center justify-between gap-3 mb-4">
                            <h3 class="font-extrabold text-base text-slate-900 flex items-center gap-2">
                                <i data-lucide="megaphone" aria-hidden="true" class="w-5 h-5" style="color: var(--raksana-blue);"></i>
                                <span>Pengumuman Resmi Sekolah</span>
                            </h3>
                            <button type="button" onclick="switchTab('pengumuman')" class="text-xs font-bold hover:underline" style="color: var(--raksana-blue);">Lihat Semua</button>
                        </div>
                        <?php if (count($pengumumanList) === 0): ?>
                            <div class="p-6 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">
                                Belum ada pengumuman sekolah yang diterbitkan saat ini.
                            </div>
                        <?php else: ?>
                            <div class="space-y-3">
                                <?php foreach (array_slice($pengumumanList, 0, 3) as $p): ?>
                                    <article class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                            <span class="px-2.5 py-0.5 text-[11px] badge-brand"><?= htmlspecialchars($p['kategori']) ?></span>
                                            <span class="text-xs text-slate-600 tabular-nums"><?= htmlspecialchars($p['tanggal_posting']) ?></span>
                                        </div>
                                        <h4 class="font-bold text-sm text-slate-900 mb-1"><?= htmlspecialchars($p['judul']) ?></h4>
                                        <p class="text-xs text-slate-700 leading-relaxed"><?= htmlspecialchars($p['isi']) ?></p>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="lg:col-span-4 raksana-card p-6 flex flex-col justify-between space-y-4">
                        <div>
                            <h3 class="font-extrabold text-base text-slate-900 mb-3">Identitas Institusi</h3>
                            <dl class="space-y-2.5 text-xs">
                                <div class="pb-2 border-b border-slate-100">
                                    <dt class="text-slate-600">Nama Sekolah &amp; NPSN</dt>
                                    <dd class="font-bold text-slate-900 mt-0.5"><?= htmlspecialchars(SCHOOL_NAME) ?> (<?= htmlspecialchars(SCHOOL_NPSN) ?>)</dd>
                                </div>
                                <div class="pb-2 border-b border-slate-100">
                                    <dt class="text-slate-600">Naungan Yayasan &amp; Akreditasi</dt>
                                    <dd class="font-bold text-slate-900 mt-0.5"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?> • <?= htmlspecialchars(SCHOOL_ACCREDITATION) ?></dd>
                                </div>
                                <div class="pb-2 border-b border-slate-100">
                                    <dt class="text-slate-600">Alamat Kampus</dt>
                                    <dd class="font-semibold text-slate-800 mt-0.5"><?= htmlspecialchars(SCHOOL_ADDRESS) ?></dd>
                                </div>
                                <div>
                                    <dt class="text-slate-600">Kompetensi Keahlian</dt>
                                    <dd class="mt-1.5 flex flex-wrap gap-1.5">
                                        <?php foreach (SCHOOL_MAJORS as $c => $nm): ?>
                                            <span class="px-2 py-0.5 text-[11px] badge-gold" title="<?= htmlspecialchars($nm) ?>"><?= htmlspecialchars($c) ?></span>
                                        <?php endforeach; ?>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                        <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700">
                            <strong>Kontak Tata Usaha:</strong><br>
                            Telp. <?= htmlspecialchars(SCHOOL_PHONE) ?> • WA <?= htmlspecialchars(SCHOOL_WHATSAPP) ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ========================================================= -->
            <!-- TAB SUPER ADMIN 1: KELOLA AKUN & HAK AKSES                -->
            <!-- ========================================================= -->
            <?php if ($role === 'super_admin'): ?>
            <section id="tab-kelola_akun" class="tab-section hidden space-y-6">
                <div class="raksana-card p-6 space-y-5">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-slate-200">
                        <div>
                            <span class="inline-block px-2.5 py-0.5 badge-brand text-[11px] mb-1.5">Administrasi Pengguna</span>
                            <h2 class="text-lg font-extrabold text-slate-900">Manajemen Akun &amp; Hak Akses Pengguna</h2>
                            <p class="text-xs text-slate-600 mt-0.5">Kelola akun Staf Tata Usaha, Guru Wali Kelas, serta Siswa &amp; Orang Tua <?= htmlspecialchars(SCHOOL_SHORT_NAME) ?>.</p>
                        </div>
                        <button type="button" onclick="openNewAccountModal()" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center justify-center gap-2 shrink-0">
                            <i data-lucide="user-plus" aria-hidden="true" class="w-4 h-4"></i>
                            <span>Tambah Akun Baru</span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label for="userSearchInput" class="block text-xs font-bold text-slate-700 mb-1">Cari Akun / NIS / NIP</label>
                            <input type="text" id="userSearchInput" oninput="filterUserTable()" placeholder="Ketik nama atau nomor induk..." class="form-control text-xs font-semibold">
                        </div>
                        <div>
                            <label for="userRoleFilter" class="block text-xs font-bold text-slate-700 mb-1">Filter Hak Akses</label>
                            <select id="userRoleFilter" onchange="filterUserTable()" class="form-control text-xs font-semibold">
                                <option value="">Semua Hak Akses</option>
                                <option value="super_admin">Super Admin Sekolah</option>
                                <option value="admin_tu">Admin Tata Usaha / Bendahara</option>
                                <option value="wali_kelas">Guru Wali Kelas</option>
                                <option value="siswa_ortu">Siswa &amp; Orang Tua</option>
                            </select>
                        </div>
                        <div>
                            <label for="userStatusFilter" class="block text-xs font-bold text-slate-700 mb-1">Status Akun</label>
                            <select id="userStatusFilter" onchange="filterUserTable()" class="form-control text-xs font-semibold">
                                <option value="">Semua Status</option>
                                <option value="1">Aktif</option>
                                <option value="0">Nonaktif</option>
                            </select>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm raksana-table">
                            <thead>
                                <tr>
                                    <th class="py-3 px-4">ID Login (NIS/NIP)</th>
                                    <th class="py-3 px-4">Nama Akun &amp; Pemilik</th>
                                    <th class="py-3 px-4">Hak Akses</th>
                                    <th class="py-3 px-4">Unit / Kelas / Jabatan</th>
                                    <th class="py-3 px-4">Status</th>
                                    <th class="py-3 px-4 text-right">Tindakan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allUsersList as $uRow):
                                    $rBadge = match($uRow['role']) {
                                        'super_admin' => ['Super Admin', 'badge-gold'],
                                        'admin_tu'    => ['Admin Tata Usaha', 'badge-brand'],
                                        'wali_kelas'  => ['Wali Kelas', 'badge-brand'],
                                        'siswa_ortu'  => ['Siswa & Orang Tua', 'badge-paid'],
                                        default       => [$uRow['role'], 'badge-brand']
                                    };
                                ?>
                                    <tr class="user-row" data-search="<?= htmlspecialchars(strtolower($uRow['nomor_induk'] . ' ' . $uRow['nama_akun'] . ' ' . ($uRow['nama_asli'] ?? '') . ' ' . ($uRow['keterangan_unit'] ?? ''))) ?>" data-role="<?= htmlspecialchars($uRow['role']) ?>" data-status="<?= (int)$uRow['status_aktif'] ?>">
                                        <td class="py-3.5 px-4 font-extrabold text-slate-900 tabular-nums"><?= htmlspecialchars($uRow['nomor_induk']) ?></td>
                                        <td class="py-3.5 px-4">
                                            <div class="font-bold" style="color: var(--raksana-navy);"><?= htmlspecialchars($uRow['nama_akun']) ?></div>
                                            <div class="text-xs text-slate-600">Nama Lengkap: <?= htmlspecialchars($uRow['nama_asli'] ?? '-') ?></div>
                                        </td>
                                        <td class="py-3.5 px-4">
                                            <span class="px-2.5 py-1 text-[11px] inline-block <?= $rBadge[1] ?>"><?= htmlspecialchars($rBadge[0]) ?></span>
                                        </td>
                                        <td class="py-3.5 px-4 text-xs text-slate-700"><?= htmlspecialchars($uRow['keterangan_unit'] ?? '-') ?></td>
                                        <td class="py-3.5 px-4">
                                            <?php if ((int)$uRow['status_aktif'] === 1): ?>
                                                <span class="px-2.5 py-1 text-[11px] badge-paid">Aktif</span>
                                            <?php else: ?>
                                                <span class="px-2.5 py-1 text-[11px] badge-unpaid">Nonaktif</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button" onclick='openEditAccountModal(<?= json_encode(["id_user" => $uRow["id_user"], "nomor_induk" => $uRow["nomor_induk"], "nama_akun" => $uRow["nama_akun"], "status_aktif" => $uRow["status_aktif"]]) ?>)' class="btn-navy min-h-[38px] px-3 py-1.5 text-xs">
                                                    Ubah
                                                </button>
                                                <button type="button" onclick="adminResetPassword(<?= (int)$uRow['id_user'] ?>, '<?= htmlspecialchars($uRow['nama_akun'], ENT_QUOTES) ?>')" class="btn-warn min-h-[38px] px-3 py-1.5 text-xs">
                                                    Reset Sandi
                                                </button>
                                                <?php if ((int)$uRow['id_user'] !== $id_user): ?>
                                                    <button type="button" onclick="adminDeleteAccount(<?= (int)$uRow['id_user'] ?>, '<?= htmlspecialchars($uRow['nama_akun'], ENT_QUOTES) ?>')" class="btn-danger min-h-[38px] px-3 py-1.5 text-xs">
                                                        Hapus
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="userEmptyRow" class="hidden">
                                    <td colspan="6" class="py-8 px-4 text-center text-xs text-slate-600">
                                        Tidak ada akun yang cocok dengan filter pencarian. Ubah kata kunci atau pilihan filter di atas.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- ========================================================= -->
            <!-- TAB SUPER ADMIN 2: PENGUMUMAN, KELAS, JURUSAN & TARIF SPP -->
            <!-- ========================================================= -->
            <section id="tab-kelola_info" class="tab-section hidden space-y-6">
                <!-- Bagian A: Master Data Kelas, Kompetensi Keahlian & Tarif SPP -->
                <div class="raksana-card p-6 space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
                        <div>
                            <span class="inline-block px-2.5 py-0.5 badge-gold text-[11px] mb-1.5">4 Kompetensi Keahlian Resmi</span>
                            <h2 class="text-lg font-extrabold text-slate-900">Master Data Kelas, Jurusan &amp; Tarif SPP</h2>
                            <p class="text-xs text-slate-600 mt-0.5">Konfigurasi rombongan belajar tingkat X, XI, dan XII beserta tarif SPP pokok dan biaya praktikum kejuruan per kelas.</p>
                        </div>
                        <button type="button" onclick="openKelasModal()" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center justify-center gap-2 shrink-0">
                            <i data-lucide="plus" aria-hidden="true" class="w-4 h-4"></i>
                            <span>Tambah Kelas Baru</span>
                        </button>
                    </div>

                    <!-- Empat Kompetensi Keahlian Resmi SMKS Raksana 1 Medan -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <?php foreach ($officialMajors as $m): ?>
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="inline-block px-2 py-0.5 text-[11px] badge-brand mb-1"><?= htmlspecialchars($m['code']) ?></span>
                                <p class="text-xs font-bold text-slate-900"><?= htmlspecialchars($m['name']) ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm raksana-table">
                            <thead>
                                <tr>
                                    <th class="py-3 px-4">Tingkat</th>
                                    <th class="py-3 px-4">Nama Kelas</th>
                                    <th class="py-3 px-4">Kompetensi Keahlian (Jurusan)</th>
                                    <th class="py-3 px-4">SPP Pokok</th>
                                    <th class="py-3 px-4">Biaya Praktikum</th>
                                    <th class="py-3 px-4">Total / Bulan</th>
                                    <th class="py-3 px-4 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allKelasList as $kl):
                                    $mCode = resolveMajorCode($kl['jurusan']) ?? 'SMK';
                                ?>
                                    <tr>
                                        <td class="py-3.5 px-4">
                                            <span class="px-2.5 py-1 text-xs badge-brand">Kelas <?= htmlspecialchars($kl['tingkat']) ?></span>
                                        </td>
                                        <td class="py-3.5 px-4 font-extrabold text-slate-900"><?= htmlspecialchars($kl['nama_kelas']) ?></td>
                                        <td class="py-3.5 px-4 text-xs text-slate-700">
                                            <span class="font-bold text-slate-900"><?= htmlspecialchars($mCode) ?></span> • <?= htmlspecialchars(SCHOOL_MAJORS[$mCode] ?? $kl['jurusan']) ?>
                                        </td>
                                        <td class="py-3.5 px-4 tabular-nums"><?= rupiah($kl['nominal_spp_pokok']) ?></td>
                                        <td class="py-3.5 px-4 tabular-nums"><?= rupiah($kl['nominal_praktikum']) ?></td>
                                        <td class="py-3.5 px-4 font-extrabold tabular-nums" style="color: var(--status-paid-text);"><?= rupiah($kl['nominal_spp_pokok'] + $kl['nominal_praktikum']) ?></td>
                                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button" onclick="openBilling('kelas:<?= (int)$kl['id_kelas'] ?>')" class="btn-primary min-h-[38px] px-3 py-1.5 text-xs">
                                                    Buat Tagihan
                                                </button>
                                                <button type="button" onclick='openKelasModal(<?= json_encode($kl) ?>)' class="btn-navy min-h-[38px] px-3 py-1.5 text-xs">
                                                    Edit Tarif
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Bagian B: Manajemen Pengumuman Sekolah -->
                <div class="raksana-card p-6 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
                        <div>
                            <span class="inline-block px-2.5 py-0.5 badge-brand text-[11px] mb-1.5">Informasi Publik Internal</span>
                            <h2 class="text-lg font-extrabold text-slate-900">Manajemen Pengumuman <?= htmlspecialchars(SCHOOL_SHORT_NAME) ?></h2>
                            <p class="text-xs text-slate-600 mt-0.5">Terbitkan pengumuman resmi bagi seluruh siswa, orang tua, wali kelas, dan staf Tata Usaha.</p>
                        </div>
                        <button type="button" onclick="openModal('newAnnouncementModal')" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center justify-center gap-2 shrink-0">
                            <i data-lucide="plus-circle" aria-hidden="true" class="w-4 h-4"></i>
                            <span>Buat Pengumuman</span>
                        </button>
                    </div>

                    <?php if (count($pengumumanList) === 0): ?>
                        <div class="p-6 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">
                            Belum ada pengumuman aktif. Klik tombol <strong>Buat Pengumuman</strong> untuk menerbitkan informasi baru.
                        </div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($pengumumanList as $p): ?>
                                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2 mb-1.5">
                                            <span class="px-2.5 py-0.5 text-[11px] badge-brand"><?= htmlspecialchars($p['kategori']) ?></span>
                                            <span class="text-xs text-slate-600 tabular-nums"><?= htmlspecialchars($p['tanggal_posting']) ?> • <?= htmlspecialchars($p['penulis']) ?></span>
                                        </div>
                                        <h3 class="font-bold text-sm text-slate-900"><?= htmlspecialchars($p['judul']) ?></h3>
                                        <p class="text-xs text-slate-700 mt-1 leading-relaxed"><?= htmlspecialchars($p['isi']) ?></p>
                                    </div>
                                    <button type="button" onclick="deleteAnnouncement(<?= (int)$p['id_pengumuman'] ?>)" class="btn-danger min-h-[38px] px-3.5 py-1.5 text-xs shrink-0">
                                        Hapus
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- ========================================================= -->
            <!-- TAB SPP (SISWA/ORTU, WALI KELAS, ADMIN TU)                -->
            <!-- ========================================================= -->
            <section id="tab-spp" class="tab-section hidden space-y-6">
                <?php if ($role === 'siswa_ortu'): ?>
                    <div class="raksana-card p-6">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-slate-200">
                            <div>
                                <h2 class="text-lg font-extrabold text-slate-900">Rincian Tagihan &amp; Pembayaran SPP</h2>
                                <p class="text-xs text-slate-600 mt-0.5">Kelas <strong><?= htmlspecialchars($profil['nama_kelas']) ?></strong> • Kompetensi Keahlian <strong><?= htmlspecialchars($profil['jurusan']) ?></strong></p>
                            </div>
                            <span class="px-3 py-1.5 badge-brand text-xs tabular-nums self-start sm:self-auto">NIS: <?= htmlspecialchars($profil['nis']) ?></span>
                        </div>

                        <?php if ($unpaidCount > 0): ?>
                            <div class="mt-4 flex flex-wrap gap-3 items-center rounded-xl p-3.5 text-xs font-bold border" style="background-color: var(--raksana-blue-soft); border-color: var(--raksana-blue-border); color: var(--raksana-navy);">
                                <label for="allBills" class="flex items-center gap-2.5 min-h-[36px]">
                                    <input id="allBills" type="checkbox" class="w-4 h-4" onchange="selectBills(this.checked)">
                                    <span>Pilih semua tagihan belum lunas</span>
                                </label>
                                <span class="sm:ml-auto font-extrabold tabular-nums" aria-live="polite" id="billSummary">0 bulan • Rp 0</span>
                                <button type="button" id="payBills" disabled onclick="paySelected()" class="btn-primary min-h-[40px] px-4 py-2 text-xs">
                                    Bayar Pilihan via QR
                                </button>
                            </div>
                        <?php endif; ?>

                        <?php if (count($tagihanList) === 0): ?>
                            <div class="mt-5 p-8 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">
                                Belum ada tagihan SPP yang diterbitkan untuk akun Anda pada periode ini.
                            </div>
                        <?php else: ?>
                            <div class="overflow-x-auto mt-4">
                                <table class="w-full text-left border-collapse text-sm raksana-table">
                                    <thead>
                                        <tr>
                                            <th class="py-3 px-4 w-12">Pilih</th>
                                            <th class="py-3 px-4">Kode Tagihan</th>
                                            <th class="py-3 px-4">Periode Bulan</th>
                                            <th class="py-3 px-4">SPP Pokok</th>
                                            <th class="py-3 px-4">Praktikum</th>
                                            <th class="py-3 px-4">Total Tagihan</th>
                                            <th class="py-3 px-4">Status</th>
                                            <th class="py-3 px-4 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($tagihanList as $t): ?>
                                            <tr>
                                                <td class="py-3.5 px-4">
                                                    <?php if ($t['status_bayar'] === 'Belum Lunas'): ?>
                                                        <input type="checkbox" class="billChoice w-4 h-4" onchange="updateBills()" aria-label="Pilih tagihan bulan <?= htmlspecialchars($t['bulan']) ?>"
                                                            value="<?= (int)$t['id_tagihan'] ?>" data-month="<?= htmlspecialchars($t['bulan']) ?>" data-total="<?= htmlspecialchars($t['total_tagihan']) ?>" data-token="<?= htmlspecialchars($t['qr_token']) ?>">
                                                    <?php endif; ?>
                                                </td>
                                                <td class="py-3.5 px-4 font-bold text-slate-800 tabular-nums whitespace-nowrap"><?= htmlspecialchars($t['kode_tagihan']) ?></td>
                                                <td class="py-3.5 px-4">
                                                    <div class="font-bold text-slate-900 whitespace-nowrap"><?= htmlspecialchars($t['bulan']) ?></div>
                                                    <div class="text-xs text-slate-600 tabular-nums whitespace-nowrap">Jatuh tempo: <?= htmlspecialchars($t['jatuh_tempo']) ?></div>
                                                </td>
                                                <td class="py-3.5 px-4 tabular-nums whitespace-nowrap"><?= rupiah($t['nominal_spp']) ?></td>
                                                <td class="py-3.5 px-4 tabular-nums whitespace-nowrap"><?= rupiah($t['nominal_praktikum']) ?></td>
                                                <td class="py-3.5 px-4 font-extrabold text-slate-900 tabular-nums whitespace-nowrap"><?= rupiah($t['total_tagihan']) ?></td>
                                                <td class="py-3.5 px-4 whitespace-nowrap">
                                                    <?php if ($t['status_bayar'] === 'Lunas'): ?>
                                                        <span class="inline-flex items-center px-2.5 py-1 text-xs badge-paid">Lunas</span>
                                                    <?php else: ?>
                                                        <span class="inline-flex items-center px-2.5 py-1 text-xs badge-unpaid">Belum Lunas</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                                    <?php if ($t['status_bayar'] === 'Belum Lunas'): ?>
                                                        <button type="button" onclick='openQrPayModal(<?= json_encode($t) ?>)' class="btn-primary min-h-[40px] px-3.5 py-2 text-xs inline-flex items-center gap-1.5">
                                                            <i data-lucide="qr-code" aria-hidden="true" class="w-4 h-4"></i>
                                                            <span>Bayar via QR</span>
                                                        </button>
                                                    <?php else: ?>
                                                        <button type="button" onclick="openReceiptModal(<?= (int)$t['id_tagihan'] ?>)" class="btn-paid min-h-[40px] px-3.5 py-2 text-xs inline-flex items-center gap-1.5">
                                                            <i data-lucide="printer" aria-hidden="true" class="w-3.5 h-3.5"></i>
                                                            <span>Kuitansi</span>
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php elseif ($role === 'wali_kelas'): ?>
                    <div class="raksana-card p-6">
                        <div class="pb-4 border-b border-slate-200">
                            <h2 class="text-lg font-extrabold text-slate-900">Rekapitulasi SPP Kelas <?= htmlspecialchars($profil['nama_kelas']) ?></h2>
                            <p class="text-xs text-slate-600 mt-0.5">Kompetensi Keahlian <strong><?= htmlspecialchars($profil['jurusan']) ?></strong> • Kirim pengingat tagihan ke akun terpadu Siswa &amp; Orang Tua.</p>
                        </div>

                        <?php if (count($siswaBinaan) === 0): ?>
                            <div class="mt-5 p-8 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">
                                Belum ada siswa yang terdaftar pada kelas perwalian <?= htmlspecialchars($profil['nama_kelas']) ?>.
                            </div>
                        <?php else: ?>
                            <div class="overflow-x-auto mt-4">
                                <table class="w-full text-left border-collapse text-sm raksana-table">
                                    <thead>
                                        <tr>
                                            <th class="py-3 px-4">NIS</th>
                                            <th class="py-3 px-4">Nama Siswa &amp; Akun</th>
                                            <th class="py-3 px-4">Orang Tua / Wali</th>
                                            <th class="py-3 px-4">Total Tunggakan</th>
                                            <th class="py-3 px-4">Status</th>
                                            <th class="py-3 px-4 text-right">Tindakan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($siswaBinaan as $sb): ?>
                                            <tr>
                                                <td class="py-3.5 px-4 font-bold text-slate-800 tabular-nums"><?= htmlspecialchars($sb['nis']) ?></td>
                                                <td class="py-3.5 px-4">
                                                    <div class="font-bold text-slate-900"><?= htmlspecialchars($sb['nama_lengkap']) ?></div>
                                                    <div class="text-xs font-semibold" style="color: var(--raksana-blue);"><?= htmlspecialchars($sb['nama_akun']) ?></div>
                                                </td>
                                                <td class="py-3.5 px-4 text-xs text-slate-700">
                                                    <span class="font-semibold text-slate-900"><?= htmlspecialchars($sb['nama_ayah']) ?></span><br>
                                                    <span class="text-slate-600 tabular-nums"><?= htmlspecialchars($sb['no_hp_ortu']) ?></span>
                                                </td>
                                                <td class="py-3.5 px-4 font-extrabold tabular-nums" style="color: <?= $sb['total_tunggakan'] > 0 ? 'var(--status-unpaid-text)' : 'var(--status-paid-text)' ?>;">
                                                    <?= rupiah($sb['total_tunggakan']) ?>
                                                </td>
                                                <td class="py-3.5 px-4">
                                                    <?php if ((int)$sb['jml_tunggakan'] > 0): ?>
                                                        <span class="px-2.5 py-1 text-xs badge-unpaid"><?= (int)$sb['jml_tunggakan'] ?> Bulan Belum Lunas</span>
                                                    <?php else: ?>
                                                        <span class="px-2.5 py-1 text-xs badge-paid">Lunas</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                                    <?php if ((int)$sb['jml_tunggakan'] > 0): ?>
                                                        <button type="button" onclick="openReminderModal(<?= (int)$sb['id_siswa'] ?>, '<?= htmlspecialchars($sb['nama_lengkap'], ENT_QUOTES) ?>', '<?= rupiah($sb['total_tunggakan']) ?>')" class="btn-warn px-3.5 py-2 text-xs inline-flex items-center gap-1.5">
                                                            <i data-lucide="send" aria-hidden="true" class="w-3.5 h-3.5"></i>
                                                            <span>Kirim Pengingat</span>
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="text-xs text-slate-600 font-semibold">Administrasi Tertib</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php elseif ($role === 'admin_tu'): ?>
                    <div class="raksana-card p-6 space-y-5">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-slate-200">
                            <div>
                                <h2 class="text-lg font-extrabold text-slate-900">Manajemen Tagihan &amp; Verifikasi SPP</h2>
                                <p class="text-xs text-slate-600 mt-0.5">Terbitkan tagihan SPP (1, 6, atau 12 bulan), verifikasi pembayaran tunai loket TU, cetak kuitansi, dan ekspor laporan keuangan.</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <a href="api/spp_actions.php?action=export_csv" class="btn-paid min-h-[44px] px-4 py-2.5 text-xs inline-flex items-center gap-1.5">
                                    <i data-lucide="file-spreadsheet" aria-hidden="true" class="w-4 h-4"></i>
                                    <span>Ekspor Laporan (.CSV)</span>
                                </a>
                                <button type="button" onclick="openBilling('all')" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center gap-1.5">
                                    <i data-lucide="plus-circle" aria-hidden="true" class="w-4 h-4"></i>
                                    <span>Buat Tagihan Baru</span>
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label for="adminSearch" class="block text-xs font-bold text-slate-700 mb-1">Cari Siswa / NIS / Kode Tagihan</label>
                                <input type="text" id="adminSearch" oninput="filterAdminTable()" placeholder="Ketik nama, NIS, atau INV-..." class="form-control text-xs font-semibold">
                            </div>
                            <div>
                                <label for="adminFilterJurusan" class="block text-xs font-bold text-slate-700 mb-1">Filter Kompetensi Keahlian</label>
                                <select id="adminFilterJurusan" onchange="filterAdminTable()" class="form-control text-xs font-semibold">
                                    <option value="">Semua Kompetensi Keahlian</option>
                                    <?php foreach ($officialMajors as $m): ?>
                                        <option value="<?= htmlspecialchars($m['code']) ?>"><?= htmlspecialchars($m['code'] . ' - ' . $m['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="adminFilterStatus" class="block text-xs font-bold text-slate-700 mb-1">Filter Status Pembayaran</label>
                                <select id="adminFilterStatus" onchange="filterAdminTable()" class="form-control text-xs font-semibold">
                                    <option value="">Semua Status Pembayaran</option>
                                    <option value="Belum Lunas">Belum Lunas</option>
                                    <option value="Lunas">Lunas</option>
                                </select>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm raksana-table">
                                <thead>
                                    <tr>
                                        <th class="py-3 px-4">Kode Tagihan</th>
                                        <th class="py-3 px-4">Nama Siswa &amp; NIS</th>
                                        <th class="py-3 px-4">Kelas &amp; Jurusan</th>
                                        <th class="py-3 px-4">Periode</th>
                                        <th class="py-3 px-4">Total</th>
                                        <th class="py-3 px-4">Status</th>
                                        <th class="py-3 px-4 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allTagihanAdmin as $row):
                                        $rowMajor = resolveMajorCode($row['jurusan'] ?? '') ?? 'SMK';
                                    ?>
                                        <tr class="admin-row" data-search="<?= htmlspecialchars(strtolower($row['nama_lengkap'] . ' ' . $row['nis'] . ' ' . $row['kode_tagihan'] . ' ' . $row['nama_kelas'])) ?>" data-jurusan="<?= htmlspecialchars($rowMajor) ?>" data-status="<?= htmlspecialchars($row['status_bayar']) ?>">
                                            <td class="py-3.5 px-4 font-bold text-slate-800 tabular-nums whitespace-nowrap"><?= htmlspecialchars($row['kode_tagihan']) ?></td>
                                            <td class="py-3.5 px-4">
                                                <div class="font-bold text-slate-900"><?= htmlspecialchars($row['nama_lengkap']) ?></div>
                                                <div class="text-xs text-slate-600 tabular-nums">NIS: <?= htmlspecialchars($row['nis']) ?></div>
                                            </td>
                                            <td class="py-3.5 px-4 whitespace-nowrap">
                                                <span class="px-2 py-0.5 text-[11px] badge-brand"><?= htmlspecialchars($rowMajor) ?></span>
                                                <span class="text-xs font-bold text-slate-800 ml-1.5"><?= htmlspecialchars($row['nama_kelas']) ?></span>
                                            </td>
                                            <td class="py-3.5 px-4 text-xs font-semibold text-slate-800 whitespace-nowrap"><?= htmlspecialchars($row['bulan']) ?></td>
                                            <td class="py-3.5 px-4 font-extrabold text-slate-900 tabular-nums whitespace-nowrap"><?= rupiah($row['total_tagihan']) ?></td>
                                            <td class="py-3.5 px-4 whitespace-nowrap">
                                                <?php if ($row['status_bayar'] === 'Lunas'): ?>
                                                    <span class="px-2.5 py-1 text-xs badge-paid">Lunas</span>
                                                <?php else: ?>
                                                    <span class="px-2.5 py-1 text-xs badge-unpaid">Belum Lunas</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                                <?php if ($row['status_bayar'] === 'Belum Lunas'): ?>
                                                    <button type="button" onclick="adminConfirmPaid(<?= (int)$row['id_tagihan'] ?>)" class="btn-paid px-3 py-1.5 text-xs">
                                                        Konfirmasi Lunas
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" onclick="openReceiptModal(<?= (int)$row['id_tagihan'] ?>)" class="btn-navy min-h-[38px] px-3 py-1.5 text-xs">
                                                        Kuitansi
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="adminEmptyRow" class="<?= count($allTagihanAdmin) === 0 ? '' : 'hidden' ?>">
                                        <td colspan="7" class="py-8 px-4 text-center text-xs text-slate-600">
                                            Tidak ada data tagihan SPP yang sesuai dengan filter saat ini.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

            <!-- ========================================================= -->
            <!-- TAB AKADEMIK & PRESENSI (SISWA)                           -->
            <!-- ========================================================= -->
            <?php if ($role === 'siswa_ortu'): ?>
            <section id="tab-akademik" class="tab-section hidden space-y-6">
                <div class="raksana-card p-6">
                    <h2 class="text-lg font-extrabold text-slate-900 mb-1">Ringkasan Capaian Akademik &amp; Kehadiran</h2>
                    <p class="text-xs text-slate-600 mb-5">
                        Kelas <strong><?= htmlspecialchars($profil['nama_kelas']) ?></strong> (<?= htmlspecialchars($profil['jurusan']) ?>) • Wali Kelas: <strong><?= htmlspecialchars($profil['nama_wali'] ?? '-') ?></strong> (NIP: <?= htmlspecialchars($profil['nip_wali'] ?? '-') ?>)
                    </p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                            <h3 class="font-bold text-sm text-slate-900 mb-3">Rekap Kehadiran Semester Berjalan</h3>
                            <div class="space-y-2.5 text-xs">
                                <div class="flex justify-between"><span>Hadir Tepat Waktu</span><span class="font-bold tabular-nums" style="color: var(--status-paid-text);">112 Hari (<?= htmlspecialchars($profil['persen_kehadiran']) ?>%)</span></div>
                                <div class="flex justify-between"><span>Izin / Sakit Terkonfirmasi</span><span class="font-bold tabular-nums" style="color: var(--status-warn-text);">2 Hari</span></div>
                                <div class="flex justify-between"><span>Tanpa Keterangan</span><span class="font-bold tabular-nums" style="color: var(--status-unpaid-text);">0 Hari</span></div>
                            </div>
                        </div>
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                            <h3 class="font-bold text-sm text-slate-900 mb-3">Nilai Rata-Rata Mata Pelajaran &amp; Produktif</h3>
                            <div class="space-y-2.5 text-xs">
                                <div class="flex justify-between"><span>Matematika Kejuruan</span><span class="font-bold text-slate-900 tabular-nums">90.0</span></div>
                                <div class="flex justify-between"><span>Bahasa Inggris &amp; Komunikasi Industri</span><span class="font-bold text-slate-900 tabular-nums">92.5</span></div>
                                <div class="flex justify-between"><span>Produktif Kejuruan <?= htmlspecialchars($siswaMajorCode) ?></span><span class="font-bold tabular-nums" style="color: var(--raksana-blue);">93.0</span></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <!-- ========================================================= -->
            <!-- TAB PAPAN PENGUMUMAN                                      -->
            <!-- ========================================================= -->
            <section id="tab-pengumuman" class="tab-section hidden space-y-4">
                <div class="raksana-card p-6">
                    <div class="pb-4 mb-4 border-b border-slate-200">
                        <h2 class="text-lg font-extrabold text-slate-900">Papan Pengumuman Resmi <?= htmlspecialchars(SCHOOL_NAME) ?></h2>
                        <p class="text-xs text-slate-600 mt-0.5">Informasi akademik, jadwal uji kompetensi, kegiatan sekolah, dan administrasi keuangan.</p>
                    </div>
                    <?php if (count($pengumumanList) === 0): ?>
                        <div class="p-8 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">
                            Belum ada pengumuman resmi yang dipublikasikan.
                        </div>
                    <?php else: ?>
                        <div class="space-y-4">
                            <?php foreach ($pengumumanList as $p): ?>
                                <article class="p-5 rounded-xl border border-slate-200 bg-slate-50">
                                    <div class="flex flex-wrap items-center gap-2 mb-2">
                                        <span class="px-2.5 py-0.5 text-xs badge-brand"><?= htmlspecialchars($p['kategori']) ?></span>
                                        <span class="text-xs text-slate-600 sm:ml-auto tabular-nums"><?= htmlspecialchars($p['tanggal_posting']) ?> • Oleh <?= htmlspecialchars($p['penulis']) ?></span>
                                    </div>
                                    <h3 class="font-extrabold text-base text-slate-900 mb-1.5"><?= htmlspecialchars($p['judul']) ?></h3>
                                    <p class="text-sm text-slate-700 leading-relaxed"><?= htmlspecialchars($p['isi']) ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- ========================================================= -->
            <!-- TAB PROFIL, FOTO & KEAMANAN AKUN                          -->
            <!-- ========================================================= -->
            <section id="tab-profil" class="tab-section hidden space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <div class="lg:col-span-4 space-y-6">
                        <div class="raksana-card p-6 text-center">
                            <div class="w-28 h-28 mx-auto mb-4 rounded-full text-white text-3xl font-extrabold flex items-center justify-center overflow-hidden border-4 border-slate-100 shadow" style="background-color: var(--raksana-navy);">
                                <?php if ($fotoUrl): ?>
                                    <img src="<?= $fotoUrl ?>" alt="Foto Profil <?= htmlspecialchars($displayName) ?>" width="112" height="112" class="w-full h-full object-cover">
                                <?php else: ?>
                                    <span><?= strtoupper(substr($displayName, 0, 1)) ?></span>
                                <?php endif; ?>
                            </div>
                            <h2 class="font-extrabold text-base text-slate-900"><?= htmlspecialchars($displayName) ?></h2>
                            <p class="text-xs font-bold mt-0.5" style="color: var(--raksana-blue);"><?= htmlspecialchars($namaAkun) ?></p>
                            <p class="text-xs text-slate-600 mt-1"><?= htmlspecialchars($roleLabel) ?></p>

                            <form id="uploadPhotoForm" class="mt-5 pt-5 border-t border-slate-200 space-y-3 text-left">
                                <label for="fotoInput" class="block text-xs font-bold text-slate-700">Unggah Foto Profil Baru (JPG, PNG, WEBP maks. 2MB)</label>
                                <input id="fotoInput" type="file" name="foto" accept="image/jpeg,image/png,image/webp" required class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-200 file:text-slate-900 hover:file:bg-slate-300">
                                <button type="submit" class="btn-primary w-full py-2.5 text-xs flex items-center justify-center gap-1.5">
                                    <i data-lucide="camera" aria-hidden="true" class="w-4 h-4"></i>
                                    <span>Simpan Foto Profil</span>
                                </button>
                            </form>
                        </div>

                        <div class="raksana-card p-6">
                            <h3 class="font-extrabold text-sm text-slate-900 mb-1 flex items-center gap-2">
                                <i data-lucide="shield-check" aria-hidden="true" class="w-4 h-4 text-amber-700"></i>
                                <span>Keamanan Kata Sandi</span>
                            </h3>
                            <p class="text-xs text-slate-600 mb-4">Perbarui kata sandi akun Anda secara berkala untuk menjaga keamanan akses portal.</p>
                            <button type="button" onclick="openPasswordModal()" class="btn-navy w-full py-2.5 text-xs flex items-center justify-center gap-2">
                                <i data-lucide="key-round" aria-hidden="true" class="w-4 h-4"></i>
                                <span>Ganti Kata Sandi</span>
                            </button>
                        </div>
                    </div>

                    <div class="lg:col-span-8 raksana-card p-6">
                        <h2 class="text-lg font-extrabold text-slate-900 mb-1">Biodata &amp; Identitas Terdaftar</h2>
                        <p class="text-xs text-slate-600 mb-6">Data induk resmi yang tercatat pada sistem informasi <strong><?= htmlspecialchars(SCHOOL_NAME) ?></strong>.</p>

                        <?php if ($role === 'siswa_ortu'): ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs mb-6">
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Nomor Induk Siswa (NIS)</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nis']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NISN Nasional</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nisn']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NIK Siswa</span><span class="font-bold text-slate-900 tabular-nums"><?= htmlspecialchars($profil['nik_siswa']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Kelas &amp; Kompetensi Keahlian</span><span class="font-bold" style="color: var(--raksana-blue);"><?= htmlspecialchars($profil['nama_kelas'] . ' • ' . $profil['jurusan']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Tempat, Tanggal Lahir</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['tempat_lahir'] . ', ' . $profil['tanggal_lahir']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Jenis Kelamin / Agama / Anak Ke</span><span class="font-bold text-slate-900"><?= ($profil['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan') . ' • ' . htmlspecialchars($profil['agama']) . ' • Anak ke-' . (int)$profil['anak_ke'] ?></span></div>
                                <div class="p-3.5 rounded-xl border" style="background-color: var(--raksana-blue-soft); border-color: var(--raksana-blue-border);"><span class="font-bold block" style="color: var(--raksana-blue);">Nama Ayah Kandung &amp; Pekerjaan</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['nama_ayah']) ?> (<?= htmlspecialchars($profil['pekerjaan_ayah']) ?>)</span></div>
                                <div class="p-3.5 rounded-xl border" style="background-color: var(--raksana-blue-soft); border-color: var(--raksana-blue-border);"><span class="font-bold block" style="color: var(--raksana-blue);">Nama Ibu Kandung &amp; Pekerjaan</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['nama_ibu']) ?> (<?= htmlspecialchars($profil['pekerjaan_ibu']) ?>)</span></div>
                            </div>
                        <?php elseif ($role === 'wali_kelas'): ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs mb-6">
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NIP Pegawai</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nip']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NUPTK</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nuptk'] ?: '-') ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NIK KTP</span><span class="font-bold text-slate-900 tabular-nums"><?= htmlspecialchars($profil['nik']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Kelas Perwalian</span><span class="font-bold" style="color: var(--raksana-blue);"><?= htmlspecialchars($profil['nama_kelas'] . ' • ' . $profil['jurusan']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Mata Pelajaran Diampu</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['mata_pelajaran']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Pangkat / Golongan &amp; Pendidikan</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['golongan_pangkat'] . ' • ' . $profil['pendidikan_terakhir']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Tempat, Tanggal Lahir</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['tempat_lahir'] . ', ' . $profil['tanggal_lahir']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Jenis Kelamin &amp; Agama</span><span class="font-bold text-slate-900"><?= ($profil['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan') . ' • ' . htmlspecialchars($profil['agama']) ?></span></div>
                            </div>
                        <?php else: ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs mb-6">
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NIP Pegawai</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nip']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NIK KTP</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nik']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Jabatan Struktural</span><span class="font-bold" style="color: var(--raksana-blue);"><?= htmlspecialchars($profil['jabatan']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Pangkat / Golongan &amp; Pendidikan</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['golongan_pangkat'] . ' • ' . $profil['pendidikan_terakhir']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Tempat, Tanggal Lahir</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['tempat_lahir'] . ', ' . $profil['tanggal_lahir']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Jenis Kelamin &amp; Agama</span><span class="font-bold text-slate-900"><?= ($profil['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan') . ' • ' . htmlspecialchars($profil['agama']) ?></span></div>
                            </div>
                        <?php endif; ?>

                        <form id="updateContactForm" class="space-y-4 border-t border-slate-200 pt-5">
                            <h3 class="font-bold text-xs uppercase tracking-wide text-slate-700">Perbarui Nama Tampilan Akun &amp; Kontak</h3>
                            <div>
                                <label for="profNamaAkun" class="block text-xs font-bold text-slate-700 mb-1">Nama Tampilan Akun Hak Akses</label>
                                <input id="profNamaAkun" type="text" name="nama_akun" value="<?= htmlspecialchars($namaAkun) ?>" required class="form-control text-xs font-bold">
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="profNoHp" class="block text-xs font-bold text-slate-700 mb-1"><?= $role === 'siswa_ortu' ? 'No. HP / WhatsApp Siswa' : 'No. HP / WhatsApp' ?></label>
                                    <input id="profNoHp" type="text" name="no_hp" value="<?= htmlspecialchars($role === 'siswa_ortu' ? ($profil['no_hp_siswa'] ?? '') : ($profil['no_hp'] ?? '')) ?>" class="form-control text-xs font-semibold tabular-nums">
                                </div>
                                <div>
                                    <label for="profEmail" class="block text-xs font-bold text-slate-700 mb-1"><?= $role === 'siswa_ortu' ? 'Email Siswa' : 'Email Resmi' ?></label>
                                    <input id="profEmail" type="email" name="email" value="<?= htmlspecialchars($role === 'siswa_ortu' ? ($profil['email_siswa'] ?? '') : ($profil['email'] ?? '')) ?>" class="form-control text-xs font-semibold">
                                </div>
                                <?php if ($role === 'siswa_ortu'): ?>
                                    <div>
                                        <label for="profHpOrtu" class="block text-xs font-bold text-slate-700 mb-1">No. HP / WhatsApp Orang Tua</label>
                                        <input id="profHpOrtu" type="text" name="no_hp_ortu" value="<?= htmlspecialchars($profil['no_hp_ortu'] ?? '') ?>" class="form-control text-xs font-semibold tabular-nums">
                                    </div>
                                    <div>
                                        <label for="profEmailOrtu" class="block text-xs font-bold text-slate-700 mb-1">Email Orang Tua</label>
                                        <input id="profEmailOrtu" type="email" name="email_ortu" value="<?= htmlspecialchars($profil['email_ortu'] ?? '') ?>" class="form-control text-xs font-semibold">
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <label for="profAlamat" class="block text-xs font-bold text-slate-700 mb-1">Alamat Domisili Lengkap</label>
                                <textarea id="profAlamat" name="alamat_lengkap" rows="2" class="form-control text-xs font-semibold"><?= htmlspecialchars($profil['alamat_lengkap'] ?? '') ?></textarea>
                            </div>
                            <button type="submit" class="btn-primary px-5 py-2.5 text-xs">Simpan Perubahan Profil</button>
                        </form>
                    </div>
                </div>
            </section>
        </main>

        <!-- FOOTER RESMI INSTITUSI -->
        <footer class="bg-white border-t border-slate-200 px-4 sm:px-8 py-4 mt-8">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600">
                <div class="flex items-center gap-2.5">
                    <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="" width="28" height="28" class="w-7 h-7 object-contain shrink-0">
                    <span>&copy; <?= date('Y') ?> <strong class="text-slate-900"><?= htmlspecialchars(SCHOOL_NAME) ?></strong> • <?= htmlspecialchars(SCHOOL_FOUNDATION) ?> (NPSN <?= htmlspecialchars(SCHOOL_NPSN) ?>)</span>
                </div>
                <div class="text-center sm:text-right">
                    <?= htmlspecialchars(SCHOOL_ADDRESS_SHORT) ?> • Telp. <?= htmlspecialchars(SCHOOL_PHONE) ?>
                </div>
            </div>
        </footer>
    </div>
</div>

<!-- ===================================================================== -->
<!-- MODAL SUPER ADMIN: TAMBAH AKUN BARU                                   -->
<!-- ===================================================================== -->
<div id="newAccountModal" role="dialog" aria-modal="true" aria-labelledby="newAccountModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4 overflow-y-auto">
    <div class="modal-panel max-w-2xl w-full overflow-hidden my-8">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="newAccountModalTitle" class="font-extrabold text-sm flex items-center gap-2">
                <i data-lucide="user-plus" aria-hidden="true" class="w-4 h-4" style="color: var(--raksana-gold);"></i>
                <span>Registrasi Akun Pengguna Baru</span>
            </h3>
            <button type="button" onclick="closeModal('newAccountModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="newAccountForm" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="roleBaruSelect" class="block font-bold text-slate-700 mb-1">Pilih Hak Akses (Role) *</label>
                    <select name="role_baru" id="roleBaruSelect" onchange="toggleRoleFields()" required class="form-control text-xs font-bold">
                        <option value="siswa_ortu">Siswa &amp; Orang Tua (Login via NIS)</option>
                        <option value="wali_kelas">Guru Wali Kelas (Login via NIP)</option>
                        <option value="admin_tu">Admin Tata Usaha / Bendahara (Login via NIP)</option>
                    </select>
                </div>
                <div>
                    <label for="accNomorInduk" class="block font-bold text-slate-700 mb-1" id="nomorIndukLabel">Nomor Induk Siswa (NIS) *</label>
                    <input id="accNomorInduk" type="text" name="nomor_induk" required placeholder="Contoh: 242510105 atau NIP Pegawai" class="form-control text-xs font-semibold tabular-nums">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="accNamaAkun" class="block font-bold text-slate-700 mb-1">Nama Tampilan Akun *</label>
                    <input id="accNamaAkun" type="text" name="nama_akun" required placeholder="Contoh: Rizky Pratama & Bp. Darmawan" class="form-control text-xs font-semibold">
                </div>
                <div>
                    <label for="accNamaLengkap" class="block font-bold text-slate-700 mb-1">Nama Lengkap Resmi (Sesuai Ijazah/SK) *</label>
                    <input id="accNamaLengkap" type="text" name="nama_lengkap" required placeholder="Nama lengkap tanpa singkatan" class="form-control text-xs font-semibold">
                </div>
            </div>

            <div id="kelasFieldBox" class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-3.5 rounded-xl border" style="background-color: var(--raksana-blue-soft); border-color: var(--raksana-blue-border);">
                <div>
                    <label for="accIdKelas" class="block font-bold text-slate-900 mb-1">Kelas &amp; Kompetensi Keahlian *</label>
                    <select id="accIdKelas" name="id_kelas" class="form-control text-xs font-semibold">
                        <?php foreach ($allKelasList as $k): ?>
                            <option value="<?= (int)$k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas'] . ' - ' . $k['jurusan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="nisnBox">
                    <label for="accNisn" class="block font-bold text-slate-900 mb-1">NISN Nasional</label>
                    <input id="accNisn" type="text" name="nisn" placeholder="10 digit NISN" class="form-control text-xs font-semibold tabular-nums">
                </div>
            </div>

            <div id="siswaOrtuFields" class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                <div>
                    <label for="accNamaAyah" class="block font-bold text-slate-800 mb-1">Nama Ayah Kandung *</label>
                    <input id="accNamaAyah" type="text" name="nama_ayah" placeholder="Nama lengkap Ayah" class="form-control text-xs">
                </div>
                <div>
                    <label for="accPekAyah" class="block font-bold text-slate-800 mb-1">Pekerjaan Ayah</label>
                    <input id="accPekAyah" type="text" name="pekerjaan_ayah" value="Wiraswasta" class="form-control text-xs">
                </div>
                <div>
                    <label for="accNamaIbu" class="block font-bold text-slate-800 mb-1">Nama Ibu Kandung *</label>
                    <input id="accNamaIbu" type="text" name="nama_ibu" placeholder="Nama lengkap Ibu" class="form-control text-xs">
                </div>
                <div>
                    <label for="accHpOrtu" class="block font-bold text-slate-800 mb-1">No. HP / WhatsApp Orang Tua</label>
                    <input id="accHpOrtu" type="text" name="no_hp_ortu" placeholder="0812-xxxx-xxxx" class="form-control text-xs tabular-nums">
                </div>
            </div>

            <div id="pegawaiFields" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3 bg-amber-50/70 p-3.5 rounded-xl border border-amber-200">
                <div>
                    <label for="accMapel" class="block font-bold text-slate-900 mb-1">Jabatan / Mata Pelajaran Kejuruan</label>
                    <input id="accMapel" type="text" name="mata_pelajaran" placeholder="Contoh: Produktif TKJ / Bendahara SPP" class="form-control text-xs">
                </div>
                <div>
                    <label for="accNuptk" class="block font-bold text-slate-900 mb-1">NUPTK (Khusus Guru)</label>
                    <input id="accNuptk" type="text" name="nuptk" placeholder="16 digit NUPTK" class="form-control text-xs tabular-nums">
                </div>
                <div>
                    <label for="accGol" class="block font-bold text-slate-900 mb-1">Pangkat / Golongan</label>
                    <input id="accGol" type="text" name="golongan_pangkat" value="Penata / III-c" class="form-control text-xs">
                </div>
                <div>
                    <label for="accPend" class="block font-bold text-slate-900 mb-1">Pendidikan Terakhir</label>
                    <input id="accPend" type="text" name="pendidikan_terakhir" value="S1" class="form-control text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="accNik" class="block font-bold text-slate-700 mb-1">NIK KTP / KK</label>
                    <input id="accNik" type="text" name="nik" placeholder="16 digit NIK" class="form-control text-xs tabular-nums">
                </div>
                <div>
                    <label for="accJk" class="block font-bold text-slate-700 mb-1">Jenis Kelamin</label>
                    <select id="accJk" name="jenis_kelamin" class="form-control text-xs">
                        <option value="L">Laki-laki</option>
                        <option value="P">Perempuan</option>
                    </select>
                </div>
                <div>
                    <label for="accPass" class="block font-bold text-slate-700 mb-1">Kata Sandi Awal</label>
                    <input id="accPass" type="text" name="password" value="123456" required class="form-control text-xs font-bold">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="accHp" class="block font-bold text-slate-700 mb-1">No. HP / WhatsApp</label>
                    <input id="accHp" type="text" name="no_hp" placeholder="08xx-xxxx-xxxx" class="form-control text-xs tabular-nums">
                </div>
                <div>
                    <label for="accEmail" class="block font-bold text-slate-700 mb-1">Email</label>
                    <input id="accEmail" type="email" name="email" placeholder="nama@<?= htmlspecialchars(SCHOOL_EMAIL_DOMAIN) ?>" class="form-control text-xs">
                </div>
            </div>

            <div>
                <label for="accAlamat" class="block font-bold text-slate-700 mb-1">Alamat Domisili Lengkap</label>
                <input id="accAlamat" type="text" name="alamat_lengkap" placeholder="Alamat domisili di Kota Medan / sekitarnya" class="form-control text-xs">
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('newAccountModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan &amp; Aktifkan Akun</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT NAMA AKUN & STATUS -->
<div id="editAccountModal" role="dialog" aria-modal="true" aria-labelledby="editAccountModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="editAccountModalTitle" class="font-extrabold text-sm">Ubah Nama Akun &amp; Status Akses</h3>
            <button type="button" onclick="closeModal('editAccountModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="editAccountForm" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="id_user" id="editAccIdUser">
            <div>
                <label for="editAccNomorInduk" class="block font-bold text-slate-700 mb-1">Nomor Induk Login (NIS / NIP)</label>
                <input type="text" id="editAccNomorInduk" readonly class="form-control text-xs font-bold tabular-nums">
            </div>
            <div>
                <label for="editAccNamaAkun" class="block font-bold text-slate-700 mb-1">Nama Tampilan Akun *</label>
                <input type="text" name="nama_akun" id="editAccNamaAkun" required class="form-control text-xs font-bold">
            </div>
            <div>
                <label for="editAccStatus" class="block font-bold text-slate-700 mb-1">Status Akun</label>
                <select name="status_aktif" id="editAccStatus" class="form-control text-xs font-semibold">
                    <option value="1">Aktif (Dapat Masuk Portal)</option>
                    <option value="0">Nonaktif (Tangguhkan Akses)</option>
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('editAccountModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL PENGUMUMAN BARU (KHUSUS SMKS RAKSANA 1 MEDAN) -->
<div id="newAnnouncementModal" role="dialog" aria-modal="true" aria-labelledby="newAnnouncementModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="newAnnouncementModalTitle" class="font-extrabold text-sm">Terbitkan Pengumuman Resmi</h3>
            <button type="button" onclick="closeModal('newAnnouncementModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="newAnnouncementForm" class="p-6 space-y-4 text-xs">
            <div>
                <label for="annJudul" class="block font-bold text-slate-700 mb-1">Judul Pengumuman *</label>
                <input id="annJudul" type="text" name="judul" required placeholder="Contoh: Jadwal Pelaksanaan UKK Semester Genap" class="form-control text-xs font-semibold">
            </div>
            <div>
                <label for="annKategori" class="block font-bold text-slate-700 mb-1">Kategori Informasi</label>
                <select id="annKategori" name="kategori" class="form-control text-xs font-semibold">
                    <option value="Keuangan">Keuangan &amp; SPP</option>
                    <option value="Akademik">Akademik &amp; Praktikum</option>
                    <option value="Kegiatan">Kegiatan Sekolah</option>
                </select>
            </div>
            <div>
                <label for="annIsi" class="block font-bold text-slate-700 mb-1">Isi Pengumuman *</label>
                <textarea id="annIsi" name="isi" rows="4" required placeholder="Tuliskan informasi lengkap untuk warga SMKS Raksana 1 Medan..." class="form-control text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('newAnnouncementModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Terbitkan Pengumuman</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL KELAS, KOMPETENSI KEAHLIAN & TARIF SPP (KHUSUS 4 JURUSAN RESMI SMK) -->
<div id="kelasModal" role="dialog" aria-modal="true" aria-labelledby="kelasModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="kelasModalTitle" class="font-extrabold text-sm">Pengaturan Kelas &amp; Tarif SPP</h3>
            <button type="button" onclick="closeModal('kelasModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="kelasForm" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="id_kelas" id="klIdKelas" value="0">
            <input type="hidden" name="jenjang" value="SMK">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="klTingkat" class="block font-bold text-slate-700 mb-1">Tingkat Kelas *</label>
                    <select name="tingkat" id="klTingkat" onchange="suggestKelasName()" class="form-control text-xs font-bold">
                        <option value="X">Kelas X</option>
                        <option value="XI">Kelas XI</option>
                        <option value="XII">Kelas XII</option>
                    </select>
                </div>
                <div>
                    <label for="klJurusan" class="block font-bold text-slate-700 mb-1">Kompetensi Keahlian *</label>
                    <select name="jurusan" id="klJurusan" onchange="suggestKelasName()" required class="form-control text-xs font-bold">
                        <?php foreach ($officialMajors as $m): ?>
                            <option value="<?= htmlspecialchars($m['label']) ?>" data-code="<?= htmlspecialchars($m['code']) ?>">
                                <?= htmlspecialchars($m['code'] . ' - ' . $m['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label for="klNamaKelas" class="block font-bold text-slate-700 mb-1">Nama Kelas (Rombel) *</label>
                <input type="text" name="nama_kelas" id="klNamaKelas" oninput="this.dataset.manual='1'" required placeholder="Contoh: X TKJ 1, XI TBSM 1, XII TITL 1" class="form-control text-xs font-bold">
                <p class="text-[11px] text-slate-600 mt-1">Format penamaan standar: Tingkat + Kode Jurusan + Nomor Rombel (contoh: X TKJ 1).</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="klSppPokok" class="block font-bold text-slate-700 mb-1">Tarif SPP Pokok / Bulan (Rp) *</label>
                    <input type="number" min="0" step="1000" name="nominal_spp_pokok" id="klSppPokok" oninput="updateKelasTotalPreview()" value="405000" required class="form-control text-xs font-bold tabular-nums">
                </div>
                <div>
                    <label for="klPraktikum" class="block font-bold text-slate-700 mb-1">Biaya Praktikum / Bulan (Rp) *</label>
                    <input type="number" min="0" step="1000" name="nominal_praktikum" id="klPraktikum" oninput="updateKelasTotalPreview()" value="125000" required class="form-control text-xs font-bold tabular-nums">
                </div>
            </div>

            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between">
                <span class="font-semibold text-slate-700">Total Tagihan Bulanan Kelas:</span>
                <strong id="klTotalPreview" class="text-sm font-extrabold tabular-nums" style="color: var(--status-paid-text);">Rp 530.000</strong>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('kelasModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Data Kelas</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL PEMBAYARAN QR -->
<div id="qrPayModal" role="dialog" aria-modal="true" aria-labelledby="qrPayModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full max-h-[92vh] overflow-y-auto">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i data-lucide="qr-code" aria-hidden="true" class="w-5 h-5" style="color: var(--raksana-gold);"></i>
                <h3 id="qrPayModalTitle" class="font-extrabold text-sm">Pembayaran SPP via Kode QR</h3>
            </div>
            <button type="button" onclick="closeQrPayModal()" aria-label="Tutup dialog pembayaran QR" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <div class="p-6 text-center">
            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-600"><?= htmlspecialchars(SCHOOL_NAME) ?></p>
            <p id="qrPeriodLabel" class="text-xs font-extrabold uppercase tracking-wide mt-0.5 mb-1" style="color: var(--raksana-blue);">SPP</p>
            <p id="qrAmountLabel" class="text-3xl font-extrabold text-slate-900 mb-4 tabular-nums">Rp 0</p>

            <div class="bg-white border-2 border-slate-300 rounded-xl p-4 inline-block max-w-full mb-4">
                <div id="qrcodeContainer" class="flex items-center justify-center"></div>
            </div>

            <div id="qrWaitingStatus" class="rounded-lg p-3 text-xs mb-4 flex items-center justify-center gap-2 badge-brand">
                <i data-lucide="clock" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                <span>Menunggu pemindaian QR. Status otomatis berubah menjadi <strong>LUNAS</strong> setelah dipindai.</span>
            </div>

            <div id="qrSuccessStatus" class="hidden rounded-lg p-4 mb-4 badge-paid">
                <div class="flex items-center justify-center gap-2 font-extrabold text-sm mb-1">
                    <i data-lucide="check-circle-2" aria-hidden="true" class="w-5 h-5"></i>
                    <span>PEMBAYARAN TERVERIFIKASI</span>
                </div>
                <p class="text-xs font-normal">Status tagihan telah diperbarui menjadi <strong>LUNAS</strong>.</p>
            </div>

            <div class="text-left bg-slate-50 border border-slate-200 rounded-lg p-3 text-[11px] text-slate-700 mb-4">
                <p class="font-bold text-slate-900 mb-1">Tautan Verifikasi QR:</p>
                <a id="qrDirectLink" href="#" target="_blank" rel="noopener" class="block font-semibold break-all underline max-h-12 overflow-auto" style="color: var(--raksana-blue);"></a>
            </div>

            <div class="flex gap-2">
                <button type="button" onclick="simulateDirectScan()" id="btnSimScan" class="btn-paid flex-1 py-2.5 px-4 text-xs">Simulasi Hasil Scan (1-Klik)</button>
                <button type="button" onclick="closeQrPayModal()" class="btn-secondary px-4 py-2.5 text-xs">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL GANTI KATA SANDI -->
<div id="passwordModal" role="dialog" aria-modal="true" aria-labelledby="passwordModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="passwordModalTitle" class="font-extrabold text-sm flex items-center gap-2">
                <i data-lucide="key-round" aria-hidden="true" class="w-4 h-4" style="color: var(--raksana-gold);"></i>
                <span>Ganti Kata Sandi Akun</span>
            </h3>
            <button type="button" onclick="closePasswordModal()" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="changePasswordForm" class="p-6 space-y-4">
            <div>
                <label for="oldPassInput" class="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Lama</label>
                <input id="oldPassInput" type="password" name="old_password" required class="form-control text-xs font-semibold">
            </div>
            <div>
                <label for="newPassInput" class="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Baru (Minimal 6 karakter)</label>
                <input id="newPassInput" type="password" name="new_password" required minlength="6" class="form-control text-xs font-semibold">
            </div>
            <div>
                <label for="confPassInput" class="block text-xs font-bold text-slate-700 mb-1">Konfirmasi Kata Sandi Baru</label>
                <input id="confPassInput" type="password" name="confirm_password" required minlength="6" class="form-control text-xs font-semibold">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closePasswordModal()" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Kata Sandi</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL KUITANSI RESMI PEMBAYARAN SPP SMKS RAKSANA 1 MEDAN -->
<div id="receiptModal" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-lg w-full overflow-hidden">
        <div id="receiptPrintArea" class="p-6 sm:p-7 bg-white">
            <div class="flex items-start justify-between gap-3 border-b-2 border-slate-900 pb-4 mb-5">
                <div class="flex items-center gap-3">
                    <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="Lambang Resmi SMKS Raksana 1 Medan" width="52" height="52" class="w-13 h-13 object-contain shrink-0">
                    <div>
                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-700"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?></p>
                        <h3 id="receiptModalTitle" class="font-extrabold text-base text-slate-900 leading-tight"><?= htmlspecialchars(SCHOOL_NAME) ?></h3>
                        <p class="text-[11px] text-slate-600 mt-0.5"><?= htmlspecialchars(SCHOOL_ADDRESS_SHORT) ?></p>
                        <p class="text-[11px] text-slate-600">Telp. <?= htmlspecialchars(SCHOOL_PHONE) ?> • NPSN <?= htmlspecialchars(SCHOOL_NPSN) ?></p>
                    </div>
                </div>
                <span class="px-2.5 py-1 badge-paid text-xs shrink-0">BUKTI LUNAS</span>
            </div>
            <div id="receiptBody" class="space-y-2.5 text-xs"></div>
            <div class="mt-5 pt-3 border-t border-slate-200 flex items-center justify-between text-[11px] text-slate-600">
                <span>Dokumen sah pembayaran SPP elektronik</span>
                <span class="font-bold text-slate-800">Tata Usaha <?= htmlspecialchars(SCHOOL_SHORT_NAME) ?></span>
            </div>
        </div>
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex justify-end gap-2 no-print">
            <button type="button" onclick="window.print()" class="btn-primary px-4 py-2 text-xs inline-flex items-center gap-1.5">
                <i data-lucide="printer" aria-hidden="true" class="w-4 h-4"></i>
                <span>Cetak / Simpan PDF</span>
            </button>
            <button type="button" onclick="closeModal('receiptModal')" class="btn-secondary px-4 py-2 text-xs">Tutup</button>
        </div>
    </div>
</div>

<!-- MODAL BUAT TAGIHAN BARU (1, 6, 12 BULAN) -->
<div id="createBillModal" role="dialog" aria-modal="true" aria-labelledby="createBillModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="createBillModalTitle" class="font-extrabold text-sm">Terbitkan Tagihan SPP Baru</h3>
            <button type="button" onclick="closeModal('createBillModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="createBillForm" class="p-6 space-y-4">
            <div>
                <label for="billTargetSelect" class="block text-xs font-bold text-slate-700 mb-1">Target Penerima Tagihan</label>
                <select id="billTargetSelect" name="target" class="form-control text-xs font-semibold">
                    <option value="all">Seluruh Siswa Aktif <?= htmlspecialchars(SCHOOL_SHORT_NAME) ?> (Sesuai Tarif Kelas)</option>
                    <?php foreach ($allKelasList as $k): ?>
                        <option value="kelas:<?= (int)$k['id_kelas'] ?>">Kelas <?= htmlspecialchars($k['nama_kelas']) ?> (<?= htmlspecialchars(resolveMajorCode($k['jurusan']) ?? 'SMK') ?>) • Siswa Aktif</option>
                    <?php endforeach; ?>
                    <?php foreach ($allSiswaList as $s): ?>
                        <option value="<?= (int)$s['id_siswa'] ?>"><?= htmlspecialchars($s['nis'] . ' - ' . $s['nama_lengkap'] . ' (' . $s['nama_kelas'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <fieldset>
                <legend class="text-xs font-bold text-slate-700 mb-2">Durasi Penerbitan Tagihan</legend>
                <div class="grid grid-cols-3 gap-2">
                    <?php foreach ([1, 6, 12] as $n): ?>
                        <label class="min-h-[44px] flex items-center justify-center gap-2 rounded-lg border border-slate-300 p-2.5 text-xs font-bold has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50">
                            <input type="radio" name="durasi" value="<?= $n ?>" <?= $n === 1 ? 'checked' : '' ?>>
                            <span><?= $n ?> Bulan</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div>
                <label for="billDueDate" class="block text-xs font-bold text-slate-700 mb-1">Tanggal Jatuh Tempo Pertama</label>
                <input id="billDueDate" type="date" name="jatuh_tempo" value="<?= date('Y-m-10') ?>" required class="form-control text-xs font-semibold tabular-nums">
            </div>
            <div class="p-3 rounded-lg text-xs border" style="background-color: var(--raksana-blue-soft); border-color: var(--raksana-blue-border); color: var(--raksana-navy);">
                <strong id="billRange" aria-live="polite"></strong>
                <p class="mt-1 font-normal text-slate-700">Satu tagihan per bulan sesuai tarif SPP pokok &amp; biaya praktikum kelas. Periode bulan yang sudah ada otomatis dilewati.</p>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('createBillModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Terbitkan Tagihan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL PENGINGAT WALI KELAS -->
<div id="reminderModal" role="dialog" aria-modal="true" aria-labelledby="reminderModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="reminderModalTitle" class="font-extrabold text-sm">Kirim Pengingat Tagihan SPP</h3>
            <button type="button" onclick="closeModal('reminderModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="reminderForm" class="p-6 space-y-4">
            <input type="hidden" name="id_siswa" id="remIdSiswa">
            <div>
                <label for="remTargetName" class="block text-xs font-bold text-slate-700 mb-1">Siswa &amp; Orang Tua Penerima</label>
                <input type="text" id="remTargetName" readonly class="form-control text-xs font-bold">
            </div>
            <div>
                <label for="remMessage" class="block text-xs font-bold text-slate-700 mb-1">Isi Pesan Pengingat *</label>
                <textarea name="pesan" id="remMessage" rows="4" required class="form-control text-xs font-medium"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('reminderModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-warn min-h-[44px] px-5 py-2 text-xs">Kirim Notifikasi</button>
            </div>
        </form>
    </div>
</div>

<script>
    const BASE_URL = <?= json_encode($baseUrl) ?>;

    window.addEventListener('DOMContentLoaded', () => {
        if (window.lucide) lucide.createIcons();
    });

    function showToast(message, type = 'success') {
        const box = document.getElementById('toastBanner');
        box.className = 'fixed top-4 right-4 z-[70] max-w-sm px-4 py-3 rounded-xl border text-xs font-bold shadow-lg ';
        box.classList.add(type === 'error' ? 'badge-unpaid' : 'badge-paid');
        box.textContent = message;
        clearTimeout(window.__toastTimer);
        window.__toastTimer = setTimeout(() => box.classList.add('hidden'), 4000);
    }

    function openModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.remove('hidden');
    }

    function closeModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.add('hidden');
    }

    function openSidebar() {
        document.getElementById('sidebar').classList.remove('-translate-x-full');
        document.getElementById('sidebarOverlay').classList.remove('hidden');
        document.getElementById('mobileMenuBtn').setAttribute('aria-expanded', 'true');
    }

    function closeSidebar() {
        document.getElementById('sidebar').classList.add('-translate-x-full');
        document.getElementById('sidebarOverlay').classList.add('hidden');
        document.getElementById('mobileMenuBtn').setAttribute('aria-expanded', 'false');
    }

    function toggleProfileDropdown() {
        const dd = document.getElementById('profileDropdown');
        const btn = document.getElementById('profileMenuBtn');
        const willOpen = dd.classList.contains('hidden');
        dd.classList.toggle('hidden');
        btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    }

    function closeProfileDropdown() {
        document.getElementById('profileDropdown').classList.add('hidden');
        document.getElementById('profileMenuBtn').setAttribute('aria-expanded', 'false');
    }

    // Tutup dropdown saat klik di luar dan tutup modal/drawer dengan tombol Escape
    document.addEventListener('click', (e) => {
        const dd = document.getElementById('profileDropdown');
        const btn = document.getElementById('profileMenuBtn');
        if (dd && !dd.classList.contains('hidden') && !dd.contains(e.target) && !btn.contains(e.target)) {
            closeProfileDropdown();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeProfileDropdown();
            closeSidebar();
            closeQrPayModal();
            document.querySelectorAll('.app-modal').forEach(m => m.classList.add('hidden'));
        }
    });

    function switchTab(tabName) {
        document.querySelectorAll('.tab-section').forEach(el => el.classList.add('hidden'));
        const target = document.getElementById('tab-' + tabName);
        if (target) target.classList.remove('hidden');

        document.querySelectorAll('.nav-item').forEach(btn => btn.classList.remove('is-active'));
        const activeBtn = document.getElementById('nav-' + tabName);
        if (activeBtn) activeBtn.classList.add('is-active');

        const titles = {
            dashboard: 'Beranda Portal',
            kelola_akun: 'Kelola Akun & Hak Akses Pengguna',
            kelola_info: 'Master Kelas, Kompetensi Keahlian, Tarif & Pengumuman',
            spp: 'Pembayaran & Administrasi SPP',
            akademik: 'Akademik & Presensi Siswa',
            pengumuman: 'Papan Pengumuman Resmi',
            profil: 'Profil & Keamanan Akun'
        };
        document.getElementById('pageTitle').textContent = titles[tabName] || 'Portal SMKS Raksana 1 Medan';
        closeSidebar();
    }

    async function postApi(url, formData) {
        try {
            const res = await fetch(url, { method: 'POST', body: formData });
            return await res.json();
        } catch (err) {
            return { status: false, message: 'Gagal terhubung ke server aplikasi. Periksa koneksi localhost.' };
        }
    }

    // ==================== SUPER ADMIN FUNCTIONS ====================
    function openNewAccountModal() {
        openModal('newAccountModal');
        toggleRoleFields();
    }

    function toggleRoleFields() {
        const r = document.getElementById('roleBaruSelect').value;
        const lbl = document.getElementById('nomorIndukLabel');
        const kelasBox = document.getElementById('kelasFieldBox');
        const nisnBox = document.getElementById('nisnBox');
        const siswaBox = document.getElementById('siswaOrtuFields');
        const pegBox = document.getElementById('pegawaiFields');

        if (r === 'siswa_ortu') {
            lbl.textContent = 'Nomor Induk Siswa (NIS) *';
            kelasBox.classList.remove('hidden');
            nisnBox.classList.remove('hidden');
            siswaBox.classList.remove('hidden');
            pegBox.classList.add('hidden');
        } else if (r === 'wali_kelas') {
            lbl.textContent = 'NIP Guru Wali Kelas *';
            kelasBox.classList.remove('hidden');
            nisnBox.classList.add('hidden');
            siswaBox.classList.add('hidden');
            pegBox.classList.remove('hidden');
        } else {
            lbl.textContent = 'NIP Staf Tata Usaha *';
            kelasBox.classList.add('hidden');
            siswaBox.classList.add('hidden');
            pegBox.classList.remove('hidden');
        }
    }

    const newAccountForm = document.getElementById('newAccountForm');
    if (newAccountForm) {
        newAccountForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'create_account');
            const json = await postApi('api/admin_master.php', fd);
            showToast(json.message, json.status ? 'success' : 'error');
            if (json.status) setTimeout(() => location.reload(), 600);
        });
    }

    function openEditAccountModal(data) {
        document.getElementById('editAccIdUser').value = data.id_user;
        document.getElementById('editAccNomorInduk').value = data.nomor_induk;
        document.getElementById('editAccNamaAkun').value = data.nama_akun;
        document.getElementById('editAccStatus').value = data.status_aktif;
        openModal('editAccountModal');
    }

    const editAccountForm = document.getElementById('editAccountForm');
    if (editAccountForm) {
        editAccountForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'update_account_meta');
            const json = await postApi('api/admin_master.php', fd);
            showToast(json.message, json.status ? 'success' : 'error');
            if (json.status) setTimeout(() => location.reload(), 600);
        });
    }

    async function adminResetPassword(idUser, nama) {
        if (!confirm(`Reset kata sandi akun "${nama}" menjadi default (123456)?`)) return;
        const fd = new FormData();
        fd.append('action', 'reset_password');
        fd.append('id_user', idUser);
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
    }

    async function adminDeleteAccount(idUser, nama) {
        if (!confirm(`Hapus permanen akun "${nama}" beserta data terkait?`)) return;
        const fd = new FormData();
        fd.append('action', 'delete_account');
        fd.append('id_user', idUser);
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    }

    function filterUserTable() {
        const q = document.getElementById('userSearchInput').value.toLowerCase();
        const r = document.getElementById('userRoleFilter').value;
        const s = document.getElementById('userStatusFilter').value;
        let visible = 0;
        document.querySelectorAll('.user-row').forEach(tr => {
            const matchQ = tr.dataset.search.includes(q);
            const matchR = !r || tr.dataset.role === r;
            const matchS = s === '' || tr.dataset.status === s;
            const show = matchQ && matchR && matchS;
            tr.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        const emptyRow = document.getElementById('userEmptyRow');
        if (emptyRow) emptyRow.classList.toggle('hidden', visible > 0);
    }

    const newAnnouncementForm = document.getElementById('newAnnouncementForm');
    if (newAnnouncementForm) {
        newAnnouncementForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'create_announcement');
            const json = await postApi('api/admin_master.php', fd);
            showToast(json.message, json.status ? 'success' : 'error');
            if (json.status) setTimeout(() => location.reload(), 600);
        });
    }

    async function deleteAnnouncement(id) {
        if (!confirm('Hapus pengumuman ini?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_announcement');
        fd.append('id_pengumuman', id);
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    }

    function suggestKelasName() {
        const idVal = Number(document.getElementById('klIdKelas').value);
        const input = document.getElementById('klNamaKelas');
        if (idVal > 0 || input.dataset.manual === '1') return;
        const tingkat = document.getElementById('klTingkat').value;
        const sel = document.getElementById('klJurusan');
        const code = sel.options[sel.selectedIndex]?.dataset.code || 'TKJ';
        input.value = `${tingkat} ${code} 1`;
    }

    function updateKelasTotalPreview() {
        const spp = Number(document.getElementById('klSppPokok').value || 0);
        const prak = Number(document.getElementById('klPraktikum').value || 0);
        document.getElementById('klTotalPreview').textContent = 'Rp ' + (spp + prak).toLocaleString('id-ID');
    }

    function openKelasModal(kl = null) {
        const inputNama = document.getElementById('klNamaKelas');
        const selJurusan = document.getElementById('klJurusan');
        if (kl) {
            document.getElementById('klIdKelas').value = kl.id_kelas;
            document.getElementById('klTingkat').value = kl.tingkat;
            inputNama.value = kl.nama_kelas;
            inputNama.dataset.manual = '1';
            // Cocokkan opsi jurusan berdasarkan kode atau label
            let matched = false;
            const upperJur = String(kl.jurusan || '').toUpperCase();
            for (const opt of selJurusan.options) {
                if (opt.value === kl.jurusan || upperJur.includes('(' + opt.dataset.code + ')') || upperJur.includes(opt.dataset.code)) {
                    selJurusan.value = opt.value;
                    matched = true;
                    break;
                }
            }
            if (!matched) selJurusan.selectedIndex = 0;
            document.getElementById('klSppPokok').value = Number(kl.nominal_spp_pokok);
            document.getElementById('klPraktikum').value = Number(kl.nominal_praktikum);
        } else {
            document.getElementById('klIdKelas').value = 0;
            document.getElementById('klTingkat').value = 'X';
            selJurusan.selectedIndex = 0;
            inputNama.dataset.manual = '0';
            document.getElementById('klSppPokok').value = 405000;
            document.getElementById('klPraktikum').value = 125000;
            suggestKelasName();
        }
        updateKelasTotalPreview();
        openModal('kelasModal');
    }

    const kelasForm = document.getElementById('kelasForm');
    if (kelasForm) {
        kelasForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_kelas');
            const json = await postApi('api/admin_master.php', fd);
            showToast(json.message, json.status ? 'success' : 'error');
            if (json.status) setTimeout(() => location.reload(), 600);
        });
    }

    // ==================== PEMBAYARAN MULTI-BULAN & QR REAL-TIME ====================
    let qrPollingTimer = null;
    let activeQrBill = null;

    const choices = [...document.querySelectorAll('.billChoice')];
    function selectBills(checked) {
        choices.forEach(box => box.checked = checked);
        updateBills();
    }
    function updateBills() {
        const selected = choices.filter(box => box.checked);
        const total = selected.reduce((sum, box) => sum + Number(box.dataset.total), 0);
        const all = document.getElementById('allBills');
        if (all) {
            all.checked = choices.length > 0 && selected.length === choices.length;
            all.indeterminate = selected.length > 0 && !all.checked;
        }
        const summary = document.getElementById('billSummary');
        if (summary) {
            summary.textContent = selected.length > 24
                ? 'Pilih maksimal 24 bulan per transaksi QR'
                : selected.length + ' bulan • Rp ' + total.toLocaleString('id-ID');
        }
        const payBtn = document.getElementById('payBills');
        if (payBtn) payBtn.disabled = !selected.length || selected.length > 24;
        return { selected, total };
    }
    function paySelected() {
        const { selected, total } = updateBills();
        if (!selected.length || selected.length > 24) return;
        openQrPayModal({
            id_tagihan: selected.map(box => box.value).join(','),
            qr_token: selected.map(box => box.dataset.token).join(','),
            bulan: selected.map(box => box.dataset.month).join(', '),
            total_tagihan: total
        });
    }

    function openQrPayModal(tagihan) {
        activeQrBill = tagihan;
        document.getElementById('qrPeriodLabel').textContent = 'SPP PERIODE ' + String(tagihan.bulan).toUpperCase();
        document.getElementById('qrAmountLabel').textContent = 'Rp ' + Number(tagihan.total_tagihan).toLocaleString('id-ID');
        document.getElementById('qrWaitingStatus').classList.remove('hidden');
        document.getElementById('qrSuccessStatus').classList.add('hidden');
        const simBtn = document.getElementById('btnSimScan');
        simBtn.classList.remove('hidden');
        simBtn.disabled = false;

        const scanUrl = BASE_URL + '/scan_pay.php?token=' + encodeURIComponent(tagihan.qr_token);
        const directLink = document.getElementById('qrDirectLink');
        directLink.href = scanUrl;
        directLink.textContent = scanUrl;

        const qrBox = document.getElementById('qrcodeContainer');
        qrBox.innerHTML = '';
        if (window.QRCode) {
            new QRCode(qrBox, { text: scanUrl, width: 260, height: 260, colorDark: "#0D153C", colorLight: "#ffffff", correctLevel: QRCode.CorrectLevel.M });
        }
        openModal('qrPayModal');

        if (qrPollingTimer) clearInterval(qrPollingTimer);
        qrPollingTimer = setInterval(async () => {
            try {
                const res = await fetch('api/spp_actions.php?action=check_qr_status&id_tagihan=' + encodeURIComponent(tagihan.id_tagihan));
                const json = await res.json();
                if (activeQrBill !== tagihan) return;
                if (json.status && json.data.status_bayar === 'Sebagian') {
                    closeQrPayModal();
                    showToast('Sebagian tagihan sudah lunas. Memuat ulang daftar tagihan...', 'error');
                    setTimeout(() => location.reload(), 900);
                    return;
                }
                if (json.status && json.data.status_bayar === 'Lunas') {
                    clearInterval(qrPollingTimer);
                    document.getElementById('qrWaitingStatus').classList.add('hidden');
                    document.getElementById('qrSuccessStatus').classList.remove('hidden');
                    simBtn.classList.add('hidden');
                    if (window.lucide) lucide.createIcons();
                    setTimeout(() => location.reload(), 1400);
                }
            } catch (e) {}
        }, 2000);
    }

    function closeQrPayModal() {
        activeQrBill = null;
        if (qrPollingTimer) clearInterval(qrPollingTimer);
        closeModal('qrPayModal');
    }

    async function simulateDirectScan() {
        if (!activeQrBill) return;
        const simBtn = document.getElementById('btnSimScan');
        simBtn.disabled = true;
        const scanUrl = BASE_URL + '/scan_pay.php?token=' + encodeURIComponent(activeQrBill.qr_token);
        try {
            const response = await fetch(scanUrl);
            if (!response.ok) {
                closeQrPayModal();
                showToast('Simulasi gagal. Muat ulang halaman dan pilih kembali tagihan.', 'error');
            }
        } catch (err) {
            simBtn.disabled = false;
            showToast('Gagal menghubungi layanan verifikasi QR.', 'error');
        }
    }

    // ==================== GANTI KATA SANDI, FOTO & PROFIL ====================
    function openPasswordModal() { openModal('passwordModal'); }
    function closePasswordModal() { closeModal('passwordModal'); }

    document.getElementById('changePasswordForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        fd.append('action', 'change_password');
        const json = await postApi('api/profile.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) { e.target.reset(); closePasswordModal(); }
    });

    const uploadPhotoForm = document.getElementById('uploadPhotoForm');
    if (uploadPhotoForm) {
        uploadPhotoForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'upload_photo');
            const json = await postApi('api/profile.php', fd);
            showToast(json.message, json.status ? 'success' : 'error');
            if (json.status) setTimeout(() => location.reload(), 600);
        });
    }

    const updateContactForm = document.getElementById('updateContactForm');
    if (updateContactForm) {
        updateContactForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'update_contact');
            const json = await postApi('api/profile.php', fd);
            showToast(json.message, json.status ? 'success' : 'error');
            if (json.status) setTimeout(() => location.reload(), 600);
        });
    }

    // ==================== KUITANSI, ADMIN TU & WALI KELAS ====================
    function escapeHtml(val) {
        const div = document.createElement('div');
        div.textContent = val ?? '';
        return div.innerHTML;
    }

    async function openReceiptModal(idTagihan) {
        try {
            const res = await fetch('api/spp_actions.php?action=get_receipt&id_tagihan=' + encodeURIComponent(idTagihan));
            const json = await res.json();
            if (!json.status) {
                showToast(json.message, 'error');
                return;
            }
            const d = json.data;
            document.getElementById('receiptBody').innerHTML = `
                <div class="flex justify-between gap-3"><span class="text-slate-600">No. Kuitansi</span><span class="font-bold text-slate-900 tabular-nums">${escapeHtml(d.no_kuitansi)}</span></div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">Kode Tagihan</span><span class="font-bold text-slate-900 tabular-nums">${escapeHtml(d.kode_tagihan)}</span></div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">Nama Siswa</span><span class="font-bold text-slate-900 text-right">${escapeHtml(d.nama_lengkap)}</span></div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">NIS / NISN</span><span class="font-semibold text-slate-800 tabular-nums">${escapeHtml(d.nis)} / ${escapeHtml(d.nisn)}</span></div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">Kelas &amp; Kompetensi</span><span class="font-semibold text-slate-800 text-right">${escapeHtml(d.nama_kelas)} • ${escapeHtml(d.jurusan)}</span></div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">Periode SPP</span><span class="font-bold text-slate-900">${escapeHtml(d.bulan)} (TA ${escapeHtml(d.tahun_ajaran)})</span></div>
                <div class="border-t border-dashed border-slate-300 pt-2.5 mt-2.5 space-y-1.5">
                    <div class="flex justify-between gap-3"><span class="text-slate-600">SPP Pokok</span><span class="font-semibold text-slate-800 tabular-nums">Rp ${Number(d.nominal_spp).toLocaleString('id-ID')}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-slate-600">Biaya Praktikum Kejuruan</span><span class="font-semibold text-slate-800 tabular-nums">Rp ${Number(d.nominal_praktikum).toLocaleString('id-ID')}</span></div>
                </div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">Metode Pembayaran</span><span class="font-semibold text-slate-800 text-right">${escapeHtml(d.metode_bayar)}</span></div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">Waktu Verifikasi</span><span class="font-semibold text-slate-800 tabular-nums">${escapeHtml(d.tanggal_bayar)}</span></div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">Verifikator</span><span class="font-semibold text-slate-800 text-right">${escapeHtml(d.verifikator)}</span></div>
                <div class="border-t-2 border-slate-900 pt-3 mt-3 flex justify-between items-center">
                    <span class="font-extrabold text-slate-900">TOTAL DIBAYAR</span>
                    <span class="text-lg font-extrabold tabular-nums" style="color: var(--status-paid-text);">Rp ${Number(d.jumlah_bayar).toLocaleString('id-ID')}</span>
                </div>
            `;
            openModal('receiptModal');
        } catch (err) {
            showToast('Gagal memuat rincian kuitansi pembayaran.', 'error');
        }
    }

    const createBillForm = document.getElementById('createBillForm');
    function openBilling(target) {
        if (!createBillForm) return;
        createBillForm.reset();
        createBillForm.elements.target.value = target;
        previewPeriod();
        openModal('createBillModal');
    }
    function previewPeriod() {
        if (!createBillForm) return;
        const fields = createBillForm.elements;
        const start = fields.jatuh_tempo.valueAsDate;
        const label = document.getElementById('billRange');
        if (!start) { label.textContent = ''; return; }
        const months = Number(fields.durasi.value);
        const end = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + months - 1, 1));
        const format = d => d.toLocaleDateString('id-ID', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        label.textContent = 'Periode Tagihan: ' + format(start) + (months > 1 ? ' s.d. ' + format(end) : '');
    }
    if (createBillForm) {
        createBillForm.addEventListener('input', previewPeriod);
        createBillForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'create_bill');
            const json = await postApi('api/spp_actions.php', fd);
            showToast(json.message, json.status ? 'success' : 'error');
            if (json.status) setTimeout(() => location.reload(), 700);
        });
    }

    async function adminConfirmPaid(idTagihan) {
        if (!confirm('Konfirmasi bahwa pembayaran SPP siswa ini telah diterima di loket Tata Usaha SMKS Raksana 1 Medan?')) return;
        const fd = new FormData();
        fd.append('action', 'confirm_payment');
        fd.append('id_tagihan', idTagihan);
        fd.append('metode_bayar', 'Tunai Loket TU');
        const json = await postApi('api/spp_actions.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    }

    function filterAdminTable() {
        const q = document.getElementById('adminSearch').value.toLowerCase();
        const j = document.getElementById('adminFilterJurusan').value;
        const s = document.getElementById('adminFilterStatus').value;
        let visible = 0;
        document.querySelectorAll('.admin-row').forEach(tr => {
            const matchQ = tr.dataset.search.includes(q);
            const matchJ = !j || tr.dataset.jurusan === j;
            const matchS = !s || tr.dataset.status === s;
            const show = matchQ && matchJ && matchS;
            tr.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        const emptyRow = document.getElementById('adminEmptyRow');
        if (emptyRow) emptyRow.classList.toggle('hidden', visible > 0);
    }

    function openReminderModal(idSiswa, namaSiswa, nominal) {
        document.getElementById('remIdSiswa').value = idSiswa;
        document.getElementById('remTargetName').value = namaSiswa;
        document.getElementById('remMessage').value = `Yth. Bapak/Ibu Orang Tua/Wali dari ${namaSiswa}, kami menginformasikan terdapat tagihan SPP di SMKS Raksana 1 Medan sebesar ${nominal} yang belum terselesaikan. Mohon melakukan pembayaran melalui Portal SPP atau Loket Tata Usaha. Terima kasih.`;
        openModal('reminderModal');
    }

    const reminderForm = document.getElementById('reminderForm');
    if (reminderForm) {
        reminderForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'send_reminder');
            const json = await postApi('api/spp_actions.php', fd);
            showToast(json.message, json.status ? 'success' : 'error');
            if (json.status) closeModal('reminderModal');
        });
    }
</script>
</body>
</html>
