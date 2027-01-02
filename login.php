<?php
require_once __DIR__ . '/config/database.php';
if (isset($_SESSION['id_user'])) {
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Portal Informasi &amp; SPP - <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= htmlspecialchars(SCHOOL_FAVICON) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest" defer></script>
    <link rel="stylesheet" href="assets/css/theme.css">
</head>
<body class="min-h-screen flex flex-col justify-between p-4 sm:p-6 lg:p-8">

    <main class="flex-1 flex items-center justify-center my-auto">
        <div class="max-w-5xl w-full bg-white rounded-2xl overflow-hidden grid grid-cols-1 lg:grid-cols-12 border border-slate-200" style="box-shadow: var(--shadow-elevated);">

            <!-- Panel Kiri: Identitas Resmi SMKS Raksana 1 Medan & Akses Cepat Akun Uji -->
            <section aria-label="Profil Sekolah dan Akun Uji" class="lg:col-span-5 surface-navy p-6 sm:p-8 flex flex-col justify-between border-t-4 lg:border-t-0 lg:border-l-4" style="border-color: var(--raksana-gold);">
                <div>
                    <div class="flex items-center gap-3.5 pb-5 mb-5 border-b" style="border-color: var(--raksana-navy-border);">
                        <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="Lambang Resmi Yayasan Pendidikan Raksana Medan" width="60" height="60" fetchpriority="high" class="w-14 h-14 sm:w-15 sm:h-15 object-contain shrink-0">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--raksana-gold);"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?></p>
                            <h1 class="font-extrabold text-lg sm:text-xl text-white leading-tight"><?= htmlspecialchars(SCHOOL_NAME) ?></h1>
                            <p class="text-xs text-slate-300 mt-0.5">NPSN <?= htmlspecialchars(SCHOOL_NPSN) ?> • <?= htmlspecialchars(SCHOOL_ACCREDITATION) ?></p>
                        </div>
                    </div>

                    <h2 class="text-base sm:text-lg font-bold text-white leading-snug mb-2">Sistem Informasi Akademik &amp; Pembayaran SPP</h2>
                    <p class="text-xs text-slate-300 leading-relaxed mb-4">
                        Gunakan <strong>NIS</strong> untuk akun terpadu Siswa &amp; Orang Tua, atau <strong>NIP</strong> untuk Administrator Sekolah, Staf Tata Usaha, dan Guru.
                    </p>

                    <!-- Kompetensi Keahlian Resmi -->
                    <div class="mb-5">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-300 mb-2">Kompetensi Keahlian</p>
                        <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                            <?php foreach (SCHOOL_MAJORS as $code => $name): ?>
                                <div class="px-2.5 py-1.5 rounded surface-navy-card text-slate-200 truncate" title="<?= htmlspecialchars($name . ' (' . $code . ')') ?>">
                                    <strong style="color: var(--raksana-gold);"><?= htmlspecialchars($code) ?></strong> • <?= htmlspecialchars($name) ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Akses Cepat 4 Peran Pengguna -->
                    <div class="rounded-xl p-3.5 surface-navy-card">
                        <p class="text-[11px] font-bold uppercase tracking-wider mb-2.5" style="color: var(--raksana-gold);">
                            Akses Cepat 4 Hak Akses Uji (Sandi: 123456)
                        </p>
                        <div class="space-y-2 text-xs">
                            <button type="button" onclick="fillLogin('198001012005011001')" class="w-full min-h-[46px] text-left px-3 py-2 rounded-lg bg-white/10 hover:bg-white/15 border border-white/15 transition flex items-center justify-between gap-2">
                                <span class="min-w-0">
                                    <span class="font-bold text-white block truncate">1. Super Admin Sekolah</span>
                                    <span class="text-slate-300 text-[11px] block truncate tabular-nums">NIP: 198001012005011001 • Drs. H. Ahmad Fauzan</span>
                                </span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-white text-slate-900 shrink-0">NIP</span>
                            </button>

                            <button type="button" onclick="fillLogin('198504122010012018')" class="w-full min-h-[46px] text-left px-3 py-2 rounded-lg bg-white/5 hover:bg-white/15 border border-white/10 transition flex items-center justify-between gap-2">
                                <span class="min-w-0">
                                    <span class="font-bold text-white block truncate">2. Admin Tata Usaha / Bendahara</span>
                                    <span class="text-slate-300 text-[11px] block truncate tabular-nums">NIP: 198504122010012018 • Dra. Siti Aminah</span>
                                </span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-white/20 text-white shrink-0">NIP</span>
                            </button>

                            <button type="button" onclick="fillLogin('198809212014021004')" class="w-full min-h-[46px] text-left px-3 py-2 rounded-lg bg-white/5 hover:bg-white/15 border border-white/10 transition flex items-center justify-between gap-2">
                                <span class="min-w-0">
                                    <span class="font-bold text-white block truncate">3. Guru &amp; Wali Kelas XI TKR 1</span>
                                    <span class="text-slate-300 text-[11px] block truncate tabular-nums">NIP: 198809212014021004 • Budi Santoso, M.Si.</span>
                                </span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-white/20 text-white shrink-0">NIP</span>
                            </button>

                            <button type="button" onclick="fillLogin('242510102')" class="w-full min-h-[46px] text-left px-3 py-2 rounded-lg bg-white/5 hover:bg-white/15 border border-white/10 transition flex items-center justify-between gap-2">
                                <span class="min-w-0">
                                    <span class="font-bold text-white block truncate">4. Siswa &amp; Orang Tua (XI TKJ 1)</span>
                                    <span class="text-slate-300 text-[11px] block truncate tabular-nums">NIS: 242510102 • Nadia Putri Ramadhani</span>
                                </span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold shrink-0" style="background-color: var(--raksana-gold); color: #0F172A;">NIS</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="pt-5 mt-5 border-t text-[11px] text-slate-300 space-y-0.5" style="border-color: var(--raksana-navy-border);">
                    <p class="font-semibold text-white"><?= htmlspecialchars(SCHOOL_ADDRESS_SHORT) ?></p>
                    <p>Telp. <?= htmlspecialchars(SCHOOL_PHONE) ?> • WA <?= htmlspecialchars(SCHOOL_WHATSAPP) ?></p>
                </div>
            </section>

            <!-- Panel Kanan: Formulir Autentikasi -->
            <section aria-label="Formulir Masuk Portal" class="lg:col-span-7 p-6 sm:p-10 lg:p-12 flex flex-col justify-center bg-white">
                <div class="max-w-md mx-auto w-full">
                    <div class="mb-7">
                        <span class="inline-block px-2.5 py-1 text-[11px] badge-brand mb-2.5">Portal Resmi Tahun Ajaran <?= htmlspecialchars(SCHOOL_ACADEMIC_YEAR) ?></span>
                        <h2 class="text-2xl font-extrabold text-slate-900 mb-1.5">Masuk ke Portal Sekolah</h2>
                        <p class="text-sm text-slate-600">Masukkan Nomor Induk (NIS atau NIP) beserta kata sandi akun Anda.</p>
                    </div>

                    <div id="alertBox" role="alert" aria-live="polite" class="hidden mb-5 p-3.5 rounded-lg text-sm font-semibold border"></div>

                    <form id="loginForm" class="space-y-5" novalidate>
                        <div>
                            <label for="nomor_induk" class="block text-xs font-bold uppercase tracking-wide text-slate-700 mb-2">
                                Nomor Induk (NIS Siswa / NIP Pegawai)
                            </label>
                            <div class="relative">
                                <i data-lucide="id-card" aria-hidden="true" class="w-5 h-5 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                                <input
                                    type="text"
                                    id="nomor_induk"
                                    name="nomor_induk"
                                    autocomplete="username"
                                    required
                                    placeholder="Contoh: 242510102 atau 198001012005011001"
                                    class="form-control pl-11 pr-4 font-semibold tabular-nums"
                                >
                            </div>
                        </div>

                        <div>
                            <label for="password" class="block text-xs font-bold uppercase tracking-wide text-slate-700 mb-2">
                                Kata Sandi
                            </label>
                            <div class="relative">
                                <i data-lucide="lock" aria-hidden="true" class="w-5 h-5 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    autocomplete="current-password"
                                    required
                                    placeholder="Masukkan kata sandi akun"
                                    class="form-control pl-11 pr-12 font-semibold"
                                >
                                <button
                                    type="button"
                                    id="togglePassBtn"
                                    onclick="togglePass()"
                                    aria-label="Tampilkan kata sandi"
                                    aria-pressed="false"
                                    class="w-11 h-11 absolute right-0.5 top-1/2 -translate-y-1/2 flex items-center justify-center text-slate-600 hover:text-slate-900 rounded-lg"
                                >
                                    <i data-lucide="eye" aria-hidden="true" class="w-5 h-5"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" id="btnSubmit" class="btn-primary w-full px-5 py-3 text-sm flex items-center justify-center gap-2">
                            <i data-lucide="log-in" aria-hidden="true" class="w-5 h-5"></i>
                            <span>Masuk ke Portal SPP</span>
                        </button>
                    </form>

                    <div class="mt-7 pt-5 border-t border-slate-200 text-xs text-slate-600 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <span>Kendala akses akun? Hubungi Loket Tata Usaha.</span>
                        <span class="font-semibold text-slate-700"><?= htmlspecialchars(SCHOOL_MOTTO) ?></span>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <footer class="text-center text-xs text-slate-600 pt-4">
        &copy; <?= date('Y') ?> <strong><?= htmlspecialchars(SCHOOL_NAME) ?></strong> • <?= htmlspecialchars(SCHOOL_FOUNDATION) ?> • <?= htmlspecialchars(SCHOOL_ADDRESS_SHORT) ?>
    </footer>

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            if (window.lucide) lucide.createIcons();
        });

        function fillLogin(id) {
            const ni = document.getElementById('nomor_induk');
            const pw = document.getElementById('password');
            ni.value = id;
            pw.value = '123456';
            ni.focus();
        }

        function togglePass() {
            const p = document.getElementById('password');
            const btn = document.getElementById('togglePassBtn');
            const showing = p.type === 'password';
            p.type = showing ? 'text' : 'password';
            btn.setAttribute('aria-pressed', showing ? 'true' : 'false');
            btn.setAttribute('aria-label', showing ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        }

        function showAlert(type, text) {
            const alertBox = document.getElementById('alertBox');
            alertBox.className = 'mb-5 p-3.5 rounded-lg text-sm font-semibold border ';
            if (type === 'success') {
                alertBox.classList.add('badge-paid');
            } else {
                alertBox.classList.add('badge-unpaid');
            }
            alertBox.textContent = text;
        }

        document.getElementById('loginForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const ni = document.getElementById('nomor_induk').value.trim();
            const pw = document.getElementById('password').value;
            if (!ni || !pw) {
                showAlert('error', 'Nomor Induk (NIS/NIP) dan Kata Sandi wajib diisi.');
                return;
            }

            const btn = document.getElementById('btnSubmit');
            btn.disabled = true;
            btn.innerHTML = '<span>Memverifikasi kredensial...</span>';

            const fd = new FormData(e.target);
            fd.append('action', 'login');

            try {
                const res = await fetch('api/auth.php', { method: 'POST', body: fd });
                const json = await res.json();
                if (json.status) {
                    showAlert('success', json.message);
                    setTimeout(() => window.location.href = 'index.php', 500);
                } else {
                    showAlert('error', json.message);
                    btn.disabled = false;
                    btn.innerHTML = '<i data-lucide="log-in" aria-hidden="true" class="w-5 h-5"></i><span>Masuk ke Portal SPP</span>';
                    if (window.lucide) lucide.createIcons();
                }
            } catch (err) {
                showAlert('error', 'Tidak dapat terhubung ke server aplikasi. Pastikan layanan Apache dan PostgreSQL aktif.');
                btn.disabled = false;
                btn.innerHTML = '<i data-lucide="log-in" aria-hidden="true" class="w-5 h-5"></i><span>Masuk ke Portal SPP</span>';
                if (window.lucide) lucide.createIcons();
            }
        });
    </script>
</body>
</html>
