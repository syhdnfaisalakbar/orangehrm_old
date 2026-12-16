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
 * @param array $rows baris yang berhasil disubmit (butuh `divisi`, `periode`)
 * @return bool true kalau terkirim
 */
function google_sheet_notify_kpi_submit(PDO $pdo, int $emp, array $rows): bool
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

    $payload = [
        'action'            => 'append',
        'pengaju'           => $nama,
        'email'             => $email,
        'divisi'            => implode(', ', $divisi),
        'periode'           => $periodeLabel,
        'jumlah_indikator'  => $jumlahIndikator,
        'halaman_approval'  => google_chat_app_url('performance/approvalKpi'),
        'status_approval'   => 'Waiting',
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
 * @param array $groups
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
        if ($status === '') continue;

        if (!isset($cache[$emp])) $cache[$emp] = google_sheet_emp_identity($pdo, $emp);
        [$nama, $email] = $cache[$emp];

        $res = google_sheet_post([
            'action'           => 'update_status',
            'pengaju'          => $nama,
            'email'            => $email,
            'divisi'           => $divisi,
            'periode'          => $periode,
            'status_approval'  => $status,
            'halaman_approval' => google_chat_app_url('performance/approvalKpi'),
        ]);
        if (!empty($res['ok'])) $ok++;
    }
    return $ok;
}
