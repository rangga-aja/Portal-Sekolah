<?php
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php");
    exit;
}

$id_user = (int)$_SESSION['id_user'];
$role = (string)($_SESSION['role'] ?? '');
$csrfToken = getCsrfToken();

$uStmt = $conn->prepare("SELECT * FROM users WHERE id_user = ?");
$uStmt->bind_param("i", $id_user);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// Sinkronkan role dari DB jika baru dimigrasikan dari wali_kelas -> guru
$role = (string)$user['role'];
$_SESSION['role'] = $role;

$activePeriod = getActivePeriod($conn);
$idSemAktif = (int)$activePeriod['id_semester'];
$fotoUrl = !empty($user['foto_profil']) ? 'uploads/profiles/' . htmlspecialchars($user['foto_profil']) : '';
$namaAkun = $user['nama_akun'];

$profil = [];
$roleLabel = '';
$displayName = '';
$subLabel = '';
$siswaMajorCode = 'TKJ';

// Konteks khusus Guru
$guru = null;
$waliKelasAktif = null;
$guruPenugasanList = [];
$guruJadwalHariIni = [];
$guruStats = ['jml_kelas' => 0, 'jml_siswa' => 0, 'jml_mapel' => 0, 'belum_dinilai' => 0, 'persen_hadir' => 0];
$unreadNotifCount = 0;

