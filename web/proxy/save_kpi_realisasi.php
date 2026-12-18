<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_kpi_verifikasi_switch.php';
require_once __DIR__ . '/_kpi_ach_calc.php';
/**
 * save_kpi_realisasi.php
 *
 * POST /proxy/save_kpi_realisasi.php   Body (JSON):
 *   {
 *     "emp": 1403,
 *     "submit": false,
 *     "rows": [
 *       { "setup_id": 1, "divisi": "Sales & Marketing", "cabang": "Jakarta",
 *         "periode": "2026-01", "realisasi": 96.0,
 *         "bukti": "uploads/bukti/.../file.pdf" },
 *       ...
 *     ]
 *   }
 *
 * 2026-09-25: filter divisi/periode DILIHAP di UI -> tiap baris membawa
 * divisi & periode sendiri (bisa campur divisi/periode dalam satu request).
 * Upsert ke ohrm_kpi_realisasi per (setup_id, periode). Skor & status
 * dihitung server-side. Scoping per baris: non-admin dipaksa ke divisi
 * mapping-nya, dan setup_id harus milik divisi yang dikirim.
 *
 * 2026-10-05 (cabang scope): realisasi kini dibedakan per cabang (unique
 * setup_id+periode+cabang). Scoping non-admin membatasi divisi DAN cabang.
 * `cabang` HARUS konkret (tidak boleh NULL) — untuk indikator yang berlaku
 * semua cabang (setup.cabang NULL) dipakai cabang user; untuk indikator
 * cabang-spesifik, cabang harus sama dengan setup.cabang.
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
$data = json_decode($raw, true);
if (!is_array($data) || !isset($data['rows']) || !is_array($data['rows'])) {
    echo json_encode(['status'=>'error','message'=>'Format data salah.']); exit;
}
$emp    = isset($data['emp']) ? (int)$data['emp'] : 0;
$submitted = !empty($data['submit']);
// Verifikasi achievement dinonaktifkan sementara (permintaan Pak 2026-12-10):
// tolak submit, tapi simpan draft tetap jalan.
if ($submitted && !kpiAchVerifikasiAktif()) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Proses verifikasi achievement sedang dinonaktifkan. Gunakan tombol Simpan untuk menyimpan sebagai draft.',
    ]);
    exit;
}

/**
 * Jendela penginputan menurut Schedule indikator (validasi SERVER, cermin dari
 * aturan di InputRealisasiKpi.vue — supaya tidak bisa diakali lewat request manual).
 *
 *  - Triwulan : hanya bulan ke-3 tiap triwulan -> Maret, Juni, September, Desember
 *  - Semester : hanya bulan ke-6 tiap semester -> Juni, Desember
 *  - lainnya  : tidak dibatasi
 *
 * Baris boleh diisi hanya kalau bulan pada `periode` termasuk bulan jadwal DAN
 * bulan itu sedang berjalan (tahun & bulan sama dengan hari ini, WIB).
 *
 * @return array{open: bool, reason: string}
 */
function scheduleInputWindow(string $schedule, string $periode, ?DateTimeImmutable $now = null): array {
    $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));

    if (!preg_match('/^(\d{4})-(\d{2})$/', $periode, $m)) {
        return ['open' => false, 'reason' => "Periode '$periode' tidak valid"];
    }
    $tahun = (int)$m[1];
    $bulan = (int)$m[2];

    // Aturan umum (SEMUA schedule): periode yang belum berjalan belum bisa diisi.
    // Otomatis terbuka saat bulan periode itu tiba. Contoh: periode 2026-12 saat
    // sekarang 2026-10 -> ditolak.
    $rowKey = $tahun * 100 + $bulan;
    $nowKey = (int)$now->format('Y') * 100 + (int)$now->format('n');
    if ($rowKey > $nowKey) {
        return [
            'open'   => false,
            'reason' => "Periode $periode belum berjalan (baru bisa diisi mulai bulan tersebut)",
        ];
    }

    $s = strtolower(trim($schedule));
    if ($s === 'triwulan') {
        $months = [3, 6, 9, 12];
    } elseif ($s === 'semester') {
        $months = [6, 12];
    } elseif ($s === 'annual') {
        // Annual: periode akhir tahun (Desember), jendela input Desember - Januari.
        $months = [12];
    } else {
        return ['open' => true, 'reason' => ''];
    }

    if (!in_array($bulan, $months, true)) {
        return [
            'open'   => false,
            'reason' => "Indikator $schedule: periode $periode tidak dipakai "
                . '(pengisian hanya pada bulan ke-3 triwulan / ke-6 semester / akhir tahun)',
        ];
    }

    // 2026-11-17: aturan "hanya boleh diisi tepat pada bulan tersebut" dihapus.
    // Sebelumnya sel (mis. Jun pada indikator Semester) tetap bisa diketik di UI,
    // tetapi server melewatinya -> angka "hilang" setelah refresh. Sekarang bulan
    // jadwal boleh diisi kapan saja selama periodenya sudah berjalan (dijaga
    // aturan umum di atas); periode masa depan tetap ditolak.
    return ['open' => true, 'reason' => ''];
}

