-- ============================================================================
-- 06_validation.sql
-- Pemeriksaan Integritas Skema, Data, Sequence, Keuangan, dan Keamanan RLS
-- ============================================================================

SET TIME ZONE 'Asia/Jakarta';
SET search_path TO public;

-- 1. Total tabel pada schema public (target: 33 tabel)
SELECT COUNT(*) AS total_tabel_public
FROM pg_tables
WHERE schemaname = 'public';

-- 2. Status RLS pada setiap tabel public (semua harus relrowsecurity = true)
SELECT c.relname AS nama_tabel,
       c.relrowsecurity AS rls_enabled,
       (SELECT COUNT(*) FROM pg_policies p WHERE p.schemaname = 'public' AND p.tablename = c.relname) AS jumlah_policy
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relkind = 'r'
ORDER BY c.relname;

-- 3. Validasi jumlah baris seluruh 33 tabel
SELECT 'admin_tu' AS tabel, COUNT(*) AS rows FROM public.admin_tu
UNION ALL SELECT 'catatan_siswa', COUNT(*) FROM public.catatan_siswa
UNION ALL SELECT 'detail_absensi', COUNT(*) FROM public.detail_absensi
UNION ALL SELECT 'detail_rapor', COUNT(*) FROM public.detail_rapor
UNION ALL SELECT 'guru', COUNT(*) FROM public.guru
UNION ALL SELECT 'jadwal_pelajaran', COUNT(*) FROM public.jadwal_pelajaran
UNION ALL SELECT 'jurnal_mengajar', COUNT(*) FROM public.jurnal_mengajar
UNION ALL SELECT 'kategori_penilaian', COUNT(*) FROM public.kategori_penilaian
UNION ALL SELECT 'kelas', COUNT(*) FROM public.kelas
UNION ALL SELECT 'mata_pelajaran', COUNT(*) FROM public.mata_pelajaran
UNION ALL SELECT 'materi_pembelajaran', COUNT(*) FROM public.materi_pembelajaran
UNION ALL SELECT 'nilai_siswa', COUNT(*) FROM public.nilai_siswa
UNION ALL SELECT 'notifikasi', COUNT(*) FROM public.notifikasi
UNION ALL SELECT 'notifikasi_pengingat', COUNT(*) FROM public.notifikasi_pengingat
UNION ALL SELECT 'pelanggaran_siswa', COUNT(*) FROM public.pelanggaran_siswa
UNION ALL SELECT 'pembayaran', COUNT(*) FROM public.pembayaran
UNION ALL SELECT 'pengumpulan_tugas', COUNT(*) FROM public.pengumpulan_tugas
UNION ALL SELECT 'pengumuman', COUNT(*) FROM public.pengumuman
UNION ALL SELECT 'penugasan_guru', COUNT(*) FROM public.penugasan_guru
UNION ALL SELECT 'penugasan_wali_kelas', COUNT(*) FROM public.penugasan_wali_kelas
UNION ALL SELECT 'prestasi_siswa', COUNT(*) FROM public.prestasi_siswa
UNION ALL SELECT 'rapor', COUNT(*) FROM public.rapor
UNION ALL SELECT 'riwayat_absensi', COUNT(*) FROM public.riwayat_absensi
UNION ALL SELECT 'riwayat_kelas_siswa', COUNT(*) FROM public.riwayat_kelas_siswa
UNION ALL SELECT 'semester', COUNT(*) FROM public.semester
UNION ALL SELECT 'sesi_absensi', COUNT(*) FROM public.sesi_absensi
UNION ALL SELECT 'siswa', COUNT(*) FROM public.siswa
UNION ALL SELECT 'super_admin', COUNT(*) FROM public.super_admin
UNION ALL SELECT 'tagihan_spp', COUNT(*) FROM public.tagihan_spp
UNION ALL SELECT 'tahun_ajaran', COUNT(*) FROM public.tahun_ajaran
UNION ALL SELECT 'tugas', COUNT(*) FROM public.tugas
UNION ALL SELECT 'users', COUNT(*) FROM public.users
UNION ALL SELECT 'wali_kelas', COUNT(*) FROM public.wali_kelas
ORDER BY tabel;

-- 4. Ringkasan Keuangan SPP & Pembayaran
SELECT COUNT(*) AS jumlah_tagihan,
       COALESCE(SUM(total_tagihan), 0)::NUMERIC(14,2) AS total_nominal_tagihan,
       COALESCE(SUM(CASE WHEN status_bayar = 'Lunas' THEN total_tagihan ELSE 0 END), 0)::NUMERIC(14,2) AS total_lunas,
       COALESCE(SUM(CASE WHEN status_bayar <> 'Lunas' THEN total_tagihan ELSE 0 END), 0)::NUMERIC(14,2) AS total_tunggakan
FROM public.tagihan_spp;

SELECT COUNT(*) AS jumlah_kuitansi,
       COALESCE(SUM(jumlah_bayar), 0)::NUMERIC(14,2) AS total_pembayaran
FROM public.pembayaran;

-- 5. Validasi jumlah Foreign Key & Trigger updated_at
SELECT COUNT(*) AS total_foreign_keys
FROM information_schema.table_constraints
WHERE constraint_schema = 'public' AND constraint_type = 'FOREIGN KEY';

SELECT trigger_name, event_object_table
FROM information_schema.triggers
WHERE trigger_schema = 'public'
ORDER BY event_object_table;
