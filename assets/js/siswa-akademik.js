/* ==========================================================================
   Siswa & Orang Tua Akademik Module + Shared Notification Center
   ========================================================================== */
(function () {
    let siswaState = null;

    window.siswaLoadOverview = async function () {
        const res = await getApi('api/siswa_akademik.php?action=overview');
        if (!res.status) return;
        siswaState = res.data;

        // 1. Wali Kelas & Guru Mapel
        const wb = document.getElementById('siswaWaliBox');
        if (wb) {
            const w = siswaState.wali_kelas;
            wb.innerHTML = w
                ? `<p class="text-[11px] font-bold uppercase" style="color: var(--raksana-blue);">Wali Kelas Aktif</p><p class="font-extrabold text-sm text-slate-900 mt-0.5">${escapeHtml(w.nama_lengkap)}</p><p class="text-slate-700 tabular-nums">NIP: ${escapeHtml(w.nip)} • HP: ${escapeHtml(w.no_hp || '-')}</p>`
                : `<p class="text-slate-600">Wali kelas belum ditetapkan untuk periode ini.</p>`;
        }
        const gml = document.getElementById('siswaGuruMapelList');
        if (gml) {
            const gms = siswaState.guru_mapel || [];
            gml.innerHTML = gms.length === 0
                ? '<p class="text-slate-600">Belum ada penugasan guru mata pelajaran.</p>'
                : gms.map(g => `<div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200"><strong class="text-slate-900">${escapeHtml(g.nama_mapel)}</strong><div class="text-slate-600">${escapeHtml(g.nama_guru)} • KKM ${g.kkm}</div></div>`).join('');
        }

        // 2. Jadwal Pelajaran
        const jb = document.getElementById('siswaJadwalBody');
        if (jb) {
            const jl = siswaState.jadwal || [];
            jb.innerHTML = jl.length === 0
                ? '<tr><td colspan="5" class="py-6 text-center text-xs text-slate-600">Jadwal pelajaran kelas belum diterbitkan.</td></tr>'
                : jl.map(j => `
                    <tr>
                        <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(j.hari)}</td>
                        <td class="py-3 px-4 font-bold tabular-nums whitespace-nowrap">${escapeHtml(j.jam_mulai.slice(0, 5))} - ${escapeHtml(j.jam_selesai.slice(0, 5))}</td>
                        <td class="py-3 px-4 font-semibold text-slate-900">${escapeHtml(j.nama_mapel)}</td>
                        <td class="py-3 px-4 text-xs text-slate-700">${escapeHtml(j.nama_guru)}</td>
                        <td class="py-3 px-4 text-xs font-bold">${escapeHtml(j.ruangan)}</td>
                    </tr>
                `).join('');
        }

        // 3. Absensi Saya
        const abSum = document.getElementById('siswaAbsensiSummary');
        if (abSum) {
            const d = siswaState.absensi_daily || {};
            abSum.innerHTML = `
                <div class="raksana-card p-4"><p class="text-xs font-bold text-slate-600">Persentase Hadir</p><p class="text-2xl font-extrabold mt-1 tabular-nums" style="color: var(--status-paid-text);">${d.persen ?? 0}%</p></div>
                <div class="raksana-card p-4"><p class="text-xs font-bold text-slate-600">Hadir / Terlambat</p><p class="text-2xl font-extrabold mt-1 tabular-nums text-slate-900">${(Number(d.hadir) || 0)} / ${(Number(d.terlambat) || 0)}</p></div>
                <div class="raksana-card p-4"><p class="text-xs font-bold text-slate-600">Sakit</p><p class="text-2xl font-extrabold mt-1 tabular-nums" style="color: var(--raksana-blue);">${d.sakit || 0} hari</p></div>
                <div class="raksana-card p-4"><p class="text-xs font-bold text-slate-600">Izin</p><p class="text-2xl font-extrabold mt-1 tabular-nums" style="color: var(--status-warn-text);">${d.izin || 0} hari</p></div>
                <div class="raksana-card p-4"><p class="text-xs font-bold text-slate-600">Alpa</p><p class="text-2xl font-extrabold mt-1 tabular-nums" style="color: var(--status-unpaid-text);">${d.alpa || 0} hari</p></div>
            `;
        }
        const abBody = document.getElementById('siswaAbsensiBody');
        if (abBody) {
            const det = siswaState.absensi_detail || [];
            const stMap = { H: ['Hadir', 'badge-paid'], T: ['Terlambat', 'badge-warn'], S: ['Sakit', 'badge-brand'], I: ['Izin', 'badge-brand'], A: ['Alpa', 'badge-unpaid'] };
            abBody.innerHTML = det.length === 0
                ? '<tr><td colspan="5" class="py-6 text-center text-xs text-slate-600">Belum ada catatan absensi pada semester ini.</td></tr>'
                : det.map(a => {
                    const [lbl, cls] = stMap[a.status] || [a.status, 'badge-brand'];
                    return `<tr>
                        <td class="py-3 px-4 font-bold tabular-nums whitespace-nowrap">${escapeHtml(a.tanggal)} • ${escapeHtml(a.jam_pelajaran)}</td>
                        <td class="py-3 px-4 font-semibold">${escapeHtml(a.nama_mapel)}</td>
                        <td class="py-3 px-4 text-xs text-slate-700">${escapeHtml(a.nama_guru)}</td>
                        <td class="py-3 px-4"><span class="px-2.5 py-0.5 text-xs ${cls}">${lbl}</span></td>
                        <td class="py-3 px-4 text-xs text-slate-600">${escapeHtml(a.keterangan || '-')}</td>
                    </tr>`;
                }).join('');
        }

        // 4. Nilai Akademik Dipublikasikan
        const nb = document.getElementById('siswaNilaiBody');
        if (nb) {
            const nl = siswaState.nilai || [];
            nb.innerHTML = nl.length === 0
                ? '<tr><td colspan="10" class="py-6 text-center text-slate-600">Belum ada nilai yang dipublikasikan oleh guru mata pelajaran.</td></tr>'
                : nl.map(n => `
                    <tr>
                        <td class="py-3 px-4"><div class="font-bold text-slate-900">${escapeHtml(n.nama_mapel)}</div><div class="text-[11px] text-slate-600">${escapeHtml(n.nama_guru)} • KKM ${n.kkm}</div></td>
                        <td class="py-3 px-2 text-center tabular-nums">${n.nilai_tugas ?? '-'}</td>
                        <td class="py-3 px-2 text-center tabular-nums">${n.nilai_kuis ?? '-'}</td>
                        <td class="py-3 px-2 text-center tabular-nums">${n.nilai_uh ?? '-'}</td>
                        <td class="py-3 px-2 text-center tabular-nums">${n.nilai_praktikum ?? '-'}</td>
                        <td class="py-3 px-2 text-center tabular-nums">${n.nilai_uts ?? '-'}</td>
                        <td class="py-3 px-2 text-center tabular-nums">${n.nilai_uas ?? '-'}</td>
                        <td class="py-3 px-3 text-center font-extrabold text-slate-900 tabular-nums">${n.nilai_final ?? n.nilai_akhir ?? '-'}</td>
                        <td class="py-3 px-3"><span class="px-2 py-0.5 text-[11px] ${n.status_ketuntasan === 'Tuntas' ? 'badge-paid' : 'badge-unpaid'}">${escapeHtml(n.status_ketuntasan)}</span></td>
                        <td class="py-3 px-4 text-slate-700">${escapeHtml(n.catatan_perkembangan || '-')}</td>
                    </tr>
                `).join('');
        }

        // 5. Tugas & Materi
        const tl = document.getElementById('siswaTugasList');
        if (tl) {
            const tgs = siswaState.tugas || [];
            tl.innerHTML = tgs.length === 0
                ? '<div class="p-6 text-center text-xs text-slate-600 bg-slate-50 rounded-xl border border-slate-200">Belum ada tugas aktif untuk kelas Anda.</div>'
                : tgs.map(t => `
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="px-2 py-0.5 badge-brand">${escapeHtml(t.nama_mapel)}</span>
                            <span class="text-slate-600 tabular-nums">Deadline: <strong>${escapeHtml(t.deadline)}</strong></span>
                        </div>
                        <h3 class="font-extrabold text-sm text-slate-900">${escapeHtml(t.judul)}</h3>
                        <p class="text-slate-700">${escapeHtml(t.deskripsi)}</p>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200">
                            <div>
                                ${t.id_pengumpulan
                                    ? `<span class="px-2 py-0.5 badge-paid">Sudah Dikumpulkan (${escapeHtml(t.waktu_kumpul)})</span>`
                                    : `<span class="px-2 py-0.5 badge-warn">Belum Dikumpulkan</span>`}
                                ${t.nilai_tugas !== null ? `<span class="ml-1.5 px-2 py-0.5 badge-brand tabular-nums">Nilai: ${t.nilai_tugas}</span>` : ''}
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                ${t.lampiran_file ? `<a href="api/download.php?type=tugas&id=${t.id_tugas}" class="btn-secondary min-h-[34px] px-3 py-1 text-xs inline-flex items-center">Unduh Soal</a>` : ''}
                                <button type="button" onclick="openSubmitTugasModal(${t.id_tugas}, '${escapeHtml(t.judul).replace(/'/g, "\\'")}', '${escapeHtml(t.catatan_siswa || '').replace(/'/g, "\\'")}')" class="btn-primary min-h-[34px] px-3 py-1 text-xs">${t.id_pengumpulan ? 'Perbarui Jawaban' : 'Kumpulkan Tugas'}</button>
                            </div>
                        </div>
                        ${t.feedback_guru ? `<div class="p-2.5 rounded-lg bg-white border border-slate-200 text-slate-800"><strong>Feedback Guru:</strong> ${escapeHtml(t.feedback_guru)}</div>` : ''}
                    </div>
                `).join('');
        }

        const ml = document.getElementById('siswaMateriList');
        if (ml) {
            const mats = siswaState.materi || [];
            ml.innerHTML = mats.length === 0
                ? '<div class="p-6 text-center text-xs text-slate-600 bg-slate-50 rounded-xl border border-slate-200">Belum ada materi pembelajaran dibagikan.</div>'
                : mats.map(m => `
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2 text-xs">
                        <span class="px-2 py-0.5 badge-brand">${escapeHtml(m.nama_mapel)} • ${escapeHtml(m.nama_guru)}</span>
                        <h3 class="font-extrabold text-sm text-slate-900">${escapeHtml(m.judul)}</h3>
                        <p class="text-slate-700">${escapeHtml(m.deskripsi)}</p>
                        ${m.lampiran_file ? `<a href="api/download.php?type=materi&id=${m.id_materi}" class="btn-secondary min-h-[34px] px-3 py-1 text-xs inline-flex items-center">Unduh Materi: ${escapeHtml(m.lampiran_nama || 'Lampiran')}</a>` : ''}
                    </div>
                `).join('');
        }

        // 6. Rapor Semester Dipublikasikan
        const rc = document.getElementById('siswaRaporContent');
        const printBtn = document.getElementById('btnPrintSiswaRapor');
        if (rc) {
            const r = siswaState.rapor;
            const dets = siswaState.rapor_details || [];
            if (!r) {
                rc.innerHTML = '<div class="p-8 text-center text-slate-600 bg-slate-50 rounded-xl border border-slate-200">Rapor semester belum dipublikasikan oleh Wali Kelas.</div>';
                printBtn?.classList.add('hidden');
            } else {
                printBtn?.classList.remove('hidden');
                rc.innerHTML = `
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200">
                        <div><span class="text-slate-600">Periode:</span><br><strong>${escapeHtml(r.nama_tahun)} • Semester ${escapeHtml(r.nama_semester)}</strong></div>
                        <div><span class="text-slate-600">Nilai Rata-Rata:</span><br><strong class="text-base tabular-nums" style="color: var(--raksana-blue);">${r.rata_rata}</strong></div>
                        <div><span class="text-slate-600">Ketidakhadiran:</span><br><strong>S:${r.total_sakit} • I:${r.total_izin} • A:${r.total_alpa}</strong></div>
                    </div>
                    <table class="w-full text-left border-collapse raksana-table">
                        <thead><tr><th class="py-2.5 px-3">Mata Pelajaran</th><th class="py-2.5 px-3 text-center">KKM</th><th class="py-2.5 px-3 text-center">Nilai</th><th class="py-2.5 px-3 text-center">Predikat</th><th class="py-2.5 px-3">Status</th><th class="py-2.5 px-3">Deskripsi</th></tr></thead>
                        <tbody>
                            ${dets.map(d => `<tr><td class="py-2.5 px-3 font-bold">${escapeHtml(d.nama_mapel)}</td><td class="py-2.5 px-3 text-center tabular-nums">${d.kkm}</td><td class="py-2.5 px-3 text-center font-extrabold tabular-nums">${d.nilai_akhir}</td><td class="py-2.5 px-3 text-center font-bold">${escapeHtml(d.predikat)}</td><td class="py-2.5 px-3"><span class="px-2 py-0.5 text-[11px] ${d.status_ketuntasan === 'Tuntas' ? 'badge-paid' : 'badge-unpaid'}">${escapeHtml(d.status_ketuntasan)}</span></td><td class="py-2.5 px-3 text-slate-700">${escapeHtml(d.deskripsi || '-')}</td></tr>`).join('')}
                        </tbody>
                    </table>
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                        <p class="font-bold text-slate-900 mb-1">Catatan Wali Kelas (${escapeHtml(r.nama_wali)}):</p>
                        <p class="text-slate-700">${escapeHtml(r.catatan_wali || '-')}</p>
                    </div>
                `;
            }
        }

        // 7. Catatan Wali Kelas, Prestasi & Kedisiplinan
        const cl = document.getElementById('siswaCatatanList');
        if (cl) {
            const list = siswaState.catatan || [];
            cl.innerHTML = list.length === 0 ? '<p class="text-slate-600">Belum ada catatan wali kelas dipublikasikan.</p>'
                : list.map(c => `<div class="p-3 rounded-lg bg-slate-50 border border-slate-200"><div class="flex justify-between mb-1"><span class="px-2 py-0.5 badge-brand">${escapeHtml(c.jenis)}</span><span class="text-slate-600 tabular-nums">${escapeHtml(c.tanggal)}</span></div><p class="text-slate-800">${escapeHtml(c.isi)}</p></div>`).join('');
        }
        const pl = document.getElementById('siswaPrestasiList');
        if (pl) {
            const list = siswaState.prestasi || [];
            pl.innerHTML = list.length === 0 ? '<p class="text-slate-600">Belum ada prestasi tercatat.</p>'
                : list.map(p => `<div class="p-3 rounded-lg bg-slate-50 border border-slate-200"><div class="flex justify-between mb-1"><span class="px-2 py-0.5 badge-paid">${escapeHtml(p.tingkat)}</span><span class="text-slate-600 tabular-nums">${escapeHtml(p.tanggal)}</span></div><strong class="text-slate-900">${escapeHtml(p.judul_prestasi)}</strong><p class="text-slate-700">${escapeHtml(p.keterangan || '')}</p></div>`).join('');
        }
        const pell = document.getElementById('siswaPelanggaranList');
        if (pell) {
            const list = siswaState.pelanggaran || [];
            pell.innerHTML = list.length === 0 ? '<p class="text-slate-600">Tidak ada catatan pelanggaran.</p>'
                : list.map(p => `<div class="p-3 rounded-lg bg-slate-50 border border-slate-200"><div class="flex justify-between mb-1"><span class="px-2 py-0.5 badge-unpaid">${escapeHtml(p.kategori)} (${p.poin} poin)</span><span class="text-slate-600 tabular-nums">${escapeHtml(p.tanggal)}</span></div><strong class="text-slate-900">${escapeHtml(p.jenis_pelanggaran)}</strong><p class="text-slate-700">${escapeHtml(p.tindak_lanjut || '')}</p></div>`).join('');
        }
    };

    window.openSubmitTugasModal = function (idTugas, judul, catatan) {
        document.getElementById('siswaSubmitTugasForm')?.reset();
        document.getElementById('stIdTugas').value = idTugas;
        document.getElementById('stJudulLabel').textContent = judul;
        document.getElementById('stCatatan').value = catatan || '';
        openModal('submitTugasModal');
    };

    window.printSiswaRapor = function () {
        const html = document.getElementById('siswaRaporContent')?.innerHTML || '';
        const win = window.open('', '_blank', 'width=850,height=900');
        if (!win) { window.print(); return; }
        win.document.write(`<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Rapor Semester SMKS Raksana 1 Medan</title><script src="https://cdn.tailwindcss.com"></script></head><body class="p-6 bg-white"><h1 class="text-lg font-bold mb-4">RAPOR SEMESTER - SMKS RAKSANA 1 MEDAN</h1>${html}<script>setTimeout(()=>window.print(),400);</script></body></html>`);
        win.document.close();
    };

    // ==================== PUSAT NOTIFIKASI (GURU & SISWA) ====================
    window.loadGlobalNotifications = async function () {
        const res = await getApi('api/profile.php?action=get_notifications');
        const box = document.getElementById('globalNotifList');
        if (!box) return;
        if (!res.status || !res.data.items || res.data.items.length === 0) {
            box.innerHTML = '<div class="p-6 text-center text-slate-600 bg-slate-50 rounded-xl border border-slate-200">Belum ada notifikasi masuk.</div>';
            return;
        }
        box.innerHTML = res.data.items.map(n => `
            <div class="p-4 rounded-xl border ${Number(n.dibaca) === 0 ? 'border-blue-300 bg-blue-50/50' : 'border-slate-200 bg-slate-50'}">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                    <span class="px-2 py-0.5 text-[11px] ${n.kategori === 'SPP' ? 'badge-warn' : 'badge-brand'}">${escapeHtml(n.kategori)}</span>
                    <span class="text-[11px] text-slate-600 tabular-nums">${escapeHtml(n.created_at)}</span>
                </div>
                <h3 class="font-extrabold text-sm text-slate-900">${escapeHtml(n.judul)}</h3>
                <p class="text-slate-700 mt-0.5">${escapeHtml(n.pesan)}</p>
                <p class="text-[11px] text-slate-600 mt-1">Pengirim: ${escapeHtml(n.pengirim)}</p>
            </div>
        `).join('');
    };

    window.markAllNotificationsRead = async function () {
        const fd = new FormData();
        fd.append('action', 'mark_notifications_read');
        const res = await postApi('api/profile.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) loadGlobalNotifications();
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('siswaSubmitTugasForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'submit_tugas');
            const res = await postApi('api/guru_tugas.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { closeModal('submitTugasModal'); siswaLoadOverview(); }
        });
    });

    registerTabHandler((tab) => {
        if (tab.startsWith('siswa_')) siswaLoadOverview();
        if (tab === 'notifikasi') loadGlobalNotifications();
    });
})();
