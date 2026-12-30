/* ==========================================================================
   Portal Core JS - CSRF Fetch, Modal, Collapsible Sidebar, Toast, Pagination
   ========================================================================== */

window.PORTAL_CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

function escapeHtml(val) {
    const div = document.createElement('div');
    div.textContent = val ?? '';
    return div.innerHTML;
}

function formatRupiah(angka) {
    return 'Rp ' + Number(angka || 0).toLocaleString('id-ID');
}

function showToast(message, type = 'success') {
    const box = document.getElementById('toastBanner');
    if (!box) return;
    box.className = 'fixed top-4 right-4 z-[80] max-w-sm px-4 py-3 rounded-xl border text-xs font-bold shadow-lg ';
    box.classList.add(type === 'error' ? 'badge-unpaid' : (type === 'warn' ? 'badge-warn' : 'badge-paid'));
    box.textContent = message;
    clearTimeout(window.__toastTimer);
    window.__toastTimer = setTimeout(() => box.classList.add('hidden'), 4500);
}

async function getApi(url) {
    try {
        const res = await fetch(url, { credentials: 'same-origin' });
        return await res.json();
    } catch (err) {
        return { status: false, message: 'Gagal memuat data dari server.' };
    }
}

async function postApi(url, formData) {
    try {
        if (formData instanceof FormData && window.PORTAL_CSRF && !formData.has('csrf_token')) {
            formData.append('csrf_token', window.PORTAL_CSRF);
        }
        const res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: window.PORTAL_CSRF ? { 'X-CSRF-Token': window.PORTAL_CSRF } : {},
            body: formData
        });
        return await res.json();
    } catch (err) {
        return { status: false, message: 'Gagal terhubung ke server aplikasi.' };
    }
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
    document.getElementById('sidebar')?.classList.remove('-translate-x-full');
    document.getElementById('sidebarOverlay')?.classList.remove('hidden');
    document.getElementById('mobileMenuBtn')?.setAttribute('aria-expanded', 'true');
}

function closeSidebar() {
    document.getElementById('sidebar')?.classList.add('-translate-x-full');
    document.getElementById('sidebarOverlay')?.classList.add('hidden');
    document.getElementById('mobileMenuBtn')?.setAttribute('aria-expanded', 'false');
}

function toggleProfileDropdown() {
    const dd = document.getElementById('profileDropdown');
    const btn = document.getElementById('profileMenuBtn');
    if (!dd || !btn) return;
    const willOpen = dd.classList.contains('hidden');
    dd.classList.toggle('hidden');
    btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
}

function closeProfileDropdown() {
    document.getElementById('profileDropdown')?.classList.add('hidden');
    document.getElementById('profileMenuBtn')?.setAttribute('aria-expanded', 'false');
}

function toggleNavGroup(groupId) {
    const panel = document.getElementById('nav-group-' + groupId);
    const btn = document.getElementById('nav-group-btn-' + groupId);
    if (!panel || !btn) return;
    const isHidden = panel.classList.toggle('hidden');
    btn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
    const chev = btn.querySelector('.nav-group-chevron');
    if (chev) chev.style.transform = isHidden ? 'rotate(-90deg)' : 'rotate(0deg)';
}

function renderPagination(containerId, totalItems, pageSize, currentPage, onPageChange) {
    const el = document.getElementById(containerId);
    if (!el) return;
    const totalPages = Math.max(1, Math.ceil(totalItems / pageSize));
    if (totalItems <= pageSize) {
        el.innerHTML = `<span class="text-xs text-slate-600">Menampilkan ${totalItems} data</span>`;
        return;
    }
    const start = (currentPage - 1) * pageSize + 1;
    const end = Math.min(totalItems, currentPage * pageSize);
    el.innerHTML = `
        <span class="text-xs text-slate-600 tabular-nums">Menampilkan ${start}-${end} dari ${totalItems} data</span>
        <div class="inline-flex items-center gap-1.5">
            <button type="button" ${currentPage <= 1 ? 'disabled' : ''} data-pg="${currentPage - 1}" class="btn-secondary min-h-[34px] px-3 py-1 text-xs">Sebelumnya</button>
            <span class="text-xs font-bold text-slate-800 px-2 tabular-nums">Hal ${currentPage} / ${totalPages}</span>
            <button type="button" ${currentPage >= totalPages ? 'disabled' : ''} data-pg="${currentPage + 1}" class="btn-secondary min-h-[34px] px-3 py-1 text-xs">Berikutnya</button>
        </div>
    `;
    el.querySelectorAll('button[data-pg]').forEach(btn => {
        btn.addEventListener('click', () => onPageChange(Number(btn.dataset.pg)));
    });
}

