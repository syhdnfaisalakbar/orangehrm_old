<?php
/**
 * _google_sheet.php — push data Submit Final KPI ke Google Spreadsheet.
 *
 * Cara kerja: spreadsheet di-akses lewat Google Apps Script Web App yang
 * di-deploy dari spreadsheet itu sendiri (doPost append baris). PHP cukup
 * POST JSON ke URL web app tersebut. Tidak perlu service account / OAuth.
 *
 * Konfigurasi: `google_sheet.kpi_submit_url` di web/proxy/config.php
 * (lihat config.example.php). URL web app = kredensial; jangan di-commit.
 *
 * Kolom yang dikirim:
 *   pengaju, email, divisi, periode, jumlah_indikator, halaman_approval,
 *   status_approval
 * (email = emp_work_email user yang login, fallback emp_oth_email;
 *  status_approval = 'Waiting' saat submit (dulu 'Pending'), lalu di-UPDATE jadi
 *  'Approved'/'Rejected' saat approval — cocokkan Pengaju+Divisi+Periode,
 *  permintaan Pak 2026-12-16).
 *
 * AMAN: kalau URL belum diisi / cURL gagal / Google menolak, fungsi
 * mengembalikan status gagal tanpa exception — Submit Final KPI TIDAK boleh
 * ikut gagal karena push spreadsheet.
 */

require_once __DIR__ . '/_google_chat.php'; // google_chat_app_url()

/**
 * URL kolom "Halaman Approval" di spreadsheet: halaman Approval KPI yang
 * langsung membuka tab Realisasi (permintaan Pak 2026-12-16).
 * Basis host/path mengikuti request (mis. http://localhost:8080/orangehrm_old).
 */
function google_sheet_approval_url(): string
{
    return google_chat_app_url('performance/approvalKpi') . '?tab=realisasi';
}

/**
 * Apakah URL web app spreadsheet sudah dikonfigurasi?
 */
function google_sheet_is_configured(): bool
{
    return defined('GOOGLE_SHEET_KPI_SUBMIT_URL')
        && trim((string)GOOGLE_SHEET_KPI_SUBMIT_URL) !== '';
}

/**
 * POST JSON ke Apps Script web app.
 *
 * Apps Script membalas 302 ke googleusercontent.com (hasil doPost disimpan di
 * sana), jadi redirect harus diikuti; setelah redirect cURL otomatis GET.
 *
 * @param array $payload
 * @return array{ok:bool,http:int,error:string,body:string}
 */
function google_sheet_post(array $payload): array
{
    if (!google_sheet_is_configured()) {
        return ['ok' => false, 'http' => 0, 'error' => 'GOOGLE_SHEET_KPI_SUBMIT_URL belum diisi', 'body' => ''];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http' => 0, 'error' => 'ekstensi cURL tidak tersedia', 'body' => ''];
    }

    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ch = curl_init(GOOGLE_SHEET_KPI_SUBMIT_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=UTF-8'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $http < 200 || $http >= 400) {
        // Jangan catat URL web app (berisi token) ke log.
        error_log('[kpi-sheet] gagal push: http=' . $http . ' err=' . $err
            . ' resp=' . substr((string)$resp, 0, 300));
        return ['ok' => false, 'http' => $http, 'error' => $err !== '' ? $err : 'HTTP ' . $http, 'body' => substr((string)$resp, 0, 300)];
    }
    return ['ok' => true, 'http' => $http, 'error' => '', 'body' => substr((string)$resp, 0, 300)];
}

/**
 * Ringkas daftar periode 'YYYY-MM' jadi teks rentang.
 *
 *   ['2026-01','2026-02','2026-03']          -> 'Januari - Maret 2026'
 *   ['2026-01','2026-11']                    -> 'Januari - November 2026'
 *   ['2026-12']                              -> 'Desember 2026'
 *   ['2026-11','2027-02']                    -> 'November 2026 - Februari 2027'
 *
 * Nilai yang bukan format 'YYYY-MM' dibiarkan apa adanya (digabung koma).
 *
 * @param array $periode daftar periode (unik, sudah diurutkan)
 */
