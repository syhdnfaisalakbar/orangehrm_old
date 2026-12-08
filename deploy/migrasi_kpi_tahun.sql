-- ============================================================================
-- MIGRASI: kolom `tahun` untuk indikator KPI (fitur field Year di +Add Indikator)
-- Aman dijalankan berulang kali (idempotent) dan TIDAK menghapus data apa pun.
--
-- KAPAN DIJALANKAN: setelah deploy kode yang memuat field Year. Kalau kode sudah
-- ter-deploy tapi kolom ini belum ada, kode versi lama akan menampilkan tabel
-- kosong (query error "Unknown column 's.tahun'"). Versi proxy terbaru sudah
-- tahan kondisi ini (data tetap tampil), tapi fitur Year butuh kolom ini.
--
-- CARA JALAN: phpMyAdmin -> pilih database orangehrm -> tab SQL -> tempel semua
-- -> Go. Atau via SSH: mysql -u <user> -p <db> < migrasi_kpi_tahun.sql
-- ============================================================================

-- 1) Tambah kolom (lewati kalau sudah ada)
SET @ada := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_kpi_setup' AND COLUMN_NAME = 'tahun'
);
SET @sql := IF(@ada = 0,
  'ALTER TABLE ohrm_kpi_setup ADD COLUMN tahun SMALLINT NULL DEFAULT NULL AFTER periode',
  'SELECT "kolom tahun sudah ada" AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2) Index untuk filter per divisi+tahun (lewati kalau sudah ada)
SET @idx := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_kpi_setup' AND INDEX_NAME = 'idx_setup_tahun'
);
SET @sql := IF(@idx = 0,
  'ALTER TABLE ohrm_kpi_setup ADD INDEX idx_setup_tahun (divisi, tahun)',
  'SELECT "index idx_setup_tahun sudah ada" AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3) Isi tahun untuk data lama:
--    - kalau periode terisi -> ikut tahun periode (mis. 2027-06 => 2027)
--    - kalau periode kosong -> tahun berjalan
--    Baris yang sudah punya tahun TIDAK diubah.
UPDATE ohrm_kpi_setup
SET tahun = COALESCE(CAST(LEFT(periode, 4) AS UNSIGNED), YEAR(CURDATE()))
WHERE tahun IS NULL;

-- 4) Cek hasil
SELECT COALESCE(tahun, '(NULL)') AS tahun, COUNT(*) AS jumlah
FROM ohrm_kpi_setup GROUP BY tahun ORDER BY tahun;
