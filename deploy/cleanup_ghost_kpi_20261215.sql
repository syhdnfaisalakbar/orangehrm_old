-- ============================================================================
-- Bersihkan "baris hantu" indikator KPI
--   Baris setup yang masih aktif=1 tapi SELURUH 12 bulan pada tahunnya sudah
--   di-soft-delete (ada di ohrm_kpi_setup_period_delete). Baris seperti ini
--   tidak tampil di tabel Input Realisasi KPI, tapi tetap dihitung sebagai
--   duplikat saat user menambah indikator dengan nama sama.
--
-- Aman & bisa diulang (idempotent):
--   - Hanya menyentuh setup yang tahunnya TIDAK NULL (tahun NULL dipakai semua
--     tahun, tidak boleh dihapus otomatis).
--   - Hanya setup yang 12/12 bulan tahun itu sudah dihapus.
--   - Hanya setup yang TIDAK punya nilai realisasi (punya_nilai = 0).
--     Yang masih punya nilai hanya DITAMPILKAN untuk ditinjau manual.
--   - Semua baris yang akan dihapus disalin dulu ke tabel bak_*.
--
-- Cara pakai:
--   phpMyAdmin: buka database -> tab SQL -> paste SELURUH isi file -> Go.
--   MySQL CLI : mysql -h 127.0.0.1 -u orangehrm -p orangehrm < file_ini
--   (Sebaiknya tetap ambil mysqldump dulu di server.)
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 0) DAFTAR CALON (tidak mengubah data)
-- ---------------------------------------------------------------------------
DROP TABLE IF EXISTS zz_ghost_kpi_20261215;

CREATE TABLE zz_ghost_kpi_20261215 (
  setup_id     INT NOT NULL PRIMARY KEY,
  divisi       VARCHAR(100) NULL,
  cabang       VARCHAR(100) NULL,
  indikator    VARCHAR(255) NULL,
  tahun        INT NULL,
  bulan_hidden INT NOT NULL,
  punya_nilai  INT NOT NULL
) ENGINE=InnoDB;

INSERT INTO zz_ghost_kpi_20261215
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

-- 0a) Tinjau daftar lengkap
SELECT setup_id, divisi, cabang, indikator, tahun, bulan_hidden, punya_nilai
  FROM zz_ghost_kpi_20261215
 ORDER BY punya_nilai DESC, tahun, divisi, indikator;

-- 0b) Jumlah yang AKAN dihapus vs yang DILEWATI (punya nilai, tinjau manual)
SELECT
  (SELECT COUNT(*) FROM zz_ghost_kpi_20261215 WHERE punya_nilai = 0) AS akan_dihapus,
  (SELECT COUNT(*) FROM zz_ghost_kpi_20261215 WHERE punya_nilai > 0) AS dilewati_punya_nilai;

-- 0c) Yang punya nilai (kalau ada, putuskan manual — tidak dihapus oleh script ini)
SELECT setup_id, divisi, cabang, indikator, tahun, punya_nilai
  FROM zz_ghost_kpi_20261215
 WHERE punya_nilai > 0;

-- ---------------------------------------------------------------------------
-- 1) BACKUP baris yang akan dihapus (boleh dibuang setelah yakin)
-- ---------------------------------------------------------------------------
DROP TABLE IF EXISTS bak_kpi_setup_ghost_20261215;
CREATE TABLE bak_kpi_setup_ghost_20261215 AS
SELECT s.* FROM ohrm_kpi_setup s
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = s.id AND g.punya_nilai = 0;

DROP TABLE IF EXISTS bak_kpi_period_delete_ghost_20261215;
CREATE TABLE bak_kpi_period_delete_ghost_20261215 AS
SELECT pd.* FROM ohrm_kpi_setup_period_delete pd
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = pd.setup_id AND g.punya_nilai = 0;

DROP TABLE IF EXISTS bak_kpi_realisasi_ghost_20261215;
CREATE TABLE bak_kpi_realisasi_ghost_20261215 AS
SELECT r.* FROM ohrm_kpi_realisasi r
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = r.setup_id AND g.punya_nilai = 0;

DROP TABLE IF EXISTS bak_kpi_realisasi_history_ghost_20261215;
CREATE TABLE bak_kpi_realisasi_history_ghost_20261215 AS
SELECT h.* FROM ohrm_kpi_realisasi_history h
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = h.setup_id AND g.punya_nilai = 0;