function google_sheet_periode_label(array $periode): string
{
    $bulan = ['01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
              '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
              '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'];

    $ym = [];      // daftar [tahun, bulanAngka, label]
    $lain = [];    // nilai non YYYY-MM
    foreach ($periode as $p) {
        $p = trim((string)$p);
        if ($p === '') continue;
        if (preg_match('/^(\d{4})-(\d{2})$/', $p, $m) && isset($bulan[$m[2]])) {
            $ym[] = [(int)$m[1], (int)$m[2], $bulan[$m[2]]];
        } else {
            $lain[] = $p;
        }
    }
    if (empty($ym)) return implode(', ', $lain);

    usort($ym, static function (array $a, array $b): int {
        return [$a[0], $a[1]] <=> [$b[0], $b[1]];
    });

    $first = $ym[0];
    $last = $ym[count($ym) - 1];
    $awal = $first[2] . ' ' . $first[0];
    $akhir = $last[2] . ' ' . $last[0];

    if ($awal === $akhir) {
        $teks = $awal;
    } elseif ($first[0] === $last[0]) {
        $teks = $first[2] . ' - ' . $last[2] . ' ' . $first[0];
    } else {
        $teks = $awal . ' - ' . $akhir;
    }
    if (!empty($lain)) $teks .= ', ' . implode(', ', $lain);
    return $teks;
}

/**
 * Nama + email karyawan untuk kolom Pengaju/Email.
 *
 * @return array{0:string,1:string} [nama, email]
 */
function google_sheet_emp_identity(PDO $pdo, int $emp): array
{
    $nama = '';
    $email = '';
    if ($emp > 0) {
        try {
            $st = $pdo->prepare(
                "SELECT TRIM(CONCAT(COALESCE(emp_firstname,''), ' ', COALESCE(emp_lastname,''))),
                        COALESCE(NULLIF(TRIM(emp_work_email), ''), TRIM(COALESCE(emp_oth_email, '')))
                 FROM hs_hr_employee WHERE emp_number = ?"
            );
            $st->execute([$emp]);
            $rowEmp = $st->fetch(PDO::FETCH_NUM);
            if ($rowEmp) {
                $nama = (string)($rowEmp[0] ?: '');
                $email = (string)($rowEmp[1] ?: '');
            }
        } catch (Throwable $e) {
            $nama = '';
            $email = '';
        }
    }
    if ($nama === '') $nama = 'Karyawan #' . $emp;
    return [$nama, $email];
}

/**
 * Push ringkasan Submit Final KPI ke spreadsheet (baris baru, status Waiting).
 *
 * @param PDO   $pdo  koneksi DB (untuk nama pengaju)
 * @param int   $emp  emp_number pengaju
 * @param array  $rows  baris yang berhasil disubmit (butuh `divisi`, `periode`)
 * @param string $batch submit_batch (id pengajuan; jadi kolom id_pengajuan di sheet)
 * @return bool true kalau terkirim
 */
