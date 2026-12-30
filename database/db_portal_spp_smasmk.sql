-- =========================================================================
-- DATABASE: db_portal_spp_smasmk (Kompatibel XAMPP - Rebranded SMKS RAKSANA 1 MEDAN)
-- Sistem Informasi & Pembayaran SPP SMKS RAKSANA 1 MEDAN (NPSN: 10210788)
-- Yayasan Pendidikan Raksana - Jl. Gajah Mada No. 20, Medan Petisah, Kota Medan
-- Hak Akses:
--   1. super_admin  -> Administrator Utama Sekolah (Kelola Akun TU, Wali Kelas, Siswa, Pengumuman, Kelas/Tarif)
--   2. admin_tu     -> Staf Tata Usaha / Bendahara (Kelola Tagihan SPP, Verifikasi Pembayaran, Kuitansi, Laporan Keuangan)
--   3. wali_kelas   -> Guru Wali Kelas (Pantau SPP Kelas Binaan & Kirim Pengingat)
--   4. siswa_ortu   -> Akun Terpadu Siswa & Orang Tua (Bayar QR Auto-Lunas, Kuitansi, Akademik, Profil)
-- Catatan: Gunakan `database/migration_smks_raksana1.sql` untuk database yang sudah berjalan
--          agar riwayat akun & transaksi tetap utuh. File ini khusus instalasi awal baru.
-- =========================================================================

CREATE DATABASE IF NOT EXISTS `db_portal_spp_smasmk` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `db_portal_spp_smasmk`;

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+07:00";

