<?php if ($role === 'siswa_ortu'): ?>
<!-- ========================================================================= -->
<!-- MODUL AKADEMIK SISWA & ORANG TUA (TERINTEGRASI DENGAN MODUL GURU)         -->
<!-- ========================================================================= -->

<!-- 1. JADWAL PELAJARAN & GURU PENGAMPU -->
<section id="tab-siswa_jadwal" class="tab-section hidden space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-8 raksana-card p-6 space-y-4">
            <div class="pb-3 border-b border-slate-200">
                <h2 class="text-lg font-extrabold text-slate-900">Jadwal Pelajaran - Kelas <?= htmlspecialchars($profil['nama_kelas']) ?></h2>
                <p class="text-xs text-slate-600 mt-0.5"><?= htmlspecialchars($profil['jurusan']) ?> • <?= htmlspecialchars($activePeriod['nama_tahun'] . ' Semester ' . $activePeriod['nama_semester']) ?></p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm raksana-table">
                    <thead>
                        <tr>
                            <th class="py-3 px-4">Hari</th>
                            <th class="py-3 px-4">Jam</th>
                            <th class="py-3 px-4">Mata Pelajaran</th>
                            <th class="py-3 px-4">Guru Pengampu</th>
                            <th class="py-3 px-4">Ruangan</th>
                        </tr>
                    </thead>
                    <tbody id="siswaJadwalBody">
                        <tr><td colspan="5" class="py-6 text-center text-xs text-slate-600">Memuat jadwal pelajaran...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="lg:col-span-4 raksana-card p-6 space-y-4">
            <h3 class="font-extrabold text-base text-slate-900 border-b border-slate-200 pb-2">Wali Kelas &amp; Guru Mata Pelajaran</h3>
            <div id="siswaWaliBox" class="p-3.5 rounded-xl border text-xs" style="background-color: var(--raksana-blue-soft); border-color: var(--raksana-blue-border);"></div>
            <div id="siswaGuruMapelList" class="space-y-2 text-xs"></div>
        </div>
    </div>
</section>

<!-- 2. ABSENSI SAYA -->
<section id="tab-siswa_absensi" class="tab-section hidden space-y-6">
    <div id="siswaAbsensiSummary" class="grid grid-cols-2 sm:grid-cols-5 gap-3"></div>
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-3 border-b border-slate-200">
            <h2 class="text-lg font-extrabold text-slate-900">Riwayat Absensi per Mata Pelajaran</h2>
            <p class="text-xs text-slate-600 mt-0.5">Menampilkan status Hadir (H), Terlambat (T), Sakit (S), Izin (I), dan Alpa (A) yang dicatat guru.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Tanggal &amp; Jam</th>
                        <th class="py-3 px-4">Mata Pelajaran</th>
                        <th class="py-3 px-4">Guru</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4">Keterangan</th>
                    </tr>
                </thead>
                <tbody id="siswaAbsensiBody"></tbody>
            </table>
        </div>
    </div>
</section>

<!-- 3. NILAI AKADEMIK (HANYA YANG SUDAH DIPUBLIKASIKAN) -->
<section id="tab-siswa_nilai" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-3 border-b border-slate-200">
            <h2 class="text-lg font-extrabold text-slate-900">Daftar Nilai Akademik Dipublikasikan</h2>
            <p class="text-xs text-slate-600 mt-0.5">Hanya menampilkan nilai yang telah selesai diverifikasi dan dipublikasikan oleh guru mata pelajaran.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Mata Pelajaran &amp; Guru</th>
                        <th class="py-3 px-2 text-center">Tugas</th>
                        <th class="py-3 px-2 text-center">Kuis</th>
                        <th class="py-3 px-2 text-center">UH</th>
                        <th class="py-3 px-2 text-center">Praktik</th>
                        <th class="py-3 px-2 text-center">UTS</th>
                        <th class="py-3 px-2 text-center">UAS</th>
                        <th class="py-3 px-3 text-center">Nilai Final</th>
                        <th class="py-3 px-3">Ketuntasan</th>
                        <th class="py-3 px-4">Catatan Guru</th>
                    </tr>
                </thead>
                <tbody id="siswaNilaiBody"></tbody>
            </table>
        </div>
    </div>
</section>