function kpiScope(PDO $pdo, int $emp): array {
    $isAdmin = false;
    if ($emp > 0) {
        $st = $pdo->prepare("SELECT user_role_id FROM ohrm_user WHERE emp_number = ? AND deleted = 0 LIMIT 1");
        $st->execute([$emp]);
        $isAdmin = ((int)$st->fetchColumn() === 1);
    }
    $cabByDiv = [];
    if ($emp > 0) {
        $st = $pdo->prepare("SELECT divisi, cabang FROM ohrm_kpi_division_member WHERE emp_number = ? AND aktif = 1");
        $st->execute([$emp]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $div = (string)$r['divisi'];
            $cab = $r['cabang'] === null ? null : (string)$r['cabang'];
            // Normalisasi Head Office: literal 'HO' di mapping == '' (canonical HO).
            if ($cab === 'HO') $cab = '';
            if ($cab === null) {
                $cabByDiv[$div] = '*';
            } elseif (($cabByDiv[$div] ?? null) !== '*') {
                if (!isset($cabByDiv[$div])) $cabByDiv[$div] = [];
                if (!in_array($cab, $cabByDiv[$div], true)) $cabByDiv[$div][] = $cab;
            }
        }
    }
    return ['is_admin' => $isAdmin, 'cabang_by_divisi' => $cabByDiv];
}

/** apakah user boleh isi cabang $cab untuk divisi $div? */
function cabangAllowed(array $cabByDiv, string $div, string $cab): bool {
    $a = $cabByDiv[$div] ?? null;
    if ($a === null) return false;
    if ($a === '*') return true;
    return in_array($cab, $a, true);
}

