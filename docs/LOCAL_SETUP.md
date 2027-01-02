# Panduan Instalasi & Menjalankan Aplikasi Secara Lokal
## Sistem Informasi SMKS RAKSANA 1 MEDAN (Apache XAMPP + PHP Native + PostgreSQL 16)

## 1. Prasyarat Lokal

- **Apache + PHP 8.2 (XAMPP):** `C:\xampp` dengan ekstensi `pdo_pgsql` dan `pgsql` aktif di `C:\xampp\php\php.ini`.
- **PostgreSQL 16 Portabel:** Terpasang di `C:\pgsql-local\pgsql` dengan direktori data di `C:\pgsql-local\data` (port `127.0.0.1:5432`, zona waktu `Asia/Jakarta`).
- **Database MySQL Lama:** Tetap tersedia di XAMPP (`db_portal_spp_smasmk`) sebagai cadangan rollback.

## 2. Konfigurasi Ekstensi PHP XAMPP

Pastikan baris berikut tidak bertanda komentar (`;`) pada `C:\xampp\php\php.ini`:

```ini
extension=pdo_pgsql
extension=pgsql
```

Pada `C:\xampp\apache\conf\extra\httpd-xampp.conf`, pastikan library `libpq.dll` termuat (sudah aktif secara bawaan):

```apache
LoadFile "C:/xampp/php/libpq.dll"
```

Setelah mengubah `php.ini`, lakukan **Stop** lalu **Start** pada layanan **Apache** di XAMPP Control Panel (atau jalankan `Restart-Service Apache2.4` pada PowerShell Administrator) agar modul PHP Apache memuat `pdo_pgsql`.

## 3. Menjalankan & Menghentikan PostgreSQL Lokal

Gunakan script bantu yang telah disiapkan di `C:\pgsql-local\`:

```cmd
:: Menjalankan PostgreSQL 16 lokal (127.0.0.1:5432)
C:\pgsql-local\start_postgres.bat

:: Memeriksa status server PostgreSQL
C:\pgsql-local\status_postgres.bat

:: Menghentikan PostgreSQL 16 lokal secara aman
C:\pgsql-local\stop_postgres.bat
```

## 4. Konfigurasi Environment (`.env`)

Salin [.env.example](file:///C:/xampp/htdocs/portal-sekolah/.env.example) menjadi `.env` (file `.env` diabaikan Git dan diblokir dari browser oleh `.htaccess`):

```env
APP_ENV=local
APP_URL=http://localhost/portal-sekolah
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=portal_sekolah
DB_USERNAME=portal_app_backend
DB_PASSWORD=<isi_password_lokal_anda>
DB_SSLMODE=prefer
DB_SCHEMA=public
```

## 5. Mengakses Aplikasi

1. Pastikan **PostgreSQL 16 lokal** aktif (`C:\pgsql-local\status_postgres.bat`).
2. Pastikan **Apache XAMPP** aktif (dan telah di-restart setelah aktivasi `pdo_pgsql`).
3. Buka browser ke: `http://localhost/portal-sekolah/`

### Akun Uji yang Tersedia (Kata sandi: `123456`)
- **Super Admin:** NIP `198001012005011001`
- **Admin Tata Usaha:** NIP `198504122010012018`
- **Guru & Wali Kelas XI TKR 1:** NIP `198809212014021004`
- **Guru & Wali Kelas XI TKJ 1:** NIP `199103152019032009`
- **Siswa & Orang Tua (XI TKJ 1):** NIS `242510102`

## 6. Database Pengujian Terpisah

Database `portal_sekolah_test` telah disiapkan dengan struktur dan salinan data identik. Untuk pengujian yang memodifikasi data tanpa menyentuh `portal_sekolah`, ubah sementara `DB_DATABASE=portal_sekolah_test` di `.env`, lalu kembalikan ke `DB_DATABASE=portal_sekolah` setelah selesai.
