-- ============================================================================
-- Migrasi status realisasi KPI ke istilah Inggris (permintaan Pak 2026-12-15)
--   ohrm_kpi_realisasi.approval_status:
--     'Disetujui' -> 'Approved'
--     'Ditolak'   -> 'Rejected'
--   'Menunggu' TIDAK berubah.
--   CHECK constraint disesuaikan.
-- Catatan: ohrm_kpi_setup_edit_request.request_status TIDAK diubah (tetap
-- Menunggu/Disetujui/Ditolak).
-- ============================================================================

-- 1. Hapus constraint lama dulu (aman meski belum ada)
ALTER TABLE ohrm_kpi_realisasi
  DROP CONSTRAINT IF EXISTS chk_kpi_realisasi_approval_status;

-- 2. Baru update datanya
START TRANSACTION;

UPDATE ohrm_kpi_realisasi SET approval_status = 'Approved' WHERE approval_status = 'Disetujui';
UPDATE ohrm_kpi_realisasi SET approval_status = 'Rejected' WHERE approval_status = 'Ditolak';

COMMIT;

-- 3. Pasang kembali constraint baru
ALTER TABLE ohrm_kpi_realisasi
  ADD CONSTRAINT chk_kpi_realisasi_approval_status
  CHECK (approval_status IS NULL OR approval_status IN ('Menunggu','Approved','Rejected'));

-- 4. Verifikasi hasil
SELECT approval_status, COUNT(*) AS jumlah
  FROM ohrm_kpi_realisasi GROUP BY approval_status;