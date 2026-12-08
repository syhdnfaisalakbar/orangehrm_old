<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_scope.php';
/**
 * kpi_lock_status.php — alat bantu admin untuk transaksi MySQL yang menggantung.
 *
 * Latar: pernah muncul "SQLSTATE[HY000]: General error: 1205 Lock wait timeout
 * exceeded" saat menghapus indikator. Penyebabnya bukan query hapus, tapi ada
 * transaksi lain (request yang tidak selesai / proses sinkronisasi) yang masih
 * memegang row lock, sehingga DELETE menunggu dan timeout.
 *
 * Pemakaian (browser, admin role 1):
 *   GET  /proxy/kpi_lock_status.php?emp=1403
 *        -> daftar transaksi aktif + proses yang menahan lock
 *   POST /proxy/kpi_lock_status.php   body {"emp":1403,"kill":123}
 *        -> KILL thread tsb (hanya transaksi berumur > 15 detik)
 *
 * Read-only kalau tidak memakai parameter kill.
 */
header('Content-Type: application/json; charset=utf-8');

$pdo = null;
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

$body = json_decode(file_get_contents('php://input'), true);
$emp  = (int)($body['emp'] ?? $_GET['emp'] ?? 0);
$kill = (int)($body['kill'] ?? $_GET['kill'] ?? 0);

if (!($emp > 0 && kpiIsFullScope($pdo, $emp))) {
    echo json_encode(['status' => 'error', 'message' => 'Hanya admin yang boleh melihat/membersihkan lock.']);
    exit;
}

try {
    if ($kill > 0) {
        $chk = $pdo->prepare(
            "SELECT TIMESTAMPDIFF(SECOND, trx_started, NOW()) age_s
               FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = ?"
        );
        $chk->execute([$kill]);
        $age = $chk->fetchColumn();
        if ($age === false) {
            echo json_encode(['status' => 'error', 'message' => 'Thread ' . $kill . ' tidak punya transaksi aktif.']);
            exit;
        }
        if ((int)$age < 15) {
            echo json_encode(['status' => 'error', 'message' => 'Transaksi baru berumur ' . (int)$age . ' detik, tunggu sebentar dulu.']);
            exit;
        }
        $pdo->exec('KILL ' . $kill);
        echo json_encode(['status' => 'success', 'message' => 'Transaksi thread ' . $kill . ' dihentikan (' . (int)$age . ' detik).']);
        exit;
    }

    $rows = [];
    $mode = 'full';
    $catatan = '';
    try {
        $sql = "SELECT t.trx_id, t.trx_mysql_thread_id thread_id, t.trx_state,
                       TIMESTAMPDIFF(SECOND, t.trx_started, NOW()) age_seconds,
                       t.trx_rows_locked rows_locked, t.trx_rows_modified rows_modified,
                       LEFT(COALESCE(t.trx_query, ''), 160) trx_query,
                       p.user, p.host, p.command, p.time process_seconds,
                       LEFT(COALESCE(p.info, ''), 160) info
                  FROM information_schema.INNODB_TRX t
                  LEFT JOIN information_schema.PROCESSLIST p ON p.id = t.trx_mysql_thread_id
                 ORDER BY t.trx_started ASC";
        foreach ($pdo->query($sql) as $r) {
            $rows[] = $r;
        }
    } catch (Exception $e) {
        // User DB aplikasi tidak punya privilege PROCESS (INNODB_TRX butuh itu).
        // Fallback: PROCESSLIST — cukup untuk melihat koneksi milik user ini.
        $mode = 'processlist';
        $catatan = 'Privilege PROCESS tidak tersedia, jadi daftar memakai PROCESSLIST '
            . '(hanya koneksi milik user aplikasi). Koneksi Sleep berumur lama biasanya '
            . 'transaksi yang menggantung.';
        foreach ($pdo->query('SHOW FULL PROCESSLIST') as $r) {
            if ($r['Command'] === 'Daemon') continue;
            $rows[] = [
                'trx_id'          => null,
                'thread_id'       => $r['Id'],
                'trx_state'       => $r['Command'],
                'age_seconds'     => $r['Time'],
                'rows_locked'     => null,
                'rows_modified'   => null,
                'trx_query'       => $r['Info'],
                'user'            => $r['User'],
                'host'            => $r['Host'],
                'command'         => $r['Command'],
                'process_seconds' => $r['Time'],
                'info'            => $r['Info'],
            ];
        }
    }

    $lockWaits = [];
    try {
        $lw = $pdo->query(
            "SELECT r.trx_mysql_thread_id waiting_thread, r.trx_query waiting_query,
                    b.trx_mysql_thread_id blocking_thread, b.trx_query blocking_query
               FROM information_schema.INNODB_LOCK_WAITS w
               JOIN information_schema.INNODB_TRX r ON r.trx_id = w.requesting_trx_id
               JOIN information_schema.INNODB_TRX b ON b.trx_id = w.blocking_trx_id"
        );
        foreach ($lw as $r) {
            $lockWaits[] = $r;
        }
    } catch (Exception $e) {
        // lock wait info tidak tersedia di versi MySQL ini
    }

    $vars = [];
    foreach ($pdo->query("SHOW VARIABLES WHERE Variable_name IN ('innodb_lock_wait_timeout','version')") as $r) {
        $vars[$r['Variable_name']] = $r['Value'];
    }

    $who = null;
    try { $who = $pdo->query('SELECT CURRENT_USER()')->fetchColumn(); } catch (Exception $e) {}
    echo json_encode([
        'status' => 'ok',
        'data' => [
            'db_user'        => $who,
            'mode'           => $mode,
            'catatan'        => $catatan,
            'transactions'   => $rows,
            'lock_waits'     => $lockWaits,
            'variables'      => $vars,
            'ada_lock'       => count($rows) > 0,
            'petunjuk'       => 'Transaksi berumur > 15 detik dengan rows_locked > 0 biasanya penyebab lock wait timeout. '
                . 'Hentikan dengan POST {"emp":<emp>,"kill":<thread_id>}.',
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal membaca status lock: ' . $e->getMessage()]);
}