<!-- 4. TUGAS & MATERI PEMBELAJARAN -->
<section id="tab-siswa_tugas" class="tab-section hidden space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 raksana-card p-6 space-y-4">
            <div class="pb-3 border-b border-slate-200">
                <h2 class="text-base font-extrabold text-slate-900">Tugas Kelas <?= htmlspecialchars($profil['nama_kelas']) ?></h2>
                <p class="text-xs text-slate-600">Unduh lampiran soal, kumpulkan jawaban sebelum deadline, dan pantau nilai serta feedback guru.</p>
            </div>
            <div id="siswaTugasList" class="space-y-3"></div>
        </div>
        <div class="lg:col-span-5 raksana-card p-6 space-y-4">
            <div class="pb-3 border-b border-slate-200">
                <h2 class="text-base font-extrabold text-slate-900">Materi Pembelajaran</h2>
                <p class="text-xs text-slate-600">Bahan ajar &amp; modul yang dibagikan guru mata pelajaran.</p>
            </div>
            <div id="siswaMateriList" class="space-y-3"></div>
        </div>
    </div>
</section>

<!-- 5. RAPOR SEMESTER -->
<section id="tab-siswa_rapor" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Rapor Semester</h2>
                <p class="text-xs text-slate-600 mt-0.5">Rapor tampil setelah disusun dan dipublikasikan oleh Wali Kelas.</p>
            </div>
            <button type="button" id="btnPrintSiswaRapor" onclick="printSiswaRapor()" class="hidden btn-primary px-4 py-2 text-xs">Cetak Rapor / PDF</button>
        </div>
        <div id="siswaRaporContent" class="space-y-4 text-xs"></div>
    </div>
</section>

<!-- 6. CATATAN WALI KELAS, PRESTASI & KEDISIPLINAN -->
<section id="tab-siswa_catatan" class="tab-section hidden space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="raksana-card p-5 space-y-3">
            <h2 class="font-extrabold text-sm text-slate-900 border-b border-slate-200 pb-2">Catatan Wali Kelas</h2>
            <div id="siswaCatatanList" class="space-y-2.5 text-xs"></div>
        </div>
        <div class="raksana-card p-5 space-y-3">
            <h2 class="font-extrabold text-sm text-slate-900 border-b border-slate-200 pb-2">Prestasi Siswa</h2>
            <div id="siswaPrestasiList" class="space-y-2.5 text-xs"></div>
        </div>
        <div class="raksana-card p-5 space-y-3">
            <h2 class="font-extrabold text-sm text-slate-900 border-b border-slate-200 pb-2">Catatan Kedisiplinan</h2>
            <div id="siswaPelanggaranList" class="space-y-2.5 text-xs"></div>
        </div>
    </div>
</section>

<!-- MODAL KUMPULKAN TUGAS (SISWA) -->
<div id="submitTugasModal" role="dialog" aria-modal="true" aria-labelledby="submitTugasTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="submitTugasTitle" class="font-extrabold text-sm">Kumpulkan Jawaban Tugas</h3>
            <button type="button" onclick="closeModal('submitTugasModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="siswaSubmitTugasForm" class="p-6 space-y-4 text-xs" enctype="multipart/form-data">
            <input type="hidden" name="id_tugas" id="stIdTugas" value="0">
            <div>
                <p id="stJudulLabel" class="font-extrabold text-sm text-slate-900"></p>
            </div>
            <div>
                <label for="stCatatan" class="block font-bold text-slate-700 mb-1">Catatan / Jawaban Singkat</label>
                <textarea id="stCatatan" name="catatan_siswa" rows="3" placeholder="Tulis keterangan jawaban Anda..." class="form-control text-xs"></textarea>
            </div>
            <div>
                <label for="stFile" class="block font-bold text-slate-700 mb-1">Unggah File Jawaban (PDF, DOCX, PPTX, JPG/PNG, maks. 5MB)</label>
                <input id="stFile" type="file" name="file_jawaban" accept=".pdf,.docx,.pptx,.jpg,.jpeg,.png,.webp" class="block w-full text-xs text-slate-700">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('submitTugasModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Kirim Jawaban</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- TAB PUSAT NOTIFIKASI (GURU & SISWA/ORTU) -->
<section id="tab-notifikasi" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Pusat Notifikasi</h2>
                <p class="text-xs text-slate-600 mt-0.5">Pemberitahuan akademik, publikasi nilai, tugas baru, dan pengingat pembayaran SPP.</p>
            </div>
            <button type="button" onclick="markAllNotificationsRead()" class="btn-secondary min-h-[40px] px-4 py-2 text-xs">Tandai Semua Dibaca</button>
        </div>
        <div id="globalNotifList" class="space-y-2.5 text-xs"></div>
    </div>
</section>
