-- ============================================================================
-- Role baru: Admin PMS (permintaan Pak 2026-12-18 — untuk user HRD)
--
-- Hak akses (diatur di kode web/proxy/_kpi_scope.php + frontend):
--   - Dashboard Divisi / Division Detail: lihat SEMUA divisi.
--   - Input Realisasi KPI: lihat SEMUA indikator semua divisi, tetapi input
--     (simpan realisasi / tambah / hapus / submit) HANYA divisi & cabang
--     sesuai mapping ohrm_kpi_division_member (untuk HRD: HRGA & Lgl).
--   - Approval KPI: lihat SEMUA pengajuan (read-only), TIDAK bisa
--     approve/reject.
--   Approve/reject & edit definisi langsung tetap hanya Admin/BOD.
--
-- File ini hanya membuat role + izin screen/menu (idempotent; aman diulang).
-- Mapping divisi user diatur lewat menu Member KPI (Admin) atau tabel
-- ohrm_kpi_division_member.
-- ============================================================================

-- 1. Buat role bila belum ada.
INSERT INTO ohrm_user_role (name, display_name, is_assignable, is_predefined, exclude_ess)
SELECT 'Admin PMS', 'Admin PMS', 1, 0, 0
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM (SELECT * FROM ohrm_user_role) x WHERE x.name = 'Admin PMS'
);

-- 2. Izin screen/menu (dicari lewat action_url + modul, bukan id hardcode).
--    Approval KPI sengaja can_create/can_update/can_delete = 0 (read-only);
--    Input Realisasi KPI can_create/can_update = 1 (input divisi mapping).
INSERT INTO ohrm_user_role_screen
    (user_role_id, screen_id, can_read, can_create, can_update, can_delete)
SELECT r.id, s.id,
       1,
       CASE WHEN s.action_url = 'inputRealisasiKpi' THEN 1 ELSE 0 END,
       CASE WHEN s.action_url = 'inputRealisasiKpi' THEN 1 ELSE 0 END,
       0
FROM ohrm_user_role r
JOIN ohrm_screen s ON (
        (s.action_url IN ('index', 'dashboardDivisi', 'divisionDetail')
         AND s.module_id = (SELECT id FROM ohrm_module WHERE name = 'dashboard' LIMIT 1))
     OR (s.action_url IN ('viewPerformanceModule', 'inputRealisasiKpi', 'approvalKpi')
         AND s.module_id = (SELECT id FROM ohrm_module WHERE name = 'performance' LIMIT 1))
     )
WHERE r.name = 'Admin PMS'
  AND NOT EXISTS (
        SELECT 1 FROM (SELECT * FROM ohrm_user_role_screen) x
        WHERE x.user_role_id = r.id AND x.screen_id = s.id
  );

-- 3. Halaman pertama setelah login: Dashboard Divisi.
INSERT INTO ohrm_home_page (user_role_id, action, priority, enable_class)
SELECT r.id, 'dashboard/dashboardDivisi', 5, NULL
FROM ohrm_user_role r
WHERE r.name = 'Admin PMS'
  AND NOT EXISTS (
        SELECT 1 FROM (SELECT user_role_id FROM ohrm_home_page) x
        WHERE x.user_role_id = r.id
  );

-- 4. Default page modul dashboard -> Dashboard Divisi.
INSERT INTO ohrm_module_default_page (module_id, user_role_id, action, enable_class, priority)
SELECT (SELECT id FROM ohrm_module WHERE name = 'dashboard' LIMIT 1), r.id,
       'dashboard/dashboardDivisi', NULL, 10
FROM ohrm_user_role r
WHERE r.name = 'Admin PMS'
  AND NOT EXISTS (
        SELECT 1 FROM (SELECT * FROM ohrm_module_default_page) x
        WHERE x.module_id = (SELECT id FROM ohrm_module WHERE name = 'dashboard' LIMIT 1)
          AND x.user_role_id = r.id
  );

-- 5. Default page modul performance -> Input Realisasi KPI.
INSERT INTO ohrm_module_default_page (module_id, user_role_id, action, enable_class, priority)
SELECT (SELECT id FROM ohrm_module WHERE name = 'performance' LIMIT 1), r.id,
       'performance/inputRealisasiKpi', NULL, 10
FROM ohrm_user_role r
WHERE r.name = 'Admin PMS'
  AND NOT EXISTS (
        SELECT 1 FROM (SELECT * FROM ohrm_module_default_page) x
        WHERE x.module_id = (SELECT id FROM ohrm_module WHERE name = 'performance' LIMIT 1)
          AND x.user_role_id = r.id
  );

-- 6. Verifikasi (opsional, jalankan manual):
-- SELECT r.id, r.name, r.display_name FROM ohrm_user_role r WHERE r.name = 'Admin PMS';
-- SELECT s.id, s.name, s.action_url, m.name module,
--        urs.can_read, urs.can_create, urs.can_update, urs.can_delete
--   FROM ohrm_user_role_screen urs
--   JOIN ohrm_user_role r ON r.id = urs.user_role_id
--   JOIN ohrm_screen s ON s.id = urs.screen_id
--   JOIN ohrm_module m ON m.id = s.module_id
--  WHERE r.name = 'Admin PMS' ORDER BY m.name, s.id;
