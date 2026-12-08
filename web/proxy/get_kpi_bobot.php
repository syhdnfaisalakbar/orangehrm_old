<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_scope.php';
/**
 * get_kpi_bobot.php
 *
 * GET /proxy/get_kpi_bobot.php?emp=&divisi=&cabang=&tahun=
 *
 * Utilitas untuk validasi bobot: berapa total bobot indikator aktif pada satu
 * kombinasi DIVISI + CABANG + TAHUN, plus daftar nama indikatornya (dipakai
 * modal Duplicate untuk mendeteksi yang akan dilewati anti-duplikat).
 *
 * Respons: { status, data: { total, count, indikators: [nama,...] } }
 */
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

$emp    = (int)($_GET['emp'] ?? 0);
$divisi = trim((string)($_GET['divisi'] ?? ''));
$cabang = trim((string)($_GET['cabang'] ?? ''));
$tahun  = (int)($_GET['tahun'] ?? 0);

if ($divisi === '' || $tahun <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Divisi dan Year wajib diisi.']);
    exit;
}

try {
    if (!($emp > 0 && kpiIsFullScope($pdo, $emp))) {
        $st = $pdo->prepare("SELECT DISTINCT divisi FROM ohrm_kpi_division_member WHERE emp_number = ?");
        $st->execute([$emp]);
        if (!in_array($divisi, $st->fetchAll(PDO::FETCH_COLUMN), true)) {
            echo json_encode(['status' => 'error', 'message' => 'Anda tidak berhak melihat divisi: ' . $divisi]);
            exit;
        }
    }

    // Logika "yang tampil" dipusatkan di kpiBobotTampil() supaya angka di modal
    // +Add, modal Duplicate, dan tabel selalu sama.
    $info = kpiBobotTampil($pdo, $divisi, $cabang, $tahun);
    echo json_encode(['status' => 'ok', 'data' => $info]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal menghitung bobot: ' . $e->getMessage()]);
}