DROP TABLE IF EXISTS bak_kpi_approval_log_ghost_20261215;
CREATE TABLE bak_kpi_approval_log_ghost_20261215 AS
SELECT al.* FROM ohrm_kpi_approval_log al
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = al.setup_id AND g.punya_nilai = 0;

DROP TABLE IF EXISTS bak_kpi_setup_edit_request_ghost_20261215;
CREATE TABLE bak_kpi_setup_edit_request_ghost_20261215 AS
SELECT er.* FROM ohrm_kpi_setup_edit_request er
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = er.setup_id AND g.punya_nilai = 0;

-- 1a) Cek isi backup (jumlah baris per tabel)
SELECT 'setup'            AS tabel, COUNT(*) AS baris FROM bak_kpi_setup_ghost_20261215
UNION ALL SELECT 'period_delete',   COUNT(*) FROM bak_kpi_period_delete_ghost_20261215
UNION ALL SELECT 'realisasi',       COUNT(*) FROM bak_kpi_realisasi_ghost_20261215
UNION ALL SELECT 'realisasi_history', COUNT(*) FROM bak_kpi_realisasi_history_ghost_20261215
UNION ALL SELECT 'approval_log',    COUNT(*) FROM bak_kpi_approval_log_ghost_20261215
UNION ALL SELECT 'edit_request',    COUNT(*) FROM bak_kpi_setup_edit_request_ghost_20261215;

-- ---------------------------------------------------------------------------
-- 2) HAPUS (anak dulu, definisi terakhir) — satu transaksi
-- ---------------------------------------------------------------------------
START TRANSACTION;

DELETE pd FROM ohrm_kpi_setup_period_delete pd
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = pd.setup_id AND g.punya_nilai = 0;

DELETE r FROM ohrm_kpi_realisasi r
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = r.setup_id AND g.punya_nilai = 0;

DELETE h FROM ohrm_kpi_realisasi_history h
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = h.setup_id AND g.punya_nilai = 0;

DELETE al FROM ohrm_kpi_approval_log al
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = al.setup_id AND g.punya_nilai = 0;

DELETE er FROM ohrm_kpi_setup_edit_request er
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = er.setup_id AND g.punya_nilai = 0;

DELETE s FROM ohrm_kpi_setup s
  JOIN zz_ghost_kpi_20261215 g ON g.setup_id = s.id AND g.punya_nilai = 0;

COMMIT;

-- ---------------------------------------------------------------------------
-- 3) VERIFIKASI — semua harus 0
-- ---------------------------------------------------------------------------
SELECT SQL_NO_CACHE
  (SELECT COUNT(*) FROM ohrm_kpi_setup s
     JOIN zz_ghost_kpi_20261215 g ON g.setup_id = s.id AND g.punya_nilai = 0) AS sisa_setup,
  (SELECT COUNT(*) FROM ohrm_kpi_setup_period_delete pd
     JOIN zz_ghost_kpi_20261215 g ON g.setup_id = pd.setup_id AND g.punya_nilai = 0) AS sisa_period_delete;

-- 3a) Pastikan tidak ada penanda yatim (setup-nya sudah tidak ada)
SELECT COUNT(*) AS penanda_yatim
  FROM ohrm_kpi_setup_period_delete pd
  LEFT JOIN ohrm_kpi_setup s ON s.id = pd.setup_id
 WHERE s.id IS NULL;

-- 3b) Total indikator yang tampil di aplikasi (perbandingan sebelum/sesudah)
SELECT COUNT(*) AS total_setup_aktif FROM ohrm_kpi_setup WHERE aktif = 1;

-- ---------------------------------------------------------------------------
-- 4) PEMBERSIHAN TABEL KERJA (opsional, jalankan setelah yakin)
-- ---------------------------------------------------------------------------
-- DROP TABLE IF EXISTS zz_ghost_kpi_20261215;
-- DROP TABLE IF EXISTS bak_kpi_setup_ghost_20261215;
-- DROP TABLE IF EXISTS bak_kpi_period_delete_ghost_20261215;
-- DROP TABLE IF EXISTS bak_kpi_realisasi_ghost_20261215;
-- DROP TABLE IF EXISTS bak_kpi_realisasi_history_ghost_20261215;
-- DROP TABLE IF EXISTS bak_kpi_approval_log_ghost_20261215;
-- DROP TABLE IF EXISTS bak_kpi_setup_edit_request_ghost_20261215;
