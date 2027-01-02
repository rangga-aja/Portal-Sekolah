-- ============================================================================
-- 05_security_rls.sql
-- Konfigurasi Keamanan PostgreSQL & Persiapan Row Level Security (Supabase)
-- Sistem Informasi SMKS RAKSANA 1 MEDAN
--
-- Prinsip Keamanan:
-- 1. Least Privilege: role aplikasi `portal_app_backend` (non-superuser, no CREATEDB/CREATEROLE).
-- 2. RLS aktif di seluruh 33 tabel public agar Supabase Data API (PostgREST)
--    menolak seluruh akses anonim & browser langsung (default-deny).
-- 3. TIDAK ada policy `USING (true)` untuk `anon` atau `authenticated`.
-- 4. Kompatibel dengan arsitektur PHP Native + PHP Session (tanpa asumsi auth.uid()):
--    backend PHP menyetel variabel sesi `app.backend_auth = 'portal_php_session'`
--    melalui koneksi server-side yang kredensialnya hanya tersimpan di `.env`.
-- 5. Tidak memodifikasi schema internal Supabase (`auth`, `storage`, `realtime`).
-- ============================================================================

SET search_path TO public;

-- 1. Buat role least-privilege khusus backend PHP (jika belum ada).
--    Password lokal di-set terpisah oleh script/admin dan disimpan hanya di .env.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portal_app_backend') THEN
        CREATE ROLE portal_app_backend
            LOGIN
            NOSUPERUSER
            NOCREATEDB
            NOCREATEROLE
            NOINHERIT
            NOREPLICATION;
    END IF;
END;
$$;

-- 2. Cabut hak akses default dari PUBLIC serta role Supabase (anon, authenticated) bila ada.
DO $$
DECLARE
    tbl RECORD;
BEGIN
    FOR tbl IN
        SELECT tablename
        FROM pg_tables
        WHERE schemaname = 'public'
    LOOP
        EXECUTE format('REVOKE ALL ON TABLE public.%I FROM PUBLIC;', tbl.tablename);

        IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
            EXECUTE format('REVOKE ALL ON TABLE public.%I FROM anon;', tbl.tablename);
        END IF;

        IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
            EXECUTE format('REVOKE ALL ON TABLE public.%I FROM authenticated;', tbl.tablename);
        END IF;
    END LOOP;
END;
$$;

-- 3. Berikan hak akses minimal (DML + Sequence) hanya ke role backend PHP
GRANT USAGE ON SCHEMA public TO portal_app_backend;
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO portal_app_backend;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO portal_app_backend;

ALTER DEFAULT PRIVILEGES IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO portal_app_backend;
ALTER DEFAULT PRIVILEGES IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO portal_app_backend;

-- 4. Aktifkan Row Level Security (RLS) pada seluruh tabel aplikasi di schema public
--    dan pasang policy eksplisit khusus role backend PHP dengan validasi konteks sesi.
--    Tidak ada policy untuk `anon` maupun `authenticated` -> akses PostgREST publik DITOLAK.
DO $$
DECLARE
    tbl RECORD;
    pol_name TEXT;
BEGIN
    FOR tbl IN
        SELECT tablename
        FROM pg_tables
        WHERE schemaname = 'public'
        ORDER BY tablename
    LOOP
        EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY;', tbl.tablename);

        pol_name := 'backend_php_session_' || tbl.tablename;
        EXECUTE format('DROP POLICY IF EXISTS %I ON public.%I;', pol_name, tbl.tablename);
        EXECUTE format(
            'CREATE POLICY %I ON public.%I FOR ALL TO portal_app_backend ' ||
            'USING (current_setting(''app.backend_auth'', true) = ''portal_php_session'') ' ||
            'WITH CHECK (current_setting(''app.backend_auth'', true) = ''portal_php_session'');',
            pol_name,
            tbl.tablename
        );
    END LOOP;
END;
$$;
