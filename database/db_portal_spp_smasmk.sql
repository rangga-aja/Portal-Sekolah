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


-- =========================================================================
-- MODUL GURU DAN SISTEM AKADEMIK TERPADU
-- =========================================================================
-- =========================================================================
-- MIGRATION NON-DESTRUKTIF: PENGEMBANGAN ENTITY WALI KELAS MENJADI GURU
-- & SISTEM AKADEMIK TERPADU SMKS RAKSANA 1 MEDAN
--
-- Prinsip Keamanan Data:
-- 1. TIDAK menggunakan DROP DATABASE, DROP TABLE, atau TRUNCATE.
-- 2. Seluruh akun `users`, `siswa`, `tagihan_spp`, `pembayaran`, `kelas`,
--    `pengumuman`, dan `notifikasi_pengingat` dipertahankan 100%.
-- 3. Akun role `wali_kelas` dimigrasikan ke `guru`, data profilnya disalin
--    ke tabel `guru`, dan tanggung jawab wali kelasnya dipetakan ke
--    `penugasan_wali_kelas` serta `penugasan_guru` pada periode aktif.
-- 4. Tidak mengisi data dummy baru ke database utama.
-- =========================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+07:00";

-- -------------------------------------------------------------------------
-- 1. Perluas & migrasikan ENUM role pada tabel `users` (wali_kelas -> guru)
-- -------------------------------------------------------------------------
ALTER TABLE `users`
  MODIFY `role` ENUM('super_admin', 'admin_tu', 'wali_kelas', 'guru', 'siswa_ortu') NOT NULL;

UPDATE `users` SET `role` = 'guru' WHERE `role` = 'wali_kelas';

ALTER TABLE `users`
  MODIFY `role` ENUM('super_admin', 'admin_tu', 'guru', 'siswa_ortu') NOT NULL;

