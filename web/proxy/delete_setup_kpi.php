<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_scope.php';
/**
 * delete_setup_kpi.php
 *
 * POST /proxy/delete_setup_kpi.php
 * Body: { emp, items: [ {setup_id, periode}, ... ] }
 *
 * Hapus indikator HANYA UNTUK PERIODE TERPILIH (per pasangan setup_id+periode).
 * Penanda ditulis ke ohrm_kpi_setup_period_delete; get_kpi_realisasi.php
 * menyembunyikan baris tsb — periode lain dari indikator yang sama tetap tampil.
 * Data realisasi (ohrm_kpi_realisasi) TIDAK dihapus.
 *
 * Scoping: admin (user_role_id=1) boleh hapus divisi mana pun; non-admin HANYA
 * divisi mapping-nya (ohrm_kpi_division_member). Setup harus aktif=1, dan
 * pasangan (setup, periode) yang sudah diajukan (submitted=1) ditolak.
 */
header('Content-Type: application/json');

$host = PROXY_DB_HOST; $dbname = PROXY_DB_NAME; $user = PROXY_DB_USER; $pass = PROXY_DB_PASS;
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Jangan menunggu 50 detik (default MySQL) kalau ada transaksi lain yang
    // mengunci baris: gagal cepat supaya UI tidak menggantung, lalu diulang.
    $pdo->exec("SET SESSION innodb_lock_wait_timeout = 8");
} catch (PDOException $e) {
    echo json_encode(['status'=>'error','message'=>'Koneksi Database Gagal: '.$e->getMessage()]); exit;
}

/**
 * Jalankan blok tulis dengan retry khusus lock (MySQL 1205 lock wait timeout /
 * 1213 deadlock). Semua operasi di endpoint ini idempotent (INSERT IGNORE /
 * DELETE), jadi aman diulang.
 */
function kpiWithLockRetry(callable $fn, int $tries = 3)
{
    $last = null;
    for ($i = 1; $i <= $tries; $i++) {
        try {
            return $fn();
        } catch (PDOException $e) {
            $code = (int)($e->errorInfo[1] ?? 0);
            if ($code !== 1205 && $code !== 1213) {
                throw $e;
            }
            $last = $e;
            usleep(400000 * $i); // 0.4s, 0.8s, ...
        }
    }
    throw $last;
}

$raw = file_get_contents('php://input');
$d = json_decode($raw, true);
if (!is_array($d)) {
    echo json_encode(['status'=>'error','message'=>'Payload tidak valid']); exit;
}

$emp = (int)($d['emp'] ?? 0);
// purge_data = true -> hapus PERMANEN: nilai realisasi + riwayatnya ikut dibuang.
// Khusus admin (permintaan Pak 2026-11-25). Default false = soft delete per periode.
$purge = !empty($d['purge_data']);

// items: [{setup_id:int, periode:'YYYY-MM'}]
$items = [];
if (isset($d['items']) && is_array($d['items'])) {
    foreach ($d['items'] as $it) {
        if (!is_array($it)) continue;
        $sid = (int)($it['setup_id'] ?? 0);
        $per = trim((string)($it['periode'] ?? ''));
        if ($sid > 0 && preg_match('/^\d{4}-\d{2}$/', $per)) {
            $items[] = ['setup_id' => $sid, 'periode' => $per];
        }
    }
}
// de-dup pasangan (setup_id, periode)
$seen = [];
$uniq = [];
foreach ($items as $it) {
    $k = $it['setup_id'] . '|' . $it['periode'];
    if (!isset($seen[$k])) { $seen[$k] = true; $uniq[] = $it; }
}
$items = $uniq;

