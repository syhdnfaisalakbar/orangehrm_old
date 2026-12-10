<?php
/**
 * _kpi_periode_helper.php — helper target/bobot PER BULAN (snapshot).
 *
 * Target/bobot disimpan di ohrm_kpi_setup = satu nilai untuk semua bulan.
 * Supaya perubahan bisa dibatasi ke satu bulan, nilai khusus bulan itu ditulis
 * sebagai snapshot di ohrm_kpi_realisasi.bobot_snap / target_snap pada baris
 * (setup_id, periode, cabang) — frontend membaca `bobot_fix`/`target_fix` lebih
 * dulu (bobotOfMonth/targetOfMonth).
 *
 * Satu indikator bisa punya BEBERAPA setup yang berlaku di bulan yang sama
 * (setup periode tertentu + setup umum). Karena itu penulisan snapshot harus
 * mengenai SEMUA setup indikator tersebut, kalau tidak angkanya tidak terlihat
 * di tabel (baris yang dipakai bisa setup lain).
 *
 * Dipakai oleh:
 *   - save_kpi_periode_override.php  (admin ubah langsung)
 *   - save_setup_edit_request.php    (validasi total bobot pengajuan ESS)
 *   - update_setup_edit_request.php  (approve pengajuan ESS/BOD)
 */

if (!function_exists('kpiPeriodeSetupRows')) {
    /**
     * Setup yang BERLAKU pada satu bulan untuk (divisi, cabang):
     *  - setup periode NULL dan tidak dihapus untuk 12 bulan tahun itu
     *  - setup periode = bulan itu dan tidak dihapus untuk bulan itu
     * Menyertakan bobot_snap kalau sudah ada (snapshot menang atas bobot setup).
     *
     * @return array<int,array{id:int,indikator:string,bobot:int,bobot_snap:mixed}>
     */
    function kpiPeriodeSetupRows(PDO $pdo, string $divisi, string $cabang, string $periode): array
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $periode, $m)) {
            return [];
        }
        $tahun = (int)$m[1];
        $sql = "SELECT s.id, TRIM(s.indikator) AS indikator, s.bobot,
                       r.bobot_snap
                  FROM ohrm_kpi_setup s
                  LEFT JOIN ohrm_kpi_realisasi r
                         ON r.setup_id = s.id AND r.periode = :per
                        AND COALESCE(r.cabang, '') = :cab
                 WHERE s.divisi = :div AND COALESCE(s.cabang, '') = :cab2 AND s.aktif = 1
                   AND (s.tahun IS NULL OR s.tahun = 0 OR s.tahun = :thn)
                   AND (
                        (s.periode IS NULL
                         AND (SELECT COUNT(*) FROM ohrm_kpi_setup_period_delete pd3
                              WHERE pd3.setup_id = s.id AND pd3.periode LIKE CONCAT(:thn2, '-%')) < 12)
                        OR
                        (s.periode = :per2
                         AND NOT EXISTS (SELECT 1 FROM ohrm_kpi_setup_period_delete pd2
                                         WHERE pd2.setup_id = s.id AND pd2.periode = s.periode))
                   )";
        $st = $pdo->prepare($sql);
        $st->execute([
            ':per'  => $periode,
            ':cab'  => $cabang,
            ':div'  => $divisi,
            ':cab2' => $cabang,
            ':thn'  => $tahun,
            ':thn2' => (string)$tahun,
            ':per2' => $periode,
        ]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = [
                'id'        => (int)$r['id'],
                'indikator' => (string)$r['indikator'],
                'bobot'     => (float)$r['bobot'],
                'bobot_snap' => $r['bobot_snap'] === null ? null : (float)$r['bobot_snap'],
            ];
        }
        return $out;
    }
}

if (!function_exists('kpiPeriodeTotalBobot')) {
    /**
     * Total bobot pada satu bulan (divisi + cabang), dihitung UNIK per nama
     * indikator supaya setup duplikat tidak dihitung dua kali.
     *
     * @param string|null $excludeIndikator nama indikator yang akan diganti nilainya
     * @param float|null  $bobotBaru        nilai baru untuk indikator tsb
     */
    function kpiPeriodeTotalBobot(
        PDO $pdo,
        string $divisi,
        string $cabang,
        string $periode,
        ?string $excludeIndikator = null,
        ?float $bobotBaru = null
    ): float {
        $rows = kpiPeriodeSetupRows($pdo, $divisi, $cabang, $periode);
        $perIndikator = [];
        foreach ($rows as $r) {
            $nama = strtolower(trim($r['indikator']));
            if (!isset($perIndikator[$nama])) {
                $perIndikator[$nama] = ['snap' => null, 'setup' => null];
            }
            if ($r['bobot_snap'] !== null) {
                $perIndikator[$nama]['snap'] = $r['bobot_snap'];
            }
            if ($perIndikator[$nama]['setup'] === null) {
                $perIndikator[$nama]['setup'] = $r['bobot'];
            }
        }
        $excl = $excludeIndikator === null ? null : strtolower(trim($excludeIndikator));
        $total = 0.0;
        foreach ($perIndikator as $nama => $info) {
            if ($excl !== null && $nama === $excl) {
                continue;
            }
            $total += $info['snap'] !== null ? (float)$info['snap'] : (float)$info['setup'];
        }
        if ($excl !== null && $bobotBaru !== null) {
            $total += $bobotBaru;
        }
        return round($total, 2);
    }
}

if (!function_exists('kpiPeriodeApply')) {
    /**
     * Tulis snapshot target/bobot untuk SATU indikator pada SATU bulan, ke semua
     * setup indikator itu yang berlaku di bulan tersebut.
     *
     * @return array<int,int> daftar setup_id yang ditulis
     */
    function kpiPeriodeApply(PDO $pdo, int $setupId, string $periode, ?float $target, ?float $bobot): array
    {
        $st = $pdo->prepare('SELECT id, divisi, cabang, indikator FROM ohrm_kpi_setup WHERE id = ? AND aktif = 1');
        $st->execute([$setupId]);
        $setup = $st->fetch(PDO::FETCH_ASSOC);
        if (!$setup) {
            return [];
        }
        $divisi    = (string)$setup['divisi'];
        $cabang    = $setup['cabang'] === null ? '' : (string)$setup['cabang'];
        $indikator = (string)$setup['indikator'];

        $ids = [];
        foreach (kpiPeriodeSetupRows($pdo, $divisi, $cabang, $periode) as $r) {
            if (strcasecmp(trim($r['indikator']), trim($indikator)) === 0) {
                $ids[] = $r['id'];
            }
        }
        if (!$ids) {
            $ids = [$setupId];
        }

        $up = $pdo->prepare(
            "INSERT INTO ohrm_kpi_realisasi
                    (setup_id, divisi, cabang, periode, bobot_snap, target_snap, updated_at)
             VALUES (:sid, :div, :cab, :per, :bobot, :target, NOW())
             ON DUPLICATE KEY UPDATE
                bobot_snap  = VALUES(bobot_snap),
                target_snap = VALUES(target_snap),
                updated_at  = NOW()"
        );
        foreach (array_unique($ids) as $sid) {
            $up->execute([
                ':sid'    => (int)$sid,
                ':div'    => $divisi,
                ':cab'    => $cabang,
                ':per'    => $periode,
                ':bobot'  => $bobot,
                ':target' => $target,
            ]);
        }
        return array_values(array_unique($ids));
    }
}
