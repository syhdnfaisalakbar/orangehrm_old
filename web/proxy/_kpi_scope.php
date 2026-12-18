<?php
/**
 * _kpi_scope.php — helper scope modul KPI (dashboard divisi, detail, approval).
 *
 * Default: hanya Admin yang melihat SEMUA divisi & boleh approve/reject.
 * Role lain dibatasi oleh mapping `ohrm_kpi_division_member`.
 *
 * BOD (direksi) diikutkan sebagai full-scope supaya bisa:
 *   - melihat dashboard semua divisi + detail,
 *   - approve / reject realisasi KPI dan pengajuan edit definisi.
 *
 * Ubah daftar role tanpa menyentuh tiap endpoint: KPI_FULL_SCOPE_ROLES.
 * Pencocokan memakai NAMA role (bukan id) supaya tahan rename / id berubah.
 */

if (!defined('KPI_FULL_SCOPE_ROLES')) {
    define('KPI_FULL_SCOPE_ROLES', ['Admin', 'BOD']);
}

// Role yang boleh MELIHAT semua divisi (dashboard, Input Realisasi KPI,
// Approval KPI) tetapi TIDAK otomatis boleh approve/reject atau edit semua.
// Admin PMS (permintaan Pak 2026-12-18, untuk user HRD):
//   - dashboard: lihat semua divisi
//   - Input Realisasi KPI: lihat semua indikator semua divisi, tapi input
//     (simpan realisasi / tambah / hapus) tetap dibatasi mapping
//     ohrm_kpi_division_member (untuk HRD: HRGA & Legal)
//   - tab Approval: lihat semua pengajuan, read-only (tanpa approve/reject)
// Approve/reject & edit definisi tetap hanya Admin/BOD (KPI_FULL_SCOPE_ROLES).
if (!defined('KPI_VIEW_ALL_ROLES')) {
    define('KPI_VIEW_ALL_ROLES', ['Admin', 'BOD', 'Admin PMS']);
}

if (!function_exists('kpiCanViewAll')) {
    /**
     * True = boleh melihat data semua divisi (read-only untuk role yang bukan
     * full-scope, seperti Admin PMS).
     */
    function kpiCanViewAll(PDO $pdo, int $empNumber): bool
    {
        $role = kpiUserRoleName($pdo, $empNumber);
        return $role !== '' && in_array($role, KPI_VIEW_ALL_ROLES, true);
    }
}

if (!function_exists('kpiIsAdminPms')) {
    function kpiIsAdminPms(PDO $pdo, int $empNumber): bool
    {
        return strcasecmp(kpiUserRoleName($pdo, $empNumber), 'Admin PMS') === 0;
    }
}

if (!function_exists('kpiUserRoleName')) {
    function kpiUserRoleName(PDO $pdo, int $empNumber): string
    {
        if ($empNumber <= 0) {
            return '';
        }
        $st = $pdo->prepare(
            "SELECT r.name FROM ohrm_user u
               JOIN ohrm_user_role r ON r.id = u.user_role_id
              WHERE u.emp_number = ? AND u.deleted = 0
              LIMIT 1"
        );
        $st->execute([$empNumber]);
        $name = $st->fetchColumn();
        return $name === false ? '' : (string)$name;
    }
}

if (!function_exists('kpiIsFullScope')) {
    /**
     * True = boleh melihat semua divisi / melakukan approval.
     */
    function kpiIsFullScope(PDO $pdo, int $empNumber): bool
    {
        $role = kpiUserRoleName($pdo, $empNumber);
        return $role !== '' && in_array($role, KPI_FULL_SCOPE_ROLES, true);
    }
}