$nfCntStmt = $conn->prepare("SELECT COUNT(*) AS n FROM notifikasi WHERE id_user_tujuan = ? AND dibaca = 0");
$nfCntStmt->bind_param("i", $id_user);
$nfCntStmt->execute();
$unreadNotifCount = (int)$nfCntStmt->get_result()->fetch_assoc()['n'];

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
} elseif ($role === 'guru') {
    $guru = getGuruByUser($conn, $id_user) ?: [];
    $profil = $guru;
    $displayName = $guru['nama_lengkap'] ?? $namaAkun;
    if (!empty($guru['id_guru'])) {
        $idGuru = (int)$guru['id_guru'];
        $waliKelasAktif = getActiveWaliKelas($conn, $idGuru, $idSemAktif);

        $pgStmt = $conn->prepare("
            SELECT pg.*, k.nama_kelas, k.jurusan, k.tingkat, m.kode_mapel, m.nama_mapel, m.kkm,
                   (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = pg.id_kelas) AS jumlah_siswa
            FROM penugasan_guru pg
            JOIN kelas k ON k.id_kelas = pg.id_kelas
            JOIN mata_pelajaran m ON m.id_mapel = pg.id_mapel
            WHERE pg.id_guru = ? AND pg.id_semester = ? AND pg.status_aktif = 1
            ORDER BY k.nama_kelas ASC, m.nama_mapel ASC
        ");
        $pgStmt->bind_param("ii", $idGuru, $idSemAktif);
        $pgStmt->execute();
        $guruPenugasanList = $pgStmt->get_result()->fetch_all(MYSQLI_ASSOC);

        // Statistik real dari database
        $kelasIds = array_values(array_unique(array_column($guruPenugasanList, 'id_kelas')));
        $mapelIds = array_values(array_unique(array_column($guruPenugasanList, 'id_mapel')));
        $guruStats['jml_kelas'] = count($kelasIds);
        $guruStats['jml_mapel'] = count($mapelIds);
        if (count($kelasIds) > 0) {
            $inK = implode(',', array_map('intval', $kelasIds));
            $guruStats['jml_siswa'] = (int)$conn->query("SELECT COUNT(*) AS n FROM siswa WHERE id_kelas IN ($inK)")->fetch_assoc()['n'];
        }
        $bdStmt = $conn->prepare("SELECT COUNT(*) AS n FROM pengumpulan_tugas pt JOIN tugas t ON t.id_tugas = pt.id_tugas WHERE t.id_guru = ? AND pt.status_nilai = 'Belum Dinilai'");
        $bdStmt->bind_param("i", $idGuru);
        $bdStmt->execute();
        $guruStats['belum_dinilai'] = (int)$bdStmt->get_result()->fetch_assoc()['n'];

        $abStmt = $conn->prepare("SELECT COUNT(*) AS tot, SUM(da.status IN ('H','T')) AS hadir FROM detail_absensi da JOIN sesi_absensi sa ON sa.id_sesi = da.id_sesi WHERE sa.id_guru = ? AND sa.id_semester = ?");
        $abStmt->bind_param("ii", $idGuru, $idSemAktif);
        $abStmt->execute();
        $abRow = $abStmt->get_result()->fetch_assoc();
        $guruStats['persen_hadir'] = ((int)$abRow['tot'] > 0) ? round(((int)$abRow['hadir'] / (int)$abRow['tot']) * 100, 1) : 0;

        // Jadwal mengajar hari ini
        $dayMap = ['Mon' => 'Senin', 'Tue' => 'Selasa', 'Wed' => 'Rabu', 'Thu' => 'Kamis', 'Fri' => 'Jumat', 'Sat' => 'Sabtu', 'Sun' => 'Minggu'];
        $hariIni = $dayMap[date('D')] ?? 'Senin';
        $jhStmt = $conn->prepare("SELECT j.*, k.nama_kelas, m.nama_mapel FROM jadwal_pelajaran j JOIN kelas k ON k.id_kelas=j.id_kelas JOIN mata_pelajaran m ON m.id_mapel=j.id_mapel WHERE j.id_guru=? AND j.id_semester=? AND j.hari=? AND j.status_aktif=1 ORDER BY j.jam_mulai ASC");
        $jhStmt->bind_param("iis", $idGuru, $idSemAktif, $hariIni);
        $jhStmt->execute();
        $guruJadwalHariIni = $jhStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    $roleLabel = $waliKelasAktif ? ('Guru • Wali Kelas ' . $waliKelasAktif['nama_kelas']) : 'Guru Mata Pelajaran';
    $subLabel = 'NIP: ' . ($guru['nip'] ?? $user['nomor_induk']) . ' • ' . $namaAkun;
} elseif ($role === 'siswa_ortu') {
    $q = $conn->prepare("SELECT s.*, k.tingkat, k.jurusan, k.nama_kelas, k.nominal_spp_pokok, k.nominal_praktikum,
                         g.nama_lengkap AS nama_wali, g.nip AS nip_wali, g.no_hp AS hp_wali
                         FROM siswa s
                         JOIN kelas k ON s.id_kelas = k.id_kelas
                         LEFT JOIN penugasan_wali_kelas pwk ON pwk.id_kelas = k.id_kelas AND pwk.id_semester = ? AND pwk.status_aktif = 1
                         LEFT JOIN guru g ON g.id_guru = pwk.id_guru
                         WHERE s.id_user = ?");
    $q->bind_param("ii", $idSemAktif, $id_user);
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
$allTagihanAdmin = [];
$allSiswaList = [];
$allUsersList = [];
$unpaidCount = 0;
$siswaUpcomingTugas = 0;

$allKelasList = $conn->query("SELECT * FROM kelas ORDER BY FIELD(tingkat, 'X', 'XI', 'XII'), nama_kelas ASC")->fetch_all(MYSQLI_ASSOC);
$pengumumanList = $conn->query("SELECT * FROM pengumuman ORDER BY tanggal_posting DESC, id_pengumuman DESC")->fetch_all(MYSQLI_ASSOC);

if ($role === 'siswa_ortu' && !empty($profil['id_siswa'])) {
    $sid = (int)$profil['id_siswa'];
    $kid = (int)$profil['id_kelas'];
    $tagihanList = $conn->query("SELECT t.*, p.no_kuitansi, p.tanggal_bayar, p.metode_bayar
                                 FROM tagihan_spp t LEFT JOIN pembayaran p ON p.id_tagihan = t.id_tagihan
                                 WHERE t.id_siswa = $sid ORDER BY t.jatuh_tempo DESC, t.id_tagihan DESC")->fetch_all(MYSQLI_ASSOC);
    $notifList = $conn->query("SELECT * FROM notifikasi_pengingat WHERE id_siswa = $sid ORDER BY created_at DESC")->fetch_all(MYSQLI_ASSOC);
    $unpaidCount = count(array_filter($tagihanList, fn($t) => $t['status_bayar'] === 'Belum Lunas'));

    $utStmt = $conn->prepare("SELECT COUNT(*) AS n FROM tugas t LEFT JOIN pengumpulan_tugas pt ON pt.id_tugas=t.id_tugas AND pt.id_siswa=? WHERE t.id_kelas=? AND t.status_aktif=1 AND pt.id_pengumpulan IS NULL");
    $utStmt->bind_param("ii", $sid, $kid);
    $utStmt->execute();
    $siswaUpcomingTugas = (int)$utStmt->get_result()->fetch_assoc()['n'];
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
            COALESCE(sa.nama_lengkap, tu.nama_lengkap, gr.nama_lengkap, sw.nama_lengkap) AS nama_asli,
            COALESCE(
                sa.jabatan,
                tu.jabatan,
                IF(kw.nama_kelas IS NOT NULL, CONCAT('Guru • Wali Kelas ', kw.nama_kelas), CONCAT('Guru • ', COALESCE(gr.bidang_keahlian, 'Pengajar'))),
                CONCAT('Siswa Kelas ', ks.nama_kelas, ' (Ortu: ', sw.nama_ayah, ')')
            ) AS keterangan_unit,
            COALESCE(sa.no_hp, tu.no_hp, gr.no_hp, sw.no_hp_ortu) AS kontak_hp
        FROM users u
        LEFT JOIN super_admin sa ON sa.id_user = u.id_user
        LEFT JOIN admin_tu tu ON tu.id_user = u.id_user
        LEFT JOIN guru gr ON gr.id_user = u.id_user
        LEFT JOIN penugasan_wali_kelas pwk ON pwk.id_guru = gr.id_guru AND pwk.id_semester = $idSemAktif AND pwk.status_aktif = 1
        LEFT JOIN kelas kw ON kw.id_kelas = pwk.id_kelas
        LEFT JOIN siswa sw ON sw.id_user = u.id_user
        LEFT JOIN kelas ks ON ks.id_kelas = sw.id_kelas
        ORDER BY FIELD(u.role, 'super_admin', 'admin_tu', 'guru', 'siswa_ortu'), u.id_user ASC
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
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken) ?>">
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

<div id="toastBanner" role="status" aria-live="polite" class="hidden fixed top-4 right-4 z-[80] max-w-sm px-4 py-3 rounded-xl border text-xs font-bold shadow-lg"></div>

<div class="min-h-screen flex">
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

        <div class="px-5 py-3 surface-navy-card border-x-0 border-t-0">
            <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--raksana-gold);"><?= htmlspecialchars($roleLabel) ?></span>
            <span class="text-xs font-bold text-white block truncate mt-0.5"><?= htmlspecialchars($namaAkun) ?></span>
        </div>

        <!-- NAVIGASI ROLE-BASED -->
        <nav aria-label="Navigasi Utama" class="flex-1 p-3.5 space-y-3 overflow-y-auto">
            <?php if ($role === 'guru'): ?>
                <!-- 1. UTAMA -->
                <div>
                    <button type="button" id="nav-group-btn-utama" onclick="toggleNavGroup('utama')" aria-expanded="true" class="w-full flex items-center justify-between px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 hover:text-white">
                        <span>Utama</span>
                        <i data-lucide="chevron-down" aria-hidden="true" class="w-3.5 h-3.5 nav-group-chevron transition-transform"></i>
                    </button>
                    <div id="nav-group-utama" class="space-y-1 mt-1">
                        <button type="button" onclick="switchTab('dashboard')" id="nav-dashboard" class="nav-item sidebar-nav-btn is-active"><i data-lucide="layout-dashboard" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Dashboard</span></button>
                        <button type="button" onclick="switchTab('guru_jadwal')" id="nav-guru_jadwal" class="nav-item sidebar-nav-btn"><i data-lucide="calendar-days" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Jadwal Mengajar</span></button>
                        <button type="button" onclick="switchTab('pengumuman')" id="nav-pengumuman" class="nav-item sidebar-nav-btn"><i data-lucide="megaphone" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Pengumuman</span></button>
                    </div>
                </div>

                <!-- 2. AKADEMIK -->
                <div>
                    <button type="button" id="nav-group-btn-akademik" onclick="toggleNavGroup('akademik')" aria-expanded="true" class="w-full flex items-center justify-between px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 hover:text-white">
                        <span>Akademik</span>
                        <i data-lucide="chevron-down" aria-hidden="true" class="w-3.5 h-3.5 nav-group-chevron transition-transform"></i>
                    </button>
                    <div id="nav-group-akademik" class="space-y-1 mt-1">
                        <button type="button" onclick="switchTab('guru_kelas')" id="nav-guru_kelas" class="nav-item sidebar-nav-btn"><i data-lucide="school" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Kelas Saya</span></button>
                        <button type="button" onclick="switchTab('guru_absensi')" id="nav-guru_absensi" class="nav-item sidebar-nav-btn"><i data-lucide="clipboard-check" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Absensi Siswa</span></button>
                        <button type="button" onclick="switchTab('guru_nilai')" id="nav-guru_nilai" class="nav-item sidebar-nav-btn"><i data-lucide="award" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Manajemen Nilai</span></button>
                        <button type="button" onclick="switchTab('guru_tugas')" id="nav-guru_tugas" class="nav-item sidebar-nav-btn"><i data-lucide="file-text" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Tugas &amp; Materi</span></button>
                        <button type="button" onclick="switchTab('guru_jurnal')" id="nav-guru_jurnal" class="nav-item sidebar-nav-btn"><i data-lucide="book-open" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Jurnal Mengajar</span></button>
                    </div>
                </div>

                <!-- 3. KELAS BINAAN (HANYA MUNCUL JIKA WALI KELAS AKTIF) -->
                <?php if ($waliKelasAktif): ?>
                <div>
                    <button type="button" id="nav-group-btn-wali" onclick="toggleNavGroup('wali')" aria-expanded="true" class="w-full flex items-center justify-between px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-wider hover:text-white" style="color: var(--raksana-gold);">
                        <span>Kelas Binaan (<?= htmlspecialchars($waliKelasAktif['nama_kelas']) ?>)</span>
                        <i data-lucide="chevron-down" aria-hidden="true" class="w-3.5 h-3.5 nav-group-chevron transition-transform"></i>
                    </button>
                    <div id="nav-group-wali" class="space-y-1 mt-1">
                        <button type="button" onclick="switchTab('wali_siswa')" id="nav-wali_siswa" class="nav-item sidebar-nav-btn"><i data-lucide="users" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Data Siswa</span></button>
                        <button type="button" onclick="switchTab('wali_absensi')" id="nav-wali_absensi" class="nav-item sidebar-nav-btn"><i data-lucide="calendar-check" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Rekap Kehadiran</span></button>
                        <button type="button" onclick="switchTab('wali_nilai')" id="nav-wali_nilai" class="nav-item sidebar-nav-btn"><i data-lucide="bar-chart-3" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Rekap Nilai</span></button>
                        <button type="button" onclick="switchTab('wali_catatan')" id="nav-wali_catatan" class="nav-item sidebar-nav-btn"><i data-lucide="medal" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Catatan &amp; Prestasi</span></button>
                        <button type="button" onclick="switchTab('wali_rapor')" id="nav-wali_rapor" class="nav-item sidebar-nav-btn"><i data-lucide="file-badge" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Rapor Siswa</span></button>
                        <button type="button" onclick="switchTab('wali_spp')" id="nav-wali_spp" class="nav-item sidebar-nav-btn"><i data-lucide="wallet" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Monitoring SPP</span></button>
                        <button type="button" onclick="switchTab('wali_pengingat')" id="nav-wali_pengingat" class="nav-item sidebar-nav-btn"><i data-lucide="send" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Pengingat Orang Tua</span></button>
                    </div>
                </div>
                <?php endif; ?>

                <!-- 4. LAPORAN -->
                <div>
                    <button type="button" id="nav-group-btn-laporan" onclick="toggleNavGroup('laporan')" aria-expanded="false" class="w-full flex items-center justify-between px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 hover:text-white">
                        <span>Laporan</span>
                        <i data-lucide="chevron-down" aria-hidden="true" class="w-3.5 h-3.5 nav-group-chevron transition-transform" style="transform: rotate(-90deg);"></i>
                    </button>
                    <div id="nav-group-laporan" class="hidden space-y-1 mt-1">
                        <button type="button" onclick="switchTab('guru_lap_absensi')" id="nav-guru_lap_absensi" class="nav-item sidebar-nav-btn"><i data-lucide="file-spreadsheet" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Laporan Absensi</span></button>
                        <button type="button" onclick="switchTab('guru_lap_nilai')" id="nav-guru_lap_nilai" class="nav-item sidebar-nav-btn"><i data-lucide="file-bar-chart" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Laporan Nilai</span></button>
                        <button type="button" onclick="switchTab('guru_lap_mengajar')" id="nav-guru_lap_mengajar" class="nav-item sidebar-nav-btn"><i data-lucide="clipboard-list" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Laporan Mengajar</span></button>
                    </div>
                </div>

                <!-- 5. AKUN -->
                <div>
                    <p class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-300">Akun</p>
                    <div class="space-y-1 mt-1">
                        <button type="button" onclick="switchTab('notifikasi')" id="nav-notifikasi" class="nav-item sidebar-nav-btn justify-between">
                            <span class="flex items-center gap-3"><i data-lucide="bell" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Notifikasi</span></span>
                            <?php if ($unreadNotifCount > 0): ?><span class="px-2 py-0.5 text-[10px] font-extrabold rounded tabular-nums" style="background-color: var(--raksana-gold); color: #0F172A;"><?= $unreadNotifCount ?></span><?php endif; ?>
                        </button>
                        <button type="button" onclick="switchTab('profil')" id="nav-profil" class="nav-item sidebar-nav-btn"><i data-lucide="user-cog" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Profil Saya</span></button>
                    </div>
                </div>

            <?php elseif ($role === 'siswa_ortu'): ?>
                <div class="space-y-1">
                    <p class="px-2.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 mb-1">Akademik Siswa</p>
                    <button type="button" onclick="switchTab('dashboard')" id="nav-dashboard" class="nav-item sidebar-nav-btn is-active"><i data-lucide="layout-dashboard" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Dashboard</span></button>
                    <button type="button" onclick="switchTab('siswa_jadwal')" id="nav-siswa_jadwal" class="nav-item sidebar-nav-btn"><i data-lucide="calendar-days" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Jadwal Pelajaran</span></button>
                    <button type="button" onclick="switchTab('siswa_absensi')" id="nav-siswa_absensi" class="nav-item sidebar-nav-btn"><i data-lucide="clipboard-check" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Absensi Saya</span></button>
                    <button type="button" onclick="switchTab('siswa_nilai')" id="nav-siswa_nilai" class="nav-item sidebar-nav-btn"><i data-lucide="award" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Nilai Akademik</span></button>
                    <button type="button" onclick="switchTab('siswa_tugas')" id="nav-siswa_tugas" class="nav-item sidebar-nav-btn justify-between">
                        <span class="flex items-center gap-3"><i data-lucide="file-text" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Tugas &amp; Materi</span></span>
                        <?php if ($siswaUpcomingTugas > 0): ?><span class="px-2 py-0.5 text-[10px] font-extrabold rounded tabular-nums bg-white text-slate-900"><?= $siswaUpcomingTugas ?></span><?php endif; ?>
                    </button>
                    <button type="button" onclick="switchTab('siswa_rapor')" id="nav-siswa_rapor" class="nav-item sidebar-nav-btn"><i data-lucide="file-badge" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Rapor Semester</span></button>
                    <button type="button" onclick="switchTab('siswa_catatan')" id="nav-siswa_catatan" class="nav-item sidebar-nav-btn"><i data-lucide="medal" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Catatan Wali Kelas</span></button>
                </div>
                <div class="space-y-1">
                    <p class="px-2.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 mb-1">Keuangan &amp; Informasi</p>
                    <button type="button" onclick="switchTab('spp')" id="nav-spp" class="nav-item sidebar-nav-btn justify-between">
                        <span class="flex items-center gap-3"><i data-lucide="wallet" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Pembayaran SPP</span></span>
                        <?php if ($unpaidCount > 0): ?><span class="px-2 py-0.5 text-[11px] font-extrabold rounded tabular-nums" style="background-color: var(--raksana-gold); color: #0F172A;"><?= $unpaidCount ?></span><?php endif; ?>
                    </button>
                    <button type="button" onclick="switchTab('pengumuman')" id="nav-pengumuman" class="nav-item sidebar-nav-btn"><i data-lucide="megaphone" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Pengumuman</span></button>
                    <button type="button" onclick="switchTab('notifikasi')" id="nav-notifikasi" class="nav-item sidebar-nav-btn justify-between">
                        <span class="flex items-center gap-3"><i data-lucide="bell" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Notifikasi</span></span>
                        <?php if ($unreadNotifCount > 0): ?><span class="px-2 py-0.5 text-[10px] font-extrabold rounded tabular-nums" style="background-color: var(--raksana-gold); color: #0F172A;"><?= $unreadNotifCount ?></span><?php endif; ?>
                    </button>
                    <button type="button" onclick="switchTab('profil')" id="nav-profil" class="nav-item sidebar-nav-btn"><i data-lucide="user-cog" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Profil</span></button>
                </div>

            <?php elseif ($role === 'super_admin'): ?>
                <div class="space-y-1">
                    <p class="px-2.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 mb-1">Layanan Utama</p>
                    <button type="button" onclick="switchTab('dashboard')" id="nav-dashboard" class="nav-item sidebar-nav-btn is-active"><i data-lucide="layout-dashboard" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Beranda Portal</span></button>
                    <button type="button" onclick="switchTab('kelola_akun')" id="nav-kelola_akun" class="nav-item sidebar-nav-btn"><i data-lucide="users" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Kelola Akun &amp; Hak Akses</span></button>
                    <button type="button" onclick="switchTab('kelola_guru')" id="nav-kelola_guru" class="nav-item sidebar-nav-btn"><i data-lucide="graduation-cap" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Guru, Mapel &amp; Penugasan</span></button>
                    <button type="button" onclick="switchTab('kelola_jadwal')" id="nav-kelola_jadwal" class="nav-item sidebar-nav-btn"><i data-lucide="calendar-days" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Jadwal Pelajaran</span></button>
                    <button type="button" onclick="switchTab('kelola_info')" id="nav-kelola_info" class="nav-item sidebar-nav-btn"><i data-lucide="layers" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Kelas, Tarif &amp; Pengumuman</span></button>
                </div>
                <div class="space-y-1">
                    <p class="px-2.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 mb-1">Informasi &amp; Akun</p>
                    <button type="button" onclick="switchTab('pengumuman')" id="nav-pengumuman" class="nav-item sidebar-nav-btn"><i data-lucide="megaphone" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Papan Pengumuman</span></button>
                    <button type="button" onclick="switchTab('profil')" id="nav-profil" class="nav-item sidebar-nav-btn"><i data-lucide="user-cog" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Profil &amp; Keamanan Akun</span></button>
                </div>

            <?php elseif ($role === 'admin_tu'): ?>
                <div class="space-y-1">
                    <p class="px-2.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 mb-1">Administrasi Keuangan</p>
                    <button type="button" onclick="switchTab('dashboard')" id="nav-dashboard" class="nav-item sidebar-nav-btn is-active"><i data-lucide="layout-dashboard" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Beranda Portal</span></button>
                    <button type="button" onclick="switchTab('spp')" id="nav-spp" class="nav-item sidebar-nav-btn"><i data-lucide="receipt" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Manajemen Pembayaran SPP</span></button>
                </div>
                <div class="space-y-1">
                    <p class="px-2.5 text-[10px] font-bold uppercase tracking-wider text-slate-300 mb-1">Informasi &amp; Akun</p>
                    <button type="button" onclick="switchTab('pengumuman')" id="nav-pengumuman" class="nav-item sidebar-nav-btn"><i data-lucide="megaphone" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Papan Pengumuman</span></button>
                    <button type="button" onclick="switchTab('profil')" id="nav-profil" class="nav-item sidebar-nav-btn"><i data-lucide="user-cog" aria-hidden="true" class="w-4 h-4 shrink-0"></i><span>Profil &amp; Keamanan Akun</span></button>
                </div>
            <?php endif; ?>
        </nav>

        <div class="p-4 border-t space-y-2.5" style="border-color: var(--raksana-navy-border);">
            <div class="text-[11px] text-slate-300 leading-snug px-1">
                <p class="font-bold text-white"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?></p>
                <p>TA <?= htmlspecialchars($activePeriod['nama_tahun'] . ' • ' . $activePeriod['nama_semester']) ?></p>
            </div>
            <a href="api/auth.php?action=logout" class="w-full min-h-[44px] flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-rose-700 hover:bg-rose-800 text-white font-bold text-xs transition">
                <i data-lucide="log-out" aria-hidden="true" class="w-4 h-4"></i>
                <span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- AREA KONTEN UTAMA -->
    <div class="flex-1 lg:ml-72 flex flex-col min-w-0 min-h-screen">
        <header class="bg-white border-b border-slate-200 sticky top-0 z-20 px-4 sm:px-8 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" id="mobileMenuBtn" onclick="openSidebar()" aria-controls="sidebar" aria-expanded="false" class="lg:hidden min-h-[44px] px-3 py-2 rounded-lg border border-slate-300 text-slate-800 font-bold text-xs inline-flex items-center gap-2 hover:bg-slate-50">
                    <i data-lucide="menu" aria-hidden="true" class="w-5 h-5"></i>
                    <span>Menu</span>
                </button>
                <div class="min-w-0">
                    <h1 id="pageTitle" class="text-base sm:text-lg font-extrabold text-slate-900 truncate">Beranda Portal</h1>
                    <p class="text-xs text-slate-600 hidden sm:block truncate"><?= htmlspecialchars(SCHOOL_NAME) ?> • TA <?= htmlspecialchars($activePeriod['nama_tahun'] . ' Semester ' . $activePeriod['nama_semester']) ?></p>
                </div>
            </div>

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

        <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto space-y-6">

            <!-- ========================================================= -->
            <!-- TAB 1: BERANDA PORTAL (4 ROLE)                            -->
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
                                    Kelola akun, data guru, mata pelajaran, penugasan mengajar, wali kelas, jadwal pelajaran, serta tarif SPP <strong><?= htmlspecialchars(SCHOOL_NAME) ?></strong>.
                                <?php elseif ($role === 'admin_tu'): ?>
                                    Pusat layanan penerbitan tagihan SPP, verifikasi pembayaran loket, cetak kuitansi resmi, dan laporan keuangan <strong><?= htmlspecialchars(SCHOOL_NAME) ?></strong>.
                                <?php elseif ($role === 'guru'): ?>
                                    Mengampu <strong><?= $guruStats['jml_mapel'] ?> mata pelajaran</strong> di <strong><?= $guruStats['jml_kelas'] ?> kelas</strong> (<?= $guruStats['jml_siswa'] ?> siswa)<?= $waliKelasAktif ? ' • Merangkap Wali Kelas <strong>' . htmlspecialchars($waliKelasAktif['nama_kelas']) . '</strong>' : '' ?>.
                                <?php else: ?>
                                    Akun Terpadu Siswa &amp; Orang Tua (Bapak/Wali: <?= htmlspecialchars($profil['nama_ayah']) ?>) • Kelas <strong><?= htmlspecialchars($profil['nama_kelas']) ?></strong> (<?= htmlspecialchars($profil['jurusan']) ?>) • Wali Kelas: <strong><?= htmlspecialchars($profil['nama_wali'] ?? 'Belum ditetapkan') ?></strong>.
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>

                    <?php if ($role === 'super_admin'): ?>
                        <div class="flex flex-wrap gap-2 shrink-0 w-full lg:w-auto">
                            <button type="button" onclick="switchTab('kelola_guru')" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center justify-center gap-2">Kelola Guru</button>
                            <button type="button" onclick="switchTab('kelola_jadwal')" class="px-4 py-2.5 min-h-[44px] rounded-lg font-extrabold text-xs inline-flex items-center justify-center gap-2" style="background-color: var(--raksana-gold); color: #0F172A;">Jadwal Pelajaran</button>
                        </div>
                    <?php elseif ($role === 'guru'): ?>
                        <div class="flex flex-wrap gap-2 shrink-0 w-full lg:w-auto">
                            <button type="button" onclick="switchTab('guru_absensi')" class="px-4 py-2.5 min-h-[44px] rounded-lg font-extrabold text-xs" style="background-color: var(--raksana-gold); color: #0F172A;">Input Absensi</button>
                            <button type="button" onclick="switchTab('guru_nilai')" class="btn-primary px-4 py-2.5 text-xs">Input Nilai</button>
                        </div>
                    <?php else: ?>
                        <button type="button" onclick="switchTab('spp')" class="px-5 py-2.5 min-h-[44px] rounded-lg font-extrabold text-xs inline-flex items-center justify-center gap-2 shrink-0 w-full lg:w-auto" style="background-color: var(--raksana-gold); color: #0F172A;">
                            <i data-lucide="arrow-right-circle" aria-hidden="true" class="w-4 h-4"></i>
                            <span>Buka Pembayaran SPP</span>
                        </button>
                    <?php endif; ?>
                </div>

                <!-- KARTU RINGKASAN PER ROLE (REAL DATA FROM DB) -->
                <?php if ($role === 'super_admin'):
                    $cntTu = count(array_filter($allUsersList, fn($u) => $u['role'] === 'admin_tu'));
                    $cntGuru = count(array_filter($allUsersList, fn($u) => $u['role'] === 'guru'));
                    $cntSiswa = count(array_filter($allUsersList, fn($u) => $u['role'] === 'siswa_ortu'));
                ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Staf Tata Usaha / Bendahara</p><p class="text-2xl font-extrabold text-slate-900 mt-1.5 tabular-nums"><?= $cntTu ?> Akun</p><p class="text-xs text-slate-600 mt-1">Autentikasi via NIP</p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Guru &amp; Wali Kelas</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--raksana-blue);"><?= $cntGuru ?> Guru</p><p class="text-xs text-slate-600 mt-1">Mengajar &amp; pembinaan kelas</p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Akun Siswa &amp; Orang Tua</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-paid-text);"><?= $cntSiswa ?> Akun</p><p class="text-xs text-slate-600 mt-1">Autentikasi via NIS</p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Rombel Aktif (TKJ/TBSM/TITL/TKR)</p><p class="text-2xl font-extrabold text-slate-900 mt-1.5 tabular-nums"><?= count($allKelasList) ?> Kelas</p><p class="text-xs text-slate-600 mt-1">4 kompetensi keahlian resmi</p></div>
                    </div>

                <?php elseif ($role === 'guru'): ?>
                    <!-- Shortcut Aksi Cepat Guru -->
                    <div class="flex flex-wrap gap-2">
                        <button type="button" onclick="switchTab('guru_absensi')" class="btn-primary min-h-[42px] px-4 py-2 text-xs inline-flex items-center gap-1.5"><i data-lucide="clipboard-check" aria-hidden="true" class="w-4 h-4"></i> Input Absensi</button>
                        <button type="button" onclick="switchTab('guru_nilai')" class="btn-navy min-h-[42px] px-4 py-2 text-xs inline-flex items-center gap-1.5"><i data-lucide="award" aria-hidden="true" class="w-4 h-4"></i> Input Nilai</button>
                        <button type="button" onclick="switchTab('guru_tugas'); openTugasModal();" class="btn-secondary min-h-[42px] px-4 py-2 text-xs inline-flex items-center gap-1.5"><i data-lucide="file-plus" aria-hidden="true" class="w-4 h-4"></i> Buat Tugas</button>
                        <button type="button" onclick="switchTab('guru_jurnal')" class="btn-secondary min-h-[42px] px-4 py-2 text-xs inline-flex items-center gap-1.5"><i data-lucide="book-open" aria-hidden="true" class="w-4 h-4"></i> Jurnal Mengajar</button>
                        <button type="button" onclick="switchTab('guru_jadwal')" class="btn-secondary min-h-[42px] px-4 py-2 text-xs inline-flex items-center gap-1.5"><i data-lucide="calendar-days" aria-hidden="true" class="w-4 h-4"></i> Lihat Jadwal</button>
                    </div>

                    <!-- 4 Kartu Metrik Ringkas Guru (Real DB) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Kelas &amp; Mapel Diajar</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--raksana-blue);"><?= $guruStats['jml_kelas'] ?> Kelas</p><p class="text-xs text-slate-600 mt-1"><?= $guruStats['jml_mapel'] ?> mata pelajaran aktif</p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Total Siswa Diajar</p><p class="text-2xl font-extrabold text-slate-900 mt-1.5 tabular-nums"><?= $guruStats['jml_siswa'] ?> Siswa</p><p class="text-xs text-slate-600 mt-1">Semester <?= htmlspecialchars($activePeriod['nama_semester']) ?></p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Kehadiran Sesi Mengajar</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-paid-text);"><?= $guruStats['persen_hadir'] ?>%</p><p class="text-xs text-slate-600 mt-1">Berdasarkan absensi tercatat</p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Tugas Belum Dinilai</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: <?= $guruStats['belum_dinilai'] > 0 ? 'var(--status-warn-text)' : 'var(--status-paid-text)' ?>;"><?= $guruStats['belum_dinilai'] ?> Jawaban</p><p class="text-xs text-slate-600 mt-1">Klik Tugas &amp; Materi untuk menilai</p></div>
                    </div>

                    <!-- Jadwal Mengajar Hari Ini + Info Kelas Binaan -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                        <div class="lg:col-span-7 raksana-card p-5 space-y-3">
                            <h3 class="font-extrabold text-sm text-slate-900">Jadwal Mengajar Hari Ini</h3>
                            <?php if (count($guruJadwalHariIni) === 0): ?>
                                <p class="text-xs text-slate-600 p-4 bg-slate-50 rounded-lg border border-slate-200">Tidak ada slot jadwal mengajar pada hari ini.</p>
                            <?php else: ?>
                                <div class="space-y-2 text-xs">
                                    <?php foreach ($guruJadwalHariIni as $jh): ?>
                                        <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
                                            <div>
                                                <span class="px-2 py-0.5 badge-brand"><?= htmlspecialchars($jh['nama_kelas']) ?></span>
                                                <strong class="ml-2 text-slate-900"><?= htmlspecialchars($jh['nama_mapel']) ?></strong>
                                            </div>
                                            <span class="font-bold tabular-nums text-slate-700"><?= htmlspecialchars(substr($jh['jam_mulai'], 0, 5) . ' - ' . substr($jh['jam_selesai'], 0, 5)) ?> • <?= htmlspecialchars($jh['ruangan']) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="lg:col-span-5 raksana-card p-5 space-y-3">
                            <h3 class="font-extrabold text-sm text-slate-900">Status Perwalian Kelas</h3>
                            <?php if ($waliKelasAktif): ?>
                                <div class="p-4 rounded-xl border space-y-2 text-xs" style="background-color: var(--raksana-gold-soft); border-color: var(--raksana-gold-border);">
                                    <span class="px-2 py-0.5 badge-gold">Wali Kelas Aktif</span>
                                    <p class="font-extrabold text-base text-slate-900">Kelas <?= htmlspecialchars($waliKelasAktif['nama_kelas']) ?></p>
                                    <p class="text-slate-700"><?= htmlspecialchars($waliKelasAktif['jurusan']) ?></p>
                                    <div class="pt-2 flex flex-wrap gap-2">
                                        <button type="button" onclick="switchTab('wali_siswa')" class="btn-navy min-h-[36px] px-3 py-1 text-xs">Data Siswa</button>
                                        <button type="button" onclick="switchTab('wali_spp')" class="btn-warn min-h-[36px] px-3 py-1 text-xs">Monitoring SPP</button>
                                    </div>
                                </div>
                            <?php else: ?>
                                <p class="text-xs text-slate-600 p-4 bg-slate-50 rounded-lg border border-slate-200">Anda saat ini bertugas sebagai <strong>Guru Mata Pelajaran</strong> (tidak merangkap wali kelas pada semester ini).</p>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php elseif ($role === 'siswa_ortu'):
                    $totalTunggakan = 0; $totalLunas = 0;
                    foreach ($tagihanList as $t) {
                        if ($t['status_bayar'] === 'Belum Lunas') $totalTunggakan += (float)$t['total_tagihan'];
                        else $totalLunas += (float)$t['total_tagihan'];
                    }
                ?>
                    <?php if (count($notifList) > 0): ?>
                        <div class="rounded-xl p-4 space-y-2.5 badge-warn">
                            <div class="flex items-center gap-2 font-extrabold text-xs uppercase tracking-wide"><i data-lucide="bell-ring" aria-hidden="true" class="w-4 h-4"></i><span>Pesan Pengingat dari Wali Kelas</span></div>
                            <?php foreach (array_slice($notifList, 0, 2) as $n): ?>
                                <div class="bg-white p-3.5 rounded-lg border border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div><p class="text-xs font-bold text-slate-900"><?= htmlspecialchars($n['pengirim']) ?></p><p class="text-xs text-slate-700 mt-0.5 font-normal"><?= htmlspecialchars($n['pesan']) ?></p></div>
                                    <button type="button" onclick="switchTab('spp')" class="btn-warn px-3.5 py-2 text-xs shrink-0">Lihat Tagihan</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Tunggakan SPP Saat Ini</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: <?= $totalTunggakan > 0 ? 'var(--status-unpaid-text)' : 'var(--status-paid-text)' ?>;"><?= rupiah($totalTunggakan) ?></p><p class="text-xs text-slate-600 mt-1"><?= $totalTunggakan > 0 ? $unpaidCount . ' bulan menunggu pembayaran' : 'Seluruh tagihan lunas' ?></p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Total SPP Terbayar</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-paid-text);"><?= rupiah($totalLunas) ?></p><p class="text-xs text-slate-600 mt-1">TA <?= htmlspecialchars($activePeriod['nama_tahun']) ?></p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Tugas Belum Dikumpulkan</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--raksana-blue);"><?= $siswaUpcomingTugas ?> Tugas</p><p class="text-xs text-slate-600 mt-1">Klik Tugas &amp; Materi untuk mengerjakan</p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Rata-Rata Rapor / Hadir</p><p class="text-2xl font-extrabold text-slate-900 mt-1.5 tabular-nums"><?= htmlspecialchars($profil['rata_rata_rapor']) ?> • <?= htmlspecialchars($profil['persen_kehadiran']) ?>%</p><p class="text-xs text-slate-600 mt-1">Kelas <?= htmlspecialchars($profil['nama_kelas']) ?></p></div>
                    </div>

                <?php elseif ($role === 'admin_tu'):
                    $pemasukan = 0; $piutang = 0;
                    foreach ($allTagihanAdmin as $t) {
                        if ($t['status_bayar'] === 'Lunas') $pemasukan += (float)$t['total_tagihan'];
                        else $piutang += (float)$t['total_tagihan'];
                    }
                ?>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Pemasukan SPP Terverifikasi</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-paid-text);"><?= rupiah($pemasukan) ?></p><p class="text-xs text-slate-600 mt-1">Seluruh kompetensi keahlian</p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Tagihan Belum Terbayar</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--status-unpaid-text);"><?= rupiah($piutang) ?></p><p class="text-xs text-slate-600 mt-1">Menunggu pelunasan siswa/orang tua</p></div>
                        <div class="raksana-card p-5"><p class="text-xs font-bold text-slate-600">Total Siswa Terdaftar</p><p class="text-2xl font-extrabold mt-1.5 tabular-nums" style="color: var(--raksana-blue);"><?= count($allSiswaList) ?> Siswa</p><p class="text-xs text-slate-600 mt-1">Akun terpadu siswa &amp; orang tua</p></div>
                    </div>
                <?php endif; ?>

                <!-- Pengumuman Resmi & Identitas Sekolah -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <div class="lg:col-span-8 raksana-card p-6">
                        <div class="flex items-center justify-between gap-3 mb-4">
                            <h3 class="font-extrabold text-base text-slate-900 flex items-center gap-2"><i data-lucide="megaphone" aria-hidden="true" class="w-5 h-5" style="color: var(--raksana-blue);"></i><span>Pengumuman Resmi Sekolah</span></h3>
                            <button type="button" onclick="switchTab('pengumuman')" class="text-xs font-bold hover:underline" style="color: var(--raksana-blue);">Lihat Semua</button>
                        </div>
                        <?php if (count($pengumumanList) === 0): ?>
                            <div class="p-6 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">Belum ada pengumuman sekolah saat ini.</div>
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
                                <div class="pb-2 border-b border-slate-100"><dt class="text-slate-600">Nama Sekolah &amp; NPSN</dt><dd class="font-bold text-slate-900 mt-0.5"><?= htmlspecialchars(SCHOOL_NAME) ?> (<?= htmlspecialchars(SCHOOL_NPSN) ?>)</dd></div>
                                <div class="pb-2 border-b border-slate-100"><dt class="text-slate-600">Naungan Yayasan &amp; Akreditasi</dt><dd class="font-bold text-slate-900 mt-0.5"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?> • <?= htmlspecialchars(SCHOOL_ACCREDITATION) ?></dd></div>
                                <div class="pb-2 border-b border-slate-100"><dt class="text-slate-600">Alamat Kampus</dt><dd class="font-semibold text-slate-800 mt-0.5"><?= htmlspecialchars(SCHOOL_ADDRESS) ?></dd></div>
                                <div><dt class="text-slate-600">Kompetensi Keahlian</dt><dd class="mt-1.5 flex flex-wrap gap-1.5"><?php foreach (SCHOOL_MAJORS as $c => $nm): ?><span class="px-2 py-0.5 text-[11px] badge-gold" title="<?= htmlspecialchars($nm) ?>"><?= htmlspecialchars($c) ?></span><?php endforeach; ?></dd></div>
                            </dl>
                        </div>
                        <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700"><strong>Kontak Tata Usaha:</strong><br>Telp. <?= htmlspecialchars(SCHOOL_PHONE) ?> • WA <?= htmlspecialchars(SCHOOL_WHATSAPP) ?></div>
                    </div>
                </div>
            </section>

            <!-- ========================================================= -->
            <!-- TAB SUPER ADMIN: KELOLA AKUN & KELOLA INFO/TARIF          -->
            <!-- ========================================================= -->
            <?php if ($role === 'super_admin'): ?>
            <section id="tab-kelola_akun" class="tab-section hidden space-y-6">
                <div class="raksana-card p-6 space-y-5">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-slate-200">
                        <div>
                            <span class="inline-block px-2.5 py-0.5 badge-brand text-[11px] mb-1.5">Administrasi Pengguna</span>
                            <h2 class="text-lg font-extrabold text-slate-900">Manajemen Akun &amp; Hak Akses Pengguna</h2>
                            <p class="text-xs text-slate-600 mt-0.5">Kelola akun Staf Tata Usaha, Guru, serta Siswa &amp; Orang Tua <?= htmlspecialchars(SCHOOL_SHORT_NAME) ?>.</p>
                        </div>
                        <button type="button" onclick="openNewAccountModal()" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center justify-center gap-2 shrink-0"><i data-lucide="user-plus" aria-hidden="true" class="w-4 h-4"></i><span>Tambah Akun Baru</span></button>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div><label for="userSearchInput" class="block text-xs font-bold text-slate-700 mb-1">Cari Akun / NIS / NIP</label><input type="text" id="userSearchInput" oninput="filterUserTable()" placeholder="Ketik nama atau nomor induk..." class="form-control text-xs font-semibold"></div>
                        <div><label for="userRoleFilter" class="block text-xs font-bold text-slate-700 mb-1">Filter Hak Akses</label><select id="userRoleFilter" onchange="filterUserTable()" class="form-control text-xs font-semibold"><option value="">Semua Hak Akses</option><option value="super_admin">Super Admin Sekolah</option><option value="admin_tu">Admin Tata Usaha / Bendahara</option><option value="guru">Guru</option><option value="siswa_ortu">Siswa &amp; Orang Tua</option></select></div>
                        <div><label for="userStatusFilter" class="block text-xs font-bold text-slate-700 mb-1">Status Akun</label><select id="userStatusFilter" onchange="filterUserTable()" class="form-control text-xs font-semibold"><option value="">Semua Status</option><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm raksana-table">
                            <thead><tr><th class="py-3 px-4">ID Login (NIS/NIP)</th><th class="py-3 px-4">Nama Akun &amp; Pemilik</th><th class="py-3 px-4">Hak Akses</th><th class="py-3 px-4">Unit / Kelas / Jabatan</th><th class="py-3 px-4">Status</th><th class="py-3 px-4 text-right">Tindakan</th></tr></thead>
                            <tbody>
                                <?php foreach ($allUsersList as $uRow):
                                    $rBadge = match($uRow['role']) {
                                        'super_admin' => ['Super Admin', 'badge-gold'],
                                        'admin_tu'    => ['Admin Tata Usaha', 'badge-brand'],
                                        'guru'        => ['Guru', 'badge-brand'],
                                        'siswa_ortu'  => ['Siswa & Orang Tua', 'badge-paid'],
                                        default       => [$uRow['role'], 'badge-brand']
                                    };
                                ?>
                                    <tr class="user-row" data-search="<?= htmlspecialchars(strtolower($uRow['nomor_induk'] . ' ' . $uRow['nama_akun'] . ' ' . ($uRow['nama_asli'] ?? '') . ' ' . ($uRow['keterangan_unit'] ?? ''))) ?>" data-role="<?= htmlspecialchars($uRow['role']) ?>" data-status="<?= (int)$uRow['status_aktif'] ?>">
                                        <td class="py-3.5 px-4 font-extrabold text-slate-900 tabular-nums"><?= htmlspecialchars($uRow['nomor_induk']) ?></td>
                                        <td class="py-3.5 px-4"><div class="font-bold" style="color: var(--raksana-navy);"><?= htmlspecialchars($uRow['nama_akun']) ?></div><div class="text-xs text-slate-600">Nama Lengkap: <?= htmlspecialchars($uRow['nama_asli'] ?? '-') ?></div></td>
                                        <td class="py-3.5 px-4"><span class="px-2.5 py-1 text-[11px] inline-block <?= $rBadge[1] ?>"><?= htmlspecialchars($rBadge[0]) ?></span></td>
                                        <td class="py-3.5 px-4 text-xs text-slate-700"><?= htmlspecialchars($uRow['keterangan_unit'] ?? '-') ?></td>
                                        <td class="py-3.5 px-4"><?= (int)$uRow['status_aktif'] === 1 ? '<span class="px-2.5 py-1 text-[11px] badge-paid">Aktif</span>' : '<span class="px-2.5 py-1 text-[11px] badge-unpaid">Nonaktif</span>' ?></td>
                                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button" onclick='openEditAccountModal(<?= json_encode(["id_user" => $uRow["id_user"], "nomor_induk" => $uRow["nomor_induk"], "nama_akun" => $uRow["nama_akun"], "status_aktif" => $uRow["status_aktif"]]) ?>)' class="btn-navy min-h-[38px] px-3 py-1.5 text-xs">Ubah</button>
                                                <button type="button" onclick="adminResetPassword(<?= (int)$uRow['id_user'] ?>, '<?= htmlspecialchars($uRow['nama_akun'], ENT_QUOTES) ?>')" class="btn-warn min-h-[38px] px-3 py-1.5 text-xs">Reset Sandi</button>
                                                <?php if ((int)$uRow['id_user'] !== $id_user): ?><button type="button" onclick="adminDeleteAccount(<?= (int)$uRow['id_user'] ?>, '<?= htmlspecialchars($uRow['nama_akun'], ENT_QUOTES) ?>')" class="btn-danger min-h-[38px] px-3 py-1.5 text-xs">Hapus</button><?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="userEmptyRow" class="hidden"><td colspan="6" class="py-8 px-4 text-center text-xs text-slate-600">Tidak ada akun yang cocok dengan filter pencarian.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section id="tab-kelola_info" class="tab-section hidden space-y-6">
                <div class="raksana-card p-6 space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
                        <div>
                            <span class="inline-block px-2.5 py-0.5 badge-gold text-[11px] mb-1.5">4 Kompetensi Keahlian Resmi</span>
                            <h2 class="text-lg font-extrabold text-slate-900">Master Data Kelas, Jurusan &amp; Tarif SPP</h2>
                            <p class="text-xs text-slate-600 mt-0.5">Konfigurasi rombongan belajar tingkat X, XI, dan XII beserta tarif SPP pokok dan biaya praktikum per kelas.</p>
                        </div>
                        <button type="button" onclick="openKelasModal()" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center justify-center gap-2 shrink-0"><i data-lucide="plus" aria-hidden="true" class="w-4 h-4"></i><span>Tambah Kelas Baru</span></button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm raksana-table">
                            <thead><tr><th class="py-3 px-4">Tingkat</th><th class="py-3 px-4">Nama Kelas</th><th class="py-3 px-4">Kompetensi Keahlian</th><th class="py-3 px-4">SPP Pokok</th><th class="py-3 px-4">Biaya Praktikum</th><th class="py-3 px-4">Total / Bulan</th><th class="py-3 px-4 text-right">Aksi</th></tr></thead>
                            <tbody>
                                <?php foreach ($allKelasList as $kl): $mCode = resolveMajorCode($kl['jurusan']) ?? 'SMK'; ?>
                                    <tr>
                                        <td class="py-3.5 px-4"><span class="px-2.5 py-1 text-xs badge-brand">Kelas <?= htmlspecialchars($kl['tingkat']) ?></span></td>
                                        <td class="py-3.5 px-4 font-extrabold text-slate-900"><?= htmlspecialchars($kl['nama_kelas']) ?></td>
                                        <td class="py-3.5 px-4 text-xs text-slate-700"><span class="font-bold text-slate-900"><?= htmlspecialchars($mCode) ?></span> • <?= htmlspecialchars(SCHOOL_MAJORS[$mCode] ?? $kl['jurusan']) ?></td>
                                        <td class="py-3.5 px-4 tabular-nums"><?= rupiah($kl['nominal_spp_pokok']) ?></td>
                                        <td class="py-3.5 px-4 tabular-nums"><?= rupiah($kl['nominal_praktikum']) ?></td>
                                        <td class="py-3.5 px-4 font-extrabold tabular-nums" style="color: var(--status-paid-text);"><?= rupiah($kl['nominal_spp_pokok'] + $kl['nominal_praktikum']) ?></td>
                                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button" onclick="openBilling('kelas:<?= (int)$kl['id_kelas'] ?>')" class="btn-primary min-h-[38px] px-3 py-1.5 text-xs">Buat Tagihan</button>
                                                <button type="button" onclick='openKelasModal(<?= json_encode($kl) ?>)' class="btn-navy min-h-[38px] px-3 py-1.5 text-xs">Edit Tarif</button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="raksana-card p-6 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
                        <div>
                            <h2 class="text-lg font-extrabold text-slate-900">Manajemen Pengumuman <?= htmlspecialchars(SCHOOL_SHORT_NAME) ?></h2>
                            <p class="text-xs text-slate-600 mt-0.5">Terbitkan pengumuman resmi bagi seluruh warga sekolah.</p>
                        </div>
                        <button type="button" onclick="openModal('newAnnouncementModal')" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center justify-center gap-2 shrink-0"><i data-lucide="plus-circle" aria-hidden="true" class="w-4 h-4"></i><span>Buat Pengumuman</span></button>
                    </div>
                    <div class="space-y-3">
                        <?php foreach ($pengumumanList as $p): ?>
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2 mb-1.5"><span class="px-2.5 py-0.5 text-[11px] badge-brand"><?= htmlspecialchars($p['kategori']) ?></span><span class="text-xs text-slate-600 tabular-nums"><?= htmlspecialchars($p['tanggal_posting']) ?> • <?= htmlspecialchars($p['penulis']) ?></span></div>
                                    <h3 class="font-bold text-sm text-slate-900"><?= htmlspecialchars($p['judul']) ?></h3>
                                    <p class="text-xs text-slate-700 mt-1 leading-relaxed"><?= htmlspecialchars($p['isi']) ?></p>
                                </div>
                                <button type="button" onclick="deleteAnnouncement(<?= (int)$p['id_pengumuman'] ?>)" class="btn-danger min-h-[38px] px-3.5 py-1.5 text-xs shrink-0">Hapus</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <!-- INCLUDE MODUL SUPER ADMIN AKADEMIK, GURU & WALI KELAS, SISWA AKADEMIK -->
            <?php include __DIR__ . '/views/super_admin_akademik.php'; ?>
            <?php include __DIR__ . '/views/guru_portal.php'; ?>
            <?php include __DIR__ . '/views/siswa_akademik.php'; ?>

            <!-- ========================================================= -->
            <!-- TAB SPP (SISWA/ORTU & ADMIN TU - TIDAK DIAKSES GURU BIASA)-->
            <!-- ========================================================= -->
            <?php if (in_array($role, ['siswa_ortu', 'admin_tu'], true)): ?>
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
                                <label for="allBills" class="flex items-center gap-2.5 min-h-[36px]"><input id="allBills" type="checkbox" class="w-4 h-4" onchange="selectBills(this.checked)"><span>Pilih semua tagihan belum lunas</span></label>
                                <span class="sm:ml-auto font-extrabold tabular-nums" aria-live="polite" id="billSummary">0 bulan • Rp 0</span>
                                <button type="button" id="payBills" disabled onclick="paySelected()" class="btn-primary min-h-[40px] px-4 py-2 text-xs">Bayar Pilihan via QR</button>
                            </div>
                        <?php endif; ?>
                        <div class="overflow-x-auto mt-4">
                            <table class="w-full text-left border-collapse text-sm raksana-table">
                                <thead><tr><th class="py-3 px-4 w-12">Pilih</th><th class="py-3 px-4">Kode Tagihan</th><th class="py-3 px-4">Periode Bulan</th><th class="py-3 px-4">SPP Pokok</th><th class="py-3 px-4">Praktikum</th><th class="py-3 px-4">Total Tagihan</th><th class="py-3 px-4">Status</th><th class="py-3 px-4 text-right">Aksi</th></tr></thead>
                                <tbody>
                                    <?php foreach ($tagihanList as $t): ?>
                                        <tr>
                                            <td class="py-3.5 px-4"><?php if ($t['status_bayar'] === 'Belum Lunas'): ?><input type="checkbox" class="billChoice w-4 h-4" onchange="updateBills()" aria-label="Pilih tagihan bulan <?= htmlspecialchars($t['bulan']) ?>" value="<?= (int)$t['id_tagihan'] ?>" data-month="<?= htmlspecialchars($t['bulan']) ?>" data-total="<?= htmlspecialchars($t['total_tagihan']) ?>" data-token="<?= htmlspecialchars($t['qr_token']) ?>"><?php endif; ?></td>
                                            <td class="py-3.5 px-4 font-bold text-slate-800 tabular-nums whitespace-nowrap"><?= htmlspecialchars($t['kode_tagihan']) ?></td>
                                            <td class="py-3.5 px-4"><div class="font-bold text-slate-900 whitespace-nowrap"><?= htmlspecialchars($t['bulan']) ?></div><div class="text-xs text-slate-600 tabular-nums whitespace-nowrap">Jatuh tempo: <?= htmlspecialchars($t['jatuh_tempo']) ?></div></td>
                                            <td class="py-3.5 px-4 tabular-nums whitespace-nowrap"><?= rupiah($t['nominal_spp']) ?></td>
                                            <td class="py-3.5 px-4 tabular-nums whitespace-nowrap"><?= rupiah($t['nominal_praktikum']) ?></td>
                                            <td class="py-3.5 px-4 font-extrabold text-slate-900 tabular-nums whitespace-nowrap"><?= rupiah($t['total_tagihan']) ?></td>
                                            <td class="py-3.5 px-4 whitespace-nowrap"><?= $t['status_bayar'] === 'Lunas' ? '<span class="inline-flex items-center px-2.5 py-1 text-xs badge-paid">Lunas</span>' : '<span class="inline-flex items-center px-2.5 py-1 text-xs badge-unpaid">Belum Lunas</span>' ?></td>
                                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                                <?php if ($t['status_bayar'] === 'Belum Lunas'): ?>
                                                    <button type="button" onclick='openQrPayModal(<?= json_encode($t) ?>)' class="btn-primary min-h-[40px] px-3.5 py-2 text-xs inline-flex items-center gap-1.5"><i data-lucide="qr-code" aria-hidden="true" class="w-4 h-4"></i><span>Bayar via QR</span></button>
                                                <?php else: ?>
                                                    <button type="button" onclick="openReceiptModal(<?= (int)$t['id_tagihan'] ?>)" class="btn-paid min-h-[40px] px-3.5 py-2 text-xs inline-flex items-center gap-1.5"><i data-lucide="printer" aria-hidden="true" class="w-3.5 h-3.5"></i><span>Kuitansi</span></button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php elseif ($role === 'admin_tu'): ?>
                    <div class="raksana-card p-6 space-y-5">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-slate-200">
                            <div><h2 class="text-lg font-extrabold text-slate-900">Manajemen Tagihan &amp; Verifikasi SPP</h2><p class="text-xs text-slate-600 mt-0.5">Terbitkan tagihan SPP (1, 6, atau 12 bulan), verifikasi pembayaran tunai loket TU, cetak kuitansi, dan ekspor laporan keuangan.</p></div>
                            <div class="flex flex-wrap gap-2">
                                <a href="api/spp_actions.php?action=export_csv" class="btn-paid min-h-[44px] px-4 py-2.5 text-xs inline-flex items-center gap-1.5"><i data-lucide="file-spreadsheet" aria-hidden="true" class="w-4 h-4"></i><span>Ekspor Laporan (.CSV)</span></a>
                                <button type="button" onclick="openBilling('all')" class="btn-primary px-4 py-2.5 text-xs inline-flex items-center gap-1.5"><i data-lucide="plus-circle" aria-hidden="true" class="w-4 h-4"></i><span>Buat Tagihan Baru</span></button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div><label for="adminSearch" class="block text-xs font-bold text-slate-700 mb-1">Cari Siswa / NIS / Kode</label><input type="text" id="adminSearch" oninput="filterAdminTable()" placeholder="Ketik nama, NIS, atau INV-..." class="form-control text-xs font-semibold"></div>
                            <div><label for="adminFilterJurusan" class="block text-xs font-bold text-slate-700 mb-1">Filter Kompetensi Keahlian</label><select id="adminFilterJurusan" onchange="filterAdminTable()" class="form-control text-xs font-semibold"><option value="">Semua Kompetensi Keahlian</option><?php foreach ($officialMajors as $m): ?><option value="<?= htmlspecialchars($m['code']) ?>"><?= htmlspecialchars($m['code'] . ' - ' . $m['name']) ?></option><?php endforeach; ?></select></div>
                            <div><label for="adminFilterStatus" class="block text-xs font-bold text-slate-700 mb-1">Filter Status Pembayaran</label><select id="adminFilterStatus" onchange="filterAdminTable()" class="form-control text-xs font-semibold"><option value="">Semua Status</option><option value="Belum Lunas">Belum Lunas</option><option value="Lunas">Lunas</option></select></div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm raksana-table">
                                <thead><tr><th class="py-3 px-4">Kode Tagihan</th><th class="py-3 px-4">Nama Siswa &amp; NIS</th><th class="py-3 px-4">Kelas &amp; Jurusan</th><th class="py-3 px-4">Periode</th><th class="py-3 px-4">Total</th><th class="py-3 px-4">Status</th><th class="py-3 px-4 text-right">Aksi</th></tr></thead>
                                <tbody>
                                    <?php foreach ($allTagihanAdmin as $row): $rowMajor = resolveMajorCode($row['jurusan'] ?? '') ?? 'SMK'; ?>
                                        <tr class="admin-row" data-search="<?= htmlspecialchars(strtolower($row['nama_lengkap'] . ' ' . $row['nis'] . ' ' . $row['kode_tagihan'] . ' ' . $row['nama_kelas'])) ?>" data-jurusan="<?= htmlspecialchars($rowMajor) ?>" data-status="<?= htmlspecialchars($row['status_bayar']) ?>">
                                            <td class="py-3.5 px-4 font-bold text-slate-800 tabular-nums whitespace-nowrap"><?= htmlspecialchars($row['kode_tagihan']) ?></td>
                                            <td class="py-3.5 px-4"><div class="font-bold text-slate-900"><?= htmlspecialchars($row['nama_lengkap']) ?></div><div class="text-xs text-slate-600 tabular-nums">NIS: <?= htmlspecialchars($row['nis']) ?></div></td>
                                            <td class="py-3.5 px-4 whitespace-nowrap"><span class="px-2 py-0.5 text-[11px] badge-brand"><?= htmlspecialchars($rowMajor) ?></span><span class="text-xs font-bold text-slate-800 ml-1.5"><?= htmlspecialchars($row['nama_kelas']) ?></span></td>
                                            <td class="py-3.5 px-4 text-xs font-semibold text-slate-800 whitespace-nowrap"><?= htmlspecialchars($row['bulan']) ?></td>
                                            <td class="py-3.5 px-4 font-extrabold text-slate-900 tabular-nums whitespace-nowrap"><?= rupiah($row['total_tagihan']) ?></td>
                                            <td class="py-3.5 px-4 whitespace-nowrap"><?= $row['status_bayar'] === 'Lunas' ? '<span class="px-2.5 py-1 text-xs badge-paid">Lunas</span>' : '<span class="px-2.5 py-1 text-xs badge-unpaid">Belum Lunas</span>' ?></td>
                                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                                <?php if ($row['status_bayar'] === 'Belum Lunas'): ?>
                                                    <button type="button" onclick="adminConfirmPaid(<?= (int)$row['id_tagihan'] ?>)" class="btn-paid px-3 py-1.5 text-xs">Konfirmasi Lunas</button>
                                                <?php else: ?>
                                                    <button type="button" onclick="openReceiptModal(<?= (int)$row['id_tagihan'] ?>)" class="btn-navy min-h-[38px] px-3 py-1.5 text-xs">Kuitansi</button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="adminEmptyRow" class="<?= count($allTagihanAdmin) === 0 ? '' : 'hidden' ?>"><td colspan="7" class="py-8 px-4 text-center text-xs text-slate-600">Tidak ada data tagihan SPP sesuai filter.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <!-- TAB PAPAN PENGUMUMAN -->
            <section id="tab-pengumuman" class="tab-section hidden space-y-4">
                <div class="raksana-card p-6">
                    <div class="pb-4 mb-4 border-b border-slate-200"><h2 class="text-lg font-extrabold text-slate-900">Papan Pengumuman Resmi <?= htmlspecialchars(SCHOOL_NAME) ?></h2></div>
                    <div class="space-y-4">
                        <?php foreach ($pengumumanList as $p): ?>
                            <article class="p-5 rounded-xl border border-slate-200 bg-slate-50">
                                <div class="flex flex-wrap items-center gap-2 mb-2"><span class="px-2.5 py-0.5 text-xs badge-brand"><?= htmlspecialchars($p['kategori']) ?></span><span class="text-xs text-slate-600 sm:ml-auto tabular-nums"><?= htmlspecialchars($p['tanggal_posting']) ?> • Oleh <?= htmlspecialchars($p['penulis']) ?></span></div>
                                <h3 class="font-extrabold text-base text-slate-900 mb-1.5"><?= htmlspecialchars($p['judul']) ?></h3>
                                <p class="text-sm text-slate-700 leading-relaxed"><?= htmlspecialchars($p['isi']) ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>

            <!-- TAB PROFIL & KEAMANAN AKUN -->
            <section id="tab-profil" class="tab-section hidden space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <div class="lg:col-span-4 space-y-6">
                        <div class="raksana-card p-6 text-center">
                            <div class="w-28 h-28 mx-auto mb-4 rounded-full text-white text-3xl font-extrabold flex items-center justify-center overflow-hidden border-4 border-slate-100 shadow" style="background-color: var(--raksana-navy);">
                                <?php if ($fotoUrl): ?><img src="<?= $fotoUrl ?>" alt="Foto Profil" width="112" height="112" class="w-full h-full object-cover"><?php else: ?><span><?= strtoupper(substr($displayName, 0, 1)) ?></span><?php endif; ?>
                            </div>
                            <h2 class="font-extrabold text-base text-slate-900"><?= htmlspecialchars($displayName) ?></h2>
                            <p class="text-xs font-bold mt-0.5" style="color: var(--raksana-blue);"><?= htmlspecialchars($namaAkun) ?></p>
                            <p class="text-xs text-slate-600 mt-1"><?= htmlspecialchars($roleLabel) ?></p>
                            <form id="uploadPhotoForm" class="mt-5 pt-5 border-t border-slate-200 space-y-3 text-left">
                                <label for="fotoInput" class="block text-xs font-bold text-slate-700">Unggah Foto Profil Baru (JPG/PNG/WEBP maks. 2MB)</label>
                                <input id="fotoInput" type="file" name="foto" accept="image/jpeg,image/png,image/webp" required class="block w-full text-xs text-slate-700">
                                <button type="submit" class="btn-primary w-full py-2.5 text-xs">Simpan Foto Profil</button>
                            </form>
                        </div>
                        <div class="raksana-card p-6">
                            <h3 class="font-extrabold text-sm text-slate-900 mb-1">Keamanan Kata Sandi</h3>
                            <p class="text-xs text-slate-600 mb-4">Perbarui kata sandi akun Anda secara berkala.</p>
                            <button type="button" onclick="openPasswordModal()" class="btn-navy w-full py-2.5 text-xs">Ganti Kata Sandi</button>
                        </div>
                    </div>

                    <div class="lg:col-span-8 raksana-card p-6">
                        <h2 class="text-lg font-extrabold text-slate-900 mb-1">Biodata &amp; Identitas Terdaftar</h2>
                        <p class="text-xs text-slate-600 mb-5">Data induk resmi pada sistem informasi <strong><?= htmlspecialchars(SCHOOL_NAME) ?></strong>.</p>
                        <?php if ($role === 'guru'): ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs mb-6">
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NIP / Nomor Induk</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nip'] ?? '-') ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NUPTK</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nuptk'] ?: '-') ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Bidang Keahlian</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['bidang_keahlian'] ?: '-') ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Status Wali Kelas</span><span class="font-bold" style="color: var(--raksana-blue);"><?= $waliKelasAktif ? htmlspecialchars('Wali Kelas ' . $waliKelasAktif['nama_kelas']) : 'Guru Mata Pelajaran (Non-Wali)' ?></span></div>
                            </div>
                        <?php elseif ($role === 'siswa_ortu'): ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs mb-6">
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NIS / NISN</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nis'] . ' / ' . $profil['nisn']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Kelas &amp; Jurusan</span><span class="font-bold" style="color: var(--raksana-blue);"><?= htmlspecialchars($profil['nama_kelas'] . ' • ' . $profil['jurusan']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Orang Tua (Ayah / Ibu)</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['nama_ayah'] . ' / ' . $profil['nama_ibu']) ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Wali Kelas Aktif</span><span class="font-bold text-slate-900"><?= htmlspecialchars($profil['nama_wali'] ?? '-') ?></span></div>
                            </div>
                        <?php else: ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs mb-6">
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">NIP Pegawai</span><span class="font-extrabold text-slate-900 text-sm tabular-nums"><?= htmlspecialchars($profil['nip'] ?? '-') ?></span></div>
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Jabatan Struktural</span><span class="font-bold" style="color: var(--raksana-blue);"><?= htmlspecialchars($profil['jabatan'] ?? '-') ?></span></div>
                            </div>
                        <?php endif; ?>

                        <form id="updateContactForm" class="space-y-4 border-t border-slate-200 pt-5">
                            <h3 class="font-bold text-xs uppercase tracking-wide text-slate-700">Perbarui Nama Tampilan &amp; Kontak</h3>
                            <div><label for="profNamaAkun" class="block text-xs font-bold text-slate-700 mb-1">Nama Tampilan Akun</label><input id="profNamaAkun" type="text" name="nama_akun" value="<?= htmlspecialchars($namaAkun) ?>" required class="form-control text-xs font-bold"></div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div><label for="profNoHp" class="block text-xs font-bold text-slate-700 mb-1"><?= $role === 'siswa_ortu' ? 'No. HP Siswa' : 'No. HP / WhatsApp' ?></label><input id="profNoHp" type="text" name="no_hp" value="<?= htmlspecialchars($role === 'siswa_ortu' ? ($profil['no_hp_siswa'] ?? '') : ($profil['no_hp'] ?? '')) ?>" class="form-control text-xs tabular-nums"></div>
                                <div><label for="profEmail" class="block text-xs font-bold text-slate-700 mb-1"><?= $role === 'siswa_ortu' ? 'Email Siswa' : 'Email Resmi' ?></label><input id="profEmail" type="email" name="email" value="<?= htmlspecialchars($role === 'siswa_ortu' ? ($profil['email_siswa'] ?? '') : ($profil['email'] ?? '')) ?>" class="form-control text-xs"></div>
                                <?php if ($role === 'siswa_ortu'): ?>
                                    <div><label for="profHpOrtu" class="block text-xs font-bold text-slate-700 mb-1">No. HP Orang Tua</label><input id="profHpOrtu" type="text" name="no_hp_ortu" value="<?= htmlspecialchars($profil['no_hp_ortu'] ?? '') ?>" class="form-control text-xs tabular-nums"></div>
                                    <div><label for="profEmailOrtu" class="block text-xs font-bold text-slate-700 mb-1">Email Orang Tua</label><input id="profEmailOrtu" type="email" name="email_ortu" value="<?= htmlspecialchars($profil['email_ortu'] ?? '') ?>" class="form-control text-xs"></div>
                                <?php endif; ?>
                            </div>
                            <div><label for="profAlamat" class="block text-xs font-bold text-slate-700 mb-1">Alamat Domisili Lengkap</label><textarea id="profAlamat" name="alamat_lengkap" rows="2" class="form-control text-xs"><?= htmlspecialchars($profil['alamat_lengkap'] ?? '') ?></textarea></div>
                            <button type="submit" class="btn-primary px-5 py-2.5 text-xs">Simpan Perubahan Profil</button>
                        </form>
                    </div>
                </div>
            </section>
        </main>

        <footer class="bg-white border-t border-slate-200 px-4 sm:px-8 py-4 mt-8">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600">
                <div class="flex items-center gap-2.5">
                    <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="" width="28" height="28" class="w-7 h-7 object-contain shrink-0">
                    <span>&copy; <?= date('Y') ?> <strong class="text-slate-900"><?= htmlspecialchars(SCHOOL_NAME) ?></strong> • <?= htmlspecialchars(SCHOOL_FOUNDATION) ?> (NPSN <?= htmlspecialchars(SCHOOL_NPSN) ?>)</span>
                </div>
                <div class="text-center sm:text-right"><?= htmlspecialchars(SCHOOL_ADDRESS_SHORT) ?> • Telp. <?= htmlspecialchars(SCHOOL_PHONE) ?></div>
            </div>
        </footer>
    </div>