try {
    $scope = kpiScope($pdo, $emp);
    $isAdmin = $scope['is_admin'];

    // ID batch Submit Final KPI: satu nilai untuk semua baris dalam satu kali
    // submit (dipakai tab Approval untuk mengelompokkan pengajuan: requester,
    // divisi, periode, jumlah indikator, status). Permintaan Pak 2026-12-16.
    $submitBatch = $submitted ? ('K' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)))) : null;

    $upsert = $pdo->prepare(
        "INSERT INTO ohrm_kpi_realisasi (setup_id, divisi, cabang, periode, realisasi, sumber_data, kpi_ach, submitted, approval_status, submit_batch, input_by)
         VALUES (:setup_id, :divisi, :cabang, :periode, :realisasi, :sumber_data, :kpi_ach, :submitted, :approval_status, :submit_batch, :input_by)
         ON DUPLICATE KEY UPDATE
            realisasi = VALUES(realisasi),
            sumber_data = IF(VALUES(sumber_data) IS NULL OR VALUES(sumber_data) = '', sumber_data, VALUES(sumber_data)),
            kpi_ach   = VALUES(kpi_ach),
            submitted = GREATEST(submitted, VALUES(submitted)),
            approval_status = IF(VALUES(submitted) = 1, 'Waiting', approval_status),
            -- Pengajuan ulang setelah ditolak: alasan penolakan lama dibersihkan.
            reject_reason = IF(VALUES(submitted) = 1, NULL, reject_reason),
            submit_batch = IF(VALUES(submitted) = 1, VALUES(submit_batch), submit_batch),
            updated_at = CURRENT_TIMESTAMP"
    );
    $getSetup = $pdo->prepare("SELECT indikator, rumus, target, bobot, lower_better AS `lower`, divisi, cabang, schedule FROM ohrm_kpi_setup WHERE id = ?");

    // History Achievement: pembaca nilai lama + penulis riwayat perubahan.
    $getOld = $pdo->prepare(
        "SELECT realisasi, bobot_snap, target_snap FROM ohrm_kpi_realisasi
          WHERE setup_id = ? AND periode = ? AND cabang = ?"
    );
    $insHist = $pdo->prepare(
        "INSERT INTO ohrm_kpi_realisasi_history
            (setup_id, divisi, cabang, periode, old_value, new_value, changed_by, changed_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
    );

    $saved = 0;
    $savedSetups = []; // setup_id unik yang tersimpan -> jumlah indikator
    // Baris (divisi + periode) yang benar-benar diajukan — dipakai menyusun
    // notifikasi Google Chat setelah loop selesai.
    $chatRows = [];
    $skippedEmpty = 0;
    $skippedJadwal = 0;
    $errors = [];
    foreach ($data['rows'] as $row) {
        $setupId = (int)($row['setup_id'] ?? 0);
        $divisi  = trim((string)($row['divisi'] ?? ''));
        $cabang  = trim((string)($row['cabang'] ?? ''));
        $periode = trim((string)($row['periode'] ?? ''));
        $real    = (isset($row['realisasi']) && $row['realisasi'] !== '') ? (float)$row['realisasi'] : null;
        // Kolom `bukti` sudah di-rename jadi `sumber_data` (2026-12-15).
        // Terima dua-duanya supaya request lama tetap jalan.
        $sumberData = trim((string)($row['sumber_data'] ?? ($row['bukti'] ?? '')));

        if ($setupId <= 0 || $divisi === '' || $periode === '') continue;
        if (!preg_match('/^\d{4}-\d{2}$/', $periode)) continue;
        // Cabang '' (HO) adalah nilai valid; tidak NULL. Unique (setup,periode,cabang)
        // bekerja karena '' bukan NULL. Scope cabang disaring di bawah.

        // Scope baris
        if (!$isAdmin) {
            $cabByDiv = $scope['cabang_by_divisi'];
            if (!isset($cabByDiv[$divisi]) || !cabangAllowed($cabByDiv, $divisi, $cabang)) {
                $errors[] = "Anda tidak berhak mengisi divisi/cabang: $divisi / $cabang";
                continue;
            }
        }

        // Setup harus milik divisi & konsisten dgn cabang
        $getSetup->execute([$setupId]);
        $s = $getSetup->fetch(PDO::FETCH_ASSOC);
        if (!$s || trim((string)$s['divisi']) !== $divisi) continue;
        $setupCabang = (string)($s['cabang'] ?? '');
        // Indikator cabang-spesifik: cabang baris harus sama dengan setup.cabang
        if ($setupCabang !== '' && $cabang !== $setupCabang) {
            $errors[] = "Indikator ($setupId) khusus cabang '$setupCabang', tidak boleh diisi utk cabang '$cabang'.";
            continue;
        }

        // Jadwal penginputan: Triwulan (3 bulan sekali) & Semester (6 bulan sekali).
        // Non-admin hanya boleh mengisi baris yang periodenya jatuh pada bulan
        // jadwal DAN bulan itu sedang berjalan. Admin dikecualikan (koreksi).
        if (!$isAdmin) {
            $win = scheduleInputWindow((string)($s['schedule'] ?? ''), $periode);
            if (!$win['open']) {
                $skippedJadwal++;
                continue;
            }
        }

        // Submit hanya untuk baris yang terisi; baris kosong tidak dikunci
        if ($submitted && $real === null) { $skippedEmpty++; continue; }

        $approvalStatus = $submitted ? 'Waiting' : null;
        // Ambil baris lama (sebelum upsert) utk deteksi perubahan + snapshot
        // bobot/target bulan itu (kalau ada, dipakai menghitung kpi_ach).
        $getOld->execute([$setupId, $periode, $cabang]);
        $old = $getOld->fetch(PDO::FETCH_ASSOC) ?: [];
        $oldVal = isset($old['realisasi']) && $old['realisasi'] !== null ? (float)$old['realisasi'] : null;
        $targetEff = (isset($old['target_snap']) && $old['target_snap'] !== null)
            ? (float)$old['target_snap'] : (float)$s['target'];
        $bobotEff = (isset($old['bobot_snap']) && $old['bobot_snap'] !== null)
            ? (float)$old['bobot_snap'] : (float)$s['bobot'];
        // kpi_ach = poin KPI Achievement bulan itu (pengganti kolom skor/status,
        // permintaan Pak 2026-12-15) — aturan sama dengan layar (kpiAchOfPopup).
        $kpiAch = kpiAchValue(
            (string)$s['indikator'],
            (string)($s['rumus'] ?? ''),
            (string)$s['divisi'],
            (bool)$s['lower'],
            $targetEff,
            $bobotEff,
            $real
        );
        $upsert->execute([
            ':setup_id' => $setupId,
            ':divisi'   => $divisi,
            ':cabang'   => $cabang,
            ':periode'  => $periode,
            ':realisasi'=> $real,
            ':sumber_data' => $sumberData !== '' ? $sumberData : null,
            ':kpi_ach'  => $kpiAch,
            ':submitted'=> $submitted ? 1 : 0,
            ':approval_status' => $approvalStatus,
            ':submit_batch' => $submitBatch,
            ':input_by' => $emp > 0 ? $emp : null,
        ]);
        $saved++;
        $savedSetups[$setupId] = true;
        if ($submitted) {
            // Hitung Ach% baris ini dengan aturan yang sama dengan layar
            // (cellScore): (realisasi/target)*100 maks 100; lower_better:
            // realisasi <= 0 -> 100, selain itu min(100, target/realisasi*100).
            $isLower = !empty($s['lower'])
                || preg_match('/semakin kecil|cap bobot/i', (string)($s['rumus'] ?? ''));
            $ach = null;
            if ((float)$targetEff != 0.0 && $real !== null) {
                if ($isLower) {
                    $ach = $real <= 0 ? 100.0 : min(100.0, ((float)$targetEff / $real) * 100);
                } else {
                    $ach = min(100.0, ($real / (float)$targetEff) * 100);
                }
            }
            // setup_id ikut dikirim supaya Chat/Spreadsheet bisa menghitung
            // jumlah INDIKATOR unik (bukan jumlah baris indikator-bulan).
            // ach/kpi_ach/schedule dipakai kolom AVG Ach & AVG KPI Ach
            // di spreadsheet (permintaan Pak 2026-12-17).
            $chatRows[] = [
                'setup_id' => $setupId,
                'divisi' => $divisi,
                'periode' => $periode,
                'ach' => $ach,
                'kpi_ach' => $kpiAch,
                'schedule' => (string)($s['schedule'] ?? ''),
            ];
        }
        // Catat riwayat perubahan nilai Achievement (lama -> baru). Mencakup juga
        // pengisian pertama (old null). Perubahan == nilai berbeda dari tersimpan.
        if ($oldVal !== $real) {
            $insHist->execute([
                $setupId,
                $divisi,
                $cabang,
                $periode,
                $oldVal,
                $real,
                $emp > 0 ? $emp : null,
            ]);
        }
        if ($submitted) {
            // CATATAN: tabel ohrm_kpi_approval_log TIDAK punya kolom `cabang`
            // (lihat update_approval.php yg juga insert tanpa cabang). JANGAN
            // tambahkan cabang di sini -> "Unknown column 'cabang'" saat submit.
            $log = $pdo->prepare("INSERT INTO ohrm_kpi_approval_log
                (setup_id, divisi, periode, action, realisasi, kpi_ach, acted_by, acted_at, note)
                VALUES (:setup_id, :divisi, :periode, 'submitted', :realisasi, :kpi_ach, :acted_by, NOW(), 'Diajukan ke verifikasi')");
            $log->execute([
                ':setup_id' => $setupId,
                ':divisi'   => $divisi,
                ':periode'  => $periode,
                ':realisasi'=> $real,
                ':kpi_ach'  => $kpiAch,
                ':acted_by' => $emp > 0 ? $emp : null,
            ]);
        }
    }

    // Hitungan "indikator" = setup_id unik, bukan jumlah baris (1 baris =
    // 1 indikator x 1 bulan). Permintaan Pak 2026-12-16.
    $jumlahIndikator = count($savedSetups);
    $msg = ($submitted ? 'Diajukan ke verifikasi' : 'Draft disimpan') . " ($jumlahIndikator indikator)";
    if ($submitted && $skippedEmpty > 0) $msg .= ", $skippedEmpty baris kosong dilewati";
    if ($skippedJadwal > 0) $msg .= ", $skippedJadwal baris di luar jadwal penginputan dilewati";
    if (!empty($errors)) $msg .= '. ' . implode(' | ', array_slice($errors, 0, 5));

    // Notifikasi Google Chat (space "Notification OrangeHRM") saat pengajuan
    // verifikasi & approve. Best-effort: kegagalan notifikasi TIDAK menggagalkan
    // penyimpanan dan tidak mengubah response ke frontend.
    if ($submitted && !empty($chatRows)) {
        require_once __DIR__ . '/_google_chat.php';
        try {
            google_chat_notify_kpi_submit($pdo, $emp, $chatRows);
        } catch (Throwable $e) {
            error_log('[kpi-chat] ' . $e->getMessage());
        }
        // Push ringkasan Submit Final KPI ke Google Spreadsheet (best-effort,
        // permintaan Pak 2026-12-15): pengaju, divisi, periode, jumlah
        // indikator diajukan, link halaman approval.
        require_once __DIR__ . '/_google_sheet.php';
        try {
            google_sheet_notify_kpi_submit($pdo, $emp, $chatRows, (string)$submitBatch);
        } catch (Throwable $e) {
            error_log('[kpi-sheet] ' . $e->getMessage());
        }
    }

    echo json_encode(['status'=>'success','message'=>$msg,'saved'=>$saved,'skippedEmpty'=>$skippedEmpty,'skippedJadwal'=>$skippedJadwal,'errors'=>$errors]);
} catch (Exception $e) {
    echo json_encode(['status'=>'error','message'=>'Gagal menyimpan: '.$e->getMessage()]);
}