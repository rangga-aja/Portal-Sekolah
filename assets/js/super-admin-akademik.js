/* ==========================================================================
   Super Admin Akademik Module: Guru, Mapel, Penugasan, Wali Kelas, Jadwal
   ========================================================================== */
(function () {
    let saState = null;
    let guruPage = 1;
    const PAGE_SIZE = 8;

    window.saSwitchSub = function (name) {
        document.querySelectorAll('.sa-subpanel').forEach(p => p.classList.add('hidden'));
        document.getElementById('sa-sub-' + name)?.classList.remove('hidden');
        document.querySelectorAll('.sa-subbtn').forEach(b => {
            b.classList.remove('btn-navy');
            b.classList.add('btn-secondary');
        });
        const active = document.getElementById('sa-subbtn-' + name);
        if (active) {
            active.classList.remove('btn-secondary');
            active.classList.add('btn-navy');
        }
    };

    window.saLoadOverview = async function (idSemester = '') {
        const url = 'api/guru_admin.php?action=list_overview' + (idSemester ? '&id_semester=' + encodeURIComponent(idSemester) : '');
        const res = await getApi(url);
        if (!res.status) {
            showToast(res.message || 'Gagal memuat data guru.', 'error');
            return;
        }
        saState = res.data;

        // Populate semester dropdown
        const semSel = document.getElementById('saSemesterSelect');
        if (semSel) {
            semSel.innerHTML = saState.semester.map(s =>
                `<option value="${s.id_semester}" ${Number(s.id_semester) === Number(saState.selected_sem) ? 'selected' : ''}>${escapeHtml(s.nama_tahun)} - ${escapeHtml(s.nama_semester)}${Number(s.status_aktif) === 1 ? ' (Aktif)' : ''}</option>`
            ).join('');
        }

        // Populate dropdowns
        const activeGurus = saState.guru.filter(g => Number(g.status_aktif) === 1);
        const guruOpts = activeGurus.map(g => `<option value="${g.id_guru}">${escapeHtml(g.nama_lengkap)} (${escapeHtml(g.nip)})</option>`).join('');
        const pgGuru = document.getElementById('pgGuruSelect');
        const wkGuru = document.getElementById('wkGuruSelect');
        if (pgGuru) pgGuru.innerHTML = guruOpts || '<option value="">Belum ada guru aktif</option>';
        if (wkGuru) wkGuru.innerHTML = guruOpts || '<option value="">Belum ada guru aktif</option>';

        const mapelOpts = saState.mata_pelajaran.map(m => `<option value="${m.id_mapel}">${escapeHtml(m.kode_mapel)} - ${escapeHtml(m.nama_mapel)} (${escapeHtml(m.jurusan_target)})</option>`).join('');
        const pgMapel = document.getElementById('pgMapelSelect');
        if (pgMapel) pgMapel.innerHTML = mapelOpts || '<option value="">Belum ada mata pelajaran</option>';

        const kelasOpts = saState.kelas.map(k => `<option value="${k.id_kelas}">${escapeHtml(k.nama_kelas)} - ${escapeHtml(k.jurusan)}</option>`).join('');
        const wkKelas = document.getElementById('wkKelasSelect');
        if (wkKelas) wkKelas.innerHTML = kelasOpts;

        const jadFilterKelas = document.getElementById('jadFilterKelas');
        if (jadFilterKelas) {
            const prev = jadFilterKelas.value;
            jadFilterKelas.innerHTML = '<option value="">Semua Kelas</option>' + saState.kelas.map(k => `<option value="${k.id_kelas}">${escapeHtml(k.nama_kelas)}</option>`).join('');
            jadFilterKelas.value = prev;
        }

        const pgKelasBox = document.getElementById('pgKelasCheckboxes');
        if (pgKelasBox) {
            pgKelasBox.innerHTML = saState.kelas.map(k => `
                <label class="flex items-center gap-1.5 text-xs font-semibold text-slate-800 p-1 rounded hover:bg-slate-50">
                    <input type="checkbox" name="id_kelas[]" value="${k.id_kelas}" class="w-3.5 h-3.5">
                    <span>${escapeHtml(k.nama_kelas)}</span>
                </label>
            `).join('');
        }

        const jadPen = document.getElementById('jadPenugasan');
        if (jadPen) {
            jadPen.innerHTML = saState.penugasan_guru.map(p =>
                `<option value="${p.id_penugasan}">${escapeHtml(p.nama_kelas)} - ${escapeHtml(p.nama_mapel)} (${escapeHtml(p.nama_guru)})</option>`
            ).join('') || '<option value="">Buat penugasan mengajar terlebih dahulu</option>';
        }

        saRenderGuruTable(1);
        saRenderMapelTable();
        saRenderPenugasanTable();
        saRenderWaliTable();
        saRenderPeriodeTable();
        saRenderJadwalTable();
        if (window.lucide) lucide.createIcons();
    };

    window.saRenderGuruTable = function (page = 1) {
        if (!saState) return;
        guruPage = page;
        const q = (document.getElementById('saGuruSearch')?.value || '').toLowerCase();
        const st = document.getElementById('saGuruStatusFilter')?.value ?? '';
        const wf = document.getElementById('saGuruWaliFilter')?.value ?? '';

        const filtered = saState.guru.filter(g => {
            const hay = `${g.nama_lengkap} ${g.nip} ${g.nuptk || ''} ${g.bidang_keahlian || ''} ${g.mapel_diampu || ''} ${g.kelas_diajar || ''}`.toLowerCase();
            if (q && !hay.includes(q)) return false;
            if (st !== '' && String(g.status_aktif) !== st) return false;
            if (wf === 'wali' && !g.kelas_wali) return false;
            if (wf === 'biasa' && g.kelas_wali) return false;
            return true;
        });

        const tbody = document.getElementById('saGuruTableBody');
        if (!tbody) return;
        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-xs text-slate-600">Tidak ada data guru yang sesuai filter.</td></tr>';
            renderPagination('saGuruPagination', 0, PAGE_SIZE, 1, saRenderGuruTable);
            return;
        }
        const slice = filtered.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE);
        tbody.innerHTML = slice.map(g => `
            <tr>
                <td class="py-3 px-4">
                    <div class="font-bold text-slate-900">${escapeHtml(g.nama_lengkap)}</div>
                    <div class="text-xs text-slate-600 tabular-nums">NIP: ${escapeHtml(g.nip)}${g.nuptk ? ' • NUPTK: ' + escapeHtml(g.nuptk) : ''}</div>
                </td>
                <td class="py-3 px-4 text-xs text-slate-700">
                    <div class="tabular-nums">${escapeHtml(g.no_hp || '-')}</div>
                    <div class="text-slate-600">${escapeHtml(g.email || '-')}</div>
                </td>
                <td class="py-3 px-4 text-xs">
                    <div class="font-semibold text-slate-900">${escapeHtml(g.mapel_diampu || g.bidang_keahlian || 'Belum ditugaskan')}</div>
                    <div class="text-slate-600">${escapeHtml(g.kelas_diajar ? 'Kelas: ' + g.kelas_diajar : 'Belum ada kelas')}</div>
                </td>
                <td class="py-3 px-4 whitespace-nowrap">
                    ${g.kelas_wali
                        ? `<span class="px-2.5 py-1 text-xs badge-gold">Wali ${escapeHtml(g.kelas_wali)}</span>`
                        : `<span class="px-2.5 py-1 text-xs badge-brand">Guru Mapel</span>`}
                </td>
                <td class="py-3 px-4 whitespace-nowrap">
                    ${Number(g.status_aktif) === 1
                        ? '<span class="px-2.5 py-1 text-xs badge-paid">Aktif</span>'
                        : '<span class="px-2.5 py-1 text-xs badge-unpaid">Nonaktif</span>'}
                </td>
                <td class="py-3 px-4 text-right whitespace-nowrap">
                    <div class="inline-flex gap-1.5">
                        <button type="button" onclick='openGuruFormModal(${JSON.stringify(g).replace(/'/g, "&#39;")})' class="btn-navy min-h-[36px] px-3 py-1 text-xs">Edit</button>
                        <button type="button" onclick="saToggleGuruStatus(${g.id_guru}, ${Number(g.status_aktif) === 1 ? 0 : 1})" class="btn-secondary min-h-[36px] px-3 py-1 text-xs">${Number(g.status_aktif) === 1 ? 'Nonaktifkan' : 'Aktifkan'}</button>
                    </div>
                </td>
            </tr>
        `).join('');
        renderPagination('saGuruPagination', filtered.length, PAGE_SIZE, page, saRenderGuruTable);
    };

    function saRenderMapelTable() {
        const tbody = document.getElementById('saMapelTableBody');
        if (!tbody || !saState) return;
        if (saState.mata_pelajaran.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-xs text-slate-600">Belum ada mata pelajaran.</td></tr>';
            return;
        }
        tbody.innerHTML = saState.mata_pelajaran.map(m => `
            <tr>
                <td class="py-3 px-4 font-extrabold text-slate-900 tabular-nums">${escapeHtml(m.kode_mapel)}</td>
                <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(m.nama_mapel)}</td>
                <td class="py-3 px-4"><span class="px-2 py-0.5 text-xs badge-brand">${escapeHtml(m.kelompok)}</span></td>
                <td class="py-3 px-4 text-xs font-semibold">${escapeHtml(m.jurusan_target)}</td>
                <td class="py-3 px-4 font-bold tabular-nums">${escapeHtml(m.kkm)}</td>
                <td class="py-3 px-4 text-right whitespace-nowrap">
                    <div class="inline-flex gap-1.5">
                        <button type="button" onclick='openMapelModal(${JSON.stringify(m).replace(/'/g, "&#39;")})' class="btn-navy min-h-[36px] px-3 py-1 text-xs">Edit</button>
                        <button type="button" onclick="saDeleteMapel(${m.id_mapel})" class="btn-danger min-h-[36px] px-3 py-1 text-xs">Hapus</button>
                    </div>
                </td>
            </tr>
        `).join('');
    }

    function saRenderPenugasanTable() {
        const tbody = document.getElementById('saPenugasanTableBody');
        if (!tbody || !saState) return;
        if (saState.penugasan_guru.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="py-6 text-center text-xs text-slate-600">Belum ada penugasan mengajar pada semester ini.</td></tr>';
            return;
        }
        tbody.innerHTML = saState.penugasan_guru.map(p => `
            <tr>
                <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(p.nama_guru)}<div class="text-xs text-slate-600 tabular-nums">NIP: ${escapeHtml(p.nip)}</div></td>
                <td class="py-3 px-4 text-xs font-semibold text-slate-900">${escapeHtml(p.kode_mapel)} - ${escapeHtml(p.nama_mapel)}</td>
                <td class="py-3 px-4 whitespace-nowrap"><span class="px-2.5 py-1 text-xs badge-brand">${escapeHtml(p.nama_kelas)}</span></td>
                <td class="py-3 px-4 text-xs text-slate-700">${escapeHtml(p.nama_tahun)} • ${escapeHtml(p.nama_semester)}</td>
                <td class="py-3 px-4 text-right"><button type="button" onclick="saDeletePenugasan(${p.id_penugasan})" class="btn-danger min-h-[36px] px-3 py-1 text-xs">Hapus</button></td>
            </tr>
        `).join('');
    }

    function saRenderWaliTable() {
        const tbody = document.getElementById('saWaliTableBody');
        if (!tbody || !saState) return;
        if (saState.wali_kelas.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-xs text-slate-600">Belum ada riwayat penugasan wali kelas.</td></tr>';
            return;
        }
        tbody.innerHTML = saState.wali_kelas.map(w => `
            <tr>
                <td class="py-3 px-4 text-xs font-semibold text-slate-800 whitespace-nowrap">${escapeHtml(w.nama_tahun)} • ${escapeHtml(w.nama_semester)}</td>
                <td class="py-3 px-4 font-extrabold text-slate-900 whitespace-nowrap">${escapeHtml(w.nama_kelas)}</td>
                <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(w.nama_guru)}<div class="text-xs text-slate-600 tabular-nums">${escapeHtml(w.nip)}</div></td>
                <td class="py-3 px-4 text-xs text-slate-600">${escapeHtml(w.catatan || '-')}</td>
                <td class="py-3 px-4 whitespace-nowrap">
                    ${Number(w.status_aktif) === 1
                        ? '<span class="px-2.5 py-1 text-xs badge-paid">Aktif</span>'
                        : '<span class="px-2.5 py-1 text-xs badge-warn">Riwayat</span>'}
                </td>
                <td class="py-3 px-4 text-right whitespace-nowrap">
                    ${Number(w.status_aktif) === 1
                        ? `<button type="button" onclick="saNonaktifkanWali(${w.id_penugasan_wali})" class="btn-warn min-h-[36px] px-3 py-1 text-xs">Nonaktifkan</button>`
                        : '<span class="text-xs text-slate-500">Arsip</span>'}
                </td>
            </tr>
        `).join('');
    }

    function saRenderPeriodeTable() {
        const tbody = document.getElementById('saPeriodeTableBody');
        if (!tbody || !saState) return;
        tbody.innerHTML = saState.semester.map(s => `
            <tr>
                <td class="py-3 px-4 font-bold text-slate-900 tabular-nums">${escapeHtml(s.nama_tahun)}</td>
                <td class="py-3 px-4 font-semibold text-slate-800">Semester ${escapeHtml(s.nama_semester)}</td>
                <td class="py-3 px-4">${Number(s.status_aktif) === 1 ? '<span class="px-2.5 py-1 text-xs badge-paid">Periode Aktif</span>' : '<span class="px-2.5 py-1 text-xs badge-brand">Nonaktif</span>'}</td>
                <td class="py-3 px-4 text-right">
                    ${Number(s.status_aktif) === 1 ? '<span class="text-xs font-bold text-emerald-700">Sedang Berjalan</span>' : `<button type="button" onclick="saActivateSemester(${s.id_semester})" class="btn-primary min-h-[36px] px-3 py-1 text-xs">Aktifkan</button>`}
                </td>
            </tr>
        `).join('');
    }

    window.saRenderJadwalTable = function () {
        const tbody = document.getElementById('saJadwalTableBody');
        if (!tbody || !saState) return;
        const fk = document.getElementById('jadFilterKelas')?.value || '';
        const fh = document.getElementById('jadFilterHari')?.value || '';
        const list = saState.jadwal.filter(j => (!fk || String(j.id_kelas) === fk) && (!fh || j.hari === fh));
        if (list.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="py-6 text-center text-xs text-slate-600">Belum ada jadwal pelajaran sesuai filter.</td></tr>';
            return;
        }
        tbody.innerHTML = list.map(j => `
            <tr>
                <td class="py-3 px-4 font-bold text-slate-900 whitespace-nowrap">${escapeHtml(j.hari)}</td>
                <td class="py-3 px-4 text-xs font-bold tabular-nums whitespace-nowrap">${escapeHtml(j.jam_mulai.slice(0, 5))} - ${escapeHtml(j.jam_selesai.slice(0, 5))}</td>
                <td class="py-3 px-4 whitespace-nowrap"><span class="px-2 py-0.5 text-xs badge-brand">${escapeHtml(j.nama_kelas)}</span></td>
                <td class="py-3 px-4 font-semibold text-slate-900">${escapeHtml(j.nama_mapel)}</td>
                <td class="py-3 px-4 text-xs text-slate-700">${escapeHtml(j.nama_guru)}</td>
                <td class="py-3 px-4 text-xs font-bold text-slate-800 whitespace-nowrap">${escapeHtml(j.ruangan)}</td>
                <td class="py-3 px-4 text-right"><button type="button" onclick="saDeleteJadwal(${j.id_jadwal})" class="btn-danger min-h-[36px] px-3 py-1 text-xs">Hapus</button></td>
            </tr>
        `).join('');
    };

    window.openGuruFormModal = function (g = null) {
        document.getElementById('guruForm').reset();
        document.getElementById('gfIdGuru').value = g ? g.id_guru : 0;
        document.getElementById('guruFormModalTitle').textContent = g ? 'Ubah Data Guru' : 'Tambah Data Guru Baru';
        document.getElementById('gfPassBox').classList.toggle('hidden', !!g);
        if (g) {
            document.getElementById('gfNip').value = g.nip || '';
            document.getElementById('gfNuptk').value = g.nuptk || '';
            document.getElementById('gfNama').value = g.nama_lengkap || '';
            document.getElementById('gfNamaAkun').value = g.nama_akun || g.nama_lengkap || '';
            document.getElementById('gfJk').value = g.jenis_kelamin || 'L';
            document.getElementById('gfBidang').value = g.bidang_keahlian || '';
            document.getElementById('gfHp').value = g.no_hp || '';
            document.getElementById('gfEmail').value = g.email || '';
            document.getElementById('gfStatus').value = g.status_aktif ?? 1;
            document.getElementById('gfAlamat').value = g.alamat_lengkap || '';
        }
        openModal('guruFormModal');
    };

    window.openMapelModal = function (m = null) {
        document.getElementById('mapelForm').reset();
        document.getElementById('mpIdMapel').value = m ? m.id_mapel : 0;
        document.getElementById('mapelModalTitle').textContent = m ? 'Ubah Mata Pelajaran' : 'Tambah Mata Pelajaran Baru';
        if (m) {
            document.getElementById('mpKode').value = m.kode_mapel;
            document.getElementById('mpNama').value = m.nama_mapel;
            document.getElementById('mpKelompok').value = m.kelompok;
            document.getElementById('mpJurusan').value = m.jurusan_target;
            document.getElementById('mpKkm').value = m.kkm;
        }
        openModal('mapelModal');
    };

    window.saToggleGuruStatus = async function (idGuru, status) {
        const fd = new FormData();
        fd.append('action', 'toggle_guru_status');
        fd.append('id_guru', idGuru);
        fd.append('status_aktif', status);
        const res = await postApi('api/guru_admin.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) saLoadOverview(saState?.selected_sem);
    };

    window.saDeleteMapel = async function (idMapel) {
        if (!confirm('Hapus mata pelajaran ini?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_mapel');
        fd.append('id_mapel', idMapel);
        const res = await postApi('api/guru_admin.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) saLoadOverview(saState?.selected_sem);
    };

    window.saDeletePenugasan = async function (idPenugasan) {
        if (!confirm('Hapus penugasan mengajar ini?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_penugasan_guru');
        fd.append('id_penugasan', idPenugasan);
        const res = await postApi('api/guru_admin.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) saLoadOverview(saState?.selected_sem);
    };

    window.saNonaktifkanWali = async function (idPw) {
        if (!confirm('Nonaktifkan penugasan wali kelas ini? Riwayat tetap tersimpan.')) return;
        const fd = new FormData();
        fd.append('action', 'nonaktifkan_wali_kelas');
        fd.append('id_penugasan_wali', idPw);
        const res = await postApi('api/guru_admin.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) saLoadOverview(saState?.selected_sem);
    };

    window.saActivateSemester = async function (idSem) {
        if (!confirm('Aktifkan semester ini sebagai periode berjalan sekolah?')) return;
        const fd = new FormData();
        fd.append('action', 'activate_semester');
        fd.append('id_semester', idSem);
        const res = await postApi('api/guru_admin.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) saLoadOverview(idSem);
    };

    window.saDeleteJadwal = async function (idJadwal) {
        if (!confirm('Hapus slot jadwal pelajaran ini?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_jadwal');
        fd.append('id_jadwal', idJadwal);
        const res = await postApi('api/guru_admin.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) saLoadOverview(saState?.selected_sem);
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('guruForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_guru');
            const res = await postApi('api/guru_admin.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { closeModal('guruFormModal'); saLoadOverview(saState?.selected_sem); }
        });

        document.getElementById('mapelForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_mapel');
            const res = await postApi('api/guru_admin.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { closeModal('mapelModal'); saLoadOverview(saState?.selected_sem); }
        });

        document.getElementById('saPenugasanForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_penugasan_guru');
            fd.append('id_semester', saState?.selected_sem || '');
            const res = await postApi('api/guru_admin.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) saLoadOverview(saState?.selected_sem);
        });

        document.getElementById('saWaliForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_wali_kelas');
            fd.append('id_semester', saState?.selected_sem || '');
            const res = await postApi('api/guru_admin.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { e.target.reset(); saLoadOverview(saState?.selected_sem); }
        });

        document.getElementById('saPeriodeForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_periode');
            const res = await postApi('api/guru_admin.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { e.target.reset(); saLoadOverview(saState?.selected_sem); }
        });

        document.getElementById('saJadwalForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_jadwal');
            const res = await postApi('api/guru_admin.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) saLoadOverview(saState?.selected_sem);
        });
    });

    registerTabHandler((tab) => {
        if (tab === 'kelola_guru' || tab === 'kelola_jadwal') {
            saLoadOverview(saState?.selected_sem || '');
        }
    });
})();
