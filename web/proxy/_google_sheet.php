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
 * Kolom yang dikirim (sesuai permintaan Pak 2026-12-15):
 *   pengaju, divisi, periode, jumlah_indikator, halaman_approval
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
 * Push ringkasan Submit Final KPI ke spreadsheet.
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

    $nama = '';
    if ($emp > 0) {
        try {
            $st = $pdo->prepare(
                "SELECT TRIM(CONCAT(COALESCE(emp_firstname,''), ' ', COALESCE(emp_lastname,'')))
                 FROM hs_hr_employee WHERE emp_number = ?"
            );
            $st->execute([$emp]);
            $nama = (string)($st->fetchColumn() ?: '');
        } catch (Throwable $e) {
            $nama = '';
        }
    }
    if ($nama === '') $nama = 'Karyawan #' . $emp;

    $divisi = [];
    $periode = [];
    foreach ($rows as $r) {
        $d = trim((string)($r['divisi'] ?? ''));
        $p = trim((string)($r['periode'] ?? ''));
        if ($d !== '') $divisi[$d] = true;
        if ($p !== '') $periode[$p] = true;
    }
    $divisi = array_keys($divisi);
    $periode = array_keys($periode);
    sort($periode);

    // Periode ditulis seperti di Chat ("November 2026"), digabung koma.
    $bulan = ['01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
              '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
              '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'];
    $periodeLabel = implode(', ', array_map(static function (string $p) use ($bulan): string {
        if (preg_match('/^(\d{4})-(\d{2})$/', $p, $m)) {
            return ($bulan[$m[2]] ?? $m[2]) . ' ' . $m[1];
        }
        return $p;
    }, $periode));

    $payload = [
        'pengaju'           => $nama,
        'divisi'            => implode(', ', $divisi),
        'periode'           => $periodeLabel,
        'jumlah_indikator'  => count($rows),
        'halaman_approval'  => google_chat_app_url('performance/approvalKpi'),
    ];

    $res = google_sheet_post($payload);
    return (bool)$res['ok'];
}