function google_sheet_notify_kpi_submit(PDO $pdo, int $emp, array $rows, string $batch = ''): bool
{
    if (empty($rows)) return false;
    if (!google_sheet_is_configured()) return false;

    [$nama, $email] = google_sheet_emp_identity($pdo, $emp);

    $divisi = [];
    $periode = [];
    $setupIds = [];
    foreach ($rows as $r) {
        $d = trim((string)($r['divisi'] ?? ''));
        $p = trim((string)($r['periode'] ?? ''));
        if ($d !== '') $divisi[$d] = true;
        if ($p !== '') $periode[$p] = true;
        if (!empty($r['setup_id'])) $setupIds[(int)$r['setup_id']] = true;
    }
    // Jumlah INDIKATOR unik (bukan jumlah baris indikator-bulan).
    $jumlahIndikator = $setupIds ? count($setupIds) : count($rows);
    $divisi = array_keys($divisi);
    $periode = array_keys($periode);
    sort($periode);

    // Periode diringkas jadi rentang: "Januari - November 2026" (permintaan Pak
    // 2026-12-15). Satu bulan: "Desember 2026". Lintas tahun:
    // "November 2026 - Februari 2027".
    $periodeLabel = google_sheet_periode_label($periode);

    // Kolom AVG Ach & AVG KPI Ach (permintaan Pak 2026-12-17, kolom F & G):
    // dihitung HANYA dari indikator & bulan yang diajukan di Submit ini
    // (bukan total divisi setahun). Rumus mengikuti tabel Input Realisasi:
    //   AVG Ach      = rata-rata (per indikator: rata-rata Ach% bulan yang
    //                  diajukan) lalu dirata-rata antar indikator unik.
    //   AVG KPI Ach  = jumlah (per indikator: total kpi_ach bulan yang
    //                  diajukan / jumlah bulan jadwal setahun [Bulanan 12,
    //                  Triwulan 4, Semester 2, Annual 1]).
    // Format teks persen 2 desimal: "85.50%".
    $perSetup = [];
    foreach ($rows as $r) {
        $sid = (int)($r['setup_id'] ?? 0);
        if ($sid <= 0) continue;
        if (!isset($perSetup[$sid])) {
            $perSetup[$sid] = ['ach_sum' => 0.0, 'ach_n' => 0, 'kpi_sum' => 0.0, 'sched' => (string)($r['schedule'] ?? '')];
        }
        if (isset($r['ach']) && $r['ach'] !== null) {
            $perSetup[$sid]['ach_sum'] += (float)$r['ach'];
            $perSetup[$sid]['ach_n'] += 1;
        }
        if (isset($r['kpi_ach']) && $r['kpi_ach'] !== null) {
            $perSetup[$sid]['kpi_sum'] += (float)$r['kpi_ach'];
        }
    }
    $achTotal = 0.0; $achCnt = 0; $kpiTotal = 0.0; $kpiCnt = 0;
    foreach ($perSetup as $ps) {
        if ($ps['ach_n'] > 0) {
            $achTotal += $ps['ach_sum'] / $ps['ach_n'];
            $achCnt += 1;
        }
        $sched = strtolower(trim((string)$ps['sched']));
        if ($sched === 'triwulan') $divisor = 4;
        elseif ($sched === 'semester') $divisor = 2;
        elseif ($sched === 'annual') $divisor = 1;
        else $divisor = 12;
        $kpiTotal += $ps['kpi_sum'] / $divisor;
        $kpiCnt += 1;
    }
    $avgAch = $achCnt > 0 ? number_format($achTotal / $achCnt, 2, '.', '') . '%' : '';
    $avgKpiAch = $kpiCnt > 0 ? number_format($kpiTotal, 2, '.', '') . '%' : '';

    $payload = [
        'action'            => 'append',
        'pengaju'           => $nama,
        'email'             => $email,
        'divisi'            => implode(', ', $divisi),
        'periode'           => $periodeLabel,
        'jumlah_indikator'  => $jumlahIndikator,
        'avg_ach'           => $avgAch,
        'avg_kpi_ach'       => $avgKpiAch,
        // Langsung ke tab Realisasi (permintaan Pak 2026-12-16).
        'halaman_approval'  => google_sheet_approval_url(),
        'status_approval'   => 'Waiting',
        // ID pengajuan = submit_batch (unik per Submit Final KPI). Dipakai
        // Apps Script untuk mencocokkan baris saat approve/reject (request Pak
        // 2026-12-16: pencocokan cukup pakai id).
        'id_pengajuan'      => $batch,
    ];

    $res = google_sheet_post($payload);
    return (bool)$res['ok'];
}

/**
 * Update kolom status_approval baris spreadsheet yang sudah ada saat
 * approve/reject (permintaan Pak 2026-12-16).
 *
 * Tiap $group = ['emp' => emp_number pengaju, 'divisi' => teks divisi di sheet,
 * 'periode' => teks periode di sheet (label rentang), 'status' =>
 * 'Approved'|'Rejected']. Apps Script mencari baris yang cocok
 * Pengaju+Divisi+Periode lalu mengganti status_approval-nya (kalau tidak
 * ketemu, baris baru ditambahkan supaya tidak hilang).
 *
 * @param array $groups tiap item juga boleh berisi 'approved_by' (nama approver)
 * @return int jumlah group yang berhasil dikirim
 */
