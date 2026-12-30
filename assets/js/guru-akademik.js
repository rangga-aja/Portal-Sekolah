/* ==========================================================================
   Guru Akademik Module: Jadwal, Absensi, Nilai, Tugas & Materi, Jurnal, Rekap
   ========================================================================== */
(function () {
    let activeGradesData = null;

    window.guruQuickOpenAbsensi = function (idPenugasan) {
        const sel = document.getElementById('absPenugasan');
        if (sel) sel.value = String(idPenugasan);
        switchTab('guru_absensi');
        guruLoadAbsensiSession();
    };

    window.guruQuickOpenNilai = function (idPenugasan) {
        const sel = document.getElementById('nilPenugasan');
        if (sel) sel.value = String(idPenugasan);
        switchTab('guru_nilai');
        guruLoadGrades();
    };

    // ==================== ABSENSI ====================
    window.guruLoadAbsensiSession = async function (idSesi = 0) {
        const idPen = document.getElementById('absPenugasan')?.value || 0;
        const tgl = document.getElementById('absTanggal')?.value || '';
        const jam = document.getElementById('absJam')?.value || '';
        if (!idSesi && !idPen) {
            showToast('Anda belum memiliki penugasan kelas mengajar.', 'warn');
            return;
        }
        const qs = idSesi > 0
            ? `action=load_session&id_sesi=${idSesi}`
            : `action=load_session&id_penugasan=${idPen}&tanggal=${encodeURIComponent(tgl)}&jam_pelajaran=${encodeURIComponent(jam)}`;
        const res = await getApi('api/guru_absensi.php?' + qs);
        if (!res.status) {
            showToast(res.message, 'error');
            return;
        }
        const d = res.data;
        document.getElementById('absIdSesi').value = d.sesi ? d.sesi.id_sesi : 0;
        if (d.sesi) {
            document.getElementById('absPenugasan').value = d.sesi.id_penugasan;
            document.getElementById('absTanggal').value = d.sesi.tanggal;
            document.getElementById('absJam').value = d.sesi.jam_pelajaran;
            document.getElementById('absPertemuan').value = d.sesi.pertemuan_ke;
        } else {
            document.getElementById('absPertemuan').value = d.next_meeting || 1;
        }

        const stBox = document.getElementById('absSessionStatus');
        stBox.className = 'p-3 rounded-lg text-xs font-bold border ' + (d.sesi ? 'badge-warn' : 'badge-brand');
        stBox.textContent = d.sesi
            ? `Mode Edit Sesi #${d.sesi.id_sesi} (${d.penugasan.nama_kelas} - ${d.penugasan.nama_mapel}, ${d.sesi.tanggal} ${d.sesi.jam_pelajaran}). Setiap perubahan akan dicatat pada riwayat.`
            : `Sesi Absensi Baru: ${d.penugasan.nama_kelas} - ${d.penugasan.nama_mapel} (${d.students.length} siswa).`;

        const tbody = document.getElementById('absStudentsBody');
        if (d.students.length === 0) {
            tbody.innerHTML = '<tr><td colspan="3" class="py-6 text-center text-xs text-slate-600">Belum ada siswa di kelas ini.</td></tr>';
        } else {
            const statuses = [['H', 'Hadir'], ['S', 'Sakit'], ['I', 'Izin'], ['A', 'Alpa'], ['T', 'Terlambat']];
            tbody.innerHTML = d.students.map(s => `
                <tr class="abs-row" data-siswa="${s.id_siswa}">
                    <td class="py-3 px-4">
                        <div class="font-bold text-slate-900">${escapeHtml(s.nama_lengkap)}</div>
                        <div class="text-xs text-slate-600 tabular-nums">NIS: ${escapeHtml(s.nis)}</div>
                    </td>
                    <td class="py-3 px-4">
                        <div class="flex flex-wrap gap-1.5">
                            ${statuses.map(([code, lbl]) => `
                                <label class="min-h-[36px] px-2.5 py-1 rounded-lg border border-slate-300 text-xs font-bold inline-flex items-center gap-1 has-[:checked]:border-blue-700 has-[:checked]:bg-blue-50">
                                    <input type="radio" name="abs_st_${s.id_siswa}" value="${code}" ${s.status === code ? 'checked' : ''}>
                                    <span title="${lbl}">${code}</span>
                                </label>
                            `).join('')}
                        </div>
                    </td>
                    <td class="py-3 px-4">
                        <input type="text" class="abs-ket form-control !min-h-[38px] text-xs" value="${escapeHtml(s.keterangan || '')}" placeholder="Keterangan (opsional)">
                    </td>
                </tr>
            `).join('');
        }

        const auditBox = document.getElementById('absAuditBox');
        const auditList = document.getElementById('absAuditList');
        if (d.riwayat_ubah && d.riwayat_ubah.length > 0) {
            auditBox.classList.remove('hidden');
            auditList.innerHTML = d.riwayat_ubah.map(l =>
                `<div class="p-2 bg-white rounded border border-slate-200">${escapeHtml(l.diubah_pada)} • <strong>${escapeHtml(l.nama_lengkap)}</strong>: ${escapeHtml(l.status_lama)} -> <strong>${escapeHtml(l.status_baru)}</strong> (${escapeHtml(l.keterangan_baru || '-')}) oleh ${escapeHtml(l.pengubah)}</div>`
            ).join('');
        } else {
            auditBox.classList.add('hidden');
        }
        document.getElementById('absRosterContainer').classList.remove('hidden');
    };

    window.guruSetAllAbsensi = function (code) {
        document.querySelectorAll('#absStudentsBody .abs-row').forEach(tr => {
            const radio = tr.querySelector(`input[type="radio"][value="${code}"]`);
            if (radio) radio.checked = true;
        });
    };

    window.guruSaveAbsensiSession = async function () {
        const rows = [];
        document.querySelectorAll('#absStudentsBody .abs-row').forEach(tr => {
            const sid = Number(tr.dataset.siswa);
            const checked = tr.querySelector('input[type="radio"]:checked');
            const ket = tr.querySelector('.abs-ket')?.value || '';
            rows.push({ id_siswa: sid, status: checked ? checked.value : 'H', keterangan: ket });
        });
        const fd = new FormData();
        fd.append('action', 'save_session');
        fd.append('id_sesi', document.getElementById('absIdSesi').value);
        fd.append('id_penugasan', document.getElementById('absPenugasan').value);
        fd.append('tanggal', document.getElementById('absTanggal').value);
        fd.append('jam_pelajaran', document.getElementById('absJam').value);
        fd.append('pertemuan_ke', document.getElementById('absPertemuan').value);
        fd.append('rows_json', JSON.stringify(rows));

        const btn = document.getElementById('btnSaveAbsensi');
        btn.disabled = true;
        const res = await postApi('api/guru_absensi.php', fd);
        btn.disabled = false;
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status && res.data?.id_sesi) {
            guruLoadAbsensiSession(res.data.id_sesi);
        }
    };

    window.guruLoadRekapAbsensi = async function () {
        const k = document.getElementById('lapAbsKelas')?.value || 0;
        const m = document.getElementById('lapAbsMapel')?.value || 0;
        const b = document.getElementById('lapAbsBulan')?.value || '';
        const t = document.getElementById('lapAbsTanggal')?.value || '';
        const res = await getApi(`api/guru_absensi.php?action=rekap&id_kelas=${k}&id_mapel=${m}&bulan=${encodeURIComponent(b)}&tanggal=${encodeURIComponent(t)}`);
        if (!res.status) return;

        const sb = document.getElementById('lapAbsSiswaBody');
        if (sb) {
            const list = res.data.per_siswa || [];
            sb.innerHTML = list.length === 0
                ? '<tr><td colspan="5" class="py-6 text-center text-slate-600">Belum ada data absensi sesuai filter.</td></tr>'
                : list.map(r => `
                    <tr>
                        <td class="py-3 px-4"><div class="font-bold text-slate-900">${escapeHtml(r.nama_lengkap)}</div><div class="text-[11px] text-slate-600">${escapeHtml(r.nis)} • ${escapeHtml(r.nama_kelas)}</div></td>
                        <td class="py-3 px-3 tabular-nums">H:${r.sesi_h} T:${r.sesi_t} S:${r.sesi_s} I:${r.sesi_i} A:${r.sesi_a} (${r.total_sesi} sesi)</td>
                        <td class="py-3 px-3 font-bold tabular-nums">${r.persen_sesi}%</td>
                        <td class="py-3 px-3 tabular-nums">H:${r.hari_hadir} T:${r.hari_terlambat} S:${r.hari_sakit} I:${r.hari_izin} A:${r.hari_alpa} (${r.total_hari} hari)</td>
                        <td class="py-3 px-3"><span class="px-2 py-0.5 text-xs tabular-nums ${r.persen_harian >= 80 ? 'badge-paid' : 'badge-warn'}">${r.persen_harian}%</span></td>
                    </tr>
                `).join('');
        }

        const sesBody = document.getElementById('lapAbsSesiBody');
        if (sesBody) {
            const sessions = res.data.sessions || [];
            sesBody.innerHTML = sessions.length === 0
                ? '<tr><td colspan="4" class="py-6 text-center text-slate-600">Belum ada riwayat sesi absensi.</td></tr>'
                : sessions.map(s => `
                    <tr>
                        <td class="py-3 px-4 font-bold tabular-nums whitespace-nowrap">${escapeHtml(s.tanggal)} • ${escapeHtml(s.jam_pelajaran)} (P${s.pertemuan_ke})</td>
                        <td class="py-3 px-4"><span class="px-2 py-0.5 text-[11px] badge-brand">${escapeHtml(s.nama_kelas)}</span> <span class="font-semibold ml-1">${escapeHtml(s.nama_mapel)}</span></td>
                        <td class="py-3 px-4 tabular-nums">H:${s.jml_h || 0} • T:${s.jml_t || 0} • S:${s.jml_s || 0} • I:${s.jml_i || 0} • A:${s.jml_a || 0}</td>
                        <td class="py-3 px-4 text-right"><button type="button" onclick="guruEditAbsensiSession(${s.id_sesi})" class="btn-navy min-h-[34px] px-3 py-1 text-xs">Edit</button></td>
                    </tr>
                `).join('');
        }
    };

    window.guruEditAbsensiSession = function (idSesi) {
        switchTab('guru_absensi');
        guruLoadAbsensiSession(idSesi);
    };

    window.guruExportAbsensiCsv = function () {
        const k = document.getElementById('lapAbsKelas')?.value || 0;
        const m = document.getElementById('lapAbsMapel')?.value || 0;
        const b = document.getElementById('lapAbsBulan')?.value || '';
        window.location.href = `api/guru_absensi.php?action=export_csv&id_kelas=${k}&id_mapel=${m}&bulan=${encodeURIComponent(b)}`;
    };

    // ==================== NILAI ====================
    window.guruLoadGrades = async function () {
        const idPen = document.getElementById('nilPenugasan')?.value || 0;
        if (!idPen) return;
        const res = await getApi('api/guru_nilai.php?action=load_grades&id_penugasan=' + idPen);
        if (!res.status) { showToast(res.message, 'error'); return; }
        activeGradesData = res.data;
        const w = res.data.weights;
        const kkm = res.data.kkm;

        document.getElementById('bwTugas').value = w['Tugas'] ?? 15;
        document.getElementById('bwKuis').value = w['Kuis'] ?? 10;
        document.getElementById('bwUh').value = w['Ulangan Harian'] ?? 20;
        document.getElementById('bwPrak').value = w['Praktikum'] ?? 15;
        document.getElementById('bwUts').value = w['UTS/STS'] ?? 20;
        document.getElementById('bwUas').value = w['UAS/SAS'] ?? 20;
        document.getElementById('bwKkm').value = kkm;

        document.getElementById('nilWeightInfo').innerHTML =
            `<strong>Bobot Aktif:</strong> Tugas ${w['Tugas']}% • Kuis ${w['Kuis']}% • UH ${w['Ulangan Harian']}% • Praktikum ${w['Praktikum']}% • UTS ${w['UTS/STS']}% • UAS ${w['UAS/SAS']}% | <strong>KKM: ${kkm}</strong>`;

        const tbody = document.getElementById('nilStudentsBody');
        const list = res.data.students || [];
        if (list.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="py-6 text-center text-slate-600">Belum ada siswa pada kelas ini.</td></tr>';
            return;
        }
        tbody.innerHTML = list.map(s => `
            <tr class="nil-row" data-siswa="${s.id_siswa}">
                <td class="py-2.5 px-3">
                    <div class="font-bold text-slate-900">${escapeHtml(s.nama_lengkap)}</div>
                    <div class="text-[11px] text-slate-600 tabular-nums">${escapeHtml(s.nis)} • <span class="font-bold">${escapeHtml(s.status_publikasi || 'Draft')}</span></div>
                </td>
                ${['nilai_tugas', 'nilai_kuis', 'nilai_uh', 'nilai_praktikum', 'nilai_uts', 'nilai_uas', 'nilai_remedial'].map(f => `
                    <td class="py-2 px-1.5">
                        <input type="number" min="0" max="100" step="0.5" data-field="${f}" value="${s[f] ?? ''}" class="nil-inp form-control !min-h-[36px] !px-2 text-xs tabular-nums text-center">
                    </td>
                `).join('')}
                <td class="py-2.5 px-3 whitespace-nowrap">
                    <div class="font-extrabold text-slate-900 tabular-nums">${s.nilai_final ?? '-'}</div>
                    <span class="px-2 py-0.5 text-[10px] ${s.status_ketuntasan === 'Tuntas' ? 'badge-paid' : (s.status_ketuntasan === 'Perlu Remedial' ? 'badge-unpaid' : 'badge-brand')}">${escapeHtml(s.status_ketuntasan || 'Belum Dinilai')}</span>
                </td>
                <td class="py-2 px-2">
                    <input type="text" data-field="catatan_perkembangan" value="${escapeHtml(s.catatan_perkembangan || '')}" placeholder="Catatan siswa..." class="nil-cat form-control !min-h-[36px] text-xs">
                </td>
            </tr>
        `).join('');
    };

    window.guruSaveGrades = async function (mode) {
        const idPen = document.getElementById('nilPenugasan')?.value || 0;
        if (!idPen) return;
        const rows = [];
        let invalid = false;
        document.querySelectorAll('#nilStudentsBody .nil-row').forEach(tr => {
            const obj = { id_siswa: Number(tr.dataset.siswa) };
            tr.querySelectorAll('.nil-inp').forEach(inp => {
                const v = inp.value.trim();
                if (v !== '' && (Number(v) < 0 || Number(v) > 100)) invalid = true;
                obj[inp.dataset.field] = v === '' ? null : Number(v);
            });
            obj.catatan_perkembangan = tr.querySelector('.nil-cat')?.value || '';
            rows.push(obj);
        });
        if (invalid) {
            showToast('Semua nilai harus berada pada rentang 0 sampai 100.', 'error');
            return;
        }
        const fd = new FormData();
        fd.append('action', 'save_grades');
        fd.append('id_penugasan', idPen);
        fd.append('mode', mode);
        fd.append('rows_json', JSON.stringify(rows));
        const res = await postApi('api/guru_nilai.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) guruLoadGrades();
    };

    window.guruExportNilaiCsv = function () {
        const idPen = document.getElementById('nilPenugasan')?.value || 0;
        if (!idPen) return;
        window.location.href = 'api/guru_nilai.php?action=export_csv&id_penugasan=' + idPen;
    };

    // ==================== TUGAS & MATERI ====================
    window.guruLoadTugasMateri = async function () {
        const res = await getApi('api/guru_tugas.php?action=list_guru');
        if (!res.status) return;

        const tBox = document.getElementById('guruTugasList');
        if (tBox) {
            const list = res.data.tugas || [];
            tBox.innerHTML = list.length === 0
                ? '<div class="p-6 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">Belum ada tugas yang dibuat. Klik Buat Tugas Baru.</div>'
                : list.map(t => `
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 badge-brand">${escapeHtml(t.nama_kelas)}</span>
                                <span class="font-bold text-slate-800">${escapeHtml(t.nama_mapel)}</span>
                                ${Number(t.status_aktif) === 1 ? '<span class="px-2 py-0.5 badge-paid">Aktif</span>' : '<span class="px-2 py-0.5 badge-unpaid">Nonaktif</span>'}
                            </div>
                            <span class="text-slate-600 tabular-nums">Deadline: <strong>${escapeHtml(t.deadline)}</strong></span>
                        </div>
                        <h3 class="font-extrabold text-sm text-slate-900">${escapeHtml(t.judul)}</h3>
                        <p class="text-slate-700">${escapeHtml(t.deskripsi)}</p>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200">
                            <span class="font-bold text-slate-700 tabular-nums">Mengumpulkan: ${t.jml_kumpul}/${t.total_siswa} siswa (${t.belum_dinilai} belum dinilai)</span>
                            <div class="flex flex-wrap gap-1.5">
                                ${t.lampiran_file ? `<a href="api/download.php?type=tugas&id=${t.id_tugas}" class="btn-secondary min-h-[34px] px-3 py-1 text-xs inline-flex items-center">Lampiran</a>` : ''}
                                <button type="button" onclick="guruOpenSubmissions(${t.id_tugas})" class="btn-primary min-h-[34px] px-3 py-1 text-xs">Lihat Pengumpulan</button>
                                <button type="button" onclick="guruToggleTugas(${t.id_tugas}, ${Number(t.status_aktif) === 1 ? 0 : 1})" class="btn-secondary min-h-[34px] px-3 py-1 text-xs">${Number(t.status_aktif) === 1 ? 'Nonaktifkan' : 'Aktifkan'}</button>
                            </div>
                        </div>
                    </div>
                `).join('');
        }

        const mBox = document.getElementById('guruMateriList');
        if (mBox) {
            const mList = res.data.materi || [];
            mBox.innerHTML = mList.length === 0
                ? '<div class="p-6 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">Belum ada materi pembelajaran dibagikan.</div>'
                : mList.map(m => `
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="px-2 py-0.5 badge-brand">${escapeHtml(m.nama_kelas)} • ${escapeHtml(m.kode_mapel)}</span>
                            <button type="button" onclick="guruDeleteMateri(${m.id_materi})" class="text-rose-700 font-bold hover:underline">Hapus</button>
                        </div>
                        <h3 class="font-extrabold text-sm text-slate-900">${escapeHtml(m.judul)}</h3>
                        <p class="text-slate-700">${escapeHtml(m.deskripsi)}</p>
                        ${m.lampiran_file ? `<a href="api/download.php?type=materi&id=${m.id_materi}" class="btn-secondary min-h-[34px] px-3 py-1 text-xs inline-flex items-center">Unduh: ${escapeHtml(m.lampiran_nama || 'Lampiran')}</a>` : ''}
                    </div>
                `).join('');
        }
    };

    window.openTugasModal = function () {
        document.getElementById('guruTugasForm')?.reset();
        document.getElementById('tgIdTugas').value = 0;
        openModal('tugasFormModal');
    };

    window.guruToggleTugas = async function (idTugas, status) {
        const fd = new FormData();
        fd.append('action', 'toggle_tugas');
        fd.append('id_tugas', idTugas);
        fd.append('status_aktif', status);
        const res = await postApi('api/guru_tugas.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) guruLoadTugasMateri();
    };

    window.guruDeleteMateri = async function (idMateri) {
        if (!confirm('Hapus materi ini?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_materi');
        fd.append('id_materi', idMateri);
        const res = await postApi('api/guru_tugas.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) guruLoadTugasMateri();
    };

    window.guruOpenSubmissions = async function (idTugas) {
        const res = await getApi('api/guru_tugas.php?action=list_submissions&id_tugas=' + idTugas);
        if (!res.status) { showToast(res.message, 'error'); return; }
        document.getElementById('subModalTitle').textContent = 'Pengumpulan: ' + res.data.tugas.judul;
        const body = document.getElementById('submissionsBody');
        body.innerHTML = res.data.submissions.map(s => `
            <div class="p-4 rounded-xl border ${s.id_pengumpulan ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200 bg-slate-50'} space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <strong class="text-slate-900">${escapeHtml(s.nama_lengkap)}</strong>
                        <span class="text-slate-600 ml-1 tabular-nums">(${escapeHtml(s.nis)})</span>
                    </div>
                    ${s.id_pengumpulan
                        ? `<span class="px-2 py-0.5 badge-paid">Dikumpulkan ${escapeHtml(s.waktu_kumpul)}</span>`
                        : `<span class="px-2 py-0.5 badge-unpaid">Belum Mengumpulkan</span>`}
                </div>
                ${s.id_pengumpulan ? `
                    <p class="text-slate-700">Catatan Siswa: ${escapeHtml(s.catatan_siswa || '-')}</p>
                    ${s.file_jawaban ? `<a href="api/download.php?type=jawaban&id=${s.id_pengumpulan}" class="btn-secondary min-h-[34px] px-3 py-1 text-xs inline-flex items-center">Unduh Jawaban: ${escapeHtml(s.nama_file_asli || 'File')}</a>` : ''}
                    <form onsubmit="guruGradeSubmission(event, ${s.id_pengumpulan}, ${idTugas})" class="grid grid-cols-1 sm:grid-cols-12 gap-2 pt-2 border-t border-slate-200 items-end">
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">Nilai (0-100)</label>
                            <input type="number" name="nilai" min="0" max="100" step="0.5" value="${s.nilai ?? ''}" required class="form-control !min-h-[36px] text-xs tabular-nums">
                        </div>
                        <div class="sm:col-span-5">
                            <label class="block font-bold text-slate-700 mb-1">Feedback Guru</label>
                            <input type="text" name="feedback_guru" value="${escapeHtml(s.feedback_guru || '')}" placeholder="Komentar & saran..." class="form-control !min-h-[36px] text-xs">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="flex items-center gap-1.5 font-bold text-slate-700 min-h-[36px]">
                                <input type="checkbox" name="publikasi_nilai" value="1" ${Number(s.publikasi_nilai) === 1 || !s.nilai ? 'checked' : ''}>
                                <span>Publikasikan</span>
                            </label>
                        </div>
                        <div class="sm:col-span-2">
                            <button type="submit" class="btn-primary w-full min-h-[36px] px-3 py-1 text-xs">Simpan</button>
                        </div>
                    </form>
                ` : ''}
            </div>
        `).join('');
        openModal('submissionsModal');
    };

    window.guruGradeSubmission = async function (e, idPengumpulan, idTugas) {
        e.preventDefault();
        const fd = new FormData(e.target);
        fd.append('action', 'grade_submission');
        fd.append('id_pengumpulan', idPengumpulan);
        if (!e.target.querySelector('[name="publikasi_nilai"]').checked) fd.set('publikasi_nilai', '0');
        const res = await postApi('api/guru_tugas.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) { guruOpenSubmissions(idTugas); guruLoadTugasMateri(); }
    };

    // ==================== JADWAL & JURNAL ====================
    window.guruLoadJadwalJurnal = async function () {
        const res = await getApi('api/guru_jurnal.php?action=list');
        if (!res.status) return;

        const jb = document.getElementById('guruJadwalBody');
        if (jb) {
            const jList = res.data.jadwal || [];
            jb.innerHTML = jList.length === 0
                ? '<tr><td colspan="5" class="py-6 text-center text-xs text-slate-600">Belum ada jadwal mengajar yang ditetapkan pada semester ini.</td></tr>'
                : jList.map(j => `
                    <tr>
                        <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(j.hari)}</td>
                        <td class="py-3 px-4 font-bold tabular-nums">${escapeHtml(j.jam_mulai.slice(0, 5))} - ${escapeHtml(j.jam_selesai.slice(0, 5))}</td>
                        <td class="py-3 px-4"><span class="px-2 py-0.5 text-xs badge-brand">${escapeHtml(j.nama_kelas)}</span></td>
                        <td class="py-3 px-4 font-semibold text-slate-900">${escapeHtml(j.nama_mapel)}</td>
                        <td class="py-3 px-4 font-bold text-slate-800">${escapeHtml(j.ruangan)}</td>
                    </tr>
                `).join('');
        }

        const sesiSel = document.getElementById('jurSesi');
        if (sesiSel) {
            sesiSel.innerHTML = '<option value="0">Otomatis cocokkan tanggal / Tanpa tautan</option>' +
                (res.data.sesi_absensi || []).map(s => `<option value="${s.id_sesi}">Sesi #${s.id_sesi} • ${escapeHtml(s.tanggal)} (${escapeHtml(s.nama_kelas)} - ${escapeHtml(s.nama_mapel)})</option>`).join('');
        }

        const jurBody = document.getElementById('guruJurnalBody');
        if (jurBody) {
            const jurs = res.data.jurnal || [];
            jurBody.innerHTML = jurs.length === 0
                ? '<tr><td colspan="6" class="py-6 text-center text-xs text-slate-600">Belum ada jurnal mengajar tercatat.</td></tr>'
                : jurs.map(j => `
                    <tr>
                        <td class="py-3 px-4 font-bold tabular-nums whitespace-nowrap">${escapeHtml(j.tanggal)}<div class="text-xs text-slate-600">Pertemuan ${j.pertemuan_ke}</div></td>
                        <td class="py-3 px-4"><span class="px-2 py-0.5 text-xs badge-brand">${escapeHtml(j.nama_kelas)}</span><div class="text-xs font-semibold mt-0.5">${escapeHtml(j.nama_mapel)}</div></td>
                        <td class="py-3 px-4 text-xs"><strong class="text-slate-900">${escapeHtml(j.materi_diajarkan)}</strong><div class="text-slate-600 mt-0.5">${escapeHtml(j.kegiatan_pembelajaran)}</div>${j.catatan_kendala ? `<div class="text-amber-800 mt-0.5">Kendala: ${escapeHtml(j.catatan_kendala)}</div>` : ''}</td>
                        <td class="py-3 px-4 text-xs whitespace-nowrap">${j.id_sesi_absensi ? `<span class="px-2 py-0.5 badge-paid">Sesi #${j.id_sesi_absensi}</span>` : '<span class="text-slate-500">-</span>'}</td>
                        <td class="py-3 px-4 whitespace-nowrap"><span class="px-2 py-0.5 text-xs ${j.status_pelaksanaan === 'Terlaksana' ? 'badge-paid' : 'badge-warn'}">${escapeHtml(j.status_pelaksanaan)}</span></td>
                        <td class="py-3 px-4 text-right"><button type="button" onclick="guruDeleteJurnal(${j.id_jurnal})" class="btn-danger min-h-[34px] px-3 py-1 text-xs">Hapus</button></td>
                    </tr>
                `).join('');
        }
    };

    window.guruDeleteJurnal = async function (idJurnal) {
        if (!confirm('Hapus catatan jurnal mengajar ini?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_jurnal');
        fd.append('id_jurnal', idJurnal);
        const res = await postApi('api/guru_jurnal.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) guruLoadJadwalJurnal();
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('bobotNilaiForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_weights');
            fd.append('id_penugasan', document.getElementById('nilPenugasan')?.value || 0);
            const res = await postApi('api/guru_nilai.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { closeModal('bobotNilaiModal'); guruLoadGrades(); }
        });

        document.getElementById('guruTugasForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_tugas');
            const res = await postApi('api/guru_tugas.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { closeModal('tugasFormModal'); guruLoadTugasMateri(); }
        });

        document.getElementById('guruMateriForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_materi');
            const res = await postApi('api/guru_tugas.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { e.target.reset(); closeModal('materiFormModal'); guruLoadTugasMateri(); }
        });

        document.getElementById('guruJurnalForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_jurnal');
            const res = await postApi('api/guru_jurnal.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { e.target.reset(); guruLoadJadwalJurnal(); }
        });
    });

    registerTabHandler((tab) => {
        if (tab === 'guru_jadwal' || tab === 'guru_jurnal') guruLoadJadwalJurnal();
        if (tab === 'guru_nilai') guruLoadGrades();
        if (tab === 'guru_tugas') guruLoadTugasMateri();
        if (tab === 'guru_lap_absensi') guruLoadRekapAbsensi();
    });
})();
