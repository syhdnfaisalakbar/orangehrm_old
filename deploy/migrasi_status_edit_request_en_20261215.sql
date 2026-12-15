-- ============================================================================
-- Migrasi status pengajuan edit definisi indikator (permintaan Pak 2026-12-15)
--   ohrm_kpi_setup_edit_request.request_status:
--     'Menunggu'  -> 'Pending'
--     'Disetujui' -> 'Approved'
--     'Ditolak'   -> 'Rejected'
-- (Tabel ini tidak punya CHECK constraint.)
-- ============================================================================

UPDATE ohrm_kpi_setup_edit_request SET request_status = 'Pending'  WHERE request_status = 'Menunggu';
UPDATE ohrm_kpi_setup_edit_request SET request_status = 'Approved' WHERE request_status = 'Disetujui';
UPDATE ohrm_kpi_setup_edit_request SET request_status = 'Rejected' WHERE request_status = 'Ditolak';

SELECT request_status, COUNT(*) AS jumlah
  FROM ohrm_kpi_setup_edit_request GROUP BY request_status;
