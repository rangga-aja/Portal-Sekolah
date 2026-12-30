<?php if ($role === 'guru'): ?>
<!-- ========================================================================= -->
<!-- MODUL GURU: JADWAL, KELAS SAYA, ABSENSI, NILAI, TUGAS, JURNAL & LAPORAN   -->
<!-- ========================================================================= -->

<!-- 1. JADWAL MENGAJAR MINGGUAN -->
<section id="tab-guru_jadwal" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Jadwal Mengajar Mingguan</h2>
                <p class="text-xs text-slate-600 mt-0.5">Periode <?= htmlspecialchars($activePeriod['nama_tahun'] . ' • Semester ' . $activePeriod['nama_semester']) ?></p>
            </div>
            <button type="button" onclick="switchTab('guru_jurnal')" class="btn-primary px-4 py-2 text-xs">Isi Jurnal Mengajar</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Hari</th>
                        <th class="py-3 px-4">Waktu</th>
                        <th class="py-3 px-4">Kelas</th>
                        <th class="py-3 px-4">Mata Pelajaran</th>
                        <th class="py-3 px-4">Ruangan</th>
                    </tr>
                </thead>
                <tbody id="guruJadwalBody">
                    <tr><td colspan="5" class="py-6 text-center text-xs text-slate-600">Memuat jadwal mengajar...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- 2. KELAS SAYA -->
<section id="tab-guru_kelas" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-4 border-b border-slate-200">
            <h2 class="text-lg font-extrabold text-slate-900">Daftar Kelas &amp; Mata Pelajaran yang Diajar</h2>
            <p class="text-xs text-slate-600 mt-0.5">Penugasan mengajar aktif Anda pada semester berjalan. Klik pintasan pada tiap kelas untuk langsung mengisi absensi atau nilai.</p>
        </div>
        <?php if (count($guruPenugasanList) === 0): ?>
            <div class="p-8 rounded-xl bg-slate-50 border border-slate-200 text-center text-xs text-slate-600">
                Belum ada penugasan mengajar yang ditetapkan oleh Super Admin untuk periode ini.
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php foreach ($guruPenugasanList as $pg): ?>
                    <div class="p-5 rounded-xl border border-slate-200 bg-slate-50 flex flex-col justify-between gap-4">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="px-2.5 py-0.5 text-xs badge-brand"><?= htmlspecialchars($pg['nama_kelas']) ?></span>
                                <span class="text-xs font-bold text-slate-600 tabular-nums"><?= (int)$pg['jumlah_siswa'] ?> Siswa</span>
                            </div>
                            <h3 class="font-extrabold text-sm text-slate-900"><?= htmlspecialchars($pg['nama_mapel']) ?></h3>
                            <p class="text-xs text-slate-600 mt-0.5"><?= htmlspecialchars($pg['jurusan']) ?> • KKM <?= htmlspecialchars($pg['kkm']) ?></p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" onclick="guruQuickOpenAbsensi(<?= (int)$pg['id_penugasan'] ?>)" class="btn-primary min-h-[38px] px-3 py-1.5 text-xs flex-1">Absensi</button>
                            <button type="button" onclick="guruQuickOpenNilai(<?= (int)$pg['id_penugasan'] ?>)" class="btn-navy min-h-[38px] px-3 py-1.5 text-xs flex-1">Nilai</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- 3. ABSENSI SISWA -->