if (!function_exists('kpiApprovalDivisionScope')) {
    /**
     * Scope divisi untuk menu APPROVAL (permintaan Pak 2026-11-24):
     * mapping `ohrm_kpi_division_member` MENANG atas full-scope, jadi user yang
     * punya mapping hanya melihat pengajuan divisinya sendiri walau role-nya
     * Admin/BOD. Admin/BOD tanpa mapping tetap melihat semua divisi.
     *
     * Return: ['divisions' => string[], 'cabang_by_divisi' => array, 'has_mapping' => bool]
     */
    function kpiApprovalDivisionScope(PDO $pdo, int $empNumber): array
    {
        $res = ['divisions' => [], 'cabang_by_divisi' => [], 'has_mapping' => false];
        if ($empNumber <= 0) {
            return $res;
        }
        $st = $pdo->prepare("SELECT divisi, cabang FROM ohrm_kpi_division_member WHERE emp_number = ?");
        $st->execute([$empNumber]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $div = (string)$r['divisi'];
            if ($div === '') {
                continue;
            }
            if (!in_array($div, $res['divisions'], true)) {
                $res['divisions'][] = $div;
            }
            $cab = $r['cabang'] === null ? null : (string)$r['cabang'];
            if ($cab === null || $cab === '') {
                $res['cabang_by_divisi'][$div] = '*';
            } elseif (($res['cabang_by_divisi'][$div] ?? null) !== '*') {
                $res['cabang_by_divisi'][$div][] = $cab;
            }
        }
        $res['has_mapping'] = count($res['divisions']) > 0;
        return $res;
    }
}

if (!function_exists('kpiBobotTampil')) {
    /**
     * Total bobot + nama indikator yang BENAR-BENAR TAMPIL pada satu kombinasi
     * divisi + cabang + tahun (aturan Pak 2026-12-08).
     *
     * Patokannya sama dengan tabel Input Realisasi KPI:
     * - setup periode NULL: tampil sepanjang tahun, kecuali seluruh 12 bulan
     *   tahun itu ditandai hapus di ohrm_kpi_setup_period_delete;
     * - setup periode khusus (YYYY-MM): hanya tampil di bulan itu dan tidak
     *   tampil kalau pasangan (setup, periode) itu ditandai hapus.
     * Setup yang tersembunyi tidak ikut dihitung, supaya angka bobot di UI
     * konsisten antara modal +Add Indikator, modal Duplicate, dan tabel.
     */
    function kpiBobotTampil(PDO $pdo, string $divisi, string $cabang, int $tahun): array
    {
        $kosong = ['total' => 0.0, 'count' => 0, 'indikators' => [], 'tahun_ready' => false];
        try {
            $hasTahun = (bool)$pdo->query("SHOW COLUMNS FROM ohrm_kpi_setup LIKE 'tahun'")->fetchAll();
        } catch (Exception $e) {
            return $kosong;
        }
        if (!$hasTahun) {
            return $kosong;
        }
        $sql = "SELECT s.indikator, s.bobot FROM ohrm_kpi_setup s
                WHERE s.divisi = ? AND COALESCE(s.cabang, '') = COALESCE(?, '')
                  AND s.tahun = ? AND s.aktif = 1
                  AND (
                        (
                            s.periode IS NULL
                            AND (
                                SELECT COUNT(*) FROM ohrm_kpi_setup_period_delete pd
                                WHERE pd.setup_id = s.id AND pd.periode LIKE CONCAT(?, '-%')
                            ) < 12
                        )
                        OR (
                            s.periode IS NOT NULL
                            AND s.periode LIKE CONCAT(?, '-%')
                            AND NOT EXISTS (
                                SELECT 1 FROM ohrm_kpi_setup_period_delete pd2
                                WHERE pd2.setup_id = s.id AND pd2.periode = s.periode
                            )
                        )
                  )";
        $st = $pdo->prepare($sql);
        $st->execute([$divisi, $cabang, $tahun, $tahun, $tahun]);
        $total = 0.0;
        $names = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $total += (float)$r['bobot'];
            $names[] = trim((string)$r['indikator']);
        }
        return [
            'total'       => round($total, 2),
            'count'       => count($names),
            'indikators'  => $names,
            'tahun_ready' => true,
        ];
    }
}
