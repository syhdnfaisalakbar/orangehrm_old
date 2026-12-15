-- ============================================================================
-- Perbaikan tabel ohrm_kpi_realisasi (Paket B, 2026-12-15)
--   1. 66 baris realisasi tersimpan '' (kosong)  -> NULL  (beserta skor & status)
--   2. 4 baris skor ''                           -> NULL
--   3. 1 baris divisi tidak cocok dengan setup   -> samakan ke divisi setup
--   4. cabang -> NOT NULL DEFAULT ''
--   5. index idx_approval (submitted, approval_status, divisi, periode)
--   6. CHECK approval_status: NULL | 'Menunggu' | 'Disetujui' | 'Ditolak'
--
-- Semua UPDATE dijalankan lebih dulu dalam satu transaksi; DDL menyusul.
-- ============================================================================

-- 0) CALON (periksa sebelum mengubah)
SELECT COUNT(*) AS realisasi_kosong
  FROM ohrm_kpi_realisasi WHERE realisasi = '';
SELECT COUNT(*) AS skor_kosong
  FROM ohrm_kpi_realisasi WHERE skor = '';
SELECT r.id, r.setup_id, r.divisi AS divisi_baris, s.divisi AS divisi_setup,
       r.periode, r.cabang
  FROM ohrm_kpi_realisasi r
  JOIN ohrm_kpi_setup s ON s.id = r.setup_id
 WHERE r.divisi <> s.divisi;

-- 1-3) DATA
START TRANSACTION;

UPDATE ohrm_kpi_realisasi
   SET realisasi = NULL, skor = NULL, status = NULL
 WHERE realisasi = ''
   AND submitted = 0;

UPDATE ohrm_kpi_realisasi
   SET skor = NULL
 WHERE skor = '';

UPDATE ohrm_kpi_realisasi r
  JOIN ohrm_kpi_setup s ON s.id = r.setup_id
   SET r.divisi = s.divisi
 WHERE r.divisi <> s.divisi;

COMMIT;

-- 4) cabang NOT NULL DEFAULT ''
ALTER TABLE ohrm_kpi_realisasi
  MODIFY COLUMN cabang VARCHAR(100) NOT NULL DEFAULT '';

-- 5) index untuk menu Approval
ALTER TABLE ohrm_kpi_realisasi
  ADD INDEX idx_approval (submitted, approval_status, divisi, periode);

-- 6) batas nilai approval_status
ALTER TABLE ohrm_kpi_realisasi
  ADD CONSTRAINT chk_kpi_realisasi_approval_status
  CHECK (approval_status IS NULL OR approval_status IN ('Menunggu', 'Disetujui', 'Ditolak'));

-- 7) VERIFIKASI
SELECT COUNT(*) AS sisa_realisasi_kosong FROM ohrm_kpi_realisasi WHERE realisasi = '';
SELECT COUNT(*) AS sisa_skor_kosong FROM ohrm_kpi_realisasi WHERE skor = '';
SELECT COUNT(*) AS sisa_divisi_beda
  FROM ohrm_kpi_realisasi r
  JOIN ohrm_kpi_setup s ON s.id = r.setup_id
 WHERE r.divisi <> s.divisi;
SELECT COUNT(*) AS cabang_null FROM ohrm_kpi_realisasi WHERE cabang IS NULL;
SELECT COUNT(*) AS total_baris FROM ohrm_kpi_realisasi;
SHOW CREATE TABLE ohrm_kpi_realisasi;
