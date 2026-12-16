-- ============================================================================
-- Status edit request 'Pending' -> 'Waiting' (permintaan Pak 2026-12-16)
-- ohrm_kpi_setup_edit_request.request_status (tab Edit Indikator di Approval).
-- Tabel ini tidak punya CHECK constraint.
-- Backup sebelum menjalankan: C:\xampp\scratch\backup_edit_request_before_status_waiting_20261216.sql
-- ============================================================================
UPDATE ohrm_kpi_setup_edit_request SET request_status = 'Waiting' WHERE request_status = 'Pending';
