-- ============================================================================
-- 04_sequences.sql
-- Sinkronisasi seluruh IDENTITY / SEQUENCE PostgreSQL dengan MAX(id)
-- Wajib dijalankan setelah impor / migrasi data agar tidak terjadi duplicate PK
-- ============================================================================

SET search_path TO public;

DO $$
DECLARE
    rec RECORD;
    seq_name TEXT;
    max_val BIGINT;
BEGIN
    FOR rec IN
        SELECT c.table_name, c.column_name
        FROM information_schema.columns c
        WHERE c.table_schema = 'public'
          AND c.is_identity = 'YES'
        ORDER BY c.table_name
    LOOP
        seq_name := pg_get_serial_sequence(format('public.%I', rec.table_name), rec.column_name);
        IF seq_name IS NOT NULL THEN
            EXECUTE format('SELECT MAX(%I) FROM public.%I', rec.column_name, rec.table_name) INTO max_val;
            IF max_val IS NULL THEN
                PERFORM setval(seq_name, 1, FALSE);
            ELSE
                PERFORM setval(seq_name, max_val, TRUE);
            END IF;
        END IF;
    END LOOP;
END;
$$;