function google_sheet_update_status(PDO $pdo, array $groups): int
{
    if (!$groups) return 0;
    if (!google_sheet_is_configured()) return 0;

    $ok = 0;
    $cache = [];
    foreach ($groups as $g) {
        $emp = (int)($g['emp'] ?? 0);
        $divisi = trim((string)($g['divisi'] ?? ''));
        $periode = trim((string)($g['periode'] ?? ''));
        $status = trim((string)($g['status'] ?? ''));
        $approvedBy = trim((string)($g['approved_by'] ?? ''));
        $idPengajuan = trim((string)($g['id_pengajuan'] ?? ''));
        $statusEmail = trim((string)($g['status_email_approval'] ?? 'Pending'));
        if ($status === '') continue;

        if (!isset($cache[$emp])) $cache[$emp] = google_sheet_emp_identity($pdo, $emp);
        [$nama, $email] = $cache[$emp];

        $payload = [
            'action'           => 'update_status',
            'pengaju'          => $nama,
            'email'            => $email,
            'divisi'           => $divisi,
            'periode'          => $periode,
            'status_approval'  => $status,
            'approved_by'      => $approvedBy,
            'status_email_approval' => $statusEmail !== '' ? $statusEmail : 'Pending',
            'id_pengajuan'     => $idPengajuan,
            'halaman_approval' => google_sheet_approval_url(),
        ];
        $res = google_sheet_post($payload);
        if (!empty($res['ok'])) $ok++;
    }
    return $ok;
}

/**
 * Sinkronisasi spreadsheet setelah approve/reject (permintaan Pak 2026-12-16):
 * baris spreadsheet milik pengajuan (batch submit_batch) di-update
 * status_approval-nya jadi 'Approved'/'Rejected' + kolom approved_by diisi
 * nama user yang klik Approve/Reject.
 *
 * Satu baris spreadsheet = satu Submit Final KPI, jadi pengelompokan memakai
 * `submit_batch` penuh (semua divisi/periode dalam batch digabung) — sama
 * seperti payload yang dikirim saat submit.
 *
 * Best-effort: tidak melempar exception; kegagalan hanya dicatat ke log.
 *
 * @param int    $approverEmp emp_number user yang approve/reject
 * @param array  $ids         id baris ohrm_kpi_realisasi yang baru diputuskan
 * @param string $newStatus   'Approved' | 'Rejected'
 * @return int jumlah baris spreadsheet yang di-update
 */
