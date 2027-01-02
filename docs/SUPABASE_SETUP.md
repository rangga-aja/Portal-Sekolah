# Panduan Persiapan Migrasi ke Supabase PostgreSQL
## Sistem Informasi SMKS RAKSANA 1 MEDAN

> **Catatan Status:** Tahap saat ini masih 100% lokal. Belum ada koneksi, unggahan data, atau deployment ke Supabase Cloud sebelum persetujuan eksplisit pemilik proyek.

## 1. Arsitektur Kompatibilitas Supabase

Project ini telah disiapkan agar kompatibel penuh dengan Supabase PostgreSQL sambil mempertahankan:
- Backend **PHP Native** (`PDO` + `pdo_pgsql`).
- Autentikasi **PHP Session** (`$_SESSION`) & RBAC backend (`config/auth.php`).
- Penyimpanan upload lokal (`uploads/profiles/` dan `uploads/akademik/`).
- Seluruh tabel aplikasi ditempatkan di schema `public`, tanpa menyentuh schema internal Supabase (`auth`, `storage`, `realtime`).

## 2. Keamanan Database & Row Level Security (RLS)

Skrip [05_security_rls.sql](file:///C:/xampp/htdocs/portal-sekolah/database/postgresql/05_security_rls.sql) menerapkan lapisan keamanan berikut:

1. **RLS Aktif di Seluruh 33 Tabel `public`:** Seluruh tabel data siswa, akun pengguna, password hash, nilai, absensi, dan pembayaran SPP memiliki `ROW LEVEL SECURITY` aktif.
2. **Default-Deny untuk Data API (PostgREST):** Hak akses `PUBLIC`, `anon`, dan `authenticated` dicabut dan tidak ada policy `USING (true)` untuk pengguna publik. Browser tidak dapat membaca tabel apa pun secara langsung melalui `SUPABASE_PUBLISHABLE_KEY`.
3. **Role Least-Privilege `portal_app_backend`:** Backend PHP menggunakan role non-superuser (`NOSUPERUSER NOCREATEDB NOCREATEROLE`) yang hanya diberi izin `SELECT, INSERT, UPDATE, DELETE` pada schema `public` serta konteks sesi `app.backend_auth = 'portal_php_session'`.
4. **Tidak Bergantung pada `auth.uid()`:** Karena autentikasi masih dikelola oleh PHP Session, validasi RBAC/IDOR tetap ditegakkan secara ketat di backend PHP.
5. **Kredensial Rahasia Terisolasi:** Tidak ada `SUPABASE_SECRET_KEY`, service role key, maupun password database di kode frontend atau repository Git.

## 3. Opsi Koneksi Supabase (Setelah Disetujui Nanti)

Backend [database.php](file:///C:/xampp/htdocs/portal-sekolah/config/database.php) mendukung dua mode koneksi Supabase hanya dengan mengganti variabel `.env`:

### Opsi A: Direct Connection / Session Pooler (Direkomendasikan untuk PHP Native)
```env
APP_ENV=production
DB_CONNECTION=pgsql
DB_HOST=aws-0-ap-southeast-1.pooler.supabase.com
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=portal_app_backend.<project-ref>
DB_PASSWORD=<password_kuat_role_backend>
DB_SSLMODE=require
DB_POOLER_MODE=direct
```
- Mendukung native prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`) dan session `SET TIME ZONE 'Asia/Jakarta'` serta `set_config('app.backend_auth', ...)`.

### Opsi B: Transaction Pooler (Port `6543`)
Jika menggunakan Supavisor Transaction Pooler pada port `6543`:
```env
DB_PORT=6543
DB_SSLMODE=require
DB_POOLER_MODE=transaction
```
Catatan: Pada Transaction Pooler (`6543`), variabel sesi seperti `SET app.backend_auth` tidak persisten antar transaksi berbeda. Oleh karena itu untuk pola `app.backend_auth` pada PHP Native, gunakan **Session Pooler (port `5432`)** atau **Direct Connection (IPv6/IPv4 add-on)**, atau gunakan role koneksi `postgres` / `SET LOCAL` di dalam transaksi.

## 4. Langkah Eksekusi ke Supabase Cloud (Menunggu Persetujuan)

Ketika Anda menyetujui tahap koneksi Supabase Cloud:
1. Buat project Supabase baru (disarankan region `ap-southeast-1` / Singapore untuk latensi terendah dari Medan).
2. Catat host/port/user/password dan isi pada `.env` (jangan commit ke Git).
3. Terapkan berurutan `01_schema.sql`, `02_indexes_constraints.sql`, `03_functions_triggers.sql`, dan `05_security_rls.sql`.
4. Set password kuat untuk role `portal_app_backend` di SQL Editor Supabase.
5. Migrasikan data dari lokal menggunakan `pg_dump --data-only --inserts` atau `migrate_mysql_to_postgresql.php`, lalu jalankan `04_sequences.sql` dan `06_validation.sql`.
6. Pastikan `DB_SSLMODE=require` aktif dan uji koneksi dari aplikasi lokal terlebih dahulu sebelum mempertimbangkan hosting aplikasi secara terpisah.
