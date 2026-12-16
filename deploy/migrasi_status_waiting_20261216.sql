-- ============================================================================
-- Status realisasi 'Pending' -> 'Waiting' (permintaan Pak 2026-12-16)
-- Hanya ohrm_kpi_realisasi.approval_status. Status edit request
-- (ohrm_kpi_setup_edit_request.request_status) TETAP 'Pending'.
-- ============================================================================
-- Backup sebelum menjalankan: C:\xampp\scratch\backup_kpi_before_status_waiting_20261216.sql

ALTER TABLE ohrm_kpi_realisasi DROP CONSTRAINT chk_kpi_realisasi_approval_status;
UPDATE ohrm_kpi_realisasi SET approval_status = 'Waiting' WHERE approval_status = 'Pending';
ALTER TABLE ohrm_kpi_realisasi
  ADD CONSTRAINT chk_kpi_realisasi_approval_status
  CHECK (approval_status IN ('Waiting','Approved','Rejected'));
