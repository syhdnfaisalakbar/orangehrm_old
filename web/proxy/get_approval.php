<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_scope.php';
require_once __DIR__ . '/_kpi_verifikasi_switch.php';
/**
 * get_approval.php
 *
 * GET /proxy/get_approval.php?emp=<empNumber>
 *
 * Baris realisasi KPI yang SUDAH diajukan (submitted=1) untuk halaman Approval.
 * Rows digabung dengan definisi indikator (ohrm_kpi_setup) + info inputer
 * (hs_hr_employee) supaya bisa ditampilkan indikator & siapa yang mengajukan.
 *
 * Response: { status, data: { is_admin, current_division, rows:[
 *    { id, setup_id, divisi, cabang, periode, indikator, target, satuan, bobot,
 *      schedule, lower, realisasi, skor, status, bukti, submitted,
 *      approval_status, approved_by, approved_at, reject_reason, input_by,
 *      inputer_name } ] } }
 */
header('Content-Type: application/json');

$host = PROXY_DB_HOST; $dbname = PROXY_DB_NAME; $user = PROXY_DB_USER; $pass = PROXY_DB_PASS;
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['status'=>'error','message'=>'Koneksi Database Gagal: '.$e->getMessage()]); exit;
}

$emp = isset($_GET['emp']) ? (int)$_GET['emp'] : 0;