</div>

<!-- MODAL SUPER ADMIN: TAMBAH AKUN BARU -->
<div id="newAccountModal" role="dialog" aria-modal="true" aria-labelledby="newAccountModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4 overflow-y-auto">
    <div class="modal-panel max-w-2xl w-full overflow-hidden my-8">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="newAccountModalTitle" class="font-extrabold text-sm">Registrasi Akun Pengguna Baru</h3>
            <button type="button" onclick="closeModal('newAccountModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="newAccountForm" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="roleBaruSelect" class="block font-bold text-slate-700 mb-1">Pilih Hak Akses (Role) *</label>
                    <select name="role_baru" id="roleBaruSelect" onchange="toggleRoleFields()" required class="form-control text-xs font-bold">
                        <option value="siswa_ortu">Siswa &amp; Orang Tua (Login via NIS)</option>
                        <option value="guru">Guru (Login via NIP)</option>
                        <option value="admin_tu">Admin Tata Usaha / Bendahara (Login via NIP)</option>
                    </select>
                </div>
                <div><label for="accNomorInduk" class="block font-bold text-slate-700 mb-1" id="nomorIndukLabel">Nomor Induk Siswa (NIS) *</label><input id="accNomorInduk" type="text" name="nomor_induk" required class="form-control text-xs font-semibold tabular-nums"></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div><label for="accNamaAkun" class="block font-bold text-slate-700 mb-1">Nama Tampilan Akun *</label><input id="accNamaAkun" type="text" name="nama_akun" required class="form-control text-xs font-semibold"></div>
                <div><label for="accNamaLengkap" class="block font-bold text-slate-700 mb-1">Nama Lengkap Resmi *</label><input id="accNamaLengkap" type="text" name="nama_lengkap" required class="form-control text-xs font-semibold"></div>
            </div>
            <div id="kelasFieldBox" class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-3.5 rounded-xl border" style="background-color: var(--raksana-blue-soft); border-color: var(--raksana-blue-border);">
                <div><label for="accIdKelas" class="block font-bold text-slate-900 mb-1">Kelas &amp; Kompetensi Keahlian *</label><select id="accIdKelas" name="id_kelas" class="form-control text-xs font-semibold"><?php foreach ($allKelasList as $k): ?><option value="<?= (int)$k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas'] . ' - ' . $k['jurusan']) ?></option><?php endforeach; ?></select></div>
                <div id="nisnBox"><label for="accNisn" class="block font-bold text-slate-900 mb-1">NISN Nasional</label><input id="accNisn" type="text" name="nisn" class="form-control text-xs tabular-nums"></div>
            </div>
            <div id="guruWaliFieldBox" class="hidden p-3.5 rounded-xl border bg-amber-50/70 border-amber-200">
                <label for="accIdKelasWali" class="block font-bold text-slate-900 mb-1">Penugasan Wali Kelas (Opsional - kosongkan jika Guru Biasa)</label>
                <select id="accIdKelasWali" name="id_kelas_wali" class="form-control text-xs font-semibold">
                    <option value="0">Bukan Wali Kelas (Guru Mata Pelajaran Saja)</option>
                    <?php foreach ($allKelasList as $k): ?><option value="<?= (int)$k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas'] . ' - ' . $k['jurusan']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div id="siswaOrtuFields" class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                <div><label class="block font-bold text-slate-800 mb-1">Nama Ayah Kandung *</label><input type="text" name="nama_ayah" class="form-control text-xs"></div>
                <div><label class="block font-bold text-slate-800 mb-1">Pekerjaan Ayah</label><input type="text" name="pekerjaan_ayah" value="Wiraswasta" class="form-control text-xs"></div>
                <div><label class="block font-bold text-slate-800 mb-1">Nama Ibu Kandung *</label><input type="text" name="nama_ibu" class="form-control text-xs"></div>
                <div><label class="block font-bold text-slate-800 mb-1">No. HP Orang Tua</label><input type="text" name="no_hp_ortu" class="form-control text-xs tabular-nums"></div>
            </div>
            <div id="pegawaiFields" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                <div><label class="block font-bold text-slate-900 mb-1">Bidang Keahlian / Jabatan</label><input type="text" name="mata_pelajaran" class="form-control text-xs"></div>
                <div><label class="block font-bold text-slate-900 mb-1">NUPTK (Khusus Guru)</label><input type="text" name="nuptk" class="form-control text-xs tabular-nums"></div>
                <div><label class="block font-bold text-slate-900 mb-1">Pangkat / Golongan</label><input type="text" name="golongan_pangkat" value="Penata / III-c" class="form-control text-xs"></div>
                <div><label class="block font-bold text-slate-900 mb-1">Pendidikan Terakhir</label><input type="text" name="pendidikan_terakhir" value="S1" class="form-control text-xs"></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div><label class="block font-bold text-slate-700 mb-1">NIK KTP / KK</label><input type="text" name="nik" class="form-control text-xs tabular-nums"></div>
                <div><label class="block font-bold text-slate-700 mb-1">Jenis Kelamin</label><select name="jenis_kelamin" class="form-control text-xs"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></div>
                <div><label class="block font-bold text-slate-700 mb-1">Kata Sandi Awal</label><input type="text" name="password" value="123456" required class="form-control text-xs font-bold"></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div><label class="block font-bold text-slate-700 mb-1">No. HP / WhatsApp</label><input type="text" name="no_hp" class="form-control text-xs tabular-nums"></div>
                <div><label class="block font-bold text-slate-700 mb-1">Email</label><input type="email" name="email" placeholder="nama@<?= htmlspecialchars(SCHOOL_EMAIL_DOMAIN) ?>" class="form-control text-xs"></div>
            </div>
            <div><label class="block font-bold text-slate-700 mb-1">Alamat Domisili Lengkap</label><input type="text" name="alamat_lengkap" class="form-control text-xs"></div>
            <div class="flex justify-end gap-2 pt-2"><button type="button" onclick="closeModal('newAccountModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button><button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan &amp; Aktifkan Akun</button></div>
        </form>
    </div>
