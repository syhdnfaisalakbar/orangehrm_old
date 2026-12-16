<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_periode_helper.php';
/**
 * save_setup_edit_request.php
 *
 * POST JSON: { emp, setup_id, target, bobot, schedule }
 *
 * Membuat PENG AJUAN EDIT definisi indikator (target/bobot/schedule) berstatus
 * 'Waiting' (dulu 'Waiting') — TIDAK mengubah ohrm_kpi_setup langsung. Dipakai user non-admin
 * dari modal Edit di halaman Input Realisasi KPI. Admin mengedit langsung lewat
 * save_setup_kpi.php (tanpa request). Setelah request disetujui (menu Approval
 * tab "Edit Definisi"), baru ohrm_kpi_setup di-UPDATE nilainya.
 *
 * Scoping: non-admin hanya boleh mengajukan utk divisi mapping-nya.
 * Pencegahan duplikat: SATU setup hanya boleh punya 1 request 'Waiting'.
 */
header('Content-Type: application/json');

$host = PROXY_DB_HOST; $dbname = PROXY_DB_NAME; $user = PROXY_DB_USER; $pass = PROXY_DB_PASS;
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['status'=>'error','message'=>'Koneksi Database Gagal: '.$e->getMessage()]); exit;
}

$raw = file_get_contents('php://input');
$d = json_decode($raw, true);
if (!is_array($d)) {
    echo json_encode(['status'=>'error','message'=>'Format data salah.']); exit;
}

$emp      = isset($d['emp']) ? (int)$d['emp'] : 0;
$setupId  = isset($d['setup_id']) ? (int)$d['setup_id'] : 0;
$target   = isset($d['target']) && $d['target'] !== '' ? (float)$d['target'] : null;
$bobot    = isset($d['bobot'])  && $d['bobot']  !== '' ? (float)$d['bobot']  : null;
$schedule = trim((string)($d['schedule'] ?? 'Monthly'));
$periode  = trim((string)($d['periode'] ?? ''));
$cabangIn = isset($d['cabang']) ? trim((string)$d['cabang']) : '';

if ($setupId <= 0) {
    echo json_encode(['status'=>'error','message'=>'Indikator tidak valid.']); exit;
}
if ($target === null || $target <= 0) {
    echo json_encode(['status'=>'error','message'=>'Target wajib diisi dan > 0.']); exit;
}
if ($bobot === null || $bobot < 0 || $bobot > 100) {
    echo json_encode(['status'=>'error','message'=>'Bobot wajib diisi (0–100).']); exit;
}
// Pengajuan PER BULAN (permintaan Pak 2026-12-10): bulan wajib dipilih dan
// harus termasuk jadwal indikator.
if (!preg_match('/^(\d{4})-(\d{2})$/', $periode, $mPer)) {
    echo json_encode(['status'=>'error','message'=>'Year dan Bulan wajib dipilih.']); exit;
}
$bulanPer = (int)$mPer[2];

