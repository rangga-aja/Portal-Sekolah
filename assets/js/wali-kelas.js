/* ==========================================================================
   Wali Kelas (Kelas Binaan) Module - Khusus Guru dengan Penugasan Wali Aktif
   ========================================================================== */
(function () {
    let waliState = null;

    window.waliLoadOverview = async function () {
        const res = await getApi('api/wali_kelas.php?action=overview');
        if (!res.status) {
            showToast(res.message || 'Gagal memuat data Kelas Binaan.', 'error');
            return;
        }
        waliState = res.data;
        const siswaList = waliState.siswa || [];

        // Populate dropdown siswa di form catatan/prestasi/pelanggaran & pengingat akademik
        const sOpts = siswaList.map(s => `<option value="${s.id_siswa}">${escapeHtml(s.nama_lengkap)} (${escapeHtml(s.nis)})</option>`).join('');
        document.querySelectorAll('.wali-siswa-select').forEach(sel => { sel.innerHTML = sOpts; });
        const wnTarget = document.getElementById('wnTarget');
        if (wnTarget) {
            wnTarget.innerHTML = `<option value="0">Seluruh Siswa Kelas ${escapeHtml(waliState.wali.nama_kelas)} (${siswaList.length} siswa)</option>` + sOpts;
        }

        // 1. Data Siswa
        const sb = document.getElementById('waliSiswaBody');
        if (sb) {
            sb.innerHTML = siswaList.length === 0
                ? '<tr><td colspan="5" class="py-6 text-center text-xs text-slate-600">Belum ada siswa di kelas binaan.</td></tr>'
                : siswaList.map(s => `
                    <tr>
                        <td class="py-3 px-4 font-bold tabular-nums whitespace-nowrap">${escapeHtml(s.nis)}<div class="text-xs text-slate-600">NISN: ${escapeHtml(s.nisn)}</div></td>
                        <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(s.nama_lengkap)}<div class="text-xs text-slate-600">${s.jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan'} • ${escapeHtml(s.agama)}</div></td>
                        <td class="py-3 px-4 text-xs">Ayah: <strong>${escapeHtml(s.nama_ayah)}</strong><br>Ibu: ${escapeHtml(s.nama_ibu)}</td>
                        <td class="py-3 px-4 text-xs tabular-nums">HP Ortu: <strong>${escapeHtml(s.no_hp_ortu)}</strong><br>Email: ${escapeHtml(s.email_ortu)}</td>
                        <td class="py-3 px-4 text-xs text-slate-700">${escapeHtml(s.alamat_lengkap)}</td>
                    </tr>
                `).join('');
        }

        // 2. Rekap Absensi
        const ab = document.getElementById('waliAbsensiBody');
        if (ab) {
            ab.innerHTML = siswaList.map(s => `
                <tr>
                    <td class="py-3 px-4 font-bold tabular-nums">${escapeHtml(s.nis)}</td>
                    <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(s.nama_lengkap)}</td>
                    <td class="py-3 px-3 tabular-nums">${s.absensi.hadir}</td>
                    <td class="py-3 px-3 tabular-nums">${s.absensi.terlambat}</td>
                    <td class="py-3 px-3 tabular-nums">${s.absensi.sakit}</td>
                    <td class="py-3 px-3 tabular-nums">${s.absensi.izin}</td>
                    <td class="py-3 px-3 tabular-nums font-bold text-rose-700">${s.absensi.alpa}</td>
                    <td class="py-3 px-4"><span class="px-2.5 py-1 text-xs tabular-nums ${s.persen_hadir_real >= 80 ? 'badge-paid' : 'badge-warn'}">${s.persen_hadir_real}%</span></td>
                </tr>
            `).join('');
        }

        // 3. Rekap Nilai
        const nb = document.getElementById('waliNilaiBody');
        if (nb) {
            const nAll = waliState.nilai_all || [];
            nb.innerHTML = nAll.length === 0
                ? '<tr><td colspan="7" class="py-6 text-center text-xs text-slate-600">Belum ada nilai mata pelajaran yang diinput guru pada semester ini.</td></tr>'
                : nAll.map(n => `
                    <tr>
                        <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(n.nama_lengkap)}<div class="text-xs text-slate-600 tabular-nums">${escapeHtml(n.nis)}</div></td>
                        <td class="py-3 px-4 font-semibold">${escapeHtml(n.nama_mapel)}</td>
                        <td class="py-3 px-4 text-xs text-slate-700">${escapeHtml(n.nama_guru)}</td>
                        <td class="py-3 px-3 font-extrabold tabular-nums">${n.nilai_final ?? n.nilai_akhir ?? '-'}</td>
                        <td class="py-3 px-3 tabular-nums">${n.kkm}</td>
                        <td class="py-3 px-3"><span class="px-2 py-0.5 text-xs ${n.status_ketuntasan === 'Tuntas' ? 'badge-paid' : 'badge-unpaid'}">${escapeHtml(n.status_ketuntasan)}</span></td>
                        <td class="py-3 px-3"><span class="px-2 py-0.5 text-xs ${n.status_publikasi === 'Dipublikasikan' ? 'badge-brand' : 'badge-warn'}">${escapeHtml(n.status_publikasi)}</span></td>
                    </tr>
                `).join('');
        }

        // 4. Riwayat Catatan, Prestasi & Pelanggaran
        const hist = document.getElementById('waliCatatanHistory');
        if (hist) {
            const items = [];
            (waliState.catatan || []).forEach(c => items.push({ tgl: c.tanggal, badge: c.jenis, cls: 'badge-brand', siswa: c.nama_lengkap, text: c.isi + ` (${c.status_publikasi})` }));
            (waliState.prestasi || []).forEach(p => items.push({ tgl: p.tanggal, badge: 'Prestasi ' + p.tingkat, cls: 'badge-paid', siswa: p.nama_lengkap, text: p.judul_prestasi + (p.keterangan ? ' - ' + p.keterangan : '') }));
            (waliState.pelanggaran || []).forEach(p => items.push({ tgl: p.tanggal, badge: `Pelanggaran ${p.kategori} (${p.poin} poin)`, cls: 'badge-unpaid', siswa: p.nama_lengkap, text: p.jenis_pelanggaran + (p.tindak_lanjut ? ' • Tindak lanjut: ' + p.tindak_lanjut : '') }));
            items.sort((a, b) => String(b.tgl).localeCompare(String(a.tgl)));
            hist.innerHTML = items.length === 0
                ? '<div class="p-6 text-center text-slate-600 bg-slate-50 rounded-xl border border-slate-200">Belum ada catatan, prestasi, atau pelanggaran tercatat.</div>'
                : items.map(it => `
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <span class="px-2 py-0.5 text-[11px] ${it.cls}">${escapeHtml(it.badge)}</span>
                            <strong class="ml-2 text-slate-900">${escapeHtml(it.siswa)}</strong>
                            <p class="text-slate-700 mt-1">${escapeHtml(it.text)}</p>
                        </div>
                        <span class="text-slate-600 tabular-nums shrink-0">${escapeHtml(it.tgl)}</span>
                    </div>
                `).join('');
        }

        // 5. Rapor Semester
        const rb = document.getElementById('waliRaporBody');
        if (rb) {
            rb.innerHTML = siswaList.map(s => `
                <tr>
                    <td class="py-3 px-4 font-bold tabular-nums">${escapeHtml(s.nis)}</td>
                    <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(s.nama_lengkap)}</td>
                    <td class="py-3 px-4 font-extrabold tabular-nums">${s.rapor ? s.rapor.rata_rata : '-'}</td>
                    <td class="py-3 px-4 text-xs tabular-nums">${s.rapor ? `${s.rapor.total_sakit} / ${s.rapor.total_izin} / ${s.rapor.total_alpa}` : `${s.absensi.sakit} / ${s.absensi.izin} / ${s.absensi.alpa}`}</td>
                    <td class="py-3 px-4 whitespace-nowrap">
                        ${s.rapor ? `<span class="px-2.5 py-1 text-xs ${s.rapor.status_rapor === 'Dipublikasikan' ? 'badge-paid' : 'badge-warn'}">${escapeHtml(s.rapor.status_rapor)}</span>` : '<span class="text-xs text-slate-500">Belum Disusun</span>'}
                    </td>
                    <td class="py-3 px-4 text-right whitespace-nowrap">
                        <div class="inline-flex gap-1.5">
                            <button type="button" onclick="waliGenerateRapor(${s.id_siswa}, 'Draft')" class="btn-secondary min-h-[34px] px-3 py-1 text-xs">Susun Draft</button>
                            <button type="button" onclick="waliGenerateRapor(${s.id_siswa}, 'Dipublikasikan')" class="btn-primary min-h-[34px] px-3 py-1 text-xs">Publikasikan</button>
                            ${s.rapor ? `<button type="button" onclick="waliPreviewRapor(${s.id_siswa})" class="btn-paid min-h-[34px] px-3 py-1 text-xs">Cetak Rapor</button>` : ''}
                        </div>
                    </td>
                </tr>
            `).join('');
        }

        // 6. Monitoring SPP (Read-Only + Pengingat)
        const sppb = document.getElementById('waliSppBody');
        if (sppb) {
            sppb.innerHTML = siswaList.map(s => `
                <tr>
                    <td class="py-3 px-4 font-bold tabular-nums">${escapeHtml(s.nis)}</td>
                    <td class="py-3 px-4 font-bold text-slate-900">${escapeHtml(s.nama_lengkap)}</td>
                    <td class="py-3 px-4 text-xs">${escapeHtml(s.nama_ayah)}<br><span class="text-slate-600 tabular-nums">${escapeHtml(s.no_hp_ortu)}</span></td>
                    <td class="py-3 px-4 font-extrabold tabular-nums" style="color: ${Number(s.total_tunggakan) > 0 ? 'var(--status-unpaid-text)' : 'var(--status-paid-text)'};">${formatRupiah(s.total_tunggakan)}</td>
                    <td class="py-3 px-4 whitespace-nowrap">
                        ${Number(s.jml_tunggakan) > 0
                            ? `<span class="px-2.5 py-1 text-xs badge-unpaid">${s.jml_tunggakan} Bulan Belum Lunas</span>`
                            : '<span class="px-2.5 py-1 text-xs badge-paid">Lunas</span>'}
                    </td>
                    <td class="py-3 px-4 text-right whitespace-nowrap">
                        ${Number(s.jml_tunggakan) > 0
                            ? `<button type="button" onclick="openReminderModal(${s.id_siswa}, '${escapeHtml(s.nama_lengkap).replace(/'/g, "\\'")}', '${formatRupiah(s.total_tunggakan)}')" class="btn-warn min-h-[36px] px-3.5 py-1.5 text-xs">Kirim Pengingat SPP</button>`
                            : '<span class="text-xs text-slate-600 font-semibold">Tertib</span>'}
                    </td>
                </tr>
            `).join('');
        }
    };

    window.waliGenerateRapor = async function (idSiswa, statusRapor) {
        const catatan = prompt('Masukkan catatan wali kelas untuk rapor (opsional):', 'Pertahankan semangat belajar dan kedisiplinan praktik kejuruan.');
        if (catatan === null) return;
        const fd = new FormData();
        fd.append('action', 'generate_rapor');
        fd.append('id_siswa', idSiswa);
        fd.append('catatan_wali', catatan);
        fd.append('status_rapor', statusRapor);
        const res = await postApi('api/wali_kelas.php', fd);
        showToast(res.message, res.status ? 'success' : 'error');
        if (res.status) waliLoadOverview();
    };

    window.waliPreviewRapor = async function (idSiswa) {
        const res = await getApi('api/wali_kelas.php?action=get_rapor_detail&id_siswa=' + idSiswa);
        if (!res.status) { showToast(res.message, 'error'); return; }
        const { siswa, wali, rapor, details } = res.data;
        document.getElementById('raporPrintContent').innerHTML = `
            <div class="grid grid-cols-2 gap-2 p-3.5 rounded-lg bg-slate-50 border border-slate-200">
                <div><span class="text-slate-600">Nama Siswa:</span> <strong>${escapeHtml(siswa.nama_lengkap)}</strong></div>
                <div><span class="text-slate-600">Kelas:</span> <strong>${escapeHtml(wali.nama_kelas)}</strong></div>
                <div><span class="text-slate-600">NIS / NISN:</span> <strong class="tabular-nums">${escapeHtml(siswa.nis)} / ${escapeHtml(siswa.nisn)}</strong></div>
                <div><span class="text-slate-600">Periode:</span> <strong>${escapeHtml(rapor.nama_tahun)} • Semester ${escapeHtml(rapor.nama_semester)}</strong></div>
            </div>
            <table class="w-full text-left border-collapse border border-slate-300">
                <thead class="bg-slate-100">
                    <tr>
                        <th class="p-2 border border-slate-300">Mata Pelajaran</th>
                        <th class="p-2 border border-slate-300 text-center">KKM</th>
                        <th class="p-2 border border-slate-300 text-center">Nilai</th>
                        <th class="p-2 border border-slate-300 text-center">Predikat</th>
                        <th class="p-2 border border-slate-300">Ketuntasan</th>
                    </tr>
                </thead>
                <tbody>
                    ${details.length === 0 ? '<tr><td colspan="5" class="p-3 text-center text-slate-600">Belum ada nilai mata pelajaran.</td></tr>' : details.map(d => `
                        <tr>
                            <td class="p-2 border border-slate-300 font-semibold">${escapeHtml(d.nama_mapel)}</td>
                            <td class="p-2 border border-slate-300 text-center tabular-nums">${d.kkm}</td>
                            <td class="p-2 border border-slate-300 text-center font-bold tabular-nums">${d.nilai_akhir}</td>
                            <td class="p-2 border border-slate-300 text-center font-bold">${escapeHtml(d.predikat)}</td>
                            <td class="p-2 border border-slate-300">${escapeHtml(d.status_ketuntasan)}</td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
            <div class="grid grid-cols-2 gap-3">
                <div class="p-3 rounded-lg border border-slate-200">
                    <p class="font-bold text-slate-900 mb-1">Ketidakhadiran Semester</p>
                    <p>Sakit: <strong>${rapor.total_sakit}</strong> hari • Izin: <strong>${rapor.total_izin}</strong> hari • Alpa: <strong>${rapor.total_alpa}</strong> hari</p>
                </div>
                <div class="p-3 rounded-lg border border-slate-200">
                    <p class="font-bold text-slate-900 mb-1">Rata-Rata &amp; Status</p>
                    <p>Nilai Rata-Rata: <strong class="tabular-nums">${rapor.rata_rata}</strong> (${escapeHtml(rapor.status_rapor)})</p>
                </div>
            </div>
            <div class="p-3 rounded-lg border border-slate-200">
                <p class="font-bold text-slate-900 mb-1">Catatan Wali Kelas</p>
                <p>${escapeHtml(rapor.catatan_wali || '-')}</p>
            </div>
            <div class="pt-4 flex justify-between text-xs">
                <div>Orang Tua / Wali,<br><br><br><strong>${escapeHtml(siswa.nama_ayah)}</strong></div>
                <div class="text-right">Medan, ${new Date().toLocaleDateString('id-ID')}<br>Wali Kelas ${escapeHtml(wali.nama_kelas)},<br><br><br><strong>${escapeHtml(rapor.nama_wali)}</strong><br>NIP. ${escapeHtml(rapor.nip_wali)}</div>
            </div>
        `;
        openModal('raporPrintModal');
    };

    window.printRaporArea = function () {
        const html = document.getElementById('raporPrintArea')?.innerHTML || '';
        const win = window.open('', '_blank', 'width=850,height=900');
        if (!win) { window.print(); return; }
        win.document.write(`<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Rapor Semester SMKS Raksana 1 Medan</title><script src="https://cdn.tailwindcss.com"></script></head><body class="p-6 bg-white">${html}<script>setTimeout(()=>window.print(),400);</script></body></html>`);
        win.document.close();
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('waliCatatanForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_catatan');
            const res = await postApi('api/wali_kelas.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { e.target.reset(); waliLoadOverview(); }
        });

        document.getElementById('waliPrestasiForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_prestasi');
            const res = await postApi('api/wali_kelas.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { e.target.reset(); waliLoadOverview(); }
        });

        document.getElementById('waliPelanggaranForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'save_pelanggaran');
            const res = await postApi('api/wali_kelas.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) { e.target.reset(); waliLoadOverview(); }
        });

        document.getElementById('waliNoticeForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            fd.append('action', 'send_academic_notice');
            const res = await postApi('api/wali_kelas.php', fd);
            showToast(res.message, res.status ? 'success' : 'error');
            if (res.status) e.target.reset();
        });
    });

    registerTabHandler((tab) => {
        if (tab.startsWith('wali_')) {
            waliLoadOverview();
        }
    });
})();
