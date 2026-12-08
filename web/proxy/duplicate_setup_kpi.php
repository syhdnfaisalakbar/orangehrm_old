<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_scope.php';
/**
 * duplicate_setup_kpi.php
 *
 * POST /proxy/duplicate_setup_kpi.php
 * Body: { emp, setup_ids: [int,...], divisi, cabang, tahun }
 *
 * Permintaan Pak (2026-12-08): tombol Duplicate di halaman Input Realisasi KPI
 * untuk menyalin definisi indikator yang dicentang ke Divisi/Cabang/Year lain.
 * Tujuan utamanya: indikator yang sama dipakai di cabang berbeda (mis. Sales).
 *
 * Yang disalin: indikator, pengukuran, rumus, target, satuan, bobot, schedule,
 * periode, lower_better. Yang DIGANTI: divisi, cabang, tahun sesuai pilihan.
 * Realisasi tidak ikut disalin (indikator baru mulai dari kosong).
 *
 * Scoping: admin (role 1 / full scope) boleh ke divisi mana pun; non-admin hanya
 * bila divisi ASAL dan divisi TUJUAN ada di mapping-nya (ohrm_kpi_division_member).
 *
 * Anti-duplikat: kalau di divisi+cabang+tahun+periode tujuan sudah ada indikator
 * dengan nama sama (aktif), baris itu DILEWATI dan dilaporkan, bukan dibuat dua kali.
 */
header('Content-Type: application/json');

$host = PROXY_DB_HOST; $dbname = PROXY_DB_NAME; $user = PROXY_DB_USER; $pass = PROXY_DB_PASS;
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Koneksi Database Gagal: ' . $e->getMessage()]);
    exit;
}

$raw = file_get_contents('php://input');
$d = json_decode($raw, true);
if (!is_array($d)) {
    echo json_encode(['status' => 'error', 'message' => 'Payload tidak valid']);
    exit;
}

$emp      = (int)($d['emp'] ?? 0);
$divisi   = trim((string)($d['divisi'] ?? ''));
$cabang   = trim((string)($d['cabang'] ?? ''));
$tahun    = isset($d['tahun']) && $d['tahun'] !== '' ? (int)$d['tahun'] : 0;
$setupIds = [];
foreach ((array)($d['setup_ids'] ?? []) as $sid) {
    $sid = (int)$sid;
    if ($sid > 0) $setupIds[] = $sid;
}
$setupIds = array_values(array_unique($setupIds));

if ($divisi === '') {
    echo json_encode(['status' => 'error', 'message' => 'Divisi tujuan wajib dipilih.']);
    exit;
}
if ($cabang === '') {
    echo json_encode(['status' => 'error', 'message' => 'Cabang tujuan wajib dipilih.']);
    exit;
}
if ($tahun < 2000 || $tahun > 2100) {
    echo json_encode(['status' => 'error', 'message' => 'Year tujuan tidak valid (2000-2100).']);
    exit;
}
if (empty($setupIds)) {
    echo json_encode(['status' => 'error', 'message' => 'Tidak ada indikator yang dipilih.']);
    exit;
}