try {
    // Role + scope divisi (multi-divisi: empat user boleh punya beberapa divisi)
    $isAdmin = false;
    $memberDivisi = [];
    if ($emp > 0) {
        $st = $pdo->prepare("SELECT user_role_id FROM ohrm_user WHERE emp_number = ? AND deleted = 0 LIMIT 1");
        $st->execute([$emp]);
        $isAdmin = ((int)$st->fetchColumn() === 1);
        if (!$isAdmin) {
            $st = $pdo->prepare("SELECT DISTINCT divisi FROM ohrm_kpi_division_member WHERE emp_number = ?");
            $st->execute([$emp]);
            $memberDivisi = $st->fetchAll(PDO::FETCH_COLUMN);
        }
    }

    // Setup target harus ada & aktif
    $st = $pdo->prepare("SELECT id, divisi, cabang, aktif, indikator, schedule, tahun FROM ohrm_kpi_setup WHERE id = :id");
    $st->execute([':id' => $setupId]);
    $setup = $st->fetch(PDO::FETCH_ASSOC);
    if (!$setup || (int)$setup['aktif'] !== 1) {
        echo json_encode(['status'=>'error','message'=>'Indikator tidak ditemukan untuk divisi tersebut.']); exit;
    }
    if (!$isAdmin && !in_array($setup['divisi'], $memberDivisi, true)) {
        echo json_encode(['status'=>'error','message'=>'Anda tidak berhak mengedit indikator untuk divisi: '.$setup['divisi']]); exit;
    }

    // Bulan harus termasuk jadwal indikator (Bulanan 12, Triwulan 3/6/9/12,
    // Semester 6/12, Annual Desember).
    $sched = strtolower(trim((string)($setup['schedule'] ?? 'bulanan')));
    if (strpos($sched, 'semester') !== false) {
        $bulanBoleh = [6, 12];
    } elseif (strpos($sched, 'triwulan') !== false || strpos($sched, 'quarter') !== false) {
        $bulanBoleh = [3, 6, 9, 12];
    } elseif (strpos($sched, 'annual') !== false || strpos($sched, 'yearly') !== false) {
        $bulanBoleh = [12];
    } else {
        $bulanBoleh = range(1, 12);
    }
    if (!in_array($bulanPer, $bulanBoleh, true)) {
        echo json_encode(['status'=>'error','message'=>'Bulan yang dipilih di luar jadwal indikator ('.($setup['schedule'] ?? '-').').']); exit;
    }
    if ((int)$mPer[1] !== (int)($setup['tahun'] ?? $mPer[1]) && !empty($setup['tahun'])) {
        echo json_encode(['status'=>'error','message'=>'Indikator ini hanya berlaku untuk tahun '.(int)$setup['tahun'].'.']); exit;
    }

    // Total bobot bulan itu (divisi + cabang) tidak boleh melebihi 100%.
    $cabangSetup = $setup['cabang'] === null ? '' : (string)$setup['cabang'];
    $totalBobot = kpiPeriodeTotalBobot(
        $pdo,
        (string)$setup['divisi'],
        $cabangSetup,
        $periode,
        (string)$setup['indikator'],
        (float)$bobot
    );
    if ($totalBobot > 100.01) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Total bobot ' . $setup['divisi'] . ' / ' . ($cabangSetup === '' ? 'HO' : $cabangSetup)
                       . ' pada bulan itu menjadi ' . $totalBobot . '% (maksimal 100%).',
        ]);
        exit;
    }

    // Pencegahan duplikat: 1 indikator + 1 bulan hanya boleh 1 request 'Waiting'
    // (pengajuan lama tanpa periode juga dianggap menahan bulan apa pun).
    $st = $pdo->prepare(
        "SELECT id FROM ohrm_kpi_setup_edit_request
          WHERE setup_id = :sid AND request_status = 'Waiting'
            AND (periode = :per OR periode IS NULL)
          LIMIT 1"
    );
    $st->execute([':sid' => $setupId, ':per' => $periode]);
    if ($st->fetchColumn()) {
        echo json_encode(['status'=>'error','message'=>'Sudah ada pengajuan edit yang menunggu persetujuan untuk indikator ini pada bulan tersebut.']); exit;
    }

    $ins = $pdo->prepare(
        "INSERT INTO ohrm_kpi_setup_edit_request
            (setup_id, divisi, periode, cabang, target, bobot, schedule, request_status, requested_by, requested_at)
         VALUES
            (:sid, :div, :per, :cab, :target, :bobot, :schedule, 'Waiting', :by, NOW())"
    );
    $ins->execute([
        ':sid'      => $setupId,
        ':div'      => $setup['divisi'],
        ':per'      => $periode,
        ':cab'      => $cabangSetup === '' ? null : $cabangSetup,
        ':target'   => $target,
        ':bobot'    => (int)$bobot,
        ':schedule' => $schedule,
        ':by'       => $emp > 0 ? $emp : null,
    ]);
    $rid = (int)$pdo->lastInsertId();

    // ------------------------------------------------------------------
    // Response dikirim DULU (dengan Content-Length supaya browser langsung
    // menganggap body selesai), baru email dikirim. Penyebab lambat: 1 email
    // = 1 koneksi SMTP (~4 detik), dikirim ke 3 admin berurutan ~8-13 detik,
    // dan sebelumnya dikerjakan SEBELUM response.
    // ------------------------------------------------------------------
    $payload = json_encode([
        'status'  => 'success',
        'message' => 'Pengajuan edit diajukan dan menunggu persetujuan.',
        'data'    => ['request_id' => $rid, 'setup_id' => $setupId, 'periode' => $periode],
    ]);
    header('Content-Length: ' . strlen($payload));
    header('Connection: keep-alive');
    echo $payload;

    ignore_user_abort(true);
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    @flush();

    // Email notifikasi DIMATIKAN (permintaan Pak 2026-11-24). Notifikasi ke
    // approver & pengaju sekarang lewat lonceng in-app (NotificationController),
    // jadi tidak perlu koneksi SMTP yang membuat simpan lambat.
    // Untuk mengaktifkan lagi: set KPI_EMAIL_NOTIFY_ENABLED = true di kpi_mailer.php
    // lalu hidupkan blok di bawah ini.
    // Include DULU (file ini yang mendefinisikan KPI_EMAIL_NOTIFY_ENABLED),
    // baru cek saklarnya — kalau tidak, konstanta belum ada dan email terlewat.
    @include_once __DIR__ . '/kpi_mailer.php';
    if (defined('KPI_EMAIL_NOTIFY_ENABLED') && KPI_EMAIL_NOTIFY_ENABLED === true
        && $emp > 0 && function_exists('kpi_notify_edit_request')) {
        try {
            kpi_notify_edit_request($pdo, $emp, $setup, $target, $bobot, $schedule);
        } catch (Throwable $e) {
            // diabaikan
        }
    }
} catch (Exception $e) {
    echo json_encode(['status'=>'error','message'=>'Gagal mengajukan edit: '.$e->getMessage()]);
}