<section id="tab-guru_absensi" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Input &amp; Edit Absensi Siswa</h2>
                <p class="text-xs text-slate-600 mt-0.5">Pilih kelas, mata pelajaran, tanggal, dan jam pelajaran. Sistem mencegah duplikasi sesi dan mencatat riwayat perubahan.</p>
            </div>
            <button type="button" onclick="switchTab('guru_lap_absensi')" class="btn-secondary px-4 py-2 text-xs">Lihat Rekap &amp; Riwayat</button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs items-end">
            <input type="hidden" id="absIdSesi" value="0">
            <div class="md:col-span-4">
                <label for="absPenugasan" class="block font-bold text-slate-700 mb-1">Kelas &amp; Mata Pelajaran *</label>
                <select id="absPenugasan" class="form-control text-xs font-semibold">
                    <?php foreach ($guruPenugasanList as $pg): ?>
                        <option value="<?= (int)$pg['id_penugasan'] ?>"><?= htmlspecialchars($pg['nama_kelas'] . ' - ' . $pg['nama_mapel']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label for="absTanggal" class="block font-bold text-slate-700 mb-1">Tanggal *</label>
                <input id="absTanggal" type="date" value="<?= date('Y-m-d') ?>" class="form-control text-xs tabular-nums">
            </div>
            <div class="md:col-span-2">
                <label for="absJam" class="block font-bold text-slate-700 mb-1">Jam Pelajaran *</label>
                <input id="absJam" type="text" value="Jam 1-2" placeholder="Contoh: Jam 1-2" class="form-control text-xs font-semibold">
            </div>
            <div class="md:col-span-2">
                <label for="absPertemuan" class="block font-bold text-slate-700 mb-1">Pertemuan Ke</label>
                <input id="absPertemuan" type="number" min="1" value="1" class="form-control text-xs font-bold tabular-nums">
            </div>
            <div class="md:col-span-2">
                <button type="button" onclick="guruLoadAbsensiSession()" class="btn-primary w-full px-4 py-2 text-xs">Muat Siswa</button>
            </div>
        </div>

        <div id="absSessionStatus" class="hidden p-3 rounded-lg text-xs font-semibold"></div>

        <div id="absRosterContainer" class="hidden space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap gap-2">
                    <button type="button" onclick="guruSetAllAbsensi('H')" class="btn-paid min-h-[38px] px-4 py-1.5 text-xs">Hadir Semua (H)</button>
                    <span class="text-xs text-slate-600 self-center">Status: <strong>H</strong> Hadir, <strong>S</strong> Sakit, <strong>I</strong> Izin, <strong>A</strong> Alpa, <strong>T</strong> Terlambat</span>
                </div>
                <button type="button" onclick="guruSaveAbsensiSession()" id="btnSaveAbsensi" class="btn-primary px-5 py-2 text-xs">Simpan Absensi</button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm raksana-table">
                    <thead>
                        <tr>
                            <th class="py-3 px-4">Siswa &amp; NIS</th>
                            <th class="py-3 px-4">Status Kehadiran</th>
                            <th class="py-3 px-4">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody id="absStudentsBody"></tbody>
                </table>
            </div>

            <div id="absAuditBox" class="hidden p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                <h3 class="text-xs font-extrabold text-slate-900 uppercase">Riwayat Perubahan Absensi Sesi Ini</h3>
                <div id="absAuditList" class="space-y-1 text-xs text-slate-700"></div>
            </div>
        </div>
    </div>
</section>

<!-- 4. MANAJEMEN NILAI SISWA -->
<section id="tab-guru_nilai" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Manajemen Nilai &amp; Ketuntasan Siswa</h2>
                <p class="text-xs text-slate-600 mt-0.5">Nilai berstatus <strong>Draft</strong> tidak terlihat oleh siswa dan orang tua hingga dipublikasikan.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" onclick="guruExportNilaiCsv()" class="btn-paid min-h-[40px] px-3.5 py-2 text-xs">Ekspor CSV</button>
                <button type="button" onclick="window.print()" class="btn-secondary min-h-[40px] px-3.5 py-2 text-xs">Cetak</button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end text-xs">
            <div class="md:col-span-6">
                <label for="nilPenugasan" class="block font-bold text-slate-700 mb-1">Pilih Kelas &amp; Mata Pelajaran</label>
                <select id="nilPenugasan" onchange="guruLoadGrades()" class="form-control text-xs font-semibold">
                    <?php foreach ($guruPenugasanList as $pg): ?>
                        <option value="<?= (int)$pg['id_penugasan'] ?>"><?= htmlspecialchars($pg['nama_kelas'] . ' - ' . $pg['nama_mapel']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-6 flex flex-wrap gap-2 justify-end">
                <button type="button" onclick="openModal('bobotNilaiModal')" class="btn-secondary min-h-[44px] px-4 py-2 text-xs">Atur Bobot &amp; KKM</button>
                <button type="button" onclick="guruSaveGrades('Draft')" class="btn-navy px-4 py-2 text-xs">Simpan Draft</button>
                <button type="button" onclick="guruSaveGrades('Dipublikasikan')" class="btn-primary px-4 py-2 text-xs">Publikasikan Nilai</button>
            </div>
        </div>

        <div id="nilWeightInfo" class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700"></div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-3">Siswa</th>
                        <th class="py-3 px-2 w-20">Tugas</th>
                        <th class="py-3 px-2 w-20">Kuis</th>
                        <th class="py-3 px-2 w-20">UH</th>
                        <th class="py-3 px-2 w-20">Praktik</th>
                        <th class="py-3 px-2 w-20">UTS</th>
                        <th class="py-3 px-2 w-20">UAS</th>
                        <th class="py-3 px-2 w-20">Remedial</th>
                        <th class="py-3 px-3">Akhir / Status</th>
                        <th class="py-3 px-3">Catatan Perkembangan</th>
                    </tr>
                </thead>
                <tbody id="nilStudentsBody">
                    <tr><td colspan="10" class="py-6 text-center text-slate-600">Pilih kelas &amp; mata pelajaran untuk memuat tabel nilai.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- 5. TUGAS & MATERI PEMBELAJARAN -->
<section id="tab-guru_tugas" class="tab-section hidden space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Daftar Tugas -->
        <div class="lg:col-span-7 raksana-card p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900">Tugas Siswa</h2>
                    <p class="text-xs text-slate-600">Unggah soal (PDF, DOCX, PPTX, gambar maks. 5MB), pantau pengumpulan, dan beri nilai + feedback.</p>
                </div>
                <button type="button" onclick="openTugasModal()" class="btn-primary px-4 py-2 text-xs shrink-0">Buat Tugas Baru</button>
            </div>
            <div id="guruTugasList" class="space-y-3"></div>
        </div>

        <!-- Daftar Materi -->
        <div class="lg:col-span-5 raksana-card p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900">Materi Pembelajaran</h2>
                    <p class="text-xs text-slate-600">Bagikan modul atau bahan ajar ke kelas yang Anda ampu.</p>
                </div>
                <button type="button" onclick="openModal('materiFormModal')" class="btn-navy px-3.5 py-2 text-xs shrink-0">Tambah Materi</button>
            </div>
            <div id="guruMateriList" class="space-y-3"></div>
        </div>
    </div>
</section>

<!-- 6. JURNAL MENGAJAR -->
<section id="tab-guru_jurnal" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Jurnal Mengajar Guru</h2>
                <p class="text-xs text-slate-600 mt-0.5">Catat materi, kegiatan pembelajaran, kendala, dan hubungkan dengan sesi absensi.</p>
            </div>
            <a href="api/guru_jurnal.php?action=export_csv" class="btn-paid min-h-[40px] px-4 py-2 text-xs inline-flex items-center gap-1.5">Ekspor Laporan Mengajar (.CSV)</a>
        </div>

        <form id="guruJurnalForm" class="grid grid-cols-1 md:grid-cols-12 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs">
            <input type="hidden" name="id_jurnal" id="jurIdJurnal" value="0">
            <div class="md:col-span-4">
                <label for="jurPenugasan" class="block font-bold text-slate-700 mb-1">Kelas &amp; Mata Pelajaran *</label>
                <select id="jurPenugasan" name="id_penugasan" required class="form-control text-xs font-semibold">
                    <?php foreach ($guruPenugasanList as $pg): ?>
                        <option value="<?= (int)$pg['id_penugasan'] ?>"><?= htmlspecialchars($pg['nama_kelas'] . ' - ' . $pg['nama_mapel']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label for="jurTanggal" class="block font-bold text-slate-700 mb-1">Tanggal *</label>
                <input id="jurTanggal" type="date" name="tanggal" value="<?= date('Y-m-d') ?>" required class="form-control text-xs tabular-nums">
            </div>
            <div class="md:col-span-2">
                <label for="jurPertemuan" class="block font-bold text-slate-700 mb-1">Pertemuan Ke</label>
                <input id="jurPertemuan" type="number" min="1" name="pertemuan_ke" value="1" required class="form-control text-xs font-bold tabular-nums">
            </div>
            <div class="md:col-span-4">
                <label for="jurSesi" class="block font-bold text-slate-700 mb-1">Hubungkan Sesi Absensi (Opsional)</label>
                <select id="jurSesi" name="id_sesi_absensi" class="form-control text-xs">
                    <option value="0">Otomatis cocokkan tanggal / Tanpa tautan</option>
                </select>
            </div>
            <div class="md:col-span-6">
                <label for="jurMateri" class="block font-bold text-slate-700 mb-1">Materi yang Diajarkan *</label>
                <input id="jurMateri" type="text" name="materi_diajarkan" required placeholder="Contoh: Konfigurasi VLAN pada Switch Manageable" class="form-control text-xs font-semibold">
            </div>
            <div class="md:col-span-6">
                <label for="jurStatus" class="block font-bold text-slate-700 mb-1">Status Pelaksanaan</label>
                <select id="jurStatus" name="status_pelaksanaan" class="form-control text-xs font-semibold">
                    <option value="Terlaksana">Terlaksana</option>
                    <option value="Tertunda">Tertunda</option>
                    <option value="Diganti">Diganti</option>
                </select>
            </div>
            <div class="md:col-span-6">
                <label for="jurKegiatan" class="block font-bold text-slate-700 mb-1">Kegiatan Pembelajaran *</label>
                <textarea id="jurKegiatan" name="kegiatan_pembelajaran" rows="2" required placeholder="Uraikan kegiatan inti dan praktik siswa..." class="form-control text-xs"></textarea>
            </div>
            <div class="md:col-span-6">
                <label for="jurKendala" class="block font-bold text-slate-700 mb-1">Catatan / Kendala</label>
                <textarea id="jurKendala" name="catatan_kendala" rows="2" placeholder="Opsional: kendala perangkat, siswa belum hadir, dll." class="form-control text-xs"></textarea>
            </div>
            <div class="md:col-span-12 flex justify-end">
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Jurnal Mengajar</button>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Tanggal &amp; Pert.</th>
                        <th class="py-3 px-4">Kelas &amp; Mapel</th>
                        <th class="py-3 px-4">Materi &amp; Kegiatan</th>
                        <th class="py-3 px-4">Sesi Absensi</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="guruJurnalBody"></tbody>
            </table>
        </div>
    </div>
</section>

<!-- 7. LAPORAN ABSENSI -->
<section id="tab-guru_lap_absensi" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Laporan &amp; Rekap Absensi Siswa</h2>
                <p class="text-xs text-slate-600 mt-0.5">Membedakan kehadiran per sesi mata pelajaran dengan rekap harian unik (maksimal 1 status per hari agar tidak menghitung Alpa ganda).</p>
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="guruExportAbsensiCsv()" class="btn-paid min-h-[40px] px-4 py-2 text-xs">Ekspor CSV</button>
                <button type="button" onclick="window.print()" class="btn-secondary min-h-[40px] px-4 py-2 text-xs">Cetak PDF</button>
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
            <div>
                <label for="lapAbsKelas" class="block font-bold text-slate-700 mb-1">Kelas</label>
                <select id="lapAbsKelas" onchange="guruLoadRekapAbsensi()" class="form-control text-xs">
                    <option value="0">Semua Kelas Diajar</option>
                    <?php
                    $seenK = [];
                    foreach ($guruPenugasanList as $pg):
                        if (isset($seenK[$pg['id_kelas']])) continue;
                        $seenK[$pg['id_kelas']] = true;
                    ?>
                        <option value="<?= (int)$pg['id_kelas'] ?>"><?= htmlspecialchars($pg['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="lapAbsMapel" class="block font-bold text-slate-700 mb-1">Mata Pelajaran</label>
                <select id="lapAbsMapel" onchange="guruLoadRekapAbsensi()" class="form-control text-xs">
                    <option value="0">Semua Mapel</option>
                    <?php
                    $seenM = [];
                    foreach ($guruPenugasanList as $pg):
                        if (isset($seenM[$pg['id_mapel']])) continue;
                        $seenM[$pg['id_mapel']] = true;
                    ?>
                        <option value="<?= (int)$pg['id_mapel'] ?>"><?= htmlspecialchars($pg['nama_mapel']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="lapAbsBulan" class="block font-bold text-slate-700 mb-1">Filter Bulan</label>
                <input id="lapAbsBulan" type="month" onchange="guruLoadRekapAbsensi()" class="form-control text-xs">
            </div>
            <div>
                <label for="lapAbsTanggal" class="block font-bold text-slate-700 mb-1">Filter Tanggal Harian</label>
                <input id="lapAbsTanggal" type="date" onchange="guruLoadRekapAbsensi()" class="form-control text-xs">
            </div>
        </div>

        <div class="space-y-2">
            <h3 class="text-sm font-extrabold text-slate-900">Rekap Persentase Kehadiran per Siswa (Harian Unik vs Per Sesi Mapel)</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs raksana-table">
                    <thead>
                        <tr>
                            <th class="py-3 px-4">Siswa &amp; Kelas</th>
                            <th class="py-3 px-3">Rekap Sesi Mapel (H/T/S/I/A)</th>
                            <th class="py-3 px-3">% Sesi</th>
                            <th class="py-3 px-3">Rekap Harian Unik (H/T/S/I/A)</th>
                            <th class="py-3 px-3">% Harian</th>
                        </tr>
                    </thead>
                    <tbody id="lapAbsSiswaBody"></tbody>
                </table>
            </div>
        </div>

        <div class="space-y-2 pt-4 border-t border-slate-200">
            <h3 class="text-sm font-extrabold text-slate-900">Riwayat Sesi Absensi (Klik Edit untuk Memperbarui)</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs raksana-table">
                    <thead>
                        <tr>
                            <th class="py-3 px-4">Tanggal &amp; Jam</th>
                            <th class="py-3 px-4">Kelas &amp; Mapel</th>
                            <th class="py-3 px-4">Ringkasan (H / T / S / I / A)</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="lapAbsSesiBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- 8 & 9. LAPORAN NILAI & LAPORAN MENGAJAR (SHORTCUT TERINTEGRASI) -->
<section id="tab-guru_lap_nilai" class="tab-section hidden space-y-4">
    <div class="raksana-card p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">Laporan Nilai Semester</h2>
                <p class="text-xs text-slate-600">Pilih penugasan kelas &amp; mata pelajaran untuk mengunduh laporan nilai atau membuka editor nilai.</p>
            </div>
            <button type="button" onclick="switchTab('guru_nilai')" class="btn-primary px-4 py-2 text-xs">Buka Editor Nilai</button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <?php foreach ($guruPenugasanList as $pg): ?>
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <p class="font-bold text-sm text-slate-900"><?= htmlspecialchars($pg['nama_kelas'] . ' - ' . $pg['nama_mapel']) ?></p>
                        <p class="text-xs text-slate-600">KKM <?= htmlspecialchars($pg['kkm']) ?> • <?= (int)$pg['jumlah_siswa'] ?> Siswa</p>
                    </div>
                    <a href="api/guru_nilai.php?action=export_csv&id_penugasan=<?= (int)$pg['id_penugasan'] ?>" class="btn-paid min-h-[38px] px-3.5 py-2 text-xs shrink-0">Unduh CSV</a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section id="tab-guru_lap_mengajar" class="tab-section hidden space-y-4">
    <div class="raksana-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-lg font-extrabold text-slate-900">Laporan Aktivitas &amp; Jurnal Mengajar</h2>
            <p class="text-xs text-slate-600 mt-0.5">Ekspor seluruh riwayat jurnal mengajar yang terhubung dengan sesi absensi ke format Excel (`.csv`).</p>
        </div>
        <div class="flex gap-2">
            <button type="button" onclick="switchTab('guru_jurnal')" class="btn-secondary px-4 py-2 text-xs">Lihat Jurnal</button>
            <a href="api/guru_jurnal.php?action=export_csv" class="btn-paid min-h-[44px] px-4 py-2.5 text-xs inline-flex items-center">Unduh Laporan Mengajar (.CSV)</a>
        </div>
    </div>
</section>

<!-- ========================================================================= -->
<!-- MODUL KHUSUS WALI KELAS: KELAS BINAAN (HANYA MUNCUL JIKA WALI KELAS AKTIF)-->
<!-- ========================================================================= -->
<?php if ($waliKelasAktif): ?>
<section id="tab-wali_siswa" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-4 border-b border-slate-200">
            <span class="inline-block px-2.5 py-0.5 badge-gold text-[11px] mb-1">Kelas Binaan Aktif</span>
            <h2 class="text-lg font-extrabold text-slate-900">Data Siswa &amp; Kontak Orang Tua - Kelas <?= htmlspecialchars($waliKelasAktif['nama_kelas']) ?></h2>
            <p class="text-xs text-slate-600 mt-0.5"><?= htmlspecialchars($waliKelasAktif['jurusan']) ?> • Periode <?= htmlspecialchars($waliKelasAktif['nama_tahun'] . ' ' . $waliKelasAktif['nama_semester']) ?></p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">NIS / NISN</th>
                        <th class="py-3 px-4">Nama Siswa</th>
                        <th class="py-3 px-4">Orang Tua / Wali</th>
                        <th class="py-3 px-4">Kontak HP / Email</th>
                        <th class="py-3 px-4">Alamat</th>
                    </tr>
                </thead>
                <tbody id="waliSiswaBody"></tbody>
            </table>
        </div>
    </div>
</section>

<section id="tab-wali_absensi" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-4 border-b border-slate-200">
            <h2 class="text-lg font-extrabold text-slate-900">Rekap Kehadiran Seluruh Mata Pelajaran - <?= htmlspecialchars($waliKelasAktif['nama_kelas']) ?></h2>
            <p class="text-xs text-slate-600 mt-0.5">Rekap harian unik per siswa pada semester berjalan.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">NIS</th>
                        <th class="py-3 px-4">Nama Siswa</th>
                        <th class="py-3 px-3">Hadir</th>
                        <th class="py-3 px-3">Terlambat</th>
                        <th class="py-3 px-3">Sakit</th>
                        <th class="py-3 px-3">Izin</th>
                        <th class="py-3 px-3">Alpa</th>
                        <th class="py-3 px-4">% Kehadiran</th>
                    </tr>
                </thead>
                <tbody id="waliAbsensiBody"></tbody>
            </table>
        </div>
    </div>
</section>

<section id="tab-wali_nilai" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-4 border-b border-slate-200">
            <h2 class="text-lg font-extrabold text-slate-900">Rekap Nilai Seluruh Mata Pelajaran - <?= htmlspecialchars($waliKelasAktif['nama_kelas']) ?></h2>
            <p class="text-xs text-slate-600 mt-0.5">Pantau capaian nilai, status ketuntasan, dan mata pelajaran yang memerlukan remedial.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">Siswa</th>
                        <th class="py-3 px-4">Mata Pelajaran</th>
                        <th class="py-3 px-4">Guru</th>
                        <th class="py-3 px-3">Nilai Akhir</th>
                        <th class="py-3 px-3">KKM</th>
                        <th class="py-3 px-3">Ketuntasan</th>
                        <th class="py-3 px-3">Publikasi</th>
                    </tr>
                </thead>
                <tbody id="waliNilaiBody"></tbody>
            </table>
        </div>
    </div>
</section>

<section id="tab-wali_catatan" class="tab-section hidden space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Form Catatan Perilaku / Wali Kelas -->
        <form id="waliCatatanForm" class="raksana-card p-5 space-y-3 text-xs">
            <h3 class="font-extrabold text-sm text-slate-900">Catat Perkembangan / Perilaku</h3>
            <div>
                <label for="wcSiswa" class="block font-bold text-slate-700 mb-1">Siswa *</label>
                <select id="wcSiswa" name="id_siswa" required class="wali-siswa-select form-control text-xs"></select>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label for="wcJenis" class="block font-bold text-slate-700 mb-1">Jenis</label>
                    <select id="wcJenis" name="jenis" class="form-control text-xs">
                        <option value="Catatan Wali Kelas">Catatan Wali Kelas</option>
                        <option value="Perilaku">Perilaku</option>
                        <option value="Akademik">Akademik</option>
                    </select>
                </div>
                <div>
                    <label for="wcPub" class="block font-bold text-slate-700 mb-1">Visibilitas</label>
                    <select id="wcPub" name="status_publikasi" class="form-control text-xs">
                        <option value="Dipublikasikan">Publikasikan</option>
                        <option value="Draft">Draft Internal</option>
                    </select>
                </div>
            </div>
            <div>
                <label for="wcIsi" class="block font-bold text-slate-700 mb-1">Isi Catatan *</label>
                <textarea id="wcIsi" name="isi" rows="3" required class="form-control text-xs" placeholder="Catatan perkembangan sikap atau belajar siswa..."></textarea>
            </div>
            <button type="submit" class="btn-primary w-full py-2 text-xs">Simpan Catatan</button>
        </form>

        <!-- Form Prestasi -->
        <form id="waliPrestasiForm" class="raksana-card p-5 space-y-3 text-xs">
            <h3 class="font-extrabold text-sm text-slate-900">Catat Prestasi Siswa</h3>
            <div>
                <label for="wpSiswa" class="block font-bold text-slate-700 mb-1">Siswa *</label>
                <select id="wpSiswa" name="id_siswa" required class="wali-siswa-select form-control text-xs"></select>
            </div>
            <div>
                <label for="wpJudul" class="block font-bold text-slate-700 mb-1">Judul Prestasi *</label>
                <input id="wpJudul" type="text" name="judul_prestasi" required class="form-control text-xs" placeholder="Contoh: Juara 1 LKS Jaringan Kota Medan">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label for="wpTingkat" class="block font-bold text-slate-700 mb-1">Tingkat</label>
                    <select id="wpTingkat" name="tingkat" class="form-control text-xs">
                        <option value="Sekolah">Sekolah</option><option value="Kecamatan">Kecamatan</option>
                        <option value="Kota">Kota</option><option value="Provinsi">Provinsi</option>
                        <option value="Nasional">Nasional</option><option value="Internasional">Internasional</option>
                    </select>
                </div>
                <div>
                    <label for="wpTgl" class="block font-bold text-slate-700 mb-1">Tanggal</label>
                    <input id="wpTgl" type="date" name="tanggal" value="<?= date('Y-m-d') ?>" class="form-control text-xs">
                </div>
            </div>
            <div>
                <label for="wpKet" class="block font-bold text-slate-700 mb-1">Keterangan</label>
                <input id="wpKet" type="text" name="keterangan" class="form-control text-xs" placeholder="Opsional">
            </div>
            <button type="submit" class="btn-paid w-full py-2 text-xs">Simpan Prestasi</button>
        </form>

        <!-- Form Pelanggaran -->
        <form id="waliPelanggaranForm" class="raksana-card p-5 space-y-3 text-xs">
            <h3 class="font-extrabold text-sm text-slate-900">Catat Pelanggaran &amp; Pembinaan</h3>
            <div>
                <label for="wplSiswa" class="block font-bold text-slate-700 mb-1">Siswa *</label>
                <select id="wplSiswa" name="id_siswa" required class="wali-siswa-select form-control text-xs"></select>
            </div>
            <div>
                <label for="wplJenis" class="block font-bold text-slate-700 mb-1">Jenis Pelanggaran *</label>
                <input id="wplJenis" type="text" name="jenis_pelanggaran" required class="form-control text-xs" placeholder="Contoh: Terlambat tanpa keterangan">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label for="wplKat" class="block font-bold text-slate-700 mb-1">Kategori</label>
                    <select id="wplKat" name="kategori" class="form-control text-xs">
                        <option value="Ringan">Ringan</option><option value="Sedang">Sedang</option><option value="Berat">Berat</option>
                    </select>
                </div>
                <div>
                    <label for="wplPoin" class="block font-bold text-slate-700 mb-1">Poin</label>
                    <input id="wplPoin" type="number" min="1" max="100" name="poin" value="5" class="form-control text-xs tabular-nums">
                </div>
            </div>
            <div>
                <label for="wplTindak" class="block font-bold text-slate-700 mb-1">Tindak Lanjut</label>
                <input id="wplTindak" type="text" name="tindak_lanjut" class="form-control text-xs" placeholder="Pembinaan lisan / koordinasi orang tua">
            </div>
            <button type="submit" class="btn-warn w-full py-2 text-xs">Catat Pelanggaran</button>
        </form>
    </div>

    <div class="raksana-card p-6 space-y-4">
        <h3 class="font-extrabold text-base text-slate-900">Riwayat Catatan, Prestasi &amp; Pelanggaran Kelas Binaan</h3>
        <div id="waliCatatanHistory" class="space-y-2.5 text-xs"></div>
    </div>
</section>

<section id="tab-wali_rapor" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-4 border-b border-slate-200">
            <h2 class="text-lg font-extrabold text-slate-900">Rekap &amp; Cetak Rapor Semester - <?= htmlspecialchars($waliKelasAktif['nama_kelas']) ?></h2>
            <p class="text-xs text-slate-600 mt-0.5">Susun rapor otomatis dari nilai seluruh mata pelajaran &amp; rekap absensi, publikasikan ke Siswa/Orang Tua, lalu cetak.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">NIS</th>
                        <th class="py-3 px-4">Nama Siswa</th>
                        <th class="py-3 px-4">Rata-Rata</th>
                        <th class="py-3 px-4">S / I / A</th>
                        <th class="py-3 px-4">Status Rapor</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="waliRaporBody"></tbody>
            </table>
        </div>
    </div>
</section>

<section id="tab-wali_spp" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-4 border-b border-slate-200">
            <span class="inline-block px-2.5 py-0.5 badge-warn text-[11px] mb-1">Akses Monitoring (Read-Only)</span>
            <h2 class="text-lg font-extrabold text-slate-900">Monitoring Pembayaran SPP Kelas <?= htmlspecialchars($waliKelasAktif['nama_kelas']) ?></h2>
            <p class="text-xs text-slate-600 mt-0.5">Pantau status tunggakan siswa kelas binaan dan kirim pengingat kepada orang tua. Verifikasi pembayaran dilakukan oleh Admin Tata Usaha.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm raksana-table">
                <thead>
                    <tr>
                        <th class="py-3 px-4">NIS</th>
                        <th class="py-3 px-4">Nama Siswa</th>
                        <th class="py-3 px-4">Orang Tua / HP</th>
                        <th class="py-3 px-4">Total Tunggakan</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody id="waliSppBody"></tbody>
            </table>
        </div>
    </div>
</section>

<section id="tab-wali_pengingat" class="tab-section hidden space-y-6">
    <div class="raksana-card p-6 space-y-4">
        <div class="pb-4 border-b border-slate-200">
            <h2 class="text-lg font-extrabold text-slate-900">Kirim Pemberitahuan Akademik ke Orang Tua / Siswa</h2>
            <p class="text-xs text-slate-600 mt-0.5">Kirim pesan akademik kepada satu siswa tertentu atau seluruh siswa kelas binaan <?= htmlspecialchars($waliKelasAktif['nama_kelas']) ?>.</p>
        </div>
        <form id="waliNoticeForm" class="space-y-4 max-w-2xl text-xs">
            <div>
                <label for="wnTarget" class="block font-bold text-slate-700 mb-1">Penerima</label>
                <select id="wnTarget" name="id_siswa" class="form-control text-xs font-semibold"></select>
            </div>
            <div>
                <label for="wnJudul" class="block font-bold text-slate-700 mb-1">Judul Pemberitahuan *</label>
                <input id="wnJudul" type="text" name="judul" required placeholder="Contoh: Jadwal Pertemuan Orang Tua / Evaluasi Tengah Semester" class="form-control text-xs font-semibold">
            </div>
            <div>
                <label for="wnPesan" class="block font-bold text-slate-700 mb-1">Isi Pemberitahuan *</label>
                <textarea id="wnPesan" name="pesan" rows="4" required class="form-control text-xs" placeholder="Tuliskan informasi akademik untuk siswa dan orang tua..."></textarea>
            </div>
            <button type="submit" class="btn-primary px-5 py-2.5 text-xs">Kirim Pemberitahuan Akademik</button>
        </form>
    </div>
</section>
<?php endif; ?>

<!-- ========================================================================= -->
<!-- MODAL PENDUKUNG GURU & WALI KELAS                                         -->
<!-- ========================================================================= -->

<!-- Modal Atur Bobot Penilaian & KKM -->
<div id="bobotNilaiModal" role="dialog" aria-modal="true" aria-labelledby="bobotModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="bobotModalTitle" class="font-extrabold text-sm">Konfigurasi Bobot Penilaian &amp; KKM</h3>
            <button type="button" onclick="closeModal('bobotNilaiModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="bobotNilaiForm" class="p-6 space-y-3 text-xs">
            <div class="grid grid-cols-2 gap-3">
                <div><label for="bwTugas" class="block font-bold text-slate-700 mb-1">Bobot Tugas (%)</label><input id="bwTugas" type="number" name="bobot_tugas" value="15" min="0" max="100" class="form-control text-xs tabular-nums"></div>
                <div><label for="bwKuis" class="block font-bold text-slate-700 mb-1">Bobot Kuis (%)</label><input id="bwKuis" type="number" name="bobot_kuis" value="10" min="0" max="100" class="form-control text-xs tabular-nums"></div>
                <div><label for="bwUh" class="block font-bold text-slate-700 mb-1">Bobot Ulangan Harian (%)</label><input id="bwUh" type="number" name="bobot_uh" value="20" min="0" max="100" class="form-control text-xs tabular-nums"></div>
                <div><label for="bwPrak" class="block font-bold text-slate-700 mb-1">Bobot Praktikum (%)</label><input id="bwPrak" type="number" name="bobot_praktikum" value="15" min="0" max="100" class="form-control text-xs tabular-nums"></div>
                <div><label for="bwUts" class="block font-bold text-slate-700 mb-1">Bobot UTS/STS (%)</label><input id="bwUts" type="number" name="bobot_uts" value="20" min="0" max="100" class="form-control text-xs tabular-nums"></div>
                <div><label for="bwUas" class="block font-bold text-slate-700 mb-1">Bobot UAS/SAS (%)</label><input id="bwUas" type="number" name="bobot_uas" value="20" min="0" max="100" class="form-control text-xs tabular-nums"></div>
            </div>
            <div>
                <label for="bwKkm" class="block font-bold text-slate-700 mb-1">Kriteria Ketuntasan Minimal (KKM)</label>
                <input id="bwKkm" type="number" name="kkm" value="75" min="0" max="100" step="0.5" class="form-control text-xs font-bold tabular-nums">
            </div>
            <p class="text-[11px] text-slate-600">Pastikan jumlah seluruh bobot tepat <strong>100%</strong>.</p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('bobotNilaiModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Bobot</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Buat/Edit Tugas -->
<div id="tugasFormModal" role="dialog" aria-modal="true" aria-labelledby="tugasModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-lg w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="tugasModalTitle" class="font-extrabold text-sm">Buat Tugas Pembelajaran</h3>
            <button type="button" onclick="closeModal('tugasFormModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="guruTugasForm" class="p-6 space-y-4 text-xs" enctype="multipart/form-data">
            <input type="hidden" name="id_tugas" id="tgIdTugas" value="0">
            <div>
                <label for="tgPenugasan" class="block font-bold text-slate-700 mb-1">Kelas &amp; Mata Pelajaran *</label>
                <select id="tgPenugasan" name="id_penugasan" required class="form-control text-xs font-semibold">
                    <?php foreach ($guruPenugasanList as $pg): ?>
                        <option value="<?= (int)$pg['id_penugasan'] ?>"><?= htmlspecialchars($pg['nama_kelas'] . ' - ' . $pg['nama_mapel']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="tgJudul" class="block font-bold text-slate-700 mb-1">Judul Tugas *</label>
                <input id="tgJudul" type="text" name="judul" required placeholder="Contoh: Laporan Praktikum Crimping Kabel LAN" class="form-control text-xs font-semibold">
            </div>
            <div>
                <label for="tgDeadline" class="block font-bold text-slate-700 mb-1">Batas Pengumpulan (Deadline) *</label>
                <input id="tgDeadline" type="datetime-local" name="deadline" required class="form-control text-xs tabular-nums">
            </div>
            <div>
                <label for="tgDeskripsi" class="block font-bold text-slate-700 mb-1">Instruksi / Deskripsi *</label>
                <textarea id="tgDeskripsi" name="deskripsi" rows="3" required class="form-control text-xs"></textarea>
            </div>
            <div>
                <label for="tgLampiran" class="block font-bold text-slate-700 mb-1">Lampiran Opsional (PDF, DOCX, PPTX, JPG/PNG, maks. 5MB)</label>
                <input id="tgLampiran" type="file" name="lampiran" accept=".pdf,.docx,.pptx,.jpg,.jpeg,.png,.webp" class="block w-full text-xs text-slate-700">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('tugasFormModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Simpan Tugas</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tambah Materi -->
<div id="materiFormModal" role="dialog" aria-modal="true" aria-labelledby="materiModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4">
    <div class="modal-panel max-w-lg w-full overflow-hidden">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="materiModalTitle" class="font-extrabold text-sm">Bagikan Materi Pembelajaran</h3>
            <button type="button" onclick="closeModal('materiFormModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <form id="guruMateriForm" class="p-6 space-y-4 text-xs" enctype="multipart/form-data">
            <div>
                <label for="mtPenugasan" class="block font-bold text-slate-700 mb-1">Kelas &amp; Mata Pelajaran *</label>
                <select id="mtPenugasan" name="id_penugasan" required class="form-control text-xs font-semibold">
                    <?php foreach ($guruPenugasanList as $pg): ?>
                        <option value="<?= (int)$pg['id_penugasan'] ?>"><?= htmlspecialchars($pg['nama_kelas'] . ' - ' . $pg['nama_mapel']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="mtJudul" class="block font-bold text-slate-700 mb-1">Judul Materi *</label>
                <input id="mtJudul" type="text" name="judul" required placeholder="Contoh: Modul Bab 3 - Subnetting IPv4" class="form-control text-xs font-semibold">
            </div>
            <div>
                <label for="mtDeskripsi" class="block font-bold text-slate-700 mb-1">Ringkasan Materi *</label>
                <textarea id="mtDeskripsi" name="deskripsi" rows="3" required class="form-control text-xs"></textarea>
            </div>
            <div>
                <label for="mtLampiran" class="block font-bold text-slate-700 mb-1">File Materi (PDF, DOCX, PPTX, JPG/PNG, maks. 5MB)</label>
                <input id="mtLampiran" type="file" name="lampiran" accept=".pdf,.docx,.pptx,.jpg,.jpeg,.png,.webp" class="block w-full text-xs text-slate-700">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('materiFormModal')" class="btn-secondary px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-primary px-5 py-2 text-xs">Bagikan Materi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Pengumpulan & Penilaian Tugas -->
<div id="submissionsModal" role="dialog" aria-modal="true" aria-labelledby="subModalTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4 overflow-y-auto">
    <div class="modal-panel max-w-3xl w-full overflow-hidden my-8">
        <div class="px-6 py-4 modal-header flex items-center justify-between">
            <h3 id="subModalTitle" class="font-extrabold text-sm">Daftar Pengumpulan Tugas Siswa</h3>
            <button type="button" onclick="closeModal('submissionsModal')" aria-label="Tutup dialog" class="w-9 h-9 flex items-center justify-center rounded-lg text-slate-300 hover:text-white"><i data-lucide="x" aria-hidden="true" class="w-5 h-5"></i></button>
        </div>
        <div id="submissionsBody" class="p-6 max-h-[75vh] overflow-y-auto space-y-3 text-xs"></div>
    </div>
</div>

<!-- Modal Susun & Cetak Rapor Semester (Wali Kelas) -->
<?php if ($waliKelasAktif): ?>
<div id="raporPrintModal" role="dialog" aria-modal="true" aria-labelledby="raporPrintTitle" class="app-modal hidden fixed inset-0 modal-backdrop z-50 flex items-center justify-center p-4 overflow-y-auto">
    <div class="modal-panel max-w-2xl w-full overflow-hidden my-8">
        <div id="raporPrintArea" class="p-6 sm:p-8 bg-white">
            <div class="flex items-start justify-between gap-3 border-b-2 border-slate-900 pb-4 mb-5">
                <div class="flex items-center gap-3">
                    <img src="<?= htmlspecialchars(SCHOOL_LOGO) ?>" alt="Lambang SMKS Raksana 1 Medan" width="52" height="52" class="w-13 h-13 object-contain shrink-0">
                    <div>
                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-700"><?= htmlspecialchars(SCHOOL_FOUNDATION) ?></p>
                        <h3 id="raporPrintTitle" class="font-extrabold text-base text-slate-900">LAPORAN HASIL BELAJAR (RAPOR) - <?= htmlspecialchars(SCHOOL_NAME) ?></h3>
                        <p class="text-[11px] text-slate-600"><?= htmlspecialchars(SCHOOL_ADDRESS_SHORT) ?> • NPSN <?= htmlspecialchars(SCHOOL_NPSN) ?></p>
                    </div>
                </div>
            </div>
            <div id="raporPrintContent" class="space-y-4 text-xs"></div>
        </div>
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex justify-end gap-2 no-print">
            <button type="button" onclick="printRaporArea()" class="btn-primary px-4 py-2 text-xs">Cetak Rapor / PDF</button>
            <button type="button" onclick="closeModal('raporPrintModal')" class="btn-secondary px-4 py-2 text-xs">Tutup</button>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
