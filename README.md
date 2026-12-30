# Sistem Informasi Akademik & Pembayaran SPP - SMKS RAKSANA 1 MEDAN

Portal administrasi sekolah dan pembayaran SPP terpadu khusus **SMKS RAKSANA 1 MEDAN** (**NPSN: 10210788**, Terakreditasi A) di bawah naungan **Yayasan Pendidikan Raksana**, Jl. Gajah Mada No. 20, Kel. Petisah Tengah, Kec. Medan Petisah, Kota Medan 20115.

## Kompetensi Keahlian Resmi (Tingkat X, XI, XII)
1. **TKJ** : Teknik Komputer dan Jaringan
2. **TBSM** : Teknik dan Bisnis Sepeda Motor
3. **TITL** : Teknik Instalasi Tenaga Listrik
4. **TKR** : Teknik Kendaraan Ringan

## 4 Hak Akses Pengguna (Kata Sandi Akun Uji: `123456`)
1. **Super Admin Sekolah (`super_admin`)**
   - **NIP Login:** `198001012005011001` (`Drs. H. Ahmad Fauzan, M.Pd.`)
   - **Fitur:** Kelola akun pengguna (Admin TU, Wali Kelas, Siswa/Orang Tua), atur status & reset kata sandi, kelola pengumuman resmi sekolah, serta konfigurasi kelas, kompetensi keahlian, tarif SPP pokok, dan biaya praktikum.
2. **Admin Tata Usaha / Bendahara SPP (`admin_tu`)**
   - **NIP Login:** `198504122010012018` (`Dra. Siti Aminah, M.Ak.`)
   - **Fitur:** Penerbitan tagihan SPP 1, 6, dan 12 bulan, verifikasi pembayaran loket, cetak kuitansi resmi berlogo sekolah, dan ekspor laporan keuangan (`.csv`).
3. **Wali Kelas (`wali_kelas`)**
   - **NIP Login:** `198809212014021004` (`XI TKR 1`) atau `199103152019032009` (`XI TKJ 1`)
   - **Fitur:** Pemantauan rekapitulasi tunggakan SPP kelas perwalian dan pengiriman notifikasi pengingat ke akun terpadu Siswa & Orang Tua.
4. **Siswa & Orang Tua (`siswa_ortu`)**
   - **NIS Login:** `242510101` (`XI TKR 1`) atau `242510102` (`XI TKJ 1`)
   - **Fitur:** Pembayaran SPP 1 bulan maupun beberapa bulan sekaligus (checkbox multi-bulan) dengan perhitungan otomatis & simulasi QR real-time, cetak kuitansi resmi, rekap akademik, dan pembaruan profil/foto.

## Instalasi & Migrasi Database
- **Database Baru:** Impor `database/db_portal_spp_smasmk.sql` melalui phpMyAdmin atau MySQL CLI.
- **Database Eksisting (Tanpa Kehilangan Riwayat):** Jalankan `database/migration_smks_raksana1.sql` untuk memperbarui master kelas dan pengumuman secara non-destruktif tanpa menghapus akun ataupun riwayat pembayaran.
- **Akses Aplikasi:** `http://localhost/portal-sekolah/login.php`