try {
    if (empty($items)) {
        echo json_encode(['status'=>'error','message'=>'Tidak ada indikator yang dipilih']); exit;
    }

    // Role & scoping (multi-divisi non-admin)
    $isAdmin = false;
    $memberDivisi = [];
    if ($emp > 0) {
        $isAdmin = kpiIsFullScope($pdo, $emp);
        if (!$isAdmin) {
            $st = $pdo->prepare("SELECT DISTINCT divisi FROM ohrm_kpi_division_member WHERE emp_number = ?");
            $st->execute([$emp]);
            $memberDivisi = $st->fetchAll(PDO::FETCH_COLUMN);
        }
    }

    // Ambil setup (aktif=1) utk semua setup_id yang terlibat + cek scope divisi
    $setupIds = array_values(array_unique(array_map(fn($i) => $i['setup_id'], $items)));
    $in = implode(',', array_fill(0, count($setupIds), '?'));
    $sel = $pdo->prepare("SELECT id, divisi, periode, tahun FROM ohrm_kpi_setup WHERE aktif = 1 AND id IN ($in)");
    $sel->execute($setupIds);
    $setupDivisi = [];
    $setupPeriode = [];
    $setupTahun = [];
    foreach ($sel->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $setupDivisi[(int)$r['id']] = $r['divisi'];
        $setupPeriode[(int)$r['id']] = $r['periode'] !== null ? (string)$r['periode'] : null;
        $setupTahun[(int)$r['id']] = $r['tahun'] !== null ? (int)$r['tahun'] : null;
    }

    $allowed = [];
    foreach ($items as $it) {
        $div = $setupDivisi[$it['setup_id']] ?? null;
        if ($div === null) continue; // setup tidak ada / tidak aktif
        if (!$isAdmin && !in_array($div, $memberDivisi, true)) continue;
        $allowed[] = $it;
    }
    if (empty($allowed)) {
        echo json_encode(['status'=>'error','message'=>'Tidak ada indikator yang berhak dihapus']); exit;
    }
    if ($purge && !$isAdmin) {
        echo json_encode(['status'=>'error','message'=>'Hapus permanen hanya bisa dilakukan admin']); exit;
    }

    // Defense per (setup, periode): tolak baris yang sudah DISETUJUI.
    // Yang masih 'Menunggu' boleh dihapus ADMIN lewat purge_data (pengajuan
    // dibatalkan sekaligus) — permintaan Pak 2026-12-04.
    // 'Ditolak' otomatis submitted=0 di update_approval.php, jadi tidak ikut di sini.
    $chk = $pdo->prepare(
        "SELECT 1 FROM ohrm_kpi_realisasi
          WHERE setup_id = ? AND periode = ? AND submitted = 1
            AND approval_status = 'Disetujui' LIMIT 1"
    );
    $chkSubmit = $pdo->prepare(
        "SELECT 1 FROM ohrm_kpi_realisasi WHERE setup_id = ? AND periode = ? AND submitted = 1 LIMIT 1"
    );
    $blocked = 0;
    foreach ($allowed as $it) {
        if ($purge && $isAdmin) {
            $chk->execute([$it['setup_id'], $it['periode']]);
        } else {
            $chkSubmit->execute([$it['setup_id'], $it['periode']]);
        }
        $res = ($purge && $isAdmin) ? $chk : $chkSubmit;
        if ($res->fetchColumn()) $blocked++;
    }
    if ($blocked > 0) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Indikator yang dipilih sudah DISETUJUI, tidak bisa dihapus',
        ]); exit;
    }

    // === HAPUS PERMANEN (admin) ===========================================
    // Nilai realisasi + riwayat + definisi indikator untuk periode itu dibuang.
    // - Setup khusus periode (setup.periode = periode) -> definisi ikut dihapus,
    //   jadi indikator bisa dibuat ulang dari nol untuk periode tersebut.
    // - Setup "semua periode" -> definisi tetap (dipakai periode lain), hanya
    //   data periode ini yang dihapus + ditandai terhapus untuk periode itu.
    if ($purge) {
        $delR = $pdo->prepare("DELETE FROM ohrm_kpi_realisasi WHERE setup_id = ? AND periode = ?");
        $delH = $pdo->prepare("DELETE FROM ohrm_kpi_realisasi_history WHERE setup_id = ? AND periode = ?");
        $delM = $pdo->prepare("DELETE FROM ohrm_kpi_setup_period_delete WHERE setup_id = ?");
        $delE = $pdo->prepare("DELETE FROM ohrm_kpi_setup_edit_request WHERE setup_id = ?");
        $delS = $pdo->prepare("DELETE FROM ohrm_kpi_setup WHERE id = ?");
        $insM = $pdo->prepare("INSERT IGNORE INTO ohrm_kpi_setup_period_delete (setup_id, periode, deleted_by) VALUES (?, ?, ?)");
        // Pengajuan approval yang masih 'Menunggu' ikut dibatalkan: nilai yang
        // dihapus berarti hilang dari antrian approval, begitu pula log prosesnya.
        $delLog = $pdo->prepare("DELETE FROM ohrm_kpi_approval_log WHERE setup_id = ? AND periode = ?");
        $pend = $pdo->prepare("SELECT COUNT(*) FROM ohrm_kpi_realisasi WHERE setup_id = ? AND periode = ? AND submitted = 1 AND approval_status = 'Menunggu'");
        // Setup "semua periode" yang tahunnya sudah DIBERSIHKAN TOTAL (12 bulan
        // tahun itu ditandai terhapus) langsung dibuang barisnya supaya tidak
        // menyisakan "baris hantu": aktif=1 tapi tak tampil di tabel, dan bikin
        // tambah indikator dengan nama sama ditolak sebagai duplikat.
        $cntDel = $pdo->prepare(
            "SELECT COUNT(DISTINCT periode) FROM ohrm_kpi_setup_period_delete
              WHERE setup_id = ? AND periode LIKE ?"
        );
        // Dijalankan lewat retry: kalau baris sedang dikunci transaksi lain,
        // MySQL 1205 ditangkap dan blok ini diulang (semua operasi idempotent).
        [$n, $def, $rowsR, $cancelled] = kpiWithLockRetry(
            function () use ($allowed, $setupPeriode, $setupTahun, $emp, $pend, $cntDel, $delR, $delH, $delLog, $delE, $delM, $delS, $insM) {
                $n = 0; $def = 0; $rowsR = 0; $cancelled = 0;
                foreach ($allowed as $it) {
                    $sid = (int)$it['setup_id'];
                    $per = $it['periode'];
                    $pend->execute([$sid, $per]);
                    $cancelled += (int)$pend->fetchColumn();
                    $delR->execute([$sid, $per]);
                    $rowsR += $delR->rowCount();
                    $delH->execute([$sid, $per]);
                    $delLog->execute([$sid, $per]);
                    $sp = $setupPeriode[$sid] ?? null;
                    if ($sp !== null && $sp === $per) {
                        $delE->execute([$sid]);
                        $delM->execute([$sid]);
                        $delS->execute([$sid]);
                        $def++;
                    } else {
                        $insM->execute([$sid, $per, $emp > 0 ? $emp : null]);
                        $th = $setupTahun[$sid] ?? null;
                        if ($th !== null) {
                            $cntDel->execute([$sid, $th . '-%']);
                            if ((int)$cntDel->fetchColumn() >= 12) {
                                $delE->execute([$sid]);
                                $delM->execute([$sid]);
                                $delS->execute([$sid]);
                                $def++;
                            }
                        }
                    }
                    $n++;
                }
                return [$n, $def, $rowsR, $cancelled];
            }
        );
        echo json_encode([
            'status'  => 'success',
            'message' => "$n indikator dihapus permanen ($rowsR nilai realisasi ikut terhapus, "
                . "$cancelled pengajuan approval dibatalkan, $def definisi indikator per-periode dibersihkan).",
            'deleted' => $n,
            'cancelled_approval' => $cancelled,
            'purged'  => true,
        ]);
        exit;
    }

    // Tulis penanda per-periode (idempoten)
    $ins = $pdo->prepare("INSERT IGNORE INTO ohrm_kpi_setup_period_delete (setup_id, periode, deleted_by) VALUES (?, ?, ?)");
    $n = kpiWithLockRetry(
        function () use ($allowed, $ins, $emp) {
            $n = 0;
            foreach ($allowed as $it) {
                $ins->execute([$it['setup_id'], $it['periode'], $emp > 0 ? $emp : null]);
                $n += $ins->rowCount();
            }
            return $n;
        }
    );

    echo json_encode(['status'=>'success','message'=>"$n indikator dihapus (periode terpilih).", 'deleted' => $n]);
} catch (Exception $e) {
    $code = (int)($e->errorInfo[1] ?? 0);
    if ($code === 1205 || $code === 1213) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Data sedang dikunci proses lain (ada transaksi yang belum selesai) '
                . 'sehingga penghapusan tidak bisa jalan. Tunggu beberapa detik lalu coba lagi; '
                . 'kalau tetap gagal, buka web/proxy/kpi_lock_status.php untuk melihat dan '
                . 'membersihkan transaksi yang menggantung.',
        ]);
    } else {
        echo json_encode(['status'=>'error','message'=>'Gagal menghapus indikator: '.$e->getMessage()]);
    }
}