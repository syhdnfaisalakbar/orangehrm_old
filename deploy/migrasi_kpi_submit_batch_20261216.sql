-- ============================================================================
-- Kolom submit_batch di ohrm_kpi_realisasi (permintaan Pak 2026-12-16)
-- Tujuan: tab Approval (Realisasi) dikelompokkan per Submit Final KPI:
--   Requester, Divisi, Periode, Jumlah Indikator Diajukan, Status.
-- Satu Submit = satu nilai submit_batch (dibuat save_kpi_realisasi.php).
-- ============================================================================

ALTER TABLE ohrm_kpi_realisasi
  ADD COLUMN submit_batch VARCHAR(24) NULL AFTER approval_status;

-- Backfill baris lama (submitted / berstatus) dijalankan via PHP: cluster dari
-- ohrm_kpi_approval_log action='submitted' per (acted_by, divisi) dengan jarak
-- acted_at <= 5 detik -> submit_batch = 'K' . YmdHis (210 baris, 12 batch).
-- Baris draft (submitted=0, status NULL) dibiarkan NULL.
