<?php
/**
 * save_kpi_periode_override.php
 *
 * POST /proxy/save_kpi_periode_override.php  Body (JSON):
 *   { "emp": 1, "setup_id": 39, "divisi": "After Sales", "cabang": "",
 *     "periode": "2026-10", "target": 95, "bobot": 20 }
 *
 * Menyimpan Target/Bobot KHUSUS SATU BULAN untuk satu indikator (permintaan
 * Pak 2026-12-10). Nilai ditulis ke `ohrm_kpi_realisasi.bobot_snap/target_snap`
 * pada baris (setup_id, periode, cabang) — mekanisme snapshot yang dipakai
 * frontend: `bobotOfMonth()`/`targetOfMonth()` membaca `bobot_fix`/`target_fix`
 * lebih dulu, sehingga KPI Ach bulan LAIN tidak ikut berubah.
 *
 * Satu indikator bisa punya BEBERAPA setup yang berlaku di bulan yang sama
 * (setup periode tertentu + setup umum). Supaya hasilnya konsisten di layar,
 * snapshot ditulis untuk SEMUA setup indikator itu yang berlaku di bulan tsb.
 *
 * Admin/full-scope saja. Bulan wajib termasuk jadwal (schedule) indikator.
 * Total bobot divisi+cabang pada bulan itu tidak boleh melebihi 100%
 * (dihitung unik per NAMA indikator, karena setup duplikat tidak menambah bobot).
 */
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_scope.php';

header('Content-Type: application/json');

