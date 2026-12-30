-- =========================================================================
-- MIGRATION NON-DESTRUKTIF: REBRANDING KE SMKS RAKSANA 1 MEDAN
-- NPSN: 10210788 | Yayasan Pendidikan Raksana
-- Jl. Gajah Mada No. 20, Kel. Petisah Tengah, Kec. Medan Petisah, Kota Medan
--
-- Catatan Keamanan Data:
-- 1. TIDAK menggunakan DROP DATABASE, DROP TABLE, TRUNCATE, atau DELETE.
-- 2. Seluruh akun `users`, biodata `siswa`, `tagihan_spp`, dan `pembayaran`
--    dipertahankan 100% beserta seluruh relasi foreign key.
-- 3. Mengonversi kelas SMA/AKL lama secara in-place ke 4 kompetensi keahlian
--    resmi SMKS Raksana 1 Medan: TKJ, TBSM, TITL, dan TKR.
-- =========================================================================

USE `db_portal_spp_smasmk`;

START TRANSACTION;

-- 1. Set default kolom jenjang ke 'SMK' tanpa merusak struktur tabel lama
ALTER TABLE `kelas`
  MODIFY `jenjang` ENUM('SMA', 'SMK') NOT NULL DEFAULT 'SMK',
  MODIFY `nominal_spp_pokok` DECIMAL(12,2) NOT NULL DEFAULT 405000.00,
  MODIFY `nominal_praktikum` DECIMAL(12,2) NOT NULL DEFAULT 115000.00 COMMENT 'Biaya praktikum kejuruan SMKS Raksana 1 Medan';

ALTER TABLE `pengumuman`
  MODIFY `target_jenjang` ENUM('SEMUA', 'SMA', 'SMK') NOT NULL DEFAULT 'SMK';

-- 2. Konversi data kelas eksisting secara in-place (menjaga FK siswa & wali_kelas)
UPDATE `kelas`
SET `jenjang` = 'SMK',
    `tingkat` = 'XI',
    `jurusan` = 'Teknik Kendaraan Ringan (TKR)',
    `nama_kelas` = 'XI TKR 1',
    `nominal_spp_pokok` = 405000.00,
    `nominal_praktikum` = 125000.00
WHERE `id_kelas` = 1;

UPDATE `kelas`
SET `jenjang` = 'SMK',
    `tingkat` = 'XI',
    `jurusan` = 'Teknik Komputer dan Jaringan (TKJ)',
    `nama_kelas` = 'XI TKJ 1',
    `nominal_spp_pokok` = 405000.00,
    `nominal_praktikum` = 125000.00
WHERE `id_kelas` = 2;

UPDATE `kelas`
SET `jenjang` = 'SMK',
    `tingkat` = 'XII',
    `jurusan` = 'Teknik Instalasi Tenaga Listrik (TITL)',
    `nama_kelas` = 'XII TITL 1',
    `nominal_spp_pokok` = 405000.00,
    `nominal_praktikum` = 120000.00
WHERE `id_kelas` = 3;

UPDATE `kelas`
SET `jenjang` = 'SMK',
    `tingkat` = 'X',
    `jurusan` = 'Teknik dan Bisnis Sepeda Motor (TBSM)',
    `nama_kelas` = 'X TBSM 1',
    `nominal_spp_pokok` = 405000.00,
    `nominal_praktikum` = 115000.00
WHERE `id_kelas` = 4;

-- Pastikan tidak ada sisa baris kelas lain yang masih berlabel SMA atau jurusan non-SMK
UPDATE `kelas` SET `jenjang` = 'SMK' WHERE `jenjang` = 'SMA';

-- Tambahkan rombel standar X, XI, XII untuk 4 kompetensi keahlian apabila belum tersedia
INSERT INTO `kelas` (`jenjang`, `tingkat`, `jurusan`, `nama_kelas`, `nominal_spp_pokok`, `nominal_praktikum`)
SELECT 'SMK', 'X', 'Teknik Komputer dan Jaringan (TKJ)', 'X TKJ 1', 405000.00, 125000.00
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `kelas` WHERE `nama_kelas` = 'X TKJ 1');

INSERT INTO `kelas` (`jenjang`, `tingkat`, `jurusan`, `nama_kelas`, `nominal_spp_pokok`, `nominal_praktikum`)
SELECT 'SMK', 'XII', 'Teknik Komputer dan Jaringan (TKJ)', 'XII TKJ 1', 405000.00, 125000.00
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `kelas` WHERE `nama_kelas` = 'XII TKJ 1');

INSERT INTO `kelas` (`jenjang`, `tingkat`, `jurusan`, `nama_kelas`, `nominal_spp_pokok`, `nominal_praktikum`)
SELECT 'SMK', 'XI', 'Teknik dan Bisnis Sepeda Motor (TBSM)', 'XI TBSM 1', 405000.00, 115000.00
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `kelas` WHERE `nama_kelas` = 'XI TBSM 1');

