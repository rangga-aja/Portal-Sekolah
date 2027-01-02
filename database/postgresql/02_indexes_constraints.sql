-- ============================================================================
-- 02_indexes_constraints.sql
-- Index kinerja & Partial Unique Index pengganti virtual guard MySQL
-- Sistem Informasi SMKS RAKSANA 1 MEDAN
-- ============================================================================

SET search_path TO public;

-- Partial Unique Indexes untuk penugasan_wali_kelas:
-- Menggantikan kolom virtual active_kelas_guard & active_guru_guard dari MySQL.
-- Menjamin: 1 kelas max 1 wali kelas aktif per semester, dan 1 guru max 1 kelas wali aktif per semester.
CREATE UNIQUE INDEX IF NOT EXISTS uq_wali_kelas_aktif
    ON public.penugasan_wali_kelas (id_kelas, id_tahun_ajaran, id_semester)
    WHERE status_aktif = TRUE;

CREATE UNIQUE INDEX IF NOT EXISTS uq_wali_guru_aktif
    ON public.penugasan_wali_kelas (id_guru, id_tahun_ajaran, id_semester)
    WHERE status_aktif = TRUE;

-- Index performa untuk query operasional utama
CREATE INDEX IF NOT EXISTS idx_guru_status ON public.guru (status_aktif);
CREATE INDEX IF NOT EXISTS idx_mapel_aktif ON public.mata_pelajaran (status_aktif, jurusan_target);
CREATE INDEX IF NOT EXISTS idx_siswa_kelas ON public.siswa (id_kelas);

CREATE INDEX IF NOT EXISTS idx_rks_kelas ON public.riwayat_kelas_siswa (id_kelas, id_tahun_ajaran);
CREATE INDEX IF NOT EXISTS idx_pg_kelas_periode ON public.penugasan_guru (id_kelas, id_tahun_ajaran, id_semester, status_aktif);
CREATE INDEX IF NOT EXISTS idx_pg_guru_periode ON public.penugasan_guru (id_guru, id_tahun_ajaran, id_semester, status_aktif);
CREATE INDEX IF NOT EXISTS idx_pwk_guru ON public.penugasan_wali_kelas (id_guru, status_aktif);
CREATE INDEX IF NOT EXISTS idx_pwk_kelas ON public.penugasan_wali_kelas (id_kelas, status_aktif);

CREATE INDEX IF NOT EXISTS idx_jadwal_slot ON public.jadwal_pelajaran (id_tahun_ajaran, id_semester, hari, jam_mulai, jam_selesai);
CREATE INDEX IF NOT EXISTS idx_jadwal_guru ON public.jadwal_pelajaran (id_guru, hari);
CREATE INDEX IF NOT EXISTS idx_jadwal_kelas ON public.jadwal_pelajaran (id_kelas, hari);

CREATE INDEX IF NOT EXISTS idx_sesi_tanggal ON public.sesi_absensi (tanggal, id_kelas);
CREATE INDEX IF NOT EXISTS idx_sesi_guru ON public.sesi_absensi (id_guru, tanggal);
CREATE INDEX IF NOT EXISTS idx_da_siswa_status ON public.detail_absensi (id_siswa, status);
CREATE INDEX IF NOT EXISTS idx_ra_sesi ON public.riwayat_absensi (id_sesi, diubah_pada);

CREATE INDEX IF NOT EXISTS idx_nilai_siswa_pub ON public.nilai_siswa (id_siswa, id_semester, status_publikasi);
CREATE INDEX IF NOT EXISTS idx_tugas_kelas ON public.tugas (id_kelas, status_aktif, deadline);
CREATE INDEX IF NOT EXISTS idx_tugas_guru ON public.tugas (id_guru, status_aktif);
CREATE INDEX IF NOT EXISTS idx_pt_status ON public.pengumpulan_tugas (status_nilai, publikasi_nilai);
CREATE INDEX IF NOT EXISTS idx_pt_siswa ON public.pengumpulan_tugas (id_siswa);
CREATE INDEX IF NOT EXISTS idx_materi_kelas ON public.materi_pembelajaran (id_kelas, status_aktif);

CREATE INDEX IF NOT EXISTS idx_jurnal_guru_tgl ON public.jurnal_mengajar (id_guru, tanggal);
CREATE INDEX IF NOT EXISTS idx_cat_siswa ON public.catatan_siswa (id_siswa, status_publikasi);
CREATE INDEX IF NOT EXISTS idx_pres_siswa ON public.prestasi_siswa (id_siswa, id_semester);
CREATE INDEX IF NOT EXISTS idx_pel_siswa ON public.pelanggaran_siswa (id_siswa, id_semester);

CREATE INDEX IF NOT EXISTS idx_tagihan_siswa_status ON public.tagihan_spp (id_siswa, status_bayar);
CREATE INDEX IF NOT EXISTS idx_notif_user_baca ON public.notifikasi (id_user_tujuan, dibaca, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_notif_pengingat_siswa ON public.notifikasi_pengingat (id_siswa, created_at DESC);
