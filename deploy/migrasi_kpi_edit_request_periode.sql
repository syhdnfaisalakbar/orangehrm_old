-- migrasi_kpi_edit_request_periode.sql
--
-- Pengajuan edit definisi KPI (target/bobot) oleh ESS sekarang PER BULAN.
-- Tambah kolom periode + cabang pada tabel pengajuan.
--
-- Idempotent: aman dijalankan berulang kali.
-- Dipakai oleh: web/proxy/save_setup_edit_request.php,
--               web/proxy/update_setup_edit_request.php,
--               web/proxy/get_setup_edit_requests.php

ALTER TABLE ohrm_kpi_setup_edit_request
  ADD COLUMN IF NOT EXISTS periode VARCHAR(7) NULL DEFAULT NULL
  AFTER divisi;

ALTER TABLE ohrm_kpi_setup_edit_request
  ADD COLUMN IF NOT EXISTS cabang VARCHAR(100) NULL DEFAULT NULL
  AFTER periode;

-- Cari cepat pengajuan per indikator + bulan + status.
ALTER TABLE ohrm_kpi_setup_edit_request
  ADD INDEX IF NOT EXISTS idx_kpi_edit_req_setup_periode (setup_id, periode, request_status);