try {
    $pdo = new PDO(
        'mysql:host=' . PROXY_DB_HOST . ';dbname=' . PROXY_DB_NAME . ';charset=utf8',
        PROXY_DB_USER,
        PROXY_DB_PASS
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Koneksi Database Gagal: ' . $e->getMessage()]);
    exit;
}

$d = json_decode(file_get_contents('php://input'), true);
if (!is_array($d)) {
    echo json_encode(['status' => 'error', 'message' => 'Format data salah.']);
    exit;
}

$emp     = isset($d['emp']) ? (int)$d['emp'] : 0;
$setupId = isset($d['setup_id']) ? (int)$d['setup_id'] : 0;
$periode = trim((string)($d['periode'] ?? ''));
$target  = isset($d['target']) && $d['target'] !== '' ? (float)$d['target'] : null;
$bobot   = isset($d['bobot']) && $d['bobot'] !== '' ? (float)$d['bobot'] : null;

if ($setupId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Indikator tidak valid.']);
    exit;
}
if (!preg_match('/^(\d{4})-(\d{2})$/', $periode, $mP)) {
    echo json_encode(['status' => 'error', 'message' => 'Bulan (periode) wajib dipilih (YYYY-MM).']);
    exit;
}
if ($target === null || $target <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Target wajib diisi dan > 0.']);
    exit;
}
if ($bobot === null || $bobot < 0 || $bobot > 100) {
    echo json_encode(['status' => 'error', 'message' => 'Bobot wajib diisi (0–100).']);
    exit;
}
if (!kpiIsFullScope($pdo, $emp)) {
    echo json_encode(['status' => 'error', 'message' => 'Hanya Admin yang dapat mengubah target/bobot per bulan.']);
    exit;
}

$BULAN_ID = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

try {
    $st = $pdo->prepare('SELECT id, divisi, cabang, indikator, schedule, tahun FROM ohrm_kpi_setup WHERE id = ? AND aktif = 1');
    $st->execute([$setupId]);
    $setup = $st->fetch(PDO::FETCH_ASSOC);
    if (!$setup) {
        echo json_encode(['status' => 'error', 'message' => 'Indikator tidak ditemukan / tidak aktif.']);
        exit;
    }

    $divisi    = (string)$setup['divisi'];
    $cabang    = $setup['cabang'] === null ? '' : (string)$setup['cabang'];
    $indikator = trim((string)$setup['indikator']);
    $tahun     = (int)$mP[1];
    $bulan     = (int)$mP[2];

    if ($setup['tahun'] !== null && (int)$setup['tahun'] !== 0 && (int)$setup['tahun'] !== $tahun) {
        echo json_encode(['status' => 'error', 'message' => 'Indikator ini hanya berlaku untuk tahun ' . (int)$setup['tahun'] . '.']);
        exit;
    }

    // --- Bulan yang diperbolehkan menurut Schedule indikator ---
    $sched = strtolower(trim((string)$setup['schedule']));
    if (strpos($sched, 'semester') !== false) {
        $bulanBoleh = [6, 12];
    } elseif (strpos($sched, 'triwulan') !== false || strpos($sched, 'quarter') !== false) {
        $bulanBoleh = [3, 6, 9, 12];
    } elseif (strpos($sched, 'annual') !== false || strpos($sched, 'yearly') !== false) {
        $bulanBoleh = [12];
    } else {
        $bulanBoleh = range(1, 12);
    }
    if (!in_array($bulan, $bulanBoleh, true)) {
        $nama = array_map(function ($b) use ($BULAN_ID) { return $BULAN_ID[$b]; }, $bulanBoleh);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Bulan ' . $BULAN_ID[$bulan] . ' di luar jadwal indikator (' . $setup['schedule'] . ': ' . implode(', ', $nama) . ').',
        ]);
        exit;
    }

    /**
     * Setup yang BERLAKU pada bulan itu untuk satu (divisi, cabang):
     *  - setup periode NULL dan tidak dihapus untuk 12 bulan tahun itu
     *  - setup periode = bulan itu dan tidak dihapus untuk bulan itu
     * Bobot efektif = snapshot bulan itu kalau ada, kalau tidak bobot setup.
     */
    $sqlAktif = "SELECT s.id, TRIM(s.indikator) AS ind, s.tahun, s.periode,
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
    $st = $pdo->prepare($sqlAktif);
    $st->execute([
        ':per'  => $periode,
        ':cab'  => $cabang,
        ':div'  => $divisi,
        ':cab2' => $cabang,
        ':thn'  => $tahun,
        ':thn2' => (string)$tahun,
        ':per2' => $periode,
    ]);
    $rowsAktif = $st->fetchAll(PDO::FETCH_ASSOC);

    // Bobot per NAMA indikator (setup duplikat dihitung sekali). Snapshot
    // (kalau ada) menang atas bobot setup.
    $perIndikator = [];
    $idTarget = [];
    foreach ($rowsAktif as $r) {
        $nama = strtolower(trim((string)$r['ind']));
        if (!isset($perIndikator[$nama])) {
            $perIndikator[$nama] = ['bobot' => null, 'bobot_setup' => null, 'id' => []];
        }
        if ($r['bobot_snap'] !== null) {
            $perIndikator[$nama]['bobot'] = (float)$r['bobot_snap'];
        }
        $perIndikator[$nama]['id'][] = (int)$r['id'];
        if (strtolower(trim((string)$setup['indikator'])) === $nama) {
            $idTarget[] = (int)$r['id'];
        }
    }
    // Lengkapi yang belum punya snapshot dengan bobot setup (butuh query bobot).
    $st = $pdo->prepare('SELECT TRIM(indikator) AS ind, bobot, tahun, periode FROM ohrm_kpi_setup
                         WHERE divisi = ? AND COALESCE(cabang, \'\') = ? AND aktif = 1
                           AND (tahun IS NULL OR tahun = 0 OR tahun = ?)');
    $st->execute([$divisi, $cabang, $tahun]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $nama = strtolower(trim((string)$r['ind']));
        if (!isset($perIndikator[$nama])) continue;
        if ($perIndikator[$nama]['bobot'] === null) {
            $perIndikator[$nama]['bobot'] = (float)$r['bobot'];
        }
    }

    $total = 0.0;
    $namaTarget = strtolower($indikator);
    foreach ($perIndikator as $nama => $info) {
        if ($nama === $namaTarget) continue;
        $total += (float)$info['bobot'];
    }
    $totalBaru = round($total + $bobot, 2);
    if ($totalBaru > 100.01) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Total bobot ' . $divisi . ' / ' . ($cabang === '' ? 'HO' : $cabang) . ' pada ' . $BULAN_ID[$bulan] . ' ' . $tahun . ' menjadi ' . $totalBaru . '% (maksimal 100%).',
        ]);
        exit;
    }

    // Tulis snapshot untuk SEMUA setup indikator ini yang berlaku di bulan itu.
    if (!$idTarget) $idTarget = [$setupId];
    $up = $pdo->prepare("INSERT INTO ohrm_kpi_realisasi
                            (setup_id, divisi, cabang, periode, bobot_snap, target_snap, updated_at)
                         VALUES (:sid, :div, :cab, :per, :bobot, :target, NOW())
                         ON DUPLICATE KEY UPDATE
                            bobot_snap = VALUES(bobot_snap),
                            target_snap = VALUES(target_snap),
                            updated_at = NOW()");
    foreach (array_unique($idTarget) as $sid) {
        $up->execute([
            ':sid'    => $sid,
            ':div'    => $divisi,
            ':cab'    => $cabang,
            ':per'    => $periode,
            ':bobot'  => $bobot,
            ':target' => $target,
        ]);
    }

    echo json_encode([
        'status'      => 'success',
        'message'     => 'Target ' . $target . ' / Bobot ' . $bobot . '% untuk ' . $BULAN_ID[$bulan] . ' ' . $tahun . ' tersimpan. Bulan lain tidak berubah.',
        'periode'     => $periode,
        'target'      => $target,
        'bobot'       => $bobot,
        'setup_ids'   => array_values(array_unique($idTarget)),
        'bobot_total' => $totalBaru,
    ]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan: ' . $e->getMessage()]);
}
