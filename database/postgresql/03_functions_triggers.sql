-- ============================================================================
-- 03_functions_triggers.sql
-- Fungsi & Trigger pengganti MySQL ON UPDATE CURRENT_TIMESTAMP
-- Sistem Informasi SMKS RAKSANA 1 MEDAN
-- ============================================================================

SET search_path TO public;

CREATE OR REPLACE FUNCTION public.set_updated_at()
RETURNS TRIGGER
LANGUAGE plpgsql
SET search_path = public
AS $$
BEGIN
    NEW.updated_at = NOW();
    RETURN NEW;
END;
$$;

-- 6 tabel yang memiliki kolom updated_at ON UPDATE CURRENT_TIMESTAMP di MySQL:
DROP TRIGGER IF EXISTS trg_detail_absensi_updated_at ON public.detail_absensi;
CREATE TRIGGER trg_detail_absensi_updated_at
    BEFORE UPDATE ON public.detail_absensi
    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

DROP TRIGGER IF EXISTS trg_jurnal_mengajar_updated_at ON public.jurnal_mengajar;
CREATE TRIGGER trg_jurnal_mengajar_updated_at
    BEFORE UPDATE ON public.jurnal_mengajar
    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

DROP TRIGGER IF EXISTS trg_nilai_siswa_updated_at ON public.nilai_siswa;
CREATE TRIGGER trg_nilai_siswa_updated_at
    BEFORE UPDATE ON public.nilai_siswa
    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

DROP TRIGGER IF EXISTS trg_rapor_updated_at ON public.rapor;
CREATE TRIGGER trg_rapor_updated_at
    BEFORE UPDATE ON public.rapor
    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

DROP TRIGGER IF EXISTS trg_sesi_absensi_updated_at ON public.sesi_absensi;
CREATE TRIGGER trg_sesi_absensi_updated_at
    BEFORE UPDATE ON public.sesi_absensi
    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

DROP TRIGGER IF EXISTS trg_tugas_updated_at ON public.tugas;
CREATE TRIGGER trg_tugas_updated_at
    BEFORE UPDATE ON public.tugas
    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();