try {
    // ---- scoping ---------------------------------------------------------
    $isAdmin = $emp > 0 ? kpiIsFullScope($pdo, $emp) : false;
    $memberDivisi = [];
    if (!$isAdmin) {
        $st = $pdo->prepare("SELECT DISTINCT divisi FROM ohrm_kpi_division_member WHERE emp_number = ?");
        $st->execute([$emp]);
        $memberDivisi = $st->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array($divisi, $memberDivisi, true)) {
            echo json_encode(['status' => 'error', 'message' => 'Anda tidak berhak menduplikat indikator ke divisi: ' . $divisi]);
            exit;
        }
    }

    // Kolom tahun mungkin belum ada di server yang belum dimigrasi.
    $hasTahun = false;
    try {
        $hasTahun = (bool)$pdo->query("SHOW COLUMNS FROM ohrm_kpi_setup LIKE 'tahun'")->fetchAll();
    } catch (Exception $e) {
        $hasTahun = false;
    }
    if (!$hasTahun) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Kolom Year belum ada di database server. Jalankan deploy/migrasi_kpi_tahun.sql dulu.',
        ]);
        exit;
    }

    $selSrc = $pdo->prepare(
        "SELECT id, divisi, cabang, periode, indikator, pengukuran, rumus, target, satuan,
                bobot, schedule, lower_better
         FROM ohrm_kpi_setup WHERE id = ? AND aktif = 1"
    );
    $cekDup = $pdo->prepare(
        "SELECT id FROM ohrm_kpi_setup
         WHERE divisi = ? AND COALESCE(cabang, '') = COALESCE(?, '')
               AND tahun = ? AND COALESCE(periode, '') = COALESCE(?, '')
               AND TRIM(LOWER(indikator)) = TRIM(LOWER(?)) AND aktif = 1
         LIMIT 1"
    );
    $ins = $pdo->prepare(
        "INSERT INTO ohrm_kpi_setup
            (divisi, cabang, periode, tahun, indikator, pengukuran, rumus, target, satuan,
             bobot, schedule, lower_better, aktif, updated_at)
         VALUES
            (:divisi, :cabang, :periode, :tahun, :indikator, :pengukuran, :rumus, :target, :satuan,
             :bobot, :schedule, :lower, 1, NOW())"
    );

    $created = [];
    $skipped = [];
    $pdo->beginTransaction();
    foreach ($setupIds as $sid) {
        $selSrc->execute([$sid]);
        $src = $selSrc->fetch(PDO::FETCH_ASSOC);
        if (!$src) {
            $skipped[] = ['setup_id' => $sid, 'indikator' => '#' . $sid, 'reason' => 'indikator tidak ditemukan / tidak aktif'];
            continue;
        }
        if (!$isAdmin && !in_array($src['divisi'], $memberDivisi, true)) {
            $skipped[] = ['setup_id' => $sid, 'indikator' => $src['indikator'], 'reason' => 'divisi asal bukan wewenang Anda'];
            continue;
        }
        // Sudah ada indikator dengan nama sama di target?
        $cekDup->execute([$divisi, $cabang, $tahun, $src['periode'], $src['indikator']]);
        if ($cekDup->fetchColumn()) {
            $skipped[] = [
                'setup_id' => $sid,
                'indikator' => $src['indikator'],
                'reason' => 'sudah ada di ' . $divisi . ' / ' . $cabang . ' / ' . $tahun,
            ];
            continue;
        }
        $ins->execute([
            ':divisi'     => $divisi,
            ':cabang'     => $cabang,
            ':periode'    => $src['periode'],
            ':tahun'      => $tahun,
            ':indikator'  => $src['indikator'],
            ':pengukuran' => $src['pengukuran'],
            ':rumus'      => $src['rumus'],
            ':target'     => $src['target'],
            ':satuan'     => $src['satuan'],
            ':bobot'      => $src['bobot'],
            ':schedule'   => $src['schedule'],
            ':lower'      => (int)$src['lower_better'],
        ]);
        $created[] = ['setup_id' => (int)$pdo->lastInsertId(), 'indikator' => $src['indikator'], 'source_id' => $sid];
    }
    $pdo->commit();

    // Total bobot di divisi+cabang+tahun tujuan (utk peringatan > 100%).
    $bobotTotal = 0.0;
    try {
        $st = $pdo->prepare(
            "SELECT COALESCE(SUM(bobot), 0) FROM ohrm_kpi_setup
             WHERE divisi = ? AND COALESCE(cabang, '') = COALESCE(?, '') AND tahun = ? AND aktif = 1"
        );
        $st->execute([$divisi, $cabang, $tahun]);
        $bobotTotal = (float)$st->fetchColumn();
    } catch (Exception $e) {
        $bobotTotal = 0.0;
    }

    echo json_encode([
        'status' => 'success',
        'message' => count($created) . ' indikator diduplikat ke ' . $divisi . ' / ' . $cabang . ' / ' . $tahun . '.',
        'data' => [
            'created'     => $created,
            'skipped'     => $skipped,
            'divisi'      => $divisi,
            'cabang'      => $cabang,
            'tahun'       => $tahun,
            'bobot_total' => round($bobotTotal, 2),
        ],
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status' => 'error', 'message' => 'Gagal menduplikat indikator: ' . $e->getMessage()]);
}
