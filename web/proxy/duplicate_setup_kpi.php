<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_scope.php';

// Pengaman: kalau _kpi_scope.php di server masih versi lama (belum punya
// kpiBobotTampil), hitung dengan cara sederhana supaya endpoint tidak fatal 500.
if (!function_exists('kpiBobotTampil')) {
    function kpiBobotTampil(PDO $pdo, string $divisi, string $cabang, int $tahun): array
    {
        $kosong = ['total' => 0.0, 'count' => 0, 'indikators' => [], 'tahun_ready' => false];
        try {
            $st = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ohrm_kpi_setup' AND COLUMN_NAME = 'tahun'"
            );
            $st->execute();
            if (!(int)$st->fetchColumn()) {
                return $kosong;
            }
            $st = $pdo->prepare(
                "SELECT indikator, bobot FROM ohrm_kpi_setup
                  WHERE divisi = ? AND COALESCE(cabang, '') = COALESCE(?, '') AND tahun = ? AND aktif = 1"
            );
            $st->execute([$divisi, $cabang, $tahun]);
        } catch (Exception $e) {
            return $kosong;
        }
        $total = 0.0;
        $names = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $total += (float)$r['bobot'];
            $names[] = trim((string)$r['indikator']);
        }
        return ['total' => round($total, 2), 'count' => count($names), 'indikators' => $names, 'tahun_ready' => true];
    }
}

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
    // Gagal cepat kalau ada transaksi lain yang mengunci baris (default 50s).
    try { $pdo->exec("SET SESSION innodb_lock_wait_timeout = 8"); } catch (Exception $e) {}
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
// Cabang '' = HO (frontend mengirim '' untuk HO / semua cabang), jadi tidak ditolak.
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
    // Anti-duplikat: hanya menolak kalau indikator bernama sama itu BENAR-BENAR
    // TAMPIL di tahun tujuan. Baris yang seluruh bulannya sudah dihapus
    // (ohrm_kpi_setup_period_delete = 12 bulan) atau yang periodenya sudah
    // dihapus TIDAK dihitung — kalau dihitung, indikator yang sudah dihapus
    // user tidak akan pernah bisa dibuat lagi (kasus Sales / Aceh / 2026).
    $cekDup = $pdo->prepare(
        "SELECT s.id FROM ohrm_kpi_setup s
         WHERE s.divisi = ? AND COALESCE(s.cabang, '') = COALESCE(?, '')
               AND s.tahun = ? AND COALESCE(s.periode, '') = COALESCE(?, '')
               AND TRIM(LOWER(s.indikator)) = TRIM(LOWER(?)) AND s.aktif = 1
               AND NOT (
                     (
                       s.periode IS NULL
                       AND (
                         SELECT COUNT(*) FROM ohrm_kpi_setup_period_delete pd
                         WHERE pd.setup_id = s.id AND pd.periode LIKE CONCAT(?, '-%')
                       ) >= 12
                     )
                     OR (
                       s.periode IS NOT NULL
                       AND EXISTS (
                         SELECT 1 FROM ohrm_kpi_setup_period_delete pd2
                         WHERE pd2.setup_id = s.id AND pd2.periode = s.periode
                       )
                     )
               )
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

    // Total bobot saat ini di kombinasi tujuan (divisi+cabang+tahun).
    // Total bobot yang tampil di kombinasi tujuan (aturan sama dengan
    // get_kpi_bobot.php / modal +Add Indikator).
    $bobotNow = (float)(kpiBobotTampil($pdo, $divisi, $cabang, $tahun)['total'] ?? 0);
    $bobotAdd = 0.0;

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
        $cekDup->execute([$divisi, $cabang, $tahun, $src['periode'], $src['indikator'], $tahun]);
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
        $bobotAdd += (float)$src['bobot'];
        $created[] = ['setup_id' => (int)$pdo->lastInsertId(), 'indikator' => $src['indikator'], 'source_id' => $sid];
    }

    // Aturan Pak (2026-12-08): batas 100% berlaku juga saat Duplicate, per
    // kombinasi divisi+cabang+tahun tujuan. Kalau melewati batas, batalkan semua.
    if ($bobotNow + $bobotAdd > 100.0001) {
        $pdo->rollBack();
        echo json_encode([
            'status'  => 'error',
            'message' => 'Total bobot ' . $divisi . ' / ' . $cabang . ' / ' . $tahun
                . ' akan menjadi ' . round($bobotNow + $bobotAdd, 2) . '% (sudah terpakai '
                . round($bobotNow, 2) . '% + duplikat ' . round($bobotAdd, 2) . '%). '
                . 'Pilih cabang atau year lain.',
        ]);
        exit;
    }
    $pdo->commit();

    // Total bobot di divisi+cabang+tahun tujuan (utk peringatan > 100%).
    // WAJIB memakai kpiBobotTampil() — yaitu indikator yang benar-benar TAMPIL
    // di tahun itu. Kalau memakai SUM(bobot) mentah, baris yang seluruh bulannya
    // sudah dihapus (ohrm_kpi_setup_period_delete) ikut terhitung sehingga
    // angkanya bisa jauh di atas angka di tabel (mis. 130% vs 100%).
    $bobotTotal = (float)(kpiBobotTampil($pdo, $divisi, $cabang, $tahun)['total'] ?? 0);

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
