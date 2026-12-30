<?php if ($role === 'super_admin'): ?>
<!-- ========================================================================= -->
<!-- TAB SUPER ADMIN: MANAJEMEN DATA GURU, MAPEL, PENUGASAN & PERIODE          -->
<!-- ========================================================================= -->
<section id="tab-kelola_guru" class="tab-section hidden space-y-6">
    <!-- Filter Periode & Sub-Navigasi -->
    <div class="raksana-card p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <span class="inline-block px-2.5 py-0.5 badge-gold text-[11px] mb-1">Entitas Guru &amp; Wali Kelas</span>
            <h2 class="text-lg font-extrabold text-slate-900">Manajemen Guru, Mata Pelajaran &amp; Penugasan</h2>
            <p class="text-xs text-slate-600 mt-0.5">Kelola data guru, penugasan mengajar lintas kelas/mapel, serta penunjukan opsional sebagai Wali Kelas per semester.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <label for="saSemesterSelect" class="text-xs font-bold text-slate-700">Periode:</label>
            <select id="saSemesterSelect" onchange="saLoadOverview(this.value)" class="form-control !w-auto text-xs font-bold min-h-[40px]"></select>
            <button type="button" onclick="openGuruFormModal()" class="btn-primary px-4 py-2 text-xs inline-flex items-center gap-1.5">
                <i data-lucide="user-plus" aria-hidden="true" class="w-4 h-4"></i>
                <span>Tambah Guru</span>
            </button>
        </div>
    </div>

    <!-- Sub-tab switcher -->
    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Submenu Manajemen Guru">
        <button type="button" onclick="saSwitchSub('guru')" id="sa-subbtn-guru" class="sa-subbtn btn-navy min-h-[40px] px-4 py-2 text-xs">1. Data Guru</button>
        <button type="button" onclick="saSwitchSub('mapel')" id="sa-subbtn-mapel" class="sa-subbtn btn-secondary min-h-[40px] px-4 py-2 text-xs">2. Mata Pelajaran</button>
        <button type="button" onclick="saSwitchSub('penugasan')" id="sa-subbtn-penugasan" class="sa-subbtn btn-secondary min-h-[40px] px-4 py-2 text-xs">3. Penugasan Mengajar</button>
        <button type="button" onclick="saSwitchSub('wali')" id="sa-subbtn-wali" class="sa-subbtn btn-secondary min-h-[40px] px-4 py-2 text-xs">4. Penugasan Wali Kelas</button>
        <button type="button" onclick="saSwitchSub('periode')" id="sa-subbtn-periode" class="sa-subbtn btn-secondary min-h-[40px] px-4 py-2 text-xs">5. Tahun Ajaran &amp; Semester</button>
    </div>

    <!-- SUB 1: DATA GURU -->
    <div id="sa-sub-guru" class="sa-subpanel raksana-card p-6 space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label for="saGuruSearch" class="block text-xs font-bold text-slate-700 mb-1">Cari Nama / NIP / Mapel</label>
                <input id="saGuruSearch" type="text" oninput="saRenderGuruTable(1)" placeholder="Ketik nama guru atau NIP..." class="form-control text-xs font-semibold">
            </div>
            <div>
                <label for="saGuruStatusFilter" class="block text-xs font-bold text-slate-700 mb-1">Status Guru</label>
                <select id="saGuruStatusFilter" onchange="saRenderGuruTable(1)" class="form-control text-xs font-semibold">
                    <option value="">Semua Status</option>
                    <option value="1">Aktif</option>
                    <option value="0">Nonaktif</option>
                </select>
            </div>
            <div>
                <label for="saGuruWaliFilter" class="block text-xs font-bold text-slate-700 mb-1">Peran Tambahan</label>
                <select id="saGuruWaliFilter" onchange="saRenderGuruTable(1)" class="form-control text-xs font-semibold">
                    <option value="">Semua Guru</option>
                    <option value="wali">Guru Merangkap Wali Kelas</option>
                    <option value="biasa">Guru Mata Pelajaran (Non-Wali)</option>
                </select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Guru &amp; NIP/NUPTK</th>
                        <th class="py-3 px-4">Kontak</th>
                        <th class="py-3 px-4">Mapel &amp; Kelas Diampu</th>
                        <th class="py-3 px-4">Status Wali Kelas</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="saGuruTableBody">
                    <tr><td colspan="6" class="py-6 text-center text-xs text-slate-600">Memuat data guru...</td></tr>
                </tbody>
            </table>
        </div>
        <div id="saGuruPagination" class="flex flex-wrap items-center justify-between gap-2 pt-2"></div>
    </div>

    <!-- SUB 2: MATA PELAJARAN -->
    <div id="sa-sub-mapel" class="sa-subpanel hidden raksana-card p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="font-extrabold text-base text-slate-900">Master Mata Pelajaran SMKS Raksana 1 Medan</h3>
                <p class="text-xs text-slate-600">Kelompok Umum, Kejuruan (TKJ, TBSM, TITL, TKR), dan Muatan Lokal beserta KKM default.</p>
            </div>
            <button type="button" onclick="openMapelModal()" class="btn-primary px-4 py-2 text-xs inline-flex items-center gap-1.5 shrink-0">
                <i data-lucide="plus" aria-hidden="true" class="w-4 h-4"></i>
                <span>Tambah Mata Pelajaran</span>
            </button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Kode</th>
                        <th class="py-3 px-4">Nama Mata Pelajaran</th>
                        <th class="py-3 px-4">Kelompok</th>
                        <th class="py-3 px-4">Target Jurusan</th>
                        <th class="py-3 px-4">KKM</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="saMapelTableBody"></tbody>
            </table>
        </div>
    </div>

    <!-- SUB 3: PENUGASAN MENGAJAR (MANY-TO-MANY) -->
    <div id="sa-sub-penugasan" class="sa-subpanel hidden raksana-card p-6 space-y-5">
        <div class="border-b border-slate-200 pb-4">
            <h3 class="font-extrabold text-base text-slate-900">Penugasan Guru Mengajar ke Kelas &amp; Mata Pelajaran</h3>
            <p class="text-xs text-slate-600 mt-0.5">Satu guru dapat mengampu beberapa mata pelajaran di banyak kelas, dan satu kelas dapat diajar banyak guru mata pelajaran.</p>
        </div>
        <form id="saPenugasanForm" class="grid grid-cols-1 lg:grid-cols-12 gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs">
            <div class="lg:col-span-4">
                <label for="pgGuruSelect" class="block font-bold text-slate-700 mb-1">Pilih Guru *</label>
                <select id="pgGuruSelect" name="id_guru" required class="form-control text-xs font-semibold"></select>
            </div>
            <div class="lg:col-span-4">
                <label for="pgMapelSelect" class="block font-bold text-slate-700 mb-1">Pilih Mata Pelajaran *</label>
                <select id="pgMapelSelect" name="id_mapel" required class="form-control text-xs font-semibold"></select>
            </div>
            <div class="lg:col-span-4">
                <label class="block font-bold text-slate-700 mb-1">Pilih Kelas yang Diajar (bisa lebih dari satu) *</label>
                <div id="pgKelasCheckboxes" class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 max-h-28 overflow-y-auto p-2 bg-white border border-slate-300 rounded-lg"></div>
            </div>
            <div class="lg:col-span-12 flex justify-end">
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Penugasan Mengajar</button>
            </div>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Guru</th>
                        <th class="py-3 px-4">Mata Pelajaran</th>
                        <th class="py-3 px-4">Kelas</th>
                        <th class="py-3 px-4">Periode</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="saPenugasanTableBody"></tbody>
            </table>
        </div>
    </div>

    <!-- SUB 4: PENUGASAN WALI KELAS (OPSIONAL + RIWAYAT) -->
    <div id="sa-sub-wali" class="sa-subpanel hidden raksana-card p-6 space-y-5">
        <div class="border-b border-slate-200 pb-4">
            <h3 class="font-extrabold text-base text-slate-900">Penunjukan Wali Kelas (Tanggung Jawab Tambahan Guru)</h3>
            <p class="text-xs text-slate-600 mt-0.5">Satu kelas hanya memiliki satu wali kelas aktif per periode. Menonaktifkan penugasan lama tetap menyimpan riwayatnya.</p>
        </div>
        <form id="saWaliForm" class="grid grid-cols-1 md:grid-cols-12 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs items-end">
            <div class="md:col-span-4">
                <label for="wkGuruSelect" class="block font-bold text-slate-700 mb-1">Pilih Guru *</label>
                <select id="wkGuruSelect" name="id_guru" required class="form-control text-xs font-semibold"></select>
            </div>
            <div class="md:col-span-3">
                <label for="wkKelasSelect" class="block font-bold text-slate-700 mb-1">Kelas Binaan *</label>
                <select id="wkKelasSelect" name="id_kelas" required class="form-control text-xs font-semibold"></select>
            </div>
            <div class="md:col-span-3">
                <label for="wkCatatan" class="block font-bold text-slate-700 mb-1">Catatan SK / Penunjukan</label>
                <input id="wkCatatan" type="text" name="catatan" placeholder="Opsional: SK Kepala Sekolah..." class="form-control text-xs">
            </div>
            <div class="md:col-span-2">
                <button type="submit" class="btn-primary w-full px-4 py-2 text-xs">Tetapkan Wali</button>
            </div>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Periode</th>
                        <th class="py-3 px-4">Kelas Binaan</th>
                        <th class="py-3 px-4">Guru Wali Kelas</th>
                        <th class="py-3 px-4">Catatan</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="saWaliTableBody"></tbody>
            </table>
        </div>
    </div>

    <!-- SUB 5: TAHUN AJARAN & SEMESTER -->
    <div id="sa-sub-periode" class="sa-subpanel hidden raksana-card p-6 space-y-5">
        <div class="border-b border-slate-200 pb-4">
            <h3 class="font-extrabold text-base text-slate-900">Tahun Ajaran &amp; Semester Aktif</h3>
            <p class="text-xs text-slate-600 mt-0.5">Tambahkan periode tahun ajaran baru atau aktifkan semester berjalan tanpa menghapus riwayat periode sebelumnya.</p>
        </div>
        <form id="saPeriodeForm" class="grid grid-cols-1 md:grid-cols-12 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs items-end">
            <div class="md:col-span-4">
                <label for="taNama" class="block font-bold text-slate-700 mb-1">Tahun Ajaran (YYYY/YYYY) *</label>
                <input id="taNama" type="text" name="nama_tahun" required placeholder="Contoh: 2027/2028" class="form-control text-xs font-bold">
            </div>
            <div class="md:col-span-3">
                <label for="taMulai" class="block font-bold text-slate-700 mb-1">Tanggal Mulai *</label>
                <input id="taMulai" type="date" name="tanggal_mulai" required class="form-control text-xs">
            </div>
            <div class="md:col-span-3">
                <label for="taSelesai" class="block font-bold text-slate-700 mb-1">Tanggal Selesai *</label>
                <input id="taSelesai" type="date" name="tanggal_selesai" required class="form-control text-xs">
            </div>
            <div class="md:col-span-2">
                <button type="submit" class="btn-primary w-full px-4 py-2 text-xs">Tambah Periode</button>
            </div>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Tahun Ajaran</th>
                        <th class="py-3 px-4">Semester</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="saPeriodeTableBody"></tbody>
            </table>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- TAB SUPER ADMIN: MANAJEMEN JADWAL PELAJARAN (ANTI-BENTROK)                -->
