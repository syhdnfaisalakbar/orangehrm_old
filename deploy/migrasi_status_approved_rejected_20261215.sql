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

START TRANSACTION;

UPDATE ohrm_kpi_realisasi SET approval_status = 'Approved' WHERE approval_status = 'Disetujui';
UPDATE ohrm_kpi_realisasi SET approval_status = 'Rejected' WHERE approval_status = 'Ditolak';

COMMIT;

-- MariaDB 10.4: DROP CHECK tidak didukung (error 1064) -> pakai DROP CONSTRAINT.
ALTER TABLE ohrm_kpi_realisasi
  DROP CONSTRAINT chk_kpi_realisasi_approval_status;

ALTER TABLE ohrm_kpi_realisasi
  ADD CONSTRAINT chk_kpi_realisasi_approval_status
  CHECK (approval_status IS NULL OR approval_status IN ('Menunggu','Approved','Rejected'));

SELECT approval_status, COUNT(*) AS jumlah
  FROM ohrm_kpi_realisasi GROUP BY approval_status;
