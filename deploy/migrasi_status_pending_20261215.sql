-- ============================================================================
-- Migrasi status realisasi KPI: 'Menunggu' -> 'Pending' (permintaan Pak 2026-12-15)
--   ohrm_kpi_realisasi.approval_status: 'Pending' | 'Approved' | 'Rejected'
--   CHECK constraint disesuaikan.
-- Catatan: ohrm_kpi_setup_edit_request.request_status TIDAK diubah.
-- ============================================================================

ALTER TABLE ohrm_kpi_realisasi
  DROP CONSTRAINT chk_kpi_realisasi_approval_status;

UPDATE ohrm_kpi_realisasi SET approval_status = 'Pending' WHERE approval_status = 'Menunggu';

ALTER TABLE ohrm_kpi_realisasi
  ADD CONSTRAINT chk_kpi_realisasi_approval_status
  CHECK (approval_status IS NULL OR approval_status IN ('Pending','Approved','Rejected'));

SELECT approval_status, COUNT(*) AS jumlah
  FROM ohrm_kpi_realisasi GROUP BY approval_status;