document.addEventListener('click', (e) => {
    const dd = document.getElementById('profileDropdown');
    const btn = document.getElementById('profileMenuBtn');
    if (dd && btn && !dd.classList.contains('hidden') && !dd.contains(e.target) && !btn.contains(e.target)) {
        closeProfileDropdown();
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeProfileDropdown();
        closeSidebar();
        if (typeof closeQrPayModal === 'function') closeQrPayModal();
        document.querySelectorAll('.app-modal').forEach(m => m.classList.add('hidden'));
    }
});

window.PORTAL_TAB_HANDLERS = window.PORTAL_TAB_HANDLERS || [];
function registerTabHandler(fn) {
    window.PORTAL_TAB_HANDLERS.push(fn);
}

const PORTAL_TAB_TITLES = {
    dashboard: 'Beranda Portal',
    kelola_akun: 'Kelola Akun & Hak Akses Pengguna',
    kelola_guru: 'Manajemen Data Guru, Mapel & Penugasan',
    kelola_jadwal: 'Manajemen Jadwal Pelajaran',
    kelola_info: 'Master Kelas, Tarif SPP & Pengumuman',
    spp: 'Pembayaran & Administrasi SPP',
    pengumuman: 'Papan Pengumuman Resmi',
    profil: 'Profil & Keamanan Akun',
    notifikasi: 'Pusat Notifikasi',
    // Guru
    guru_jadwal: 'Jadwal Mengajar Mingguan',
    guru_kelas: 'Kelas Saya & Mata Pelajaran Diampu',
    guru_absensi: 'Absensi Siswa per Mata Pelajaran',
    guru_nilai: 'Manajemen Nilai & Ketuntasan Siswa',
    guru_tugas: 'Tugas & Materi Pembelajaran',
    guru_jurnal: 'Jurnal Mengajar Harian',
    guru_lap_absensi: 'Laporan & Rekap Absensi',
    guru_lap_nilai: 'Laporan Nilai Semester',
    guru_lap_mengajar: 'Laporan Jurnal Mengajar',
    // Kelas Binaan (Khusus Wali Kelas)
    wali_siswa: 'Kelas Binaan - Data Siswa & Orang Tua',
    wali_absensi: 'Kelas Binaan - Rekap Kehadiran Seluruh Mapel',
    wali_nilai: 'Kelas Binaan - Rekap Nilai Seluruh Mapel',
    wali_catatan: 'Kelas Binaan - Catatan, Prestasi & Pelanggaran',
    wali_rapor: 'Kelas Binaan - Rapor Semester Siswa',
    wali_spp: 'Kelas Binaan - Monitoring Pembayaran SPP',
    wali_pengingat: 'Kelas Binaan - Pengingat & Pemberitahuan Orang Tua',
    // Siswa & Orang Tua
    siswa_jadwal: 'Jadwal Pelajaran & Guru Pengampu',
    siswa_absensi: 'Absensi & Persentase Kehadiran Saya',
    siswa_nilai: 'Nilai Akademik Dipublikasikan',
    siswa_tugas: 'Tugas & Materi Pembelajaran',
    siswa_rapor: 'Rapor Semester',
    siswa_catatan: 'Catatan Wali Kelas, Prestasi & Kedisiplinan',
};

function switchTab(tabName) {
    document.querySelectorAll('.tab-section').forEach(el => el.classList.add('hidden'));
    const target = document.getElementById('tab-' + tabName);
    if (target) target.classList.remove('hidden');

    document.querySelectorAll('.nav-item').forEach(btn => btn.classList.remove('is-active'));
    const activeBtn = document.getElementById('nav-' + tabName);
    if (activeBtn) {
        activeBtn.classList.add('is-active');
        const parentGroup = activeBtn.closest('[id^="nav-group-"]');
        if (parentGroup && parentGroup.classList.contains('hidden')) {
            const gid = parentGroup.id.replace('nav-group-', '');
            toggleNavGroup(gid);
        }
    }

    const titleEl = document.getElementById('pageTitle');
    if (titleEl) titleEl.textContent = PORTAL_TAB_TITLES[tabName] || 'Portal SMKS Raksana 1 Medan';
    closeSidebar();

    window.PORTAL_TAB_HANDLERS.forEach(fn => {
        try { fn(tabName); } catch (e) { console.error(e); }
    });
}

window.addEventListener('DOMContentLoaded', () => {
    if (window.lucide) lucide.createIcons();
    window.PORTAL_TAB_HANDLERS.forEach(fn => {
        try { fn('dashboard'); } catch (e) {}
    });
});