<!-- ========================================================================= -->
<section id="tab-kelola_jadwal" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-5">
        <div class="border-b border-slate-200 pb-4">
            <span class="inline-block px-2.5 py-0.5 badge-brand text-[11px] mb-1">Validasi Bentrok Otomatis</span>
            <h2 class="text-lg font-extrabold text-slate-900">Pengaturan Jadwal Pelajaran SMKS Raksana 1 Medan</h2>
            <p class="text-xs text-slate-600 mt-0.5">Sistem otomatis mencegah bentrok jadwal guru, kelas, maupun ruangan pada hari dan jam yang tumpang tindih.</p>
        </div>

        <form id="saJadwalForm" class="grid grid-cols-1 md:grid-cols-12 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs items-end">
            <div class="md:col-span-4">
                <label for="jadPenugasan" class="block font-bold text-slate-700 mb-1">Penugasan (Kelas - Mapel - Guru) *</label>
                <select id="jadPenugasan" name="id_penugasan" required class="form-control text-xs font-semibold"></select>
            </div>
            <div class="md:col-span-2">
                <label for="jadHari" class="block font-bold text-slate-700 mb-1">Hari *</label>
                <select id="jadHari" name="hari" required class="form-control text-xs font-semibold">
                    <option value="Senin">Senin</option>
                    <option value="Selasa">Selasa</option>
                    <option value="Rabu">Rabu</option>
                    <option value="Kamis">Kamis</option>
                    <option value="Jumat">Jumat</option>
                    <option value="Sabtu">Sabtu</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <label for="jadMulai" class="block font-bold text-slate-700 mb-1">Jam Mulai *</label>
                <input id="jadMulai" type="time" name="jam_mulai" value="07:30" required class="form-control text-xs tabular-nums">
            </div>
            <div class="md:col-span-2">
                <label for="jadSelesai" class="block font-bold text-slate-700 mb-1">Jam Selesai *</label>
                <input id="jadSelesai" type="time" name="jam_selesai" value="09:00" required class="form-control text-xs tabular-nums">
            </div>
            <div class="md:col-span-2">
                <label for="jadRuangan" class="block font-bold text-slate-700 mb-1">Ruangan / Lab *</label>
                <input id="jadRuangan" type="text" name="ruangan" required placeholder="Lab TKJ 1 / R.102" class="form-control text-xs font-semibold">
            </div>
            <div class="md:col-span-12 flex justify-end">
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Jadwal Pelajaran</button>
            </div>
        </form>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label for="jadFilterKelas" class="block text-xs font-bold text-slate-700 mb-1">Filter Kelas</label>
                <select id="jadFilterKelas" onchange="saRenderJadwalTable()" class="form-control text-xs font-semibold">
                    <option value="">Semua Kelas</option>
                </select>
            </div>
            <div>
                <label for="jadFilterHari" class="block text-xs font-bold text-slate-700 mb-1">Filter Hari</label>
                <select id="jadFilterHari" onchange="saRenderJadwalTable()" class="form-control text-xs font-semibold">
                    <option value="">Semua Hari</option>
                    <option value="Senin">Senin</option><option value="Selasa">Selasa</option><option value="Rabu">Rabu</option>
                    <option value="Kamis">Kamis</option><option value="Jumat">Jumat</option><option value="Sabtu">Sabtu</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Hari</th>
                        <th class="py-3 px-4">Waktu</th>
                        <th class="py-3 px-4">Kelas</th>
                        <th class="py-3 px-4">Mata Pelajaran</th>
                        <th class="py-3 px-4">Guru Pengampu</th>
                        <th class="py-3 px-4">Ruangan</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="saJadwalTableBody"></tbody>
            </table>
        </div>
    </div>