</div>

<!-- MODAL EDIT AKUN, PENGUMUMAN, KELAS/TARIF, QR PAY, PASSWORD, KUITANSI, BUAT TAGIHAN, PENGINGAT -->
<div id="editAccountModal" role="dialog" aria-modal="true" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between"><h3 class="font-extrabold text-sm">Ubah Nama Akun &amp; Status</h3><button type="button" onclick="closeModal('editAccountModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button></div>
        <form id="editAccountForm" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="id_user" id="editAccIdUser">
            <div><label class="block font-bold text-slate-700 mb-1">Nomor Induk</label><input type="text" id="editAccNomorInduk" readonly class="form-control text-xs font-bold tabular-nums"></div>
            <div><label class="block font-bold text-slate-700 mb-1">Nama Tampilan Akun *</label><input type="text" name="nama_akun" id="editAccNamaAkun" required class="form-control text-xs font-bold"></div>
            <div><label class="block font-bold text-slate-700 mb-1">Status Akun</label><select name="status_aktif" id="editAccStatus" class="form-control text-xs font-semibold"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
            <div class="flex justify-end gap-2"><button type="button" onclick="closeModal('editAccountModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button><button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan</button></div>
        </form>
    </div>
</div>

<div id="newAnnouncementModal" role="dialog" aria-modal="true" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between"><h3 class="font-extrabold text-sm">Terbitkan Pengumuman Resmi</h3><button type="button" onclick="closeModal('newAnnouncementModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button></div>
        <form id="newAnnouncementForm" class="p-6 space-y-4 text-xs">
            <div><label class="block font-bold text-slate-700 mb-1">Judul Pengumuman *</label><input type="text" name="judul" required class="form-control text-xs font-semibold"></div>
            <div><label class="block font-bold text-slate-700 mb-1">Kategori</label><select name="kategori" class="form-control text-xs font-semibold"><option value="Keuangan">Keuangan &amp; SPP</option><option value="Akademik">Akademik &amp; Praktikum</option><option value="Kegiatan">Kegiatan Sekolah</option></select></div>
            <div><label class="block font-bold text-slate-700 mb-1">Isi Pengumuman *</label><textarea name="isi" rows="4" required class="form-control text-xs"></textarea></div>
            <div class="flex justify-end gap-2"><button type="button" onclick="closeModal('newAnnouncementModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button><button type="submit" class="btn-primary px-5 py-2 text-xs">Terbitkan</button></div>
        </form>
    </div>
</div>

<div id="kelasModal" role="dialog" aria-modal="true" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between"><h3 class="font-extrabold text-sm">Pengaturan Kelas &amp; Tarif SPP</h3><button type="button" onclick="closeModal('kelasModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button></div>
        <form id="kelasForm" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="id_kelas" id="klIdKelas" value="0">
            <input type="hidden" name="jenjang" value="SMK">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div><label for="klTingkat" class="block font-bold text-slate-700 mb-1">Tingkat Kelas *</label><select name="tingkat" id="klTingkat" onchange="suggestKelasName()" class="form-control text-xs font-bold"><option value="X">Kelas X</option><option value="XI">Kelas XI</option><option value="XII">Kelas XII</option></select></div>
                <div><label for="klJurusan" class="block font-bold text-slate-700 mb-1">Kompetensi Keahlian *</label><select name="jurusan" id="klJurusan" onchange="suggestKelasName()" required class="form-control text-xs font-bold"><?php foreach ($officialMajors as $m): ?><option value="<?= htmlspecialchars($m['label']) ?>" data-code="<?= htmlspecialchars($m['code']) ?>"><?= htmlspecialchars($m['code'] . ' - ' . $m['name']) ?></option><?php endforeach; ?></select></div>
            </div>
            <div><label for="klNamaKelas" class="block font-bold text-slate-700 mb-1">Nama Kelas (Rombel) *</label><input type="text" name="nama_kelas" id="klNamaKelas" oninput="this.dataset.manual='1'" required class="form-control text-xs font-bold"></div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div><label for="klSppPokok" class="block font-bold text-slate-700 mb-1">Tarif SPP Pokok (Rp) *</label><input type="number" min="0" step="1000" name="nominal_spp_pokok" id="klSppPokok" oninput="updateKelasTotalPreview()" value="405000" required class="form-control text-xs font-bold tabular-nums"></div>
                <div><label for="klPraktikum" class="block font-bold text-slate-700 mb-1">Biaya Praktikum (Rp) *</label><input type="number" min="0" step="1000" name="nominal_praktikum" id="klPraktikum" oninput="updateKelasTotalPreview()" value="125000" required class="form-control text-xs font-bold tabular-nums"></div>
            </div>
            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between"><span class="font-semibold text-slate-700">Total Tagihan Bulanan:</span><strong id="klTotalPreview" class="text-sm font-extrabold tabular-nums" style="color: var(--status-paid-text);">Rp 530.000</strong></div>
            <div class="flex justify-end gap-2"><button type="button" onclick="closeModal('kelasModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button><button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Data Kelas</button></div>
        </form>
    </div>
</div>

<div id="qrPayModal" role="dialog" aria-modal="true" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full max-h-[92vh] overflow-y-auto">
        <div class="px-6 py-4 modal-header flex items-center justify-between"><h3 class="font-extrabold text-sm">Pembayaran SPP via Kode QR</h3><button type="button" onclick="closeQrPayModal()" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button></div>
        <div class="p-6 text-center">
            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-600"><?= htmlspecialchars(SCHOOL_NAME) ?></p>
            <p id="qrPeriodLabel" class="text-xs font-extrabold uppercase tracking-wide mt-0.5 mb-1" style="color: var(--raksana-blue);">SPP</p>
            <p id="qrAmountLabel" class="text-3xl font-extrabold text-slate-900 mb-4 tabular-nums">Rp 0</p>
            <div class="bg-white border-2 border-slate-300 rounded-xl p-4 inline-block max-w-full mb-4"><div id="qrcodeContainer" class="flex items-center justify-center"></div></div>
            <div id="qrWaitingStatus" class="rounded-lg p-3 text-xs mb-4 flex items-center justify-center gap-2 badge-brand"><span>Menunggu pemindaian QR. Status otomatis berubah menjadi <strong>LUNAS</strong>.</span></div>
            <div id="qrSuccessStatus" class="hidden rounded-lg p-4 mb-4 badge-paid"><div class="font-extrabold text-sm mb-1">PEMBAYARAN TERVERIFIKASI</div><p class="text-xs font-normal">Status tagihan diperbarui menjadi <strong>LUNAS</strong>.</p></div>
            <div class="text-left bg-slate-50 border border-slate-200 rounded-lg p-3 text-[11px] text-slate-700 mb-4"><p class="font-bold text-slate-900 mb-1">Tautan Verifikasi QR:</p><a id="qrDirectLink" href="#" target="_blank" rel="noopener" class="block font-semibold break-all underline max-h-12 overflow-auto" style="color: var(--raksana-blue);"></a></div>
            <div class="flex gap-2"><button type="button" onclick="simulateDirectScan()" id="btnSimScan" class="btn-paid flex-1 py-2.5 px-4 text-xs">Simulasi Hasil Scan (1-Klik)</button><button type="button" onclick="closeQrPayModal()" class="btn-secondary px-4 py-2.5 text-xs">Tutup</button></div>
        </div>
    </div>
</div>

<div id="passwordModal" role="dialog" aria-modal="true" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between"><h3 class="font-extrabold text-sm">Ganti Kata Sandi Akun</h3><button type="button" onclick="closePasswordModal()" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button></div>
        <form id="changePasswordForm" class="p-6 space-y-4">
            <div><label class="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Lama</label><input type="password" name="old_password" required class="form-control text-xs"></div>
            <div><label class="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Baru (Min. 6 karakter)</label><input type="password" name="new_password" required minlength="6" class="form-control text-xs"></div>
            <div><label class="block text-xs font-bold text-slate-700 mb-1">Konfirmasi Kata Sandi Baru</label><input type="password" name="confirm_password" required minlength="6" class="form-control text-xs"></div>
            <div class="flex justify-end gap-2"><button type="button" onclick="closePasswordModal()" class="btn-secondary px-4 py-2 text-xs">Batal</button><button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Kata Sandi</button></div>
        </form>
    </div>
</div>

<div id="receiptModal" role="dialog" aria-modal="true" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-lg w-full overflow-hidden">
        <div id="receiptPrintArea" class="p-6 sm:p-7 bg-white">
            <div class="flex items-start justify-between gap-3 border-b-2 border-slate-900 pb-4 mb-5">
                <div class="flex items-center gap-3">
                    <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="Lambang SMKS Raksana 1 Medan" width="52" height="52" class="w-13 h-13 object-contain shrink-0">
                    <div>
                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-700"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?></p>
                        <h3 class="font-extrabold text-base text-slate-900 leading-tight"><?= htmlspecialchars(SCHOOL_NAME) ?></h3>
                        <p class="text-[11px] text-slate-600 mt-0.5"><?= htmlspecialchars(SCHOOL_ADDRESS_SHORT) ?> • Telp. <?= htmlspecialchars(SCHOOL_PHONE) ?></p>
                    </div>
                </div>
                <span class="px-2.5 py-1 badge-paid text-xs shrink-0">BUKTI LUNAS</span>
            </div>
            <div id="receiptBody" class="space-y-2.5 text-xs"></div>
        </div>
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex justify-end gap-2 no-print">
            <button type="button" onclick="window.print()" class="btn-primary px-4 py-2 text-xs">Cetak / Simpan PDF</button>
            <button type="button" onclick="closeModal('receiptModal')" class="btn-secondary px-4 py-2 text-xs">Tutup</button>
        </div>
    </div>
</div>

<div id="createBillModal" role="dialog" aria-modal="true" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 modal-header flex items-center justify-between"><h3 class="font-extrabold text-sm">Terbitkan Tagihan SPP Baru</h3><button type="button" onclick="closeModal('createBillModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button></div>
        <form id="createBillForm" class="p-6 space-y-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Target Penerima Tagihan</label>
                <select name="target" class="form-control text-xs font-semibold">
                    <option value="all">Seluruh Siswa Aktif <?= htmlspecialchars(SCHOOL_SHORT_NAME) ?></option>
                    <?php foreach ($allKelasList as $k): ?><option value="kelas:<?= (int)$k['id_kelas'] ?>">Kelas <?= htmlspecialchars($k['nama_kelas']) ?> • Siswa Aktif</option><?php endforeach; ?>
                    <?php foreach ($allSiswaList as $s): ?><option value="<?= (int)$s['id_siswa'] ?>"><?= htmlspecialchars($s['nis'] . ' - ' . $s['nama_lengkap'] . ' (' . $s['nama_kelas'] . ')') ?></option><?php endforeach; ?>
                </select>
            </div>
            <fieldset>
                <legend class="text-xs font-bold text-slate-700 mb-2">Durasi Penerbitan</legend>
                <div class="grid grid-cols-3 gap-2">
                    <?php foreach ([1, 6, 12] as $n): ?>
                        <label class="min-h-[44px] flex items-center justify-center gap-2 rounded-lg border border-slate-300 p-2.5 text-xs font-bold has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50"><input type="radio" name="durasi" value="<?= $n ?>" <?= $n === 1 ? 'checked' : '' ?>><span><?= $n ?> Bulan</span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div><label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Jatuh Tempo Pertama</label><input type="date" name="jatuh_tempo" value="<?= date('Y-m-10') ?>" required class="form-control text-xs tabular-nums"></div>
            <div class="p-3 rounded-lg text-xs border" style="background-color: var(--raksana-blue-soft); border-color: var(--raksana-blue-border); color: var(--raksana-navy);"><strong id="billRange" aria-live="polite"></strong><p class="mt-1 font-normal text-slate-700">Bulan yang sudah ditagih otomatis dilewati.</p></div>
            <div class="flex justify-end gap-2"><button type="button" onclick="closeModal('createBillModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button><button type="submit" class="btn-primary px-5 py-2 text-xs">Terbitkan Tagihan</button></div>
        </form>
    </div>
</div>

<div id="reminderModal" role="dialog" aria-modal="true" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between"><h3 class="font-extrabold text-sm">Kirim Pengingat Tagihan SPP</h3><button type="button" onclick="closeModal('reminderModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button></div>
        <form id="reminderForm" class="p-6 space-y-4">
            <input type="hidden" name="id_siswa" id="remIdSiswa">
            <div><label class="block text-xs font-bold text-slate-700 mb-1">Penerima</label><input type="text" id="remTargetName" readonly class="form-control text-xs font-bold"></div>
            <div><label class="block text-xs font-bold text-slate-700 mb-1">Isi Pesan Pengingat *</label><textarea name="pesan" id="remMessage" rows="4" required class="form-control text-xs"></textarea></div>
            <div class="flex justify-end gap-2"><button type="button" onclick="closeModal('reminderModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button><button type="submit" class="btn-warn min-h-[44px] px-5 py-2 text-xs">Kirim Notifikasi</button></div>
        </form>
    </div>
</div>

<script>const BASE_URL = <?= json_encode($baseUrl) ?>;</script>
<script src="assets/js/portal-core.js"></script>
<?php if ($role === 'super_admin'): ?><script src="assets/js/super-admin-akademik.js"></script><?php endif; ?>
<?php if ($role === 'guru'): ?><script src="assets/js/guru-akademik.js"></script><?php if ($waliKelasAktif): ?><script src="assets/js/wali-kelas.js"></script><?php endif; ?><?php endif; ?>
<script src="assets/js/siswa-akademik.js"></script>
<script>
    // ==================== LEGACY CORE HANDLERS (AKUN, KELAS, SPP, QR, KUITANSI, PROFIL) ====================
    function openNewAccountModal() { openModal('newAccountModal'); toggleRoleFields(); }
    function toggleRoleFields() {
        const r = document.getElementById('roleBaruSelect').value;
        document.getElementById('nomorIndukLabel').textContent = r === 'siswa_ortu' ? 'Nomor Induk Siswa (NIS) *' : (r === 'guru' ? 'NIP Guru *' : 'NIP Staf Tata Usaha *');
        document.getElementById('kelasFieldBox').classList.toggle('hidden', r !== 'siswa_ortu');
        document.getElementById('guruWaliFieldBox').classList.toggle('hidden', r !== 'guru');
        document.getElementById('siswaOrtuFields').classList.toggle('hidden', r !== 'siswa_ortu');
        document.getElementById('pegawaiFields').classList.toggle('hidden', r === 'siswa_ortu');
    }
    document.getElementById('newAccountForm')?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'create_account');
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    });
    function openEditAccountModal(d) {
        document.getElementById('editAccIdUser').value = d.id_user;
        document.getElementById('editAccNomorInduk').value = d.nomor_induk;
        document.getElementById('editAccNamaAkun').value = d.nama_akun;
        document.getElementById('editAccStatus').value = d.status_aktif;
        openModal('editAccountModal');
    }
    document.getElementById('editAccountForm')?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'update_account_meta');
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    });
    async function adminResetPassword(idUser, nama) {
        if (!confirm(`Reset kata sandi akun "${nama}" menjadi default (123456)?`)) return;
        const fd = new FormData(); fd.append('action', 'reset_password'); fd.append('id_user', idUser);
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
    }
    async function adminDeleteAccount(idUser, nama) {
        if (!confirm(`Hapus permanen akun "${nama}"?`)) return;
        const fd = new FormData(); fd.append('action', 'delete_account'); fd.append('id_user', idUser);
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    }
    function filterUserTable() {
        const q = document.getElementById('userSearchInput').value.toLowerCase();
        const r = document.getElementById('userRoleFilter').value;
        const s = document.getElementById('userStatusFilter').value;
        let vis = 0;
        document.querySelectorAll('.user-row').forEach(tr => {
            const show = tr.dataset.search.includes(q) && (!r || tr.dataset.role === r) && (s === '' || tr.dataset.status === s);
            tr.style.display = show ? '' : 'none';
            if (show) vis++;
        });
        document.getElementById('userEmptyRow')?.classList.toggle('hidden', vis > 0);
    }
    document.getElementById('newAnnouncementForm')?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'create_announcement');
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    });
    async function deleteAnnouncement(id) {
        if (!confirm('Hapus pengumuman ini?')) return;
        const fd = new FormData(); fd.append('action', 'delete_announcement'); fd.append('id_pengumuman', id);
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    }
    function suggestKelasName() {
        const input = document.getElementById('klNamaKelas');
        if (Number(document.getElementById('klIdKelas').value) > 0 || input.dataset.manual === '1') return;
        const sel = document.getElementById('klJurusan');
        input.value = `${document.getElementById('klTingkat').value} ${sel.options[sel.selectedIndex]?.dataset.code || 'TKJ'} 1`;
    }
    function updateKelasTotalPreview() {
        const spp = Number(document.getElementById('klSppPokok').value || 0);
        const prak = Number(document.getElementById('klPraktikum').value || 0);
        document.getElementById('klTotalPreview').textContent = formatRupiah(spp + prak);
    }
    function openKelasModal(kl = null) {
        const inputNama = document.getElementById('klNamaKelas');
        const selJurusan = document.getElementById('klJurusan');
        if (kl) {
            document.getElementById('klIdKelas').value = kl.id_kelas;
            document.getElementById('klTingkat').value = kl.tingkat;
            inputNama.value = kl.nama_kelas; inputNama.dataset.manual = '1';
            const uj = String(kl.jurusan || '').toUpperCase();
            for (const opt of selJurusan.options) {
                if (opt.value === kl.jurusan || uj.includes('(' + opt.dataset.code + ')')) { selJurusan.value = opt.value; break; }
            }
            document.getElementById('klSppPokok').value = Number(kl.nominal_spp_pokok);
            document.getElementById('klPraktikum').value = Number(kl.nominal_praktikum);
        } else {
            document.getElementById('klIdKelas').value = 0; document.getElementById('klTingkat').value = 'X';
            selJurusan.selectedIndex = 0; inputNama.dataset.manual = '0';
            document.getElementById('klSppPokok').value = 405000; document.getElementById('klPraktikum').value = 125000;
            suggestKelasName();
        }
        updateKelasTotalPreview(); openModal('kelasModal');
    }
    document.getElementById('kelasForm')?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'save_kelas');
        const json = await postApi('api/admin_master.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    });

    // Multi-bulan & QR
    let qrPollingTimer = null, activeQrBill = null;
    const choices = [...document.querySelectorAll('.billChoice')];
    function selectBills(checked) { choices.forEach(b => b.checked = checked); updateBills(); }
    function updateBills() {
        const selected = choices.filter(b => b.checked);
        const total = selected.reduce((sum, b) => sum + Number(b.dataset.total), 0);
        const all = document.getElementById('allBills');
        if (all) { all.checked = choices.length > 0 && selected.length === choices.length; all.indeterminate = selected.length > 0 && !all.checked; }
        const sumEl = document.getElementById('billSummary');
        if (sumEl) sumEl.textContent = selected.length > 24 ? 'Pilih maksimal 24 bulan' : selected.length + ' bulan • ' + formatRupiah(total);
        const payBtn = document.getElementById('payBills');
        if (payBtn) payBtn.disabled = !selected.length || selected.length > 24;
        return { selected, total };
    }
    function paySelected() {
        const { selected, total } = updateBills();
        if (!selected.length || selected.length > 24) return;
        openQrPayModal({ id_tagihan: selected.map(b => b.value).join(','), qr_token: selected.map(b => b.dataset.token).join(','), bulan: selected.map(b => b.dataset.month).join(', '), total_tagihan: total });
    }
    function openQrPayModal(tagihan) {
        activeQrBill = tagihan;
        document.getElementById('qrPeriodLabel').textContent = 'SPP PERIODE ' + String(tagihan.bulan).toUpperCase();
        document.getElementById('qrAmountLabel').textContent = formatRupiah(tagihan.total_tagihan);
        document.getElementById('qrWaitingStatus').classList.remove('hidden');
        document.getElementById('qrSuccessStatus').classList.add('hidden');
        const simBtn = document.getElementById('btnSimScan'); simBtn.classList.remove('hidden'); simBtn.disabled = false;
        const scanUrl = BASE_URL + '/scan_pay.php?token=' + encodeURIComponent(tagihan.qr_token);
        const dl = document.getElementById('qrDirectLink'); dl.href = scanUrl; dl.textContent = scanUrl;
        const qrBox = document.getElementById('qrcodeContainer'); qrBox.innerHTML = '';
        if (window.QRCode) new QRCode(qrBox, { text: scanUrl, width: 260, height: 260, colorDark: "#0D153C", colorLight: "#ffffff", correctLevel: QRCode.CorrectLevel.M });
        openModal('qrPayModal');
        if (qrPollingTimer) clearInterval(qrPollingTimer);
        qrPollingTimer = setInterval(async () => {
            const json = await getApi('api/spp_actions.php?action=check_qr_status&id_tagihan=' + encodeURIComponent(tagihan.id_tagihan));
            if (activeQrBill !== tagihan) return;
            if (json.status && json.data.status_bayar === 'Lunas') {
                clearInterval(qrPollingTimer);
                document.getElementById('qrWaitingStatus').classList.add('hidden');
                document.getElementById('qrSuccessStatus').classList.remove('hidden');
                simBtn.classList.add('hidden');
                setTimeout(() => location.reload(), 1400);
            }
        }, 2000);
    }
    function closeQrPayModal() { activeQrBill = null; if (qrPollingTimer) clearInterval(qrPollingTimer); closeModal('qrPayModal'); }
    async function simulateDirectScan() {
        if (!activeQrBill) return;
        document.getElementById('btnSimScan').disabled = true;
        const res = await fetch(BASE_URL + '/scan_pay.php?token=' + encodeURIComponent(activeQrBill.qr_token));
        if (!res.ok) { closeQrPayModal(); showToast('Simulasi gagal.', 'error'); }
    }

    // Password, Foto, Profil
    function openPasswordModal() { openModal('passwordModal'); }
    function closePasswordModal() { closeModal('passwordModal'); }
    document.getElementById('changePasswordForm')?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'change_password');
        const json = await postApi('api/profile.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) { e.target.reset(); closePasswordModal(); }
    });
    document.getElementById('uploadPhotoForm')?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'upload_photo');
        const json = await postApi('api/profile.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    });
    document.getElementById('updateContactForm')?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'update_contact');
        const json = await postApi('api/profile.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    });

    // Kuitansi, Billing, Admin TU, Reminder
    async function openReceiptModal(idTagihan) {
        const json = await getApi('api/spp_actions.php?action=get_receipt&id_tagihan=' + encodeURIComponent(idTagihan));
        if (!json.status) { showToast(json.message, 'error'); return; }
        const d = json.data;
        document.getElementById('receiptBody').innerHTML = `
            <div class="flex justify-between gap-3"><span class="text-slate-600">No. Kuitansi</span><span class="font-bold tabular-nums">${escapeHtml(d.no_kuitansi)}</span></div>
            <div class="flex justify-between gap-3"><span class="text-slate-600">Kode Tagihan</span><span class="font-bold tabular-nums">${escapeHtml(d.kode_tagihan)}</span></div>
            <div class="flex justify-between gap-3"><span class="text-slate-600">Nama Siswa</span><span class="font-bold text-right">${escapeHtml(d.nama_lengkap)}</span></div>
            <div class="flex justify-between gap-3"><span class="text-slate-600">NIS / NISN</span><span class="font-semibold tabular-nums">${escapeHtml(d.nis)} / ${escapeHtml(d.nisn)}</span></div>
            <div class="flex justify-between gap-3"><span class="text-slate-600">Kelas &amp; Kompetensi</span><span class="font-semibold text-right">${escapeHtml(d.nama_kelas)} • ${escapeHtml(d.jurusan)}</span></div>
            <div class="flex justify-between gap-3"><span class="text-slate-600">Periode SPP</span><span class="font-bold">${escapeHtml(d.bulan)} (TA ${escapeHtml(d.tahun_ajaran)})</span></div>
            <div class="border-t border-dashed border-slate-300 pt-2 mt-2 space-y-1">
                <div class="flex justify-between gap-3"><span class="text-slate-600">SPP Pokok</span><span class="font-semibold tabular-nums">${formatRupiah(d.nominal_spp)}</span></div>
                <div class="flex justify-between gap-3"><span class="text-slate-600">Biaya Praktikum</span><span class="font-semibold tabular-nums">${formatRupiah(d.nominal_praktikum)}</span></div>
            </div>
            <div class="flex justify-between gap-3"><span class="text-slate-600">Metode</span><span class="font-semibold">${escapeHtml(d.metode_bayar)}</span></div>
            <div class="flex justify-between gap-3"><span class="text-slate-600">Verifikator</span><span class="font-semibold">${escapeHtml(d.verifikator)}</span></div>
            <div class="border-t-2 border-slate-900 pt-3 mt-3 flex justify-between items-center"><span class="font-extrabold">TOTAL DIBAYAR</span><span class="text-lg font-extrabold tabular-nums" style="color: var(--status-paid-text);">${formatRupiah(d.jumlah_bayar)}</span></div>
        `;
        openModal('receiptModal');
    }
    const createBillForm = document.getElementById('createBillForm');
    function openBilling(target) {
        if (!createBillForm) return;
        createBillForm.reset(); createBillForm.elements.target.value = target; previewPeriod(); openModal('createBillModal');
    }
    function previewPeriod() {
        if (!createBillForm) return;
        const start = createBillForm.elements.jatuh_tempo.valueAsDate;
        const label = document.getElementById('billRange');
        if (!start) { label.textContent = ''; return; }
        const months = Number(createBillForm.elements.durasi.value);
        const end = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + months - 1, 1));
        const fmt = d => d.toLocaleDateString('id-ID', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        label.textContent = 'Periode Tagihan: ' + fmt(start) + (months > 1 ? ' s.d. ' + fmt(end) : '');
    }
    createBillForm?.addEventListener('input', previewPeriod);
    createBillForm?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'create_bill');
        const json = await postApi('api/spp_actions.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 700);
    });
    async function adminConfirmPaid(idTagihan) {
        if (!confirm('Konfirmasi bahwa pembayaran SPP siswa ini telah diterima di loket TU?')) return;
        const fd = new FormData(); fd.append('action', 'confirm_payment'); fd.append('id_tagihan', idTagihan); fd.append('metode_bayar', 'Tunai Loket TU');
        const json = await postApi('api/spp_actions.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) setTimeout(() => location.reload(), 600);
    }
    function filterAdminTable() {
        const q = document.getElementById('adminSearch').value.toLowerCase();
        const j = document.getElementById('adminFilterJurusan').value;
        const s = document.getElementById('adminFilterStatus').value;
        let vis = 0;
        document.querySelectorAll('.admin-row').forEach(tr => {
            const show = tr.dataset.search.includes(q) && (!j || tr.dataset.jurusan === j) && (!s || tr.dataset.status === s);
            tr.style.display = show ? '' : 'none';
            if (show) vis++;
        });
        document.getElementById('adminEmptyRow')?.classList.toggle('hidden', vis > 0);
    }
    function openReminderModal(idSiswa, namaSiswa, nominal) {
        document.getElementById('remIdSiswa').value = idSiswa;
        document.getElementById('remTargetName').value = namaSiswa;
        document.getElementById('remMessage').value = `Yth. Bapak/Ibu Orang Tua/Wali dari ${namaSiswa}, kami menginformasikan terdapat tagihan SPP di SMKS Raksana 1 Medan sebesar ${nominal} yang belum terselesaikan. Mohon melakukan pembayaran melalui Portal SPP atau Loket Tata Usaha. Terima kasih.`;
        openModal('reminderModal');
    }
    document.getElementById('reminderForm')?.addEventListener('submit', async (e) => {
        e.preventDefault(); const fd = new FormData(e.target); fd.append('action', 'send_reminder');
        const json = await postApi('api/spp_actions.php', fd);
        showToast(json.message, json.status ? 'success' : 'error');
        if (json.status) closeModal('reminderModal');
    });
</script>
</body>
</html>
