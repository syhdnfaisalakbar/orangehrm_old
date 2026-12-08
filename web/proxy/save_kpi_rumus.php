<?php
require_once __DIR__ . '/_config.php';
/**
 * save_kpi_rumus.php
 *
 * POST JSON: { emp, setup_id, divisi, rumus, lower_better }
 *
 * Menyimpan perubahan "Rumus Perhitungan KPI Ach" secara LANGSUNG (tanpa
 * pengajuan approval). Dipakai modal Edit Indikator (ikon pensil) di halaman
 * Performance > Input Realisasi KPI.
 *
 * Permintaan Pak 2026-12-07: rumus boleh diubah langsung oleh admin MAUPUN
 * user role ESS. (Target/bobot/schedule tetap memakai alur lama: admin langsung
 * simpan, ESS lewat save_setup_edit_request.php / Approval KPI.)
 *
 * Scoping: non-admin hanya boleh mengubah rumus untuk divisi mapping-nya
 * (ohrm_kpi_division_member).
 *
 * Catatan angka: skor tiap bulan disimpan per baris ohrm_kpi_realisasi (skor +
 * snapshot target/bobot), jadi perubahan rumus TIDAK mengubah angka bulan yang
 * sudah tersimpan — hanya perhitungan pada input berikutnya.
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

$emp     = isset($d['emp']) ? (int)$d['emp'] : 0;
$setupId = isset($d['setup_id']) ? (int)$d['setup_id'] : 0;
$divisi  = trim((string)($d['divisi'] ?? ''));
$rumus   = trim((string)($d['rumus'] ?? ''));
$lower   = !empty($d['lower_better']) ? 1 : 0;

if ($setupId <= 0) {
    echo json_encode(['status'=>'error','message'=>'Indikator tidak valid.']); exit;
}
if ($rumus === '') {
    echo json_encode(['status'=>'error','message'=>'Rumus Perhitungan KPI Ach wajib dipilih.']); exit;
}
if (mb_strlen($rumus) > 255) {
    echo json_encode(['status'=>'error','message'=>'Rumus terlalu panjang (maks 255 karakter).']); exit;
}

try {
    // Role + scope divisi (multi-divisi)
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

    $st = $pdo->prepare("SELECT id, divisi, indikator, rumus, lower_better FROM ohrm_kpi_setup WHERE id = :id AND aktif = 1");
    $st->execute([':id' => $setupId]);
    $setup = $st->fetch(PDO::FETCH_ASSOC);
    if (!$setup) {
        echo json_encode(['status'=>'error','message'=>'Indikator tidak ditemukan.']); exit;
    }

    if (!$isAdmin) {
        // Divisi target mengikuti setup (bukan input klien) supaya tidak bisa diakali.
        if (!in_array($setup['divisi'], $memberDivisi, true)) {
            echo json_encode(['status'=>'error','message'=>'Anda tidak berhak mengubah rumus untuk divisi: '.$setup['divisi']]); exit;
        }
    }

    $sameRumus = ((string)$setup['rumus'] === $rumus) && ((int)$setup['lower_better'] === $lower);
    if ($sameRumus) {
        echo json_encode(['status'=>'success','message'=>'Rumus tidak berubah.','data'=>['setup_id'=>$setupId]]); exit;
    }

    $upd = $pdo->prepare(
        "UPDATE ohrm_kpi_setup SET rumus = :rumus, lower_better = :lower, updated_at = NOW() WHERE id = :id"
    );
    $upd->execute([
        ':rumus' => $rumus,
        ':lower' => $lower,
        ':id'    => $setupId,
    ]);

    echo json_encode([
        'status'  => 'success',
        'message' => 'Rumus Perhitungan KPI Ach berhasil diperbarui',
        'data'    => [
            'setup_id'     => $setupId,
            'divisi'       => $setup['divisi'],
            'rumus_lama'   => $setup['rumus'],
            'lower_lama'   => (int)$setup['lower_better'],
            'rumus_baru'   => $rumus,
            'lower_baru'   => $lower,
        ],
    ]);
} catch (Throwable $e) {
    echo json_encode(['status'=>'error','message'=>'Gagal menyimpan rumus: '.$e->getMessage()]);
}