function google_sheet_sync_approval(PDO $pdo, int $approverEmp, array $ids, string $newStatus): int
{
    if (!$ids || !google_sheet_is_configured()) return 0;

    $in = implode(',', array_fill(0, count($ids), '?'));
    $cols = "SELECT r.id, r.divisi, r.periode, r.input_by, r.approval_status,
                    COALESCE(NULLIF(TRIM(r.submit_batch), ''), '') AS sb,
                    lg.acted_by AS batch_by
             FROM ohrm_kpi_realisasi r
             LEFT JOIN ohrm_kpi_approval_log lg ON lg.id = (
                 SELECT lg2.id FROM ohrm_kpi_approval_log lg2
                 WHERE lg2.action = 'submitted'
                   AND lg2.setup_id = r.setup_id
                   AND lg2.divisi = r.divisi
                   AND lg2.periode = r.periode
                 ORDER BY lg2.id DESC LIMIT 1
             )
             WHERE r.id IN ($in)";
    $st = $pdo->prepare($cols);
    $st->execute($ids);
    $touched = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$touched) return 0;

    // Kumpulkan batch (submit_batch) & fallback baris lama tanpa submit_batch.
    $batchCodes = [];
    $legacy = [];
    foreach ($touched as $r) {
        $sb = (string)$r['sb'];
        if ($sb !== '') {
            $batchCodes[$sb] = true;
        } else {
            $lk = ((int)$r['input_by']) . '|' . trim((string)$r['divisi']);
            $legacy[$lk]['emp'] = $r['input_by'] !== null ? (int)$r['input_by'] : 0;
            $legacy[$lk]['divisi'] = trim((string)$r['divisi']);
            $legacy[$lk]['periode'][] = trim((string)$r['periode']);
            $legacy[$lk]['status'][] = (string)$r['approval_status'];
        }
    }

    $groups = [];

    // --- Batch berdasarkan submit_batch: ambil SEMUA baris batch itu ----------
    if ($batchCodes) {
        $batchCodes = array_keys($batchCodes);
        $inB = implode(',', array_fill(0, count($batchCodes), '?'));
        $stB = $pdo->prepare(
            "SELECT id, divisi, periode, input_by, approval_status, submit_batch
             FROM ohrm_kpi_realisasi WHERE submit_batch IN ($inB)"
        );
        $stB->execute($batchCodes);
        $perBatch = [];
        foreach ($stB->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $perBatch[(string)$r['submit_batch']][] = $r;
        }
        foreach ($perBatch as $sb => $rows) {
            $status = google_sheet_group_status($rows);
            if ($status === 'Waiting') continue; // belum final
            $divisi = [];
            $periode = [];
            $empVar = null;
            foreach ($rows as $r) {
                $dv = trim((string)$r['divisi']);
                if ($dv !== '') $divisi[$dv] = true;
                $pr = trim((string)$r['periode']);
                if ($pr !== '') $periode[$pr] = true;
                if ($empVar === null && $r['input_by'] !== null) {
                    $empVar = (int)$r['input_by'];
                }
            }
            // Pengaju utk pencocokan baris = acted_by log submit terbaru
            // (kalau ada di $touched utk batch ini), fallback input_by.
            $empP = $empVar;
            foreach ($touched as $t) {
                if ((string)$t['sb'] === $sb && $t['batch_by'] !== null) {
                    $empP = (int)$t['batch_by'];
                    break;
                }
            }
            $periode = array_keys($periode);
            sort($periode);
            $groups[] = [
                'emp'          => (int)$empP,
                'divisi'       => implode(', ', array_keys($divisi)),
                'periode'      => google_sheet_periode_label($periode),
                'status'       => $status,
                // ID pengajuan (submit_batch) -> Apps Script cocokkan baris lewat id.
                'id_pengajuan' => (string)$sb,
            ];
        }
    }

    // --- Fallback baris lama tanpa submit_batch ------------------------------
    foreach ($legacy as $l) {
        $statuses = $l['status'];
        $status = 'Approved';
        if (in_array('Waiting', $statuses, true)) {
            $status = 'Waiting';
        } elseif (in_array('Rejected', $statuses, true)) {
            $status = 'Rejected';
        }
        if ($status === 'Waiting') continue;
        $periode = array_values(array_unique(array_filter($l['periode'])));
        sort($periode);
        $groups[] = [
            'emp'     => (int)$l['emp'],
            'divisi'  => (string)$l['divisi'],
            'periode' => google_sheet_periode_label($periode),
            'status'  => $status,
        ];
    }

    if (!$groups) return 0;

    // Nama approver utk kolom approved_by (best-effort; kosong kalau gagal).
    $approverName = '';
    try {
        [$approverName] = google_sheet_emp_identity($pdo, $approverEmp);
    } catch (Throwable $e) {
        $approverName = '';
    }
    foreach ($groups as &$g) {
        $g['approved_by'] = $approverName;
        // Kolom status_email_approval: diisi default 'Pending' saat BOD klik
        // Approve/Reject (permintaan Pak 2026-12-16), bukan saat submit.
        $g['status_email_approval'] = 'Pending';
    }
    unset($g);

    try {
        return google_sheet_update_status($pdo, $groups);
    } catch (Throwable $e) {
        error_log('[kpi-sheet] sync approval gagal: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Status gabungan satu batch pengajuan dari daftar baris realisasi:
 * ada Waiting -> Waiting; semua Approved -> Approved; selain itu Rejected.
 *
 * @param array $rows baris dengan kunci approval_status
 */
function google_sheet_group_status(array $rows): string
{
    $sts = [];
    foreach ($rows as $r) {
        $sts[] = (string)($r['approval_status'] ?? '');
    }
    if (in_array('Waiting', $sts, true)) return 'Waiting';
    if ($sts && count(array_filter($sts, static fn($s) => $s === 'Approved')) === count($sts)) {
        return 'Approved';
    }
    if (in_array('Rejected', $sts, true)) return 'Rejected';
    return 'Waiting';
}