INSERT INTO `kelas` (`jenjang`, `tingkat`, `jurusan`, `nama_kelas`, `nominal_spp_pokok`, `nominal_praktikum`)
SELECT 'SMK', 'XI', 'Teknik Instalasi Tenaga Listrik (TITL)', 'XI TITL 1', 405000.00, 120000.00
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `kelas` WHERE `nama_kelas` = 'XI TITL 1');

INSERT INTO `kelas` (`jenjang`, `tingkat`, `jurusan`, `nama_kelas`, `nominal_spp_pokok`, `nominal_praktikum`)
SELECT 'SMK', 'X', 'Teknik Kendaraan Ringan (TKR)', 'X TKR 1', 405000.00, 125000.00
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `kelas` WHERE `nama_kelas` = 'X TKR 1');

-- 3. Sesuaikan label kelas wali kelas & domain email institusi tanpa mengubah kredensial login
UPDATE `users`
SET `nama_akun` = REPLACE(`nama_akun`, 'Wali XI IPA 2', 'Wali XI TKR 1')
WHERE `nama_akun` LIKE '%Wali XI IPA 2%';

UPDATE `wali_kelas`
SET `mata_pelajaran` = 'Pemeliharaan Mesin Kendaraan Ringan (TKR)'
WHERE `id_kelas` = 1 AND `mata_pelajaran` LIKE '%Fisika%';

UPDATE `super_admin`
SET `email` = REPLACE(`email`, 'smasmk-nusantara.sch.id', 'smkraksana1.sch.id'),
    `alamat_lengkap` = 'Jl. Gajah Mada No. 20, Kel. Petisah Tengah, Kec. Medan Petisah, Kota Medan'
WHERE `email` LIKE '%smasmk-nusantara.sch.id%';

UPDATE `admin_tu`
SET `email` = REPLACE(`email`, 'smasmk-nusantara.sch.id', 'smkraksana1.sch.id')
WHERE `email` LIKE '%smasmk-nusantara.sch.id%';

UPDATE `wali_kelas`
SET `email` = REPLACE(`email`, 'smasmk-nusantara.sch.id', 'smkraksana1.sch.id')
WHERE `email` LIKE '%smasmk-nusantara.sch.id%';

UPDATE `siswa`
SET `email_siswa` = REPLACE(`email_siswa`, 'siswa.smasmk.sch.id', 'siswa.smkraksana1.sch.id')
WHERE `email_siswa` LIKE '%siswa.smasmk.sch.id%';

-- 4. Sesuaikan riwayat pengirim notifikasi & pengumuman sekolah ke SMKS Raksana 1 Medan
UPDATE `notifikasi_pengingat`
SET `pengirim` = REPLACE(`pengirim`, 'XI IPA 2', 'XI TKR 1')
WHERE `pengirim` LIKE '%XI IPA 2%';

UPDATE `pengumuman`
SET `judul` = 'Batas Akhir Pelunasan SPP Semester Ganjil TA 2026/2027',
    `target_jenjang` = 'SMK',
    `isi` = 'Diberitahukan kepada seluruh siswa dan orang tua/wali SMKS Raksana 1 Medan agar menyelesaikan administrasi SPP paling lambat tanggal 20 Desember 2026 sebelum pelaksanaan ujian semester di Jl. Gajah Mada No. 20 Medan.'
WHERE `id_pengumuman` = 1;

UPDATE `pengumuman`
SET `judul` = 'Jadwal Uji Kompetensi Keahlian (UKK) TKJ, TBSM, TITL & TKR',
    `target_jenjang` = 'SMK',
    `isi` = 'Pelaksanaan pra-UKK di laboratorium komputer serta bengkel praktik otomotif dan ketenagalistrikan SMKS Raksana 1 Medan bagi siswa kelas XI dan XII dimulai pekan depan. Pastikan modul praktikum telah disiapkan.',
    `penulis` = 'Wakasek Bidang Kurikulum SMKS Raksana 1 Medan'
WHERE `id_pengumuman` = 2;

UPDATE `pengumuman`
SET `judul` = 'Pembekalan Praktik Kerja Lapangan (PKL) & Bursa Kerja Khusus (BKK)',
    `target_jenjang` = 'SMK',
    `isi` = 'Koordinator BKK SMKS Raksana 1 Medan akan mengadakan pengarahan penempatan industri mitra bagi siswa kelas XI dan XII kompetensi keahlian TKJ, TBSM, TITL, dan TKR di aula sekolah pada hari Sabtu pukul 08.30 WIB.',
    `penulis` = 'Koordinator BKK SMKS Raksana 1 Medan'
WHERE `id_pengumuman` = 3;

UPDATE `pengumuman`
SET `target_jenjang` = 'SMK'
WHERE `target_jenjang` = 'SMA';

COMMIT;
