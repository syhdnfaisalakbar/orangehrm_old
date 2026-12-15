-- ============================================================================
-- Bersihkan baris hantu KPI TERMASUK yang masih punya nilai realisasi
-- (perintah Pak 2026-12-15: "ikut dihapus pak")
--
-- Beda dengan cleanup_ghost_kpi_20261215.sql:
--   script ini TIDAK lagi melewati setup yang punya nilai. Nilai realisasi,
--   riwayat, dan pengajuan approval-nya ikut dihapus permanen setelah disalin
--   ke tabel bak_*.
--
-- Definisi kandidat (sama): setup aktif=1, tahun NOT NULL, dan SELURUH 12
-- bulan pada tahun itu ada di ohrm_kpi_setup_period_delete. Setup tahun NULL
-- tetap DILEWATI (berlaku semua tahun).
--
-- Cara pakai: phpMyAdmin -> tab SQL -> paste seluruh file -> Go.
--             mysql -h 127.0.0.1 -u orangehrm -p orangehrm < file_ini
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 0) DAFTAR CALON
-- ---------------------------------------------------------------------------
DROP TABLE IF EXISTS zz_ghost_kpi_purge_20261215;

CREATE TABLE zz_ghost_kpi_purge_20261215 (
  setup_id     INT NOT NULL PRIMARY KEY,
  divisi       VARCHAR(100) NULL,
  cabang       VARCHAR(100) NULL,
  indikator    VARCHAR(255) NULL,
  tahun        INT NULL,
  bulan_hidden INT NOT NULL,
  punya_nilai  INT NOT NULL
) ENGINE=InnoDB;

INSERT INTO zz_ghost_kpi_purge_20261215
SELECT s.id,
       s.divisi,
       s.cabang,
       s.indikator,
       s.tahun,
       COUNT(DISTINCT pd.periode) AS bulan_hidden,
       (SELECT COUNT(*) FROM ohrm_kpi_realisasi r WHERE r.setup_id = s.id) AS punya_nilai
  FROM ohrm_kpi_setup s
  JOIN ohrm_kpi_setup_period_delete pd
    ON pd.setup_id = s.id
   AND s.tahun IS NOT NULL
   AND pd.periode LIKE CONCAT(s.tahun, '-%')
 WHERE s.aktif = 1
 GROUP BY s.id, s.divisi, s.cabang, s.indikator, s.tahun
HAVING COUNT(DISTINCT pd.periode) >= 12;

SELECT setup_id, divisi, cabang, indikator, tahun, bulan_hidden, punya_nilai
  FROM zz_ghost_kpi_purge_20261215
 ORDER BY punya_nilai DESC, tahun, divisi, indikator;

SELECT COUNT(*) AS total_dihapus,
       SUM(punya_nilai) AS total_nilai_ikut_terhapus
  FROM zz_ghost_kpi_purge_20261215;

-- ---------------------------------------------------------------------------
-- 1) BACKUP (semua kandidat, termasuk yang punya nilai)
-- ---------------------------------------------------------------------------
DROP TABLE IF EXISTS bak_kpi_setup_ghostpurge_20261215;
CREATE TABLE bak_kpi_setup_ghostpurge_20261215 AS
SELECT s.* FROM ohrm_kpi_setup s JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = s.id;

DROP TABLE IF EXISTS bak_kpi_period_delete_ghostpurge_20261215;
CREATE TABLE bak_kpi_period_delete_ghostpurge_20261215 AS
SELECT pd.* FROM ohrm_kpi_setup_period_delete pd JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = pd.setup_id;

DROP TABLE IF EXISTS bak_kpi_realisasi_ghostpurge_20261215;
CREATE TABLE bak_kpi_realisasi_ghostpurge_20261215 AS
SELECT r.* FROM ohrm_kpi_realisasi r JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = r.setup_id;

DROP TABLE IF EXISTS bak_kpi_realisasi_history_ghostpurge_20261215;
CREATE TABLE bak_kpi_realisasi_history_ghostpurge_20261215 AS
SELECT h.* FROM ohrm_kpi_realisasi_history h JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = h.setup_id;

DROP TABLE IF EXISTS bak_kpi_approval_log_ghostpurge_20261215;
CREATE TABLE bak_kpi_approval_log_ghostpurge_20261215 AS
SELECT al.* FROM ohrm_kpi_approval_log al JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = al.setup_id;

DROP TABLE IF EXISTS bak_kpi_setup_edit_request_ghostpurge_20261215;
CREATE TABLE bak_kpi_setup_edit_request_ghostpurge_20261215 AS
SELECT er.* FROM ohrm_kpi_setup_edit_request er JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = er.setup_id;

SELECT 'setup'               AS tabel, COUNT(*) AS baris FROM bak_kpi_setup_ghostpurge_20261215
UNION ALL SELECT 'period_delete',      COUNT(*) FROM bak_kpi_period_delete_ghostpurge_20261215
UNION ALL SELECT 'realisasi',          COUNT(*) FROM bak_kpi_realisasi_ghostpurge_20261215
UNION ALL SELECT 'realisasi_history',  COUNT(*) FROM bak_kpi_realisasi_history_ghostpurge_20261215
UNION ALL SELECT 'approval_log',       COUNT(*) FROM bak_kpi_approval_log_ghostpurge_20261215
UNION ALL SELECT 'edit_request',       COUNT(*) FROM bak_kpi_setup_edit_request_ghostpurge_20261215;

-- ---------------------------------------------------------------------------
-- 2) HAPUS (anak dulu, definisi terakhir) — satu transaksi
-- ---------------------------------------------------------------------------
START TRANSACTION;

DELETE pd FROM ohrm_kpi_setup_period_delete pd
  JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = pd.setup_id;

DELETE r FROM ohrm_kpi_realisasi r
  JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = r.setup_id;

DELETE h FROM ohrm_kpi_realisasi_history h
  JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = h.setup_id;

DELETE al FROM ohrm_kpi_approval_log al
  JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = al.setup_id;

DELETE er FROM ohrm_kpi_setup_edit_request er
  JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = er.setup_id;

DELETE s FROM ohrm_kpi_setup s
  JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = s.id;

COMMIT;

-- ---------------------------------------------------------------------------
-- 3) VERIFIKASI — semua harus 0
-- ---------------------------------------------------------------------------
SELECT
  (SELECT COUNT(*) FROM ohrm_kpi_setup s
     JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = s.id) AS sisa_setup,
  (SELECT COUNT(*) FROM ohrm_kpi_realisasi r
     JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = r.setup_id) AS sisa_realisasi,
  (SELECT COUNT(*) FROM ohrm_kpi_setup_period_delete pd
     JOIN zz_ghost_kpi_purge_20261215 g ON g.setup_id = pd.setup_id) AS sisa_period_delete;

SELECT COUNT(*) AS penanda_yatim
  FROM ohrm_kpi_setup_period_delete pd
  LEFT JOIN ohrm_kpi_setup s ON s.id = pd.setup_id
 WHERE s.id IS NULL;

SELECT COUNT(*) AS total_setup_aktif FROM ohrm_kpi_setup WHERE aktif = 1;

-- ---------------------------------------------------------------------------
-- 4) Bersihkan tabel kerja (opsional)
-- ---------------------------------------------------------------------------
-- DROP TABLE IF EXISTS zz_ghost_kpi_purge_20261215;