</section>

<!-- MODAL CRUD GURU -->
<div id="guruFormModal" role="dialog" aria-modal="true" aria-labelledby="guruFormModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4 overflow-y-auto">
    <div class="modal-panel max-w-2xl w-full overflow-hidden my-8">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="guruFormModalTitle" class="font-extrabold text-sm">Tambah / Ubah Data Guru</h3>
            <button type="button" onclick="closeModal('guruFormModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="guruForm" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto text-xs" enctype="multipart/form-data">
            <input type="hidden" name="id_guru" id="gfIdGuru" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="gfNip" class="block font-bold text-slate-700 mb-1">NIP / Nomor Induk Internal *</label>
                    <input id="gfNip" type="text" name="nip" required class="form-control text-xs font-bold tabular-nums" placeholder="Contoh: 199205102022011001">
                </div>
                <div>
                    <label for="gfNuptk" class="block font-bold text-slate-700 mb-1">NUPTK</label>
                    <input id="gfNuptk" type="text" name="nuptk" class="form-control text-xs tabular-nums" placeholder="16 digit NUPTK (opsional)">
                </div>
                <div>
                    <label for="gfNama" class="block font-bold text-slate-700 mb-1">Nama Lengkap &amp; Gelar *</label>
                    <input id="gfNama" type="text" name="nama_lengkap" required class="form-control text-xs font-semibold" placeholder="Contoh: Hendra Pratama, S.Kom.">
                </div>
                <div>
                    <label for="gfNamaAkun" class="block font-bold text-slate-700 mb-1">Nama Tampilan Akun *</label>
                    <input id="gfNamaAkun" type="text" name="nama_akun" required class="form-control text-xs font-semibold" placeholder="Contoh: Hendra Pratama, S.Kom. (Guru TKJ)">
                </div>
                <div>
                    <label for="gfJk" class="block font-bold text-slate-700 mb-1">Jenis Kelamin</label>
                    <select id="gfJk" name="jenis_kelamin" class="form-control text-xs">
                        <option value="L">Laki-laki</option>
                        <option value="P">Perempuan</option>
                    </select>
                </div>
                <div>
                    <label for="gfBidang" class="block font-bold text-slate-700 mb-1">Bidang Keahlian / Mapel Utama</label>
                    <input id="gfBidang" type="text" name="bidang_keahlian" class="form-control text-xs" placeholder="Contoh: Matematika / Produktif TKJ">
                </div>
                <div>
                    <label for="gfHp" class="block font-bold text-slate-700 mb-1">Nomor HP / WhatsApp</label>
                    <input id="gfHp" type="text" name="no_hp" class="form-control text-xs tabular-nums" placeholder="08xx-xxxx-xxxx">
                </div>
                <div>
                    <label for="gfEmail" class="block font-bold text-slate-700 mb-1">Email</label>
                    <input id="gfEmail" type="email" name="email" class="form-control text-xs" placeholder="nama@<?= htmlspecialchars(SCHOOL_EMAIL_DOMAIN) ?>">
                </div>
                <div>
                    <label for="gfStatus" class="block font-bold text-slate-700 mb-1">Status Guru</label>
                    <select id="gfStatus" name="status_aktif" class="form-control text-xs font-semibold">
                        <option value="1">Aktif</option>
                        <option value="0">Nonaktif</option>
                    </select>
                </div>
                <div id="gfPassBox">
                    <label for="gfPassword" class="block font-bold text-slate-700 mb-1">Kata Sandi Awal (Guru Baru)</label>
                    <input id="gfPassword" type="text" name="password" value="123456" class="form-control text-xs font-bold">
                </div>
            </div>
            <div>
                <label for="gfAlamat" class="block font-bold text-slate-700 mb-1">Alamat Lengkap</label>
                <input id="gfAlamat" type="text" name="alamat_lengkap" class="form-control text-xs" placeholder="Alamat domisili di Medan / sekitarnya">
            </div>
            <div>
                <label for="gfFoto" class="block font-bold text-slate-700 mb-1">Foto Profil (Opsional, JPG/PNG/WEBP maks. 2MB)</label>
                <input id="gfFoto" type="file" name="foto_profil" accept="image/jpeg,image/png,image/webp" class="block w-full text-xs text-slate-700">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('guruFormModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Data Guru</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL CRUD MATA PELAJARAN -->
<div id="mapelModal" role="dialog" aria-modal="true" aria-labelledby="mapelModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="mapelModalTitle" class="font-extrabold text-sm">Tambah / Ubah Mata Pelajaran</h3>
            <button type="button" onclick="closeModal('mapelModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white hover:bg-white/10"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="mapelForm" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="id_mapel" id="mpIdMapel" value="0">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="mpKode" class="block font-bold text-slate-700 mb-1">Kode Mapel *</label>
                    <input id="mpKode" type="text" name="kode_mapel" required placeholder="MTK / BIN / TKJ-AIJ" class="form-control text-xs font-bold uppercase">
                </div>
                <div>
                    <label for="mpKkm" class="block font-bold text-slate-700 mb-1">KKM Default *</label>
                    <input id="mpKkm" type="number" min="0" max="100" step="0.5" name="kkm" value="75" required class="form-control text-xs font-bold tabular-nums">
                </div>
            </div>
            <div>
                <label for="mpNama" class="block font-bold text-slate-700 mb-1">Nama Mata Pelajaran *</label>
                <input id="mpNama" type="text" name="nama_mapel" required placeholder="Contoh: Matematika / Bahasa Indonesia" class="form-control text-xs font-semibold">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="mpKelompok" class="block font-bold text-slate-700 mb-1">Kelompok</label>
                    <select id="mpKelompok" name="kelompok" class="form-control text-xs font-semibold">
                        <option value="Umum">Umum</option>
                        <option value="Kejuruan">Kejuruan</option>
                        <option value="Muatan Lokal">Muatan Lokal</option>
                    </select>
                </div>
                <div>
                    <label for="mpJurusan" class="block font-bold text-slate-700 mb-1">Target Jurusan</label>
                    <select id="mpJurusan" name="jurusan_target" class="form-control text-xs font-semibold">
                        <option value="SEMUA">Semua Jurusan</option>
                        <option value="TKJ">TKJ</option>
                        <option value="TBSM">TBSM</option>
                        <option value="TITL">TITL</option>
                        <option value="TKR">TKR</option>
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('mapelModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Mapel</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
