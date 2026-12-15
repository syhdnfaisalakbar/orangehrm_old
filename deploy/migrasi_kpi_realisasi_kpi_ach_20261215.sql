-- ============================================================================
-- Migrasi ohrm_kpi_realisasi (permintaan Pak 2026-12-15):
--   - HAPUS kolom `skor` dan `status`
--   - TAMBAH kolom `kpi_ach` (poin KPI Achievement per bulan, DECIMAL(10,2))
--   - RENAME `bukti` -> `sumber_data` (link Sumber Data per sel bulan)
--   - RENAME ohrm_kpi_approval_log.`skor` -> `kpi_ach`
--
-- Backfill nilai kpi_ach dijalankan lewat PHP (butuh aturan lower_better /
-- Piutang Overdue / Stock Opname LND yang sama dengan frontend) SEBELUM kolom
-- `skor` dihapus.
-- ============================================================================

-- 0) Tambah kolom baru + rename
ALTER TABLE ohrm_kpi_realisasi
  ADD COLUMN kpi_ach DECIMAL(10,2) NULL AFTER target_snap;

ALTER TABLE ohrm_kpi_realisasi
  CHANGE COLUMN bukti sumber_data VARCHAR(255) NULL;

ALTER TABLE ohrm_kpi_approval_log
  CHANGE COLUMN skor kpi_ach DECIMAL(10,2) NULL;

-- (backfill kpi_ach dijalankan PHP: backfill_kpi_ach.php)

-- 1) Setelah backfill terverifikasi: buang kolom lama
ALTER TABLE ohrm_kpi_realisasi
  DROP COLUMN skor,
  DROP COLUMN status;

-- 2) Verifikasi
SHOW CREATE TABLE ohrm_kpi_realisasi;
SELECT COUNT(*) AS total_baris,
       SUM(kpi_ach IS NOT NULL) AS ada_kpi_ach,
       SUM(realisasi IS NOT NULL) AS ada_realisasi
  FROM ohrm_kpi_realisasi;