try {
    // 1. Role user
    $isAdmin = false;
    if ($emp > 0) {
        $isAdmin = kpiIsFullScope($pdo, $emp);
    }
    // Admin PMS (permintaan Pak 2026-12-18): lihat semua pengajuan di tab
    // Approval, tetapi TIDAK boleh approve/reject (is_admin tetap false).
    $isPms = ($emp > 0) && kpiIsAdminPms($pdo, $emp);
    $canViewAll = ($emp > 0) && kpiCanViewAll($pdo, $emp);

    // 2. Scope divisi + cabang. Sejak 2026-11-24 (permintaan Pak) mapping
    //    divisi MENANG atas full-scope: user yang punya mapping HANYA melihat
    //    pengajuan divisinya sendiri, walaupun role-nya Admin/BOD. Admin/BOD
    //    tanpa mapping tetap melihat semua divisi.
    $divisions = [];
    $cabByDiv = [];
    $filterCabang = false;
    $approvalScope = kpiApprovalDivisionScope($pdo, $emp);
    // BOD = approver lintas divisi (permintaan Pak 2026-11-24): mapping divisi
    // TIDAK menyempitkan daftar, supaya pengajuan dari divisi mana pun tetap
    // masuk ke menu Approval milik BOD (mis. andrew.colin).
    $isBodApprover = (strcasecmp(kpiUserRoleName($pdo, $emp), 'BOD') === 0);
    if ($approvalScope['has_mapping'] && !$isBodApprover && !$isPms) {
        $divisions = $approvalScope['divisions'];
        $cabByDiv = $approvalScope['cabang_by_divisi'];
        $filterCabang = true;
    } elseif ($isAdmin || $isPms) {
        foreach ($pdo->query("SELECT DISTINCT divisi FROM ohrm_kpi_setup WHERE aktif=1 ORDER BY divisi") as $r)
            $divisions[] = $r['divisi'];
    }

    // 3. Ambil baris submitted yang ada di dalam scope divisi (+ cabang utk non-admin).
    $rows = [];
    if (count($divisions) > 0) {
        $in = implode(',', array_fill(0, count($divisions), '?'));
        // Baris DITOLAK ikut dikirim (permintaan Pak 2026-12-15) supaya tampil
        // read-only dengan badge merah + alasan, walau submitted-nya direset 0
        // agar bulan itu bisa dikoreksi lalu diajukan ulang.
        $where = "(r.submitted = 1 OR r.approval_status = 'Rejected') AND r.divisi IN ($in)";
        $params = $divisions;
        if ($filterCabang) {
            // force cabang sesuai mapping
            $cnd = [];
            foreach ($cabByDiv as $div => $cabSet) {
                if ($cabSet === '*') { $cnd[] = "(r.divisi = ?)"; $params[] = $div; }
                elseif (is_array($cabSet) && count($cabSet) > 0) {
                    $inC = implode(',', array_fill(0, count($cabSet), '?'));
                    $cnd[] = "(r.divisi = ? AND r.cabang IN ($inC))";
                    $params[] = $div;
                    $params = array_merge($params, $cabSet);
                }
            }
            if (count($cnd) > 0) $where .= " AND (" . implode(' OR ', $cnd) . ")";
            else $where .= " AND 1=0";
        }
        // Batch pengajuan (permintaan Pak 2026-12-16): tabel Realisasi kini
        // dikelompokkan per Submit Final KPI. Batch diambil dari log
        // ohrm_kpi_approval_log action='submitted' terakhir untuk
        // (setup_id, divisi, periode): acted_at + acted_by (pengaju).
        $q = "SELECT r.id, r.setup_id, r.divisi, r.cabang, r.periode,
                     s.indikator, s.target, s.satuan, s.bobot, s.schedule,
                     s.lower_better AS `lower`, s.aktif,
                     r.realisasi, r.sumber_data, r.kpi_ach, r.submitted,
                     r.approval_status, r.approved_by, r.approved_at, r.reject_reason,
                     r.input_by, r.updated_at, r.submit_batch,
                     e.emp_firstname, e.emp_lastname,
                     lg.acted_at AS batch_at, lg.acted_by AS batch_by,
                     e2.emp_firstname AS req_first, e2.emp_lastname AS req_last
              FROM ohrm_kpi_realisasi r
              JOIN ohrm_kpi_setup s ON s.id = r.setup_id
              LEFT JOIN hs_hr_employee e ON e.emp_number = r.input_by
              LEFT JOIN ohrm_kpi_approval_log lg ON lg.id = (
                  SELECT lg2.id FROM ohrm_kpi_approval_log lg2
                  WHERE lg2.action = 'submitted'
                    AND lg2.setup_id = r.setup_id
                    AND lg2.divisi = r.divisi
                    AND lg2.periode = r.periode
                  ORDER BY lg2.id DESC LIMIT 1
              )
              LEFT JOIN hs_hr_employee e2 ON e2.emp_number = COALESCE(lg.acted_by, r.input_by)
              WHERE $where
              ORDER BY r.approval_status = 'Waiting' DESC, r.periode DESC, r.divisi, r.id";
        $st = $pdo->prepare($q);
        $st->execute($params);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $inputer = trim(($row['emp_firstname'] ?? '') . ' ' . ($row['emp_lastname'] ?? ''));
            // Pengaju = acted_by di log submit (fallback input_by = penginput).
            $reqId = $row['batch_by'] !== null ? (int)$row['batch_by']
                   : ($row['input_by'] !== null ? (int)$row['input_by'] : null);
            $reqName = trim(($row['req_first'] ?? '') . ' ' . ($row['req_last'] ?? ''));
            if ($reqName === '') $reqName = $inputer;
            $divKey = trim((string)$row['divisi']);
            $sb = trim((string)($row['submit_batch'] ?? ''));
            if ($sb !== '') {
                $batchKey = 's|' . $sb . '|' . (int)$reqId . '|' . $divKey;
            } elseif ($row['batch_at'] !== null && $row['batch_at'] !== '') {
                // Fallback baris lama tanpa submit_batch: pakai log submit.
                $batchKey = 'b|' . $row['batch_at'] . '|' . (int)$reqId . '|' . $divKey;
            } else {
                // Fallback terakhir: kelompokkan per updated_at.
                $batchKey = 'u|' . (string)$row['updated_at'] . '|' . (int)$reqId . '|' . $divKey;
            }
            $rows[] = [
                'id'              => (int)$row['id'],
                'setup_id'        => (int)$row['setup_id'],
                'indikator'       => $row['indikator'],
                'divisi'          => $row['divisi'],
                'cabang'          => $row['cabang'],
                'periode'         => $row['periode'],
                'target'          => (float)$row['target'],
                'satuan'          => $row['satuan'],
                'bobot'           => (int)$row['bobot'],
                'schedule'        => $row['schedule'],
                'lower'           => (bool)$row['lower'],
                'realisasi'       => $row['realisasi'] !== null ? (float)$row['realisasi'] : null,
                'kpi_ach'         => $row['kpi_ach'] !== null ? (float)$row['kpi_ach'] : null,
                'sumber_data'     => $row['sumber_data'],
                'submitted'       => (int)$row['submitted'],
                'approval_status' => $row['approval_status'],
                'approved_by'     => $row['approved_by'] !== null ? (int)$row['approved_by'] : null,
                'approved_at'     => $row['approved_at'],
                'reject_reason'   => $row['reject_reason'],
                'input_by'        => $row['input_by'] !== null ? (int)$row['input_by'] : null,
                'inputer_name'    => $inputer,
                'batch_key'       => $batchKey,
                'batch_at'        => $row['batch_at'],
                'requester_id'    => $reqId,
                'requester_name'  => $reqName,
            ];
        }
    }

    echo json_encode([
        'status' => 'success',
        'data' => [
            'is_admin'         => $isAdmin,
            // can_view_all: lihat semua divisi (Admin PMS); can_approve:
            // hanya Admin/BOD yang boleh approve/reject.
            'can_view_all'     => $canViewAll,
            'can_approve'      => $isAdmin,
            // Nama role (Admin/BOD/...) untuk default tab di UI:
            // role BOD dibuka langsung di tab Realisasi (permintaan Pak 2026-12-16).
            'user_role'        => ($emp > 0) ? kpiUserRoleName($pdo, $emp) : '',
            // Proses verifikasi achievement bisa dinonaktifkan
            // (web/proxy/_kpi_verifikasi_switch.php).
            'verifikasi_enabled' => kpiAchVerifikasiAktif(),
            'current_division' => $isAdmin ? '' : ($divisions[0] ?? ''),
            'divisions'        => $divisions,
            'rows'             => $rows,
        ],
    ]);
} catch (Exception $e) {
    echo json_encode(['status'=>'error','message'=>'Gagal mengambil data approval: '.$e->getMessage()]);
}