-- -------------------------------------------------------------------------
-- 1. Tabel `users` (Autentikasi Terpusat + Nama Akun Hak Akses)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id_user` INT(11) NOT NULL AUTO_INCREMENT,
  `nomor_induk` VARCHAR(30) NOT NULL COMMENT 'NIS untuk siswa_ortu, NIP untuk super_admin, admin_tu & wali_kelas',
  `nama_akun` VARCHAR(120) NOT NULL COMMENT 'Nama tampilan pemilik akun pada hak akses masing-masing',
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('super_admin', 'admin_tu', 'wali_kelas', 'siswa_ortu') NOT NULL,
  `foto_profil` VARCHAR(255) DEFAULT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uq_nomor_induk` (`nomor_induk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 2. Tabel `kelas` (Kompetensi Keahlian SMKS Raksana 1 Medan + Tarif SPP & Praktikum)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `kelas` (
  `id_kelas` INT(11) NOT NULL AUTO_INCREMENT,
  `jenjang` ENUM('SMA', 'SMK') NOT NULL DEFAULT 'SMK',
  `tingkat` ENUM('X', 'XI', 'XII') NOT NULL,
  `jurusan` VARCHAR(100) NOT NULL,
  `nama_kelas` VARCHAR(50) NOT NULL,
  `nominal_spp_pokok` DECIMAL(12,2) NOT NULL DEFAULT 405000.00,
  `nominal_praktikum` DECIMAL(12,2) NOT NULL DEFAULT 115000.00 COMMENT 'Biaya praktikum kejuruan SMKS Raksana 1 Medan',
  PRIMARY KEY (`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 3. Tabel `super_admin`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `super_admin` (
  `id_super_admin` INT(11) NOT NULL AUTO_INCREMENT,
  `id_user` INT(11) NOT NULL,
  `nip` VARCHAR(30) NOT NULL,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `nik` VARCHAR(20) NOT NULL,
  `jenis_kelamin` ENUM('L', 'P') NOT NULL,
  `tempat_lahir` VARCHAR(60) NOT NULL,
  `tanggal_lahir` DATE NOT NULL,
  `agama` VARCHAR(30) NOT NULL,
  `jabatan` VARCHAR(100) NOT NULL,
  `golongan_pangkat` VARCHAR(50) NOT NULL,
  `pendidikan_terakhir` VARCHAR(50) NOT NULL,
  `no_hp` VARCHAR(20) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `alamat_lengkap` TEXT NOT NULL,
  PRIMARY KEY (`id_super_admin`),
  UNIQUE KEY `uq_sa_user` (`id_user`),
  UNIQUE KEY `uq_sa_nip` (`nip`),
  CONSTRAINT `fk_sa_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 4. Tabel `admin_tu`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_tu` (
  `id_admin` INT(11) NOT NULL AUTO_INCREMENT,
  `id_user` INT(11) NOT NULL,
  `nip` VARCHAR(30) NOT NULL,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `nik` VARCHAR(20) NOT NULL,
  `jenis_kelamin` ENUM('L', 'P') NOT NULL,
  `tempat_lahir` VARCHAR(60) NOT NULL,
  `tanggal_lahir` DATE NOT NULL,
  `agama` VARCHAR(30) NOT NULL,
  `jabatan` VARCHAR(100) NOT NULL,
  `golongan_pangkat` VARCHAR(50) NOT NULL,
  `pendidikan_terakhir` VARCHAR(50) NOT NULL,
  `no_hp` VARCHAR(20) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `alamat_lengkap` TEXT NOT NULL,
  PRIMARY KEY (`id_admin`),
  UNIQUE KEY `uq_admin_user` (`id_user`),
  UNIQUE KEY `uq_admin_nip` (`nip`),
  CONSTRAINT `fk_admin_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 5. Tabel `wali_kelas`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wali_kelas` (
  `id_wali_kelas` INT(11) NOT NULL AUTO_INCREMENT,
  `id_user` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `nip` VARCHAR(30) NOT NULL,
  `nuptk` VARCHAR(30) DEFAULT NULL,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `nik` VARCHAR(20) NOT NULL,
  `jenis_kelamin` ENUM('L', 'P') NOT NULL,
  `tempat_lahir` VARCHAR(60) NOT NULL,
  `tanggal_lahir` DATE NOT NULL,
  `agama` VARCHAR(30) NOT NULL,
  `mata_pelajaran` VARCHAR(100) NOT NULL,
  `golongan_pangkat` VARCHAR(50) NOT NULL,
  `pendidikan_terakhir` VARCHAR(50) NOT NULL,
  `no_hp` VARCHAR(20) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `alamat_lengkap` TEXT NOT NULL,
  PRIMARY KEY (`id_wali_kelas`),
  UNIQUE KEY `uq_wali_user` (`id_user`),
  UNIQUE KEY `uq_wali_kelas` (`id_kelas`),
  UNIQUE KEY `uq_wali_nip` (`nip`),
  CONSTRAINT `fk_wali_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE,
  CONSTRAINT `fk_wali_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 6. Tabel `siswa`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `siswa` (
  `id_siswa` INT(11) NOT NULL AUTO_INCREMENT,
  `id_user` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `nis` VARCHAR(20) NOT NULL,
  `nisn` VARCHAR(20) NOT NULL,
  `nik_siswa` VARCHAR(20) NOT NULL,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `jenis_kelamin` ENUM('L', 'P') NOT NULL,
  `tempat_lahir` VARCHAR(60) NOT NULL,
  `tanggal_lahir` DATE NOT NULL,
  `agama` VARCHAR(30) NOT NULL,
  `anak_ke` INT(2) NOT NULL DEFAULT 1,
  `tahun_masuk` YEAR NOT NULL,
  `no_hp_siswa` VARCHAR(20) DEFAULT NULL,
  `email_siswa` VARCHAR(100) DEFAULT NULL,
  `alamat_lengkap` TEXT NOT NULL,
  `nama_ayah` VARCHAR(120) NOT NULL,
  `pekerjaan_ayah` VARCHAR(80) NOT NULL,
  `nama_ibu` VARCHAR(120) NOT NULL,
  `pekerjaan_ibu` VARCHAR(80) NOT NULL,
  `no_hp_ortu` VARCHAR(20) NOT NULL,
  `email_ortu` VARCHAR(100) NOT NULL,
  `rata_rata_rapor` DECIMAL(5,2) NOT NULL DEFAULT 88.50,
  `persen_kehadiran` DECIMAL(5,2) NOT NULL DEFAULT 97.50,
  PRIMARY KEY (`id_siswa`),
  UNIQUE KEY `uq_siswa_user` (`id_user`),
  UNIQUE KEY `uq_siswa_nis` (`nis`),
  UNIQUE KEY `uq_siswa_nisn` (`nisn`),
  CONSTRAINT `fk_siswa_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE,
  CONSTRAINT `fk_siswa_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 7. Tabel `tagihan_spp`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tagihan_spp` (
  `id_tagihan` INT(11) NOT NULL AUTO_INCREMENT,
  `kode_tagihan` VARCHAR(30) NOT NULL,
  `id_siswa` INT(11) NOT NULL,
  `bulan` VARCHAR(25) NOT NULL,
  `tahun_ajaran` VARCHAR(20) NOT NULL,
  `nominal_spp` DECIMAL(12,2) NOT NULL,
  `nominal_praktikum` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_tagihan` DECIMAL(12,2) NOT NULL,
  `jatuh_tempo` DATE NOT NULL,
  `status_bayar` ENUM('Belum Lunas', 'Lunas') NOT NULL DEFAULT 'Belum Lunas',
  `qr_token` VARCHAR(64) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_tagihan`),
  UNIQUE KEY `uq_kode_tagihan` (`kode_tagihan`),
  UNIQUE KEY `uq_qr_token` (`qr_token`),
  CONSTRAINT `fk_tagihan_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 8. Tabel `pembayaran`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pembayaran` (
  `id_pembayaran` INT(11) NOT NULL AUTO_INCREMENT,
  `no_kuitansi` VARCHAR(40) NOT NULL,
  `id_tagihan` INT(11) NOT NULL,
  `tanggal_bayar` DATETIME NOT NULL,
  `metode_bayar` VARCHAR(60) NOT NULL,
  `jumlah_bayar` DECIMAL(12,2) NOT NULL,
  `verifikator` VARCHAR(100) NOT NULL,
  `keterangan` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id_pembayaran`),
  UNIQUE KEY `uq_no_kuitansi` (`no_kuitansi`),
  UNIQUE KEY `uq_pembayaran_tagihan` (`id_tagihan`),
  CONSTRAINT `fk_pembayaran_tagihan` FOREIGN KEY (`id_tagihan`) REFERENCES `tagihan_spp` (`id_tagihan`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 9. Tabel `pengumuman`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pengumuman` (
  `id_pengumuman` INT(11) NOT NULL AUTO_INCREMENT,
  `judul` VARCHAR(180) NOT NULL,
  `kategori` ENUM('Keuangan', 'Akademik', 'Kegiatan') NOT NULL,
  `target_jenjang` ENUM('SEMUA', 'SMA', 'SMK') NOT NULL DEFAULT 'SMK',
  `isi` TEXT NOT NULL,
  `penulis` VARCHAR(100) NOT NULL,
  `tanggal_posting` DATE NOT NULL,
  PRIMARY KEY (`id_pengumuman`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 10. Tabel `notifikasi_pengingat`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifikasi_pengingat` (
  `id_notif` INT(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` INT(11) NOT NULL,
  `pengirim` VARCHAR(120) NOT NULL,
  `pesan` TEXT NOT NULL,
  `dibaca` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_notif`),
  CONSTRAINT `fk_notif_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =========================================================================
-- SEED DATA AWAL SMKS RAKSANA 1 MEDAN (PASSWORD SEMUA AKUN DEMO: 123456)
-- =========================================================================

INSERT IGNORE INTO `kelas` (`id_kelas`, `jenjang`, `tingkat`, `jurusan`, `nama_kelas`, `nominal_spp_pokok`, `nominal_praktikum`) VALUES
(1, 'SMK', 'XI', 'Teknik Kendaraan Ringan (TKR)', 'XI TKR 1', 405000.00, 125000.00),
(2, 'SMK', 'XI', 'Teknik Komputer dan Jaringan (TKJ)', 'XI TKJ 1', 405000.00, 125000.00),
(3, 'SMK', 'XII', 'Teknik Instalasi Tenaga Listrik (TITL)', 'XII TITL 1', 405000.00, 120000.00),
(4, 'SMK', 'X', 'Teknik dan Bisnis Sepeda Motor (TBSM)', 'X TBSM 1', 405000.00, 115000.00),
(5, 'SMK', 'X', 'Teknik Komputer dan Jaringan (TKJ)', 'X TKJ 1', 405000.00, 125000.00),
(6, 'SMK', 'XII', 'Teknik Komputer dan Jaringan (TKJ)', 'XII TKJ 1', 405000.00, 125000.00),
(7, 'SMK', 'XI', 'Teknik dan Bisnis Sepeda Motor (TBSM)', 'XI TBSM 1', 405000.00, 115000.00),
(8, 'SMK', 'XI', 'Teknik Instalasi Tenaga Listrik (TITL)', 'XI TITL 1', 405000.00, 120000.00),
(9, 'SMK', 'X', 'Teknik Kendaraan Ringan (TKR)', 'X TKR 1', 405000.00, 125000.00);

INSERT IGNORE INTO `users` (`id_user`, `nomor_induk`, `nama_akun`, `password`, `role`, `foto_profil`, `status_aktif`) VALUES
(1, '198001012005011001', 'Drs. H. Ahmad Fauzan, M.Pd. (Admin Sekolah)', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'super_admin', NULL, 1),
(2, '198504122010012018', 'Dra. Siti Aminah, M.Ak. (Bendahara TU)', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_tu', NULL, 1),
(3, '198809212014021004', 'Budi Santoso, S.Pd., M.Si. (Wali XI TKR 1)', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'wali_kelas', NULL, 1),
(4, '199103152019032009', 'Rina Marlina, S.Kom., Gr. (Wali XI TKJ 1)', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'wali_kelas', NULL, 1),
(5, '242510101', 'Ananda Pratama Wijaya & Bp. Hendra Wijaya', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'siswa_ortu', NULL, 1),
(6, '242510102', 'Nadia Putri Ramadhani & Bp. Zulkifli Lubis', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'siswa_ortu', NULL, 1),
(7, '242510103', 'Kevin Christian Sihombing & Bp. Mangatas', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'siswa_ortu', NULL, 1),
(8, '242510104', 'Salsabila Azzahra & Bp. Ahmad Fauzi Nst', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'siswa_ortu', NULL, 1);

INSERT IGNORE INTO `super_admin` (`id_super_admin`, `id_user`, `nip`, `nama_lengkap`, `nik`, `jenis_kelamin`, `tempat_lahir`, `tanggal_lahir`, `agama`, `jabatan`, `golongan_pangkat`, `pendidikan_terakhir`, `no_hp`, `email`, `alamat_lengkap`) VALUES
(1, 1, '198001012005011001', 'Drs. H. Ahmad Fauzan, M.Pd.', '1271010101800001', 'L', 'Medan', '1980-01-01', 'Islam', 'Administrator Utama & Kepala Tata Usaha Sekolah', 'Pembina Utama Muda / IV-c', 'S2 Administrasi Pendidikan', '0811-6001-2005', 'admin.pusat@smkraksana1.sch.id', 'Jl. Gajah Mada No. 20, Kel. Petisah Tengah, Kec. Medan Petisah, Kota Medan');

INSERT IGNORE INTO `admin_tu` (`id_admin`, `id_user`, `nip`, `nama_lengkap`, `nik`, `jenis_kelamin`, `tempat_lahir`, `tanggal_lahir`, `agama`, `jabatan`, `golongan_pangkat`, `pendidikan_terakhir`, `no_hp`, `email`, `alamat_lengkap`) VALUES
(1, 2, '198504122010012018', 'Dra. Siti Aminah, M.Ak.', '1271045204850003', 'P', 'Medan', '1985-04-12', 'Islam', 'Staf Keuangan & Bendahara Pembayaran SPP', 'Pembina / IV-a', 'S2 Akuntansi', '0812-6044-8812', 'siti.aminah@smkraksana1.sch.id', 'Jl. Setia Budi No. 48, Kel. Tanjung Sari, Kec. Medan Selayang, Kota Medan');

INSERT IGNORE INTO `wali_kelas` (`id_wali_kelas`, `id_user`, `id_kelas`, `nip`, `nuptk`, `nama_lengkap`, `nik`, `jenis_kelamin`, `tempat_lahir`, `tanggal_lahir`, `agama`, `mata_pelajaran`, `golongan_pangkat`, `pendidikan_terakhir`, `no_hp`, `email`, `alamat_lengkap`) VALUES
(1, 3, 1, '198809212014021004', '4253766667130042', 'Budi Santoso, S.Pd., M.Si.', '1271022109880001', 'L', 'Binjai', '1988-09-21', 'Islam', 'Pemeliharaan Mesin Kendaraan Ringan (TKR)', 'Penata Tk. I / III-d', 'S2 Pendidikan Teknik', '0813-7022-9104', 'budi.santoso@smkraksana1.sch.id', 'Komplek Griya Riatur Blok C-14, Helvetia, Kota Medan'),
(2, 4, 2, '199103152019032009', '6647769670230018', 'Rina Marlina, S.Kom., Gr.', '1271085503910006', 'P', 'Pematangsiantar', '1991-03-15', 'Kristen Protestan', 'Administrasi Infrastruktur Jaringan (TKJ)', 'Penata Muda Tk. I / III-b', 'S1 Teknik Informatika', '0821-6511-3309', 'rina.marlina@smkraksana1.sch.id', 'Jl. Iskandar Muda No. 112, Petisah Hulu, Kota Medan');

INSERT IGNORE INTO `siswa` (`id_siswa`, `id_user`, `id_kelas`, `nis`, `nisn`, `nik_siswa`, `nama_lengkap`, `jenis_kelamin`, `tempat_lahir`, `tanggal_lahir`, `agama`, `anak_ke`, `tahun_masuk`, `no_hp_siswa`, `email_siswa`, `alamat_lengkap`, `nama_ayah`, `pekerjaan_ayah`, `nama_ibu`, `pekerjaan_ibu`, `no_hp_ortu`, `email_ortu`, `rata_rata_rapor`, `persen_kehadiran`) VALUES
(1, 5, 1, '242510101', '0084927103', '1271051408080002', 'Ananda Pratama Wijaya', 'L', 'Medan', '2008-08-14', 'Islam', 1, 2024, '0852-7710-2401', 'ananda.wijaya@siswa.smkraksana1.sch.id', 'Jl. Dr. Mansyur Gg. Sehat No. 19, Padang Bulan, Kota Medan', 'Ir. Hendra Wijaya', 'Pegawai BUMN', 'Nurhayati, S.E.', 'Wiraswasta', '0811-6188-902', 'hendra.wijaya.ortu@gmail.com', 91.40, 98.50),
(2, 6, 2, '242510102', '0085193420', '1271072211080005', 'Nadia Putri Ramadhani', 'P', 'Deli Serdang', '2008-11-22', 'Islam', 2, 2024, '0853-6120-8841', 'nadia.ramadhani@siswa.smkraksana1.sch.id', 'Jl. Karya Wisata No. 77, Gedung Johor, Medan Johor', 'Zulkifli Lubis', 'Karyawan Swasta', 'Sri Wahyuni', 'Ibu Rumah Tangga', '0812-6400-5122', 'zulkifli.lubis77@gmail.com', 92.80, 99.00),
(3, 7, 1, '242510103', '0087741290', '1271030502080004', 'Kevin Christian Sihombing', 'L', 'Medan', '2008-02-05', 'Kristen Protestan', 1, 2024, '0822-7490-1123', 'kevin.sihombing@siswa.smkraksana1.sch.id', 'Jl. Jamin Ginting Km. 8,5 No. 31, Kuala Bekala, Medan', 'Drs. Mangatas Sihombing', 'ASN / PNS', 'Tiurmaida Simanjuntak, S.Pd.', 'Guru', '0813-9655-4011', 'mangatas.sihombing@gmail.com', 89.20, 96.00),
(4, 8, 2, '242510104', '0089912044', '1271096806080001', 'Salsabila Azzahra Nasution', 'P', 'Tebing Tinggi', '2008-06-28', 'Islam', 3, 2024, '0852-9711-6034', 'salsabila.nasution@siswa.smkraksana1.sch.id', 'Jl. Brigjend Katamso No. 210, Kampung Baru, Medan Maimun', 'Ahmad Fauzi Nasution', 'Pedagang', 'Halimah Tusadiah', 'Penjahit', '0812-6901-7730', 'ahmadfauzi.nst@gmail.com', 90.10, 97.50);

INSERT IGNORE INTO `tagihan_spp` (`id_tagihan`, `kode_tagihan`, `id_siswa`, `bulan`, `tahun_ajaran`, `nominal_spp`, `nominal_praktikum`, `total_tagihan`, `jatuh_tempo`, `status_bayar`, `qr_token`) VALUES
(1, 'INV-2026-001', 1, 'Oktober 2026', '2026/2027', 405000.00, 125000.00, 530000.00, '2026-10-10', 'Lunas', 'qr_tok_inv2026001_ananda_okt'),
(2, 'INV-2026-002', 1, 'November 2026', '2026/2027', 405000.00, 125000.00, 530000.00, '2026-11-10', 'Belum Lunas', 'qr_tok_inv2026002_ananda_nov'),
(3, 'INV-2026-003', 1, 'Desember 2026', '2026/2027', 405000.00, 125000.00, 530000.00, '2026-12-10', 'Belum Lunas', 'qr_tok_inv2026003_ananda_des'),
(4, 'INV-2026-004', 2, 'November 2026', '2026/2027', 405000.00, 125000.00, 530000.00, '2026-11-10', 'Lunas', 'qr_tok_inv2026004_nadia_nov'),
(5, 'INV-2026-005', 2, 'Desember 2026', '2026/2027', 405000.00, 125000.00, 530000.00, '2026-12-10', 'Belum Lunas', 'qr_tok_inv2026005_nadia_des'),
(6, 'INV-2026-006', 3, 'November 2026', '2026/2027', 405000.00, 125000.00, 530000.00, '2026-11-10', 'Belum Lunas', 'qr_tok_inv2026006_kevin_nov'),
(7, 'INV-2026-007', 3, 'Desember 2026', '2026/2027', 405000.00, 125000.00, 530000.00, '2026-12-10', 'Belum Lunas', 'qr_tok_inv2026007_kevin_des'),
(8, 'INV-2026-008', 4, 'Desember 2026', '2026/2027', 405000.00, 125000.00, 530000.00, '2026-12-10', 'Belum Lunas', 'qr_tok_inv2026008_salsa_des');

INSERT IGNORE INTO `pembayaran` (`id_pembayaran`, `no_kuitansi`, `id_tagihan`, `tanggal_bayar`, `metode_bayar`, `jumlah_bayar`, `verifikator`, `keterangan`) VALUES
(1, 'KWT/2026/10/0001', 1, '2026-10-06 09:24:15', 'QRIS Instan Otomatis', 530000.00, 'Sistem QR Auto-Verify', 'Pembayaran SPP Bulan Oktober 2026'),
(2, 'KWT/2026/11/0002', 4, '2026-11-08 13:10:42', 'Tunai Loket TU', 530000.00, 'Dra. Siti Aminah, M.Ak.', 'Pembayaran SPP + Praktikum TKJ November 2026');

INSERT IGNORE INTO `pengumuman` (`id_pengumuman`, `judul`, `kategori`, `target_jenjang`, `isi`, `penulis`, `tanggal_posting`) VALUES
(1, 'Batas Akhir Pelunasan SPP Semester Ganjil TA 2026/2027', 'Keuangan', 'SMK', 'Diberitahukan kepada seluruh siswa dan orang tua/wali SMKS Raksana 1 Medan agar menyelesaikan administrasi SPP paling lambat tanggal 20 Desember 2026 sebelum pelaksanaan ujian semester di Jl. Gajah Mada No. 20 Medan.', 'Drs. H. Ahmad Fauzan, M.Pd. (Admin Sekolah)', '2026-12-01'),
(2, 'Jadwal Uji Kompetensi Keahlian (UKK) TKJ, TBSM, TITL & TKR', 'Akademik', 'SMK', 'Pelaksanaan pra-UKK di laboratorium komputer serta bengkel praktik otomotif dan ketenagalistrikan SMKS Raksana 1 Medan bagi siswa kelas XI dan XII dimulai pekan depan. Pastikan modul praktikum telah disiapkan.', 'Wakasek Bidang Kurikulum SMKS Raksana 1 Medan', '2026-12-05'),
(3, 'Pembekalan Praktik Kerja Lapangan (PKL) & Bursa Kerja Khusus (BKK)', 'Akademik', 'SMK', 'Koordinator BKK SMKS Raksana 1 Medan akan mengadakan pengarahan penempatan industri mitra bagi siswa kelas XI dan XII kompetensi keahlian TKJ, TBSM, TITL, dan TKR di aula sekolah pada hari Sabtu pukul 08.30 WIB.', 'Koordinator BKK SMKS Raksana 1 Medan', '2026-12-08');

INSERT IGNORE INTO `notifikasi_pengingat` (`id_notif`, `id_siswa`, `pengirim`, `pesan`, `dibaca`) VALUES
(1, 1, 'Budi Santoso, S.Pd., M.Si. (Wali Kelas XI TKR 1)', 'Assalamualaikum Bapak/Ibu Hendra Wijaya & Ananda, mengingatkan bahwa tagihan SPP bulan November dan Desember 2026 sudah tersedia di portal SMKS Raksana 1 Medan. Terima kasih.', 0);

COMMIT;