-- -------------------------------------------------------------------------
-- 2. Tabel Periode Akademik: `tahun_ajaran` & `semester`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tahun_ajaran` (
  `id_tahun_ajaran` INT(11) NOT NULL AUTO_INCREMENT,
  `nama_tahun` VARCHAR(20) NOT NULL COMMENT 'Contoh: 2026/2027',
  `tanggal_mulai` DATE NOT NULL,
  `tanggal_selesai` DATE NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_tahun_ajaran`),
  UNIQUE KEY `uq_nama_tahun` (`nama_tahun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `semester` (
  `id_semester` INT(11) NOT NULL AUTO_INCREMENT,
  `id_tahun_ajaran` INT(11) NOT NULL,
  `nama_semester` ENUM('Ganjil', 'Genap') NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_semester`),
  UNIQUE KEY `uq_ta_semester` (`id_tahun_ajaran`, `nama_semester`),
  CONSTRAINT `fk_semester_ta` FOREIGN KEY (`id_tahun_ajaran`) REFERENCES `tahun_ajaran` (`id_tahun_ajaran`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Referensi struktural periode berjalan (selaras dengan tagihan_spp 2026/2027)
INSERT IGNORE INTO `tahun_ajaran` (`nama_tahun`, `tanggal_mulai`, `tanggal_selesai`, `status_aktif`)
VALUES ('2026/2027', '2026-07-13', '2027-06-25', 1);

INSERT IGNORE INTO `semester` (`id_tahun_ajaran`, `nama_semester`, `status_aktif`)
SELECT `id_tahun_ajaran`, 'Ganjil', 1 FROM `tahun_ajaran` WHERE `nama_tahun` = '2026/2027';

INSERT IGNORE INTO `semester` (`id_tahun_ajaran`, `nama_semester`, `status_aktif`)
SELECT `id_tahun_ajaran`, 'Genap', 0 FROM `tahun_ajaran` WHERE `nama_tahun` = '2026/2027';

-- -------------------------------------------------------------------------
-- 3. Tabel `guru` (Menggantikan cakupan sempit `wali_kelas`)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `guru` (
  `id_guru` INT(11) NOT NULL AUTO_INCREMENT,
  `id_user` INT(11) NOT NULL,
  `nip` VARCHAR(30) NOT NULL COMMENT 'NIP / NUPTK / Nomor Induk Internal Guru',
  `nuptk` VARCHAR(30) DEFAULT NULL,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `nik` VARCHAR(20) NOT NULL DEFAULT '',
  `jenis_kelamin` ENUM('L', 'P') NOT NULL DEFAULT 'L',
  `tempat_lahir` VARCHAR(60) NOT NULL DEFAULT 'Medan',
  `tanggal_lahir` DATE NOT NULL DEFAULT '1990-01-01',
  `agama` VARCHAR(30) NOT NULL DEFAULT 'Islam',
  `bidang_keahlian` VARCHAR(120) DEFAULT NULL,
  `golongan_pangkat` VARCHAR(50) NOT NULL DEFAULT '-',
  `pendidikan_terakhir` VARCHAR(50) NOT NULL DEFAULT 'S1',
  `no_hp` VARCHAR(20) NOT NULL DEFAULT '',
  `email` VARCHAR(100) NOT NULL DEFAULT '',
  `alamat_lengkap` TEXT NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_guru`),
  UNIQUE KEY `uq_guru_user` (`id_user`),
  UNIQUE KEY `uq_guru_nip` (`nip`),
  KEY `idx_guru_status` (`status_aktif`),
  CONSTRAINT `fk_guru_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migrasi seluruh data dari tabel `wali_kelas` lama ke `guru`
INSERT IGNORE INTO `guru` (
  `id_user`, `nip`, `nuptk`, `nama_lengkap`, `nik`, `jenis_kelamin`,
  `tempat_lahir`, `tanggal_lahir`, `agama`, `bidang_keahlian`,
  `golongan_pangkat`, `pendidikan_terakhir`, `no_hp`, `email`, `alamat_lengkap`, `status_aktif`
)
SELECT
  w.`id_user`, w.`nip`, w.`nuptk`, w.`nama_lengkap`, w.`nik`, w.`jenis_kelamin`,
  w.`tempat_lahir`, w.`tanggal_lahir`, w.`agama`, w.`mata_pelajaran`,
  w.`golongan_pangkat`, w.`pendidikan_terakhir`, w.`no_hp`, w.`email`, w.`alamat_lengkap`, u.`status_aktif`
FROM `wali_kelas` w
JOIN `users` u ON u.`id_user` = w.`id_user`;

-- -------------------------------------------------------------------------
-- 4. Tabel `mata_pelajaran`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mata_pelajaran` (
  `id_mapel` INT(11) NOT NULL AUTO_INCREMENT,
  `kode_mapel` VARCHAR(25) NOT NULL,
  `nama_mapel` VARCHAR(120) NOT NULL,
  `kelompok` ENUM('Umum', 'Kejuruan', 'Muatan Lokal') NOT NULL DEFAULT 'Umum',
  `jurusan_target` ENUM('SEMUA', 'TKJ', 'TBSM', 'TITL', 'TKR') NOT NULL DEFAULT 'SEMUA',
  `kkm` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_mapel`),
  UNIQUE KEY `uq_kode_mapel` (`kode_mapel`),
  KEY `idx_mapel_aktif` (`status_aktif`, `jurusan_target`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migrasi mata pelajaran dari guru/wali_kelas eksisting agar relasi penugasan tetap utuh
INSERT IGNORE INTO `mata_pelajaran` (`kode_mapel`, `nama_mapel`, `kelompok`, `jurusan_target`, `kkm`)
SELECT
  CONCAT('MP-', LPAD(w.`id_wali_kelas`, 3, '0')),
  w.`mata_pelajaran`,
  'Kejuruan',
  CASE
    WHEN w.`mata_pelajaran` LIKE '%TKJ%' THEN 'TKJ'
    WHEN w.`mata_pelajaran` LIKE '%TBSM%' THEN 'TBSM'
    WHEN w.`mata_pelajaran` LIKE '%TITL%' THEN 'TITL'
    WHEN w.`mata_pelajaran` LIKE '%TKR%' THEN 'TKR'
    ELSE 'SEMUA'
  END,
  75.00
FROM `wali_kelas` w
WHERE w.`mata_pelajaran` IS NOT NULL AND TRIM(w.`mata_pelajaran`) <> '';

-- -------------------------------------------------------------------------
-- 5. Tabel `penugasan_guru` (Relasi Guru <-> Mapel <-> Kelas per Periode)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `penugasan_guru` (
  `id_penugasan` INT(11) NOT NULL AUTO_INCREMENT,
  `id_guru` INT(11) NOT NULL,
  `id_mapel` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_tahun_ajaran` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_penugasan`),
  UNIQUE KEY `uq_penugasan_guru` (`id_guru`, `id_mapel`, `id_kelas`, `id_tahun_ajaran`, `id_semester`),
  KEY `idx_pg_kelas_periode` (`id_kelas`, `id_tahun_ajaran`, `id_semester`, `status_aktif`),
  KEY `idx_pg_guru_periode` (`id_guru`, `id_tahun_ajaran`, `id_semester`, `status_aktif`),
  CONSTRAINT `fk_pg_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_pg_mapel` FOREIGN KEY (`id_mapel`) REFERENCES `mata_pelajaran` (`id_mapel`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pg_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pg_ta` FOREIGN KEY (`id_tahun_ajaran`) REFERENCES `tahun_ajaran` (`id_tahun_ajaran`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pg_sem` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migrasi penugasan mengajar eksisting dari wali_kelas
INSERT IGNORE INTO `penugasan_guru` (`id_guru`, `id_mapel`, `id_kelas`, `id_tahun_ajaran`, `id_semester`, `status_aktif`)
SELECT
  g.`id_guru`,
  m.`id_mapel`,
  w.`id_kelas`,
  ta.`id_tahun_ajaran`,
  sem.`id_semester`,
  1
FROM `wali_kelas` w
JOIN `guru` g ON g.`id_user` = w.`id_user`
JOIN `mata_pelajaran` m ON m.`nama_mapel` = w.`mata_pelajaran`
JOIN `tahun_ajaran` ta ON ta.`status_aktif` = 1
JOIN `semester` sem ON sem.`id_tahun_ajaran` = ta.`id_tahun_ajaran` AND sem.`status_aktif` = 1;

-- -------------------------------------------------------------------------
-- 6. Tabel `penugasan_wali_kelas` (Tanggung Jawab Tambahan Opsional + Riwayat)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `penugasan_wali_kelas` (
  `id_penugasan_wali` INT(11) NOT NULL AUTO_INCREMENT,
  `id_guru` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_tahun_ajaran` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `catatan` VARCHAR(255) DEFAULT NULL,
  `active_kelas_guard` INT(11) GENERATED ALWAYS AS (IF(`status_aktif` = 1, `id_kelas`, NULL)) VIRTUAL,
  `active_guru_guard` INT(11) GENERATED ALWAYS AS (IF(`status_aktif` = 1, `id_guru`, NULL)) VIRTUAL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_penugasan_wali`),
  UNIQUE KEY `uq_wali_kelas_aktif` (`active_kelas_guard`, `id_tahun_ajaran`, `id_semester`),
  UNIQUE KEY `uq_wali_guru_aktif` (`active_guru_guard`, `id_tahun_ajaran`, `id_semester`),
  KEY `idx_pwk_guru` (`id_guru`, `status_aktif`),
  KEY `idx_pwk_kelas` (`id_kelas`, `status_aktif`),
  CONSTRAINT `fk_pwk_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_pwk_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pwk_ta` FOREIGN KEY (`id_tahun_ajaran`) REFERENCES `tahun_ajaran` (`id_tahun_ajaran`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pwk_sem` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Migrasi penugasan wali kelas eksisting ke periode aktif
INSERT IGNORE INTO `penugasan_wali_kelas` (`id_guru`, `id_kelas`, `id_tahun_ajaran`, `id_semester`, `status_aktif`, `catatan`)
SELECT
  g.`id_guru`,
  w.`id_kelas`,
  ta.`id_tahun_ajaran`,
  sem.`id_semester`,
  1,
  'Migrasi otomatis dari data wali kelas sebelumnya'
FROM `wali_kelas` w
JOIN `guru` g ON g.`id_user` = w.`id_user`
JOIN `tahun_ajaran` ta ON ta.`status_aktif` = 1
JOIN `semester` sem ON sem.`id_tahun_ajaran` = ta.`id_tahun_ajaran` AND sem.`status_aktif` = 1;

-- -------------------------------------------------------------------------
-- 7. Tabel `riwayat_kelas_siswa` (Riwayat Akademik Kenaikan Kelas Siswa)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `riwayat_kelas_siswa` (
  `id_riwayat` INT(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_tahun_ajaran` INT(11) NOT NULL,
  `status_kenaikan` ENUM('Aktif', 'Naik Kelas', 'Tinggal Kelas', 'Lulus', 'Pindah') NOT NULL DEFAULT 'Aktif',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_riwayat`),
  UNIQUE KEY `uq_riwayat_siswa_ta` (`id_siswa`, `id_tahun_ajaran`),
  KEY `idx_rks_kelas` (`id_kelas`, `id_tahun_ajaran`),
  CONSTRAINT `fk_rks_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `fk_rks_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rks_ta` FOREIGN KEY (`id_tahun_ajaran`) REFERENCES `tahun_ajaran` (`id_tahun_ajaran`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `riwayat_kelas_siswa` (`id_siswa`, `id_kelas`, `id_tahun_ajaran`, `status_kenaikan`)
SELECT s.`id_siswa`, s.`id_kelas`, ta.`id_tahun_ajaran`, 'Aktif'
FROM `siswa` s
JOIN `tahun_ajaran` ta ON ta.`status_aktif` = 1;

-- -------------------------------------------------------------------------
-- 8. Tabel `jadwal_pelajaran` (Cegah Bentrok Guru, Kelas & Ruangan)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `jadwal_pelajaran` (
  `id_jadwal` INT(11) NOT NULL AUTO_INCREMENT,
  `id_penugasan` INT(11) NOT NULL,
  `id_guru` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_mapel` INT(11) NOT NULL,
  `id_tahun_ajaran` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `hari` ENUM('Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu') NOT NULL,
  `jam_mulai` TIME NOT NULL,
  `jam_selesai` TIME NOT NULL,
  `ruangan` VARCHAR(60) NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_jadwal`),
  KEY `idx_jadwal_slot` (`id_tahun_ajaran`, `id_semester`, `hari`, `jam_mulai`, `jam_selesai`),
  KEY `idx_jadwal_guru` (`id_guru`, `hari`),
  KEY `idx_jadwal_kelas` (`id_kelas`, `hari`),
  CONSTRAINT `fk_jad_penugasan` FOREIGN KEY (`id_penugasan`) REFERENCES `penugasan_guru` (`id_penugasan`) ON DELETE CASCADE,
  CONSTRAINT `fk_jad_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_jad_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_jad_mapel` FOREIGN KEY (`id_mapel`) REFERENCES `mata_pelajaran` (`id_mapel`) ON DELETE RESTRICT,
  CONSTRAINT `fk_jad_ta` FOREIGN KEY (`id_tahun_ajaran`) REFERENCES `tahun_ajaran` (`id_tahun_ajaran`) ON DELETE RESTRICT,
  CONSTRAINT `fk_jad_sem` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 9. Tabel Absensi: `sesi_absensi`, `detail_absensi`, `riwayat_absensi`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sesi_absensi` (
  `id_sesi` INT(11) NOT NULL AUTO_INCREMENT,
  `id_penugasan` INT(11) NOT NULL,
  `id_guru` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_mapel` INT(11) NOT NULL,
  `id_tahun_ajaran` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `tanggal` DATE NOT NULL,
  `jam_pelajaran` VARCHAR(30) NOT NULL,
  `pertemuan_ke` INT(11) NOT NULL DEFAULT 1,
  `catatan` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_sesi`),
  UNIQUE KEY `uq_sesi_pembelajaran` (`id_kelas`, `id_mapel`, `tanggal`, `jam_pelajaran`),
  KEY `idx_sesi_tanggal` (`tanggal`, `id_kelas`),
  KEY `idx_sesi_guru` (`id_guru`, `tanggal`),
  CONSTRAINT `fk_sesi_penugasan` FOREIGN KEY (`id_penugasan`) REFERENCES `penugasan_guru` (`id_penugasan`) ON DELETE CASCADE,
  CONSTRAINT `fk_sesi_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_sesi_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sesi_mapel` FOREIGN KEY (`id_mapel`) REFERENCES `mata_pelajaran` (`id_mapel`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sesi_ta` FOREIGN KEY (`id_tahun_ajaran`) REFERENCES `tahun_ajaran` (`id_tahun_ajaran`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sesi_sem` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `detail_absensi` (
  `id_detail_absensi` INT(11) NOT NULL AUTO_INCREMENT,
  `id_sesi` INT(11) NOT NULL,
  `id_siswa` INT(11) NOT NULL,
  `status` ENUM('H', 'S', 'I', 'A', 'T') NOT NULL DEFAULT 'H',
  `keterangan` VARCHAR(255) DEFAULT NULL,
  `updated_by` INT(11) DEFAULT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_detail_absensi`),
  UNIQUE KEY `uq_detail_sesi_siswa` (`id_sesi`, `id_siswa`),
  KEY `idx_da_siswa_status` (`id_siswa`, `status`),
  CONSTRAINT `fk_da_sesi` FOREIGN KEY (`id_sesi`) REFERENCES `sesi_absensi` (`id_sesi`) ON DELETE CASCADE,
  CONSTRAINT `fk_da_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `riwayat_absensi` (
  `id_log` INT(11) NOT NULL AUTO_INCREMENT,
  `id_detail_absensi` INT(11) NOT NULL,
  `id_sesi` INT(11) NOT NULL,
  `id_siswa` INT(11) NOT NULL,
  `status_lama` ENUM('H', 'S', 'I', 'A', 'T') NOT NULL,
  `status_baru` ENUM('H', 'S', 'I', 'A', 'T') NOT NULL,
  `keterangan_lama` VARCHAR(255) DEFAULT NULL,
  `keterangan_baru` VARCHAR(255) DEFAULT NULL,
  `diubah_oleh` INT(11) NOT NULL,
  `diubah_pada` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_log`),
  KEY `idx_ra_sesi` (`id_sesi`, `diubah_pada`),
  CONSTRAINT `fk_ra_detail` FOREIGN KEY (`id_detail_absensi`) REFERENCES `detail_absensi` (`id_detail_absensi`) ON DELETE CASCADE,
  CONSTRAINT `fk_ra_sesi` FOREIGN KEY (`id_sesi`) REFERENCES `sesi_absensi` (`id_sesi`) ON DELETE CASCADE,
  CONSTRAINT `fk_ra_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 10. Tabel Penilaian: `kategori_penilaian` & `nilai_siswa`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `kategori_penilaian` (
  `id_kategori` INT(11) NOT NULL AUTO_INCREMENT,
  `id_penugasan` INT(11) NOT NULL,
  `nama_kategori` ENUM('Tugas', 'Kuis', 'Ulangan Harian', 'Praktikum', 'UTS/STS', 'UAS/SAS') NOT NULL,
  `bobot` DECIMAL(5,2) NOT NULL DEFAULT 15.00,
  `kkm` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `uq_kat_penugasan` (`id_penugasan`, `nama_kategori`),
  CONSTRAINT `fk_kat_penugasan` FOREIGN KEY (`id_penugasan`) REFERENCES `penugasan_guru` (`id_penugasan`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `nilai_siswa` (
  `id_nilai` INT(11) NOT NULL AUTO_INCREMENT,
  `id_penugasan` INT(11) NOT NULL,
  `id_siswa` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `nilai_tugas` DECIMAL(5,2) DEFAULT NULL,
  `nilai_kuis` DECIMAL(5,2) DEFAULT NULL,
  `nilai_uh` DECIMAL(5,2) DEFAULT NULL,
  `nilai_praktikum` DECIMAL(5,2) DEFAULT NULL,
  `nilai_uts` DECIMAL(5,2) DEFAULT NULL,
  `nilai_uas` DECIMAL(5,2) DEFAULT NULL,
  `nilai_akhir` DECIMAL(5,2) DEFAULT NULL,
  `nilai_remedial` DECIMAL(5,2) DEFAULT NULL,
  `nilai_final` DECIMAL(5,2) DEFAULT NULL,
  `kkm` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
  `status_ketuntasan` ENUM('Tuntas', 'Perlu Remedial', 'Belum Dinilai') NOT NULL DEFAULT 'Belum Dinilai',
  `catatan_perkembangan` TEXT DEFAULT NULL,
  `status_publikasi` ENUM('Draft', 'Dipublikasikan') NOT NULL DEFAULT 'Draft',
  `published_at` DATETIME DEFAULT NULL,
  `updated_by` INT(11) DEFAULT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_nilai`),
  UNIQUE KEY `uq_nilai_penugasan_siswa` (`id_penugasan`, `id_siswa`),
  KEY `idx_nilai_siswa_pub` (`id_siswa`, `id_semester`, `status_publikasi`),
  CONSTRAINT `fk_nilai_penugasan` FOREIGN KEY (`id_penugasan`) REFERENCES `penugasan_guru` (`id_penugasan`) ON DELETE CASCADE,
  CONSTRAINT `fk_nilai_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `fk_nilai_semester` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 11. Tabel Tugas & Materi: `tugas`, `pengumpulan_tugas`, `materi_pembelajaran`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tugas` (
  `id_tugas` INT(11) NOT NULL AUTO_INCREMENT,
  `id_penugasan` INT(11) NOT NULL,
  `id_guru` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_mapel` INT(11) NOT NULL,
  `judul` VARCHAR(180) NOT NULL,
  `deskripsi` TEXT NOT NULL,
  `lampiran_file` VARCHAR(255) DEFAULT NULL,
  `lampiran_nama` VARCHAR(255) DEFAULT NULL,
  `deadline` DATETIME NOT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_tugas`),
  KEY `idx_tugas_kelas` (`id_kelas`, `status_aktif`, `deadline`),
  KEY `idx_tugas_guru` (`id_guru`, `status_aktif`),
  CONSTRAINT `fk_tugas_penugasan` FOREIGN KEY (`id_penugasan`) REFERENCES `penugasan_guru` (`id_penugasan`) ON DELETE CASCADE,
  CONSTRAINT `fk_tugas_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_tugas_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_tugas_mapel` FOREIGN KEY (`id_mapel`) REFERENCES `mata_pelajaran` (`id_mapel`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pengumpulan_tugas` (
  `id_pengumpulan` INT(11) NOT NULL AUTO_INCREMENT,
  `id_tugas` INT(11) NOT NULL,
  `id_siswa` INT(11) NOT NULL,
  `catatan_siswa` TEXT DEFAULT NULL,
  `file_jawaban` VARCHAR(255) DEFAULT NULL,
  `nama_file_asli` VARCHAR(255) DEFAULT NULL,
  `waktu_kumpul` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `nilai` DECIMAL(5,2) DEFAULT NULL,
  `feedback_guru` TEXT DEFAULT NULL,
  `status_nilai` ENUM('Belum Dinilai', 'Dinilai') NOT NULL DEFAULT 'Belum Dinilai',
  `publikasi_nilai` TINYINT(1) NOT NULL DEFAULT 0,
  `dinilai_pada` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id_pengumpulan`),
  UNIQUE KEY `uq_kumpul_tugas_siswa` (`id_tugas`, `id_siswa`),
  KEY `idx_pt_status` (`status_nilai`, `publikasi_nilai`),
  CONSTRAINT `fk_pt_tugas` FOREIGN KEY (`id_tugas`) REFERENCES `tugas` (`id_tugas`) ON DELETE CASCADE,
  CONSTRAINT `fk_pt_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `materi_pembelajaran` (
  `id_materi` INT(11) NOT NULL AUTO_INCREMENT,
  `id_penugasan` INT(11) NOT NULL,
  `id_guru` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_mapel` INT(11) NOT NULL,
  `judul` VARCHAR(180) NOT NULL,
  `deskripsi` TEXT NOT NULL,
  `lampiran_file` VARCHAR(255) DEFAULT NULL,
  `lampiran_nama` VARCHAR(255) DEFAULT NULL,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_materi`),
  KEY `idx_materi_kelas` (`id_kelas`, `status_aktif`),
  CONSTRAINT `fk_mat_penugasan` FOREIGN KEY (`id_penugasan`) REFERENCES `penugasan_guru` (`id_penugasan`) ON DELETE CASCADE,
  CONSTRAINT `fk_mat_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_mat_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_mat_mapel` FOREIGN KEY (`id_mapel`) REFERENCES `mata_pelajaran` (`id_mapel`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 12. Tabel `jurnal_mengajar` (Terhubung ke Sesi Absensi)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `jurnal_mengajar` (
  `id_jurnal` INT(11) NOT NULL AUTO_INCREMENT,
  `id_penugasan` INT(11) NOT NULL,
  `id_guru` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_mapel` INT(11) NOT NULL,
  `id_sesi_absensi` INT(11) DEFAULT NULL,
  `tanggal` DATE NOT NULL,
  `pertemuan_ke` INT(11) NOT NULL DEFAULT 1,
  `materi_diajarkan` VARCHAR(255) NOT NULL,
  `kegiatan_pembelajaran` TEXT NOT NULL,
  `catatan_kendala` TEXT DEFAULT NULL,
  `status_pelaksanaan` ENUM('Terlaksana', 'Tertunda', 'Diganti') NOT NULL DEFAULT 'Terlaksana',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_jurnal`),
  KEY `idx_jurnal_guru_tgl` (`id_guru`, `tanggal`),
  CONSTRAINT `fk_jur_penugasan` FOREIGN KEY (`id_penugasan`) REFERENCES `penugasan_guru` (`id_penugasan`) ON DELETE CASCADE,
  CONSTRAINT `fk_jur_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_jur_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_jur_mapel` FOREIGN KEY (`id_mapel`) REFERENCES `mata_pelajaran` (`id_mapel`) ON DELETE RESTRICT,
  CONSTRAINT `fk_jur_sesi` FOREIGN KEY (`id_sesi_absensi`) REFERENCES `sesi_absensi` (`id_sesi`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 13. Tabel Pembinaan Wali Kelas: `catatan_siswa`, `prestasi_siswa`, `pelanggaran_siswa`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `catatan_siswa` (
  `id_catatan` INT(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_guru` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `jenis` ENUM('Perilaku', 'Akademik', 'Catatan Wali Kelas') NOT NULL DEFAULT 'Catatan Wali Kelas',
  `isi` TEXT NOT NULL,
  `status_publikasi` ENUM('Draft', 'Dipublikasikan') NOT NULL DEFAULT 'Dipublikasikan',
  `tanggal` DATE NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_catatan`),
  KEY `idx_cat_siswa` (`id_siswa`, `status_publikasi`),
  CONSTRAINT `fk_cat_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `fk_cat_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cat_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_cat_sem` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `prestasi_siswa` (
  `id_prestasi` INT(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_guru` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `judul_prestasi` VARCHAR(180) NOT NULL,
  `tingkat` ENUM('Sekolah', 'Kecamatan', 'Kota', 'Provinsi', 'Nasional', 'Internasional') NOT NULL DEFAULT 'Sekolah',
  `tanggal` DATE NOT NULL,
  `keterangan` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_prestasi`),
  KEY `idx_pres_siswa` (`id_siswa`, `id_semester`),
  CONSTRAINT `fk_pres_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `fk_pres_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pres_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_pres_sem` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pelanggaran_siswa` (
  `id_pelanggaran` INT(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_guru` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `jenis_pelanggaran` VARCHAR(180) NOT NULL,
  `kategori` ENUM('Ringan', 'Sedang', 'Berat') NOT NULL DEFAULT 'Ringan',
  `poin` INT(11) NOT NULL DEFAULT 5,
  `tindak_lanjut` TEXT DEFAULT NULL,
  `tanggal` DATE NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pelanggaran`),
  KEY `idx_pel_siswa` (`id_siswa`, `id_semester`),
  CONSTRAINT `fk_pel_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `fk_pel_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pel_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_pel_sem` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 14. Tabel Rapor Semester: `rapor` & `detail_rapor`
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rapor` (
  `id_rapor` INT(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` INT(11) NOT NULL,
  `id_kelas` INT(11) NOT NULL,
  `id_tahun_ajaran` INT(11) NOT NULL,
  `id_semester` INT(11) NOT NULL,
  `id_wali_guru` INT(11) NOT NULL,
  `rata_rata` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `total_sakit` INT(11) NOT NULL DEFAULT 0,
  `total_izin` INT(11) NOT NULL DEFAULT 0,
  `total_alpa` INT(11) NOT NULL DEFAULT 0,
  `catatan_wali` TEXT DEFAULT NULL,
  `status_rapor` ENUM('Draft', 'Dipublikasikan') NOT NULL DEFAULT 'Draft',
  `published_at` DATETIME DEFAULT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_rapor`),
  UNIQUE KEY `uq_rapor_siswa_sem` (`id_siswa`, `id_semester`),
  CONSTRAINT `fk_rap_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `fk_rap_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rap_ta` FOREIGN KEY (`id_tahun_ajaran`) REFERENCES `tahun_ajaran` (`id_tahun_ajaran`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rap_sem` FOREIGN KEY (`id_semester`) REFERENCES `semester` (`id_semester`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rap_guru` FOREIGN KEY (`id_wali_guru`) REFERENCES `guru` (`id_guru`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `detail_rapor` (
  `id_detail_rapor` INT(11) NOT NULL AUTO_INCREMENT,
  `id_rapor` INT(11) NOT NULL,
  `id_mapel` INT(11) NOT NULL,
  `kkm` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
  `nilai_akhir` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `predikat` VARCHAR(5) NOT NULL DEFAULT 'B',
  `status_ketuntasan` ENUM('Tuntas', 'Perlu Remedial') NOT NULL DEFAULT 'Tuntas',
  `deskripsi` TEXT DEFAULT NULL,
  PRIMARY KEY (`id_detail_rapor`),
  UNIQUE KEY `uq_detail_rapor_mapel` (`id_rapor`, `id_mapel`),
  CONSTRAINT `fk_dr_rapor` FOREIGN KEY (`id_rapor`) REFERENCES `rapor` (`id_rapor`) ON DELETE CASCADE,
  CONSTRAINT `fk_dr_mapel` FOREIGN KEY (`id_mapel`) REFERENCES `mata_pelajaran` (`id_mapel`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- 15. Tabel `notifikasi` Terpadu (Akademik, SPP, Tugas, Nilai)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifikasi` (
  `id_notifikasi` INT(11) NOT NULL AUTO_INCREMENT,
  `id_user_tujuan` INT(11) NOT NULL,
  `pengirim` VARCHAR(120) NOT NULL,
  `kategori` ENUM('Akademik', 'SPP', 'Tugas', 'Nilai', 'Umum') NOT NULL DEFAULT 'Umum',
  `judul` VARCHAR(180) NOT NULL,
  `pesan` TEXT NOT NULL,
  `dibaca` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_notifikasi`),
  KEY `idx_notif_user_baca` (`id_user_tujuan`, `dibaca`, `created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`id_user_tujuan`) REFERENCES `users` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Salin notifikasi pengingat SPP lama ke tabel notifikasi terpadu (idempoten)
INSERT INTO `notifikasi` (`id_user_tujuan`, `pengirim`, `kategori`, `judul`, `pesan`, `dibaca`, `created_at`)
SELECT s.`id_user`, np.`pengirim`, 'SPP', 'Pengingat Pembayaran SPP', np.`pesan`, np.`dibaca`, np.`created_at`
FROM `notifikasi_pengingat` np
JOIN `siswa` s ON s.`id_siswa` = np.`id_siswa`
WHERE NOT EXISTS (
  SELECT 1 FROM `notifikasi` n
  WHERE n.`id_user_tujuan` = s.`id_user`
    AND n.`pesan` = np.`pesan`
    AND n.`kategori` = 'SPP'
);
