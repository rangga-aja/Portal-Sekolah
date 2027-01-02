# Panduan Rollback ke MySQL/MariaDB
## Sistem Informasi SMKS RAKSANA 1 MEDAN

Database MySQL asli (`db_portal_spp_smasmk`) tidak pernah dihapus atau diubah selama proses migrasi PostgreSQL. Seluruh cadangan tersimpan secara privat di luar web root pada:

`C:\xampp\portal-sekolah-backups\pre-pgsql-20261230_200132\`

## Cara Mengembalikan Aplikasi ke MySQL/MariaDB

### Opsi 1: Rollback Menggunakan Git (Paling Cepat & Bersih)
Karena commit sebelum migrasi PostgreSQL masih tercatat di Git lokal (`a171155`):

```powershell
cd C:\xampp\htdocs\portal-sekolah

# Pastikan tidak ada perubahan penting yang belum diamankan
git status

# Buat branch arsip untuk versi PostgreSQL jika ingin menyimpannya
git branch backup-postgresql-local

# Kembalikan seluruh source code PHP ke versi MySQLi sebelum migrasi
git checkout a171155 -- config/ api/ index.php login.php scan_pay.php Dockerfile
```

### Opsi 2: Rollback Menggunakan Arsip ZIP Backup Privat
1. Hentikan aktivitas pada aplikasi.
2. Ekstrak `C:\xampp\portal-sekolah-backups\pre-pgsql-20261230_200132\portal-sekolah-source.zip` ke folder sementara, lalu salin ulang `config/`, `api/`, `index.php`, `login.php`, dan `scan_pay.php` ke `C:\xampp\htdocs\portal-sekolah\`.

### Memulihkan Database MySQL (Jika Diperlukan)
Database `db_portal_spp_smasmk` di MariaDB XAMPP masih aktif dan utuh. Apabila perlu memulihkan ulang dari file dump:

```powershell
& "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS db_portal_spp_smasmk CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
Get-Content "C:\xampp\portal-sekolah-backups\pre-pgsql-20261230_200132\db_portal_spp_smasmk_full.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root --default-character-set=utf8mb4 db_portal_spp_smasmk
```

### Opsional: Mengembalikan `php.ini` dan Menghentikan PostgreSQL Portabel
1. Hentikan PostgreSQL 16 lokal melalui `C:\pgsql-local\stop_postgres.bat`.
2. Jika ingin menonaktifkan `pdo_pgsql`, salin kembali `C:\xampp\portal-sekolah-backups\pre-pgsql-20261230_200132\php.ini.bak` ke `C:\xampp\php\php.ini` lalu restart Apache di XAMPP Control Panel.
