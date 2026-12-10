<?php
/**
 * _kpi_verifikasi_switch.php — SAKLAR proses VERIFIKASI ACHIEVEMENT.
 *
 * Permintaan Pak (2026-12-10): proses verifikasi achievement DINONAKTIFKAN
 * sementara sementara angka masih dirapikan.
 *
 * false = NONAKTIF
 *   - tombol "Ajukan Verifikasi & Approve" disembunyikan di UI
 *     (flag `verifikasi_enabled` dari get_kpi_realisasi.php),
 *   - save_kpi_realisasi.php MENOLAK submit (submitted=1),
 *   - update_approval.php MENOLAK approve/reject.
 *   Input angka tetap bisa disimpan sebagai draft lewat tombol "Simpan".
 * true  = aktif seperti biasa.
 *
 * Ubah SATU baris di bawah untuk menyalakan lagi. Kalau dinyalakan, pastikan
 * frontend di-build ulang TIDAK perlu — flag ikut respons API.
 */

if (!defined('KPI_ACH_VERIFIKASI_ENABLED')) {
    define('KPI_ACH_VERIFIKASI_ENABLED', false);
}

if (!function_exists('kpiAchVerifikasiAktif')) {
    function kpiAchVerifikasiAktif(): bool
    {
        return KPI_ACH_VERIFIKASI_ENABLED === true;
    }
}
