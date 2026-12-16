<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_scope.php';
require_once __DIR__ . '/_kpi_verifikasi_switch.php';
/**
 * update_approval.php
 *
 * POST /proxy/update_approval.php
 * Body: { emp, id?, ids?, decision: 'approve'|'reject', reason?: string }
 *
 * Approve/Reject satu ATAU banyak baris realisasi KPI sekaligus (bulk). Hanya
 * admin yang boleh approve/reject. Reject WAJIB alasan. Setelah approve ->
 * 'Approved', reject -> 'Rejected'. 'id' (single) atau 'ids' (array) dipakai
 * biar fleksibel — jika keduanya, 'ids' menang.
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
    echo json_encode(['status'=>'error','message'=>'Payload tidak valid']); exit;
}

$emp      = (int)($d['emp'] ?? 0);
$decision = trim((string)($d['decision'] ?? ''));
$reason   = trim((string)($d['reason'] ?? ''));

// Support single 'id' atau array 'ids' (bulk). 'ids' menang jika keduanya.
$ids = [];
if (isset($d['ids']) && is_array($d['ids'])) {
    foreach ($d['ids'] as $v) { $i = (int)$v; if ($i > 0) $ids[] = $i; }
}
if (empty($ids) && isset($d['id'])) {
    $i = (int)$d['id'];
    if ($i > 0) $ids[] = $i;
}
$ids = array_values(array_unique($ids));

// Verifikasi achievement dinonaktifkan sementara (permintaan Pak 2026-12-10).
if (!kpiAchVerifikasiAktif()) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Proses verifikasi achievement sedang dinonaktifkan.',
    ]);
    exit;
}

$out = ['status'=>'error','message'=>'Aksi tidak valid'];
try {
    // Hanya admin yang boleh approve/reject
    $isAdmin = false;
    if ($emp > 0) {
        $isAdmin = kpiIsFullScope($pdo, $emp);
    }
    if (!$isAdmin) {
        $out = ['status'=>'error','message'=>'Anda tidak berhak melakukan approval'];
        echo json_encode($out); exit;
    }

    if (empty($ids) || !in_array($decision, ['approve','reject'], true)) {
        echo json_encode(['status'=>'error','message'=>'Parameter id/ids/decision tidak valid']); exit;
    }
    if ($decision === 'reject' && $reason === '') {
        echo json_encode(['status'=>'error','message'=>'Alasan penolakan wajib diisi']); exit;
    }

    // Pastikan semua baris ada (optional check; lompat baris yang tak ditemukan)
    // Status realisasi memakai istilah Inggris sejak 2026-12-15 (permintaan Pak):
    // Status realisasi: 'Pending' (dulu 'Menunggu'), 'Approved', 'Rejected'.
    $newStatus  = $decision === 'approve' ? 'Approved' : 'Rejected';
    $reasonVal  = $decision === 'reject' ? $reason : null;
    // Reject = buka kunci (permintaan Pak 2026-11-17): `submitted` direset 0
    // supaya baris yang ditolak bisa diperbaiki lalu diajukan ulang. Approve
    // tetap terkunci (submitted = 1). Tanpa ini sel tetap disabled walau sudah
    // ditolak, sehingga nilai tidak bisa dikoreksi.
    $upd = $pdo->prepare("UPDATE ohrm_kpi_realisasi
        SET approval_status = ?, approved_by = ?, approved_at = NOW(),
            reject_reason = ?,
            submitted = IF(? = 'Rejected', 0, submitted)
        WHERE id = ?");
    $n = 0;
    // Kumpulkan (pengaju/input_by + divisi) -> periode[] untuk update kolom
    // status_approval di spreadsheet (Permintaan Pak 2026-12-16).
    $sheetGroups = [];
    $getRow = $pdo->prepare("SELECT setup_id, divisi, periode, realisasi, kpi_ach, input_by FROM ohrm_kpi_realisasi WHERE id = ?");
    $log = $pdo->prepare("INSERT INTO ohrm_kpi_approval_log
        (setup_id, divisi, periode, action, realisasi, kpi_ach, acted_by, acted_at, note)
        VALUES (:setup_id, :divisi, :periode, :action, :realisasi, :kpi_ach, :acted_by, NOW(), :note)");
    foreach ($ids as $id) {
        $getRow->execute([$id]);
        $row = $getRow->fetch(PDO::FETCH_ASSOC);
        $upd->execute([$newStatus, $emp, $reasonVal, $newStatus, $id]);
        $n += $upd->rowCount();
        if ($row) {
            $gKey = (int)($row['input_by'] ?? 0) . '|' . trim((string)$row['divisi']);
            if (!isset($sheetGroups[$gKey])) {
                $sheetGroups[$gKey] = ['emp' => (int)($row['input_by'] ?? 0), 'divisi' => trim((string)$row['divisi']), 'periode' => []];
            }
            $per = trim((string)$row['periode']);
            if ($per !== '') $sheetGroups[$gKey]['periode'][$per] = true;
            $log->execute([
                ':setup_id' => (int)$row['setup_id'],
                ':divisi'   => (string)$row['divisi'],
                ':periode'  => (string)$row['periode'],
                ':action'   => $decision === 'approve' ? 'approved' : 'rejected',
                ':realisasi'=> $row['realisasi'] !== null ? (float)$row['realisasi'] : null,
                ':kpi_ach'  => $row['kpi_ach'] !== null ? (float)$row['kpi_ach'] : null,
                ':acted_by' => $emp,
                ':note'     => $decision === 'reject' ? $reason : 'Approved',
            ]);
        }
    }

    // Update kolom status_approval di Google Spreadsheet (best-effort): baris
    // submit dicocokkan lewat Pengaju+Divisi+Periode lalu status diubah jadi
    // Approved/Rejected. Kegagalan tidak menggagalkan approval.
    if ($n > 0 && !empty($sheetGroups)) {
        try {
            require_once __DIR__ . '/_google_sheet.php';
            $payloadGroups = [];
            foreach ($sheetGroups as $g) {
                $pers = array_keys($g['periode']);
                sort($pers);
                $payloadGroups[] = [
                    'emp'    => $g['emp'],
                    'divisi' => $g['divisi'],
                    'periode'=> google_sheet_periode_label($pers),
                    'status' => $newStatus,
                ];
            }
            google_sheet_update_status($pdo, $payloadGroups);
        } catch (Throwable $e) {
            error_log('[kpi-sheet] update status gagal: ' . $e->getMessage());
        }
    }

    echo json_encode(['status'=>'success',
        'message'=>(($decision==='approve' ? 'Approved' : 'Rejected')." $n indikator."),
        'ids'=>$ids, 'count'=>$n]);
} catch (Exception $e) {
    echo json_encode(['status'=>'error','message'=>'Gagal update approval: '.$e->getMessage()]);
}