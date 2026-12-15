<?php
/**
 * _kpi_ach_calc.php — nilai KPI Achievement (poin) untuk satu sel bulan.
 *
 * Cermin PERSIS dari kpiAchOfPopup() di
 * src/client/src/orangehrmPerformancePlugin/pages/InputRealisasiKpi.vue,
 * supaya angka `ohrm_kpi_realisasi.kpi_ach` yang dihitung server sama dengan
 * yang tampil di layar. Kalau aturan di frontend diubah, ubah di sini juga.
 *
 * Aturan:
 *  - Umum (semakin besar semakin baik): realisasi >= target -> bobot penuh;
 *    selain itu (realisasi / target) x bobot.
 *  - "Semakin kecil semakin baik" (lower_better = 1, atau teks rumus memuat
 *    "semakin kecil"/"cap bobot", atau After Sales + Pengendalian Biaya):
 *    realisasi <= target -> bobot penuh;
 *    realisasi >  target -> min(bobot, (target / realisasi) x bobot).
 *  - Stock Opname divisi LND/Logistic: aturan lower yang sama.
 *  - Pengendalian Piutang Overdue: realisasi <= 2 -> bobot penuh;
 *    realisasi > 2 -> min(bobot, (target / realisasi) x bobot).
 */

if (!function_exists('kpiAchLowerCapped')) {
    function kpiAchLowerCapped(string $indikator, string $rumus, string $divisi, $lower): bool
    {
        if ($lower === true || $lower === 1 || (string)$lower === '1') return true;
        if (preg_match('/semakin kecil|cap bobot/i', $rumus)) return true;
        return (bool)preg_match('/pengendalian biaya/i', $indikator)
            && (bool)preg_match('/after\s*sales/i', $divisi);
    }
}

if (!function_exists('kpiAchValue')) {
    /**
     * @return float|null null bila data belum cukup (realisasi kosong / target 0)
     */
    function kpiAchValue(
        string $indikator,
        string $rumus,
        string $divisi,
        $lower,
        $target,
        $bobot,
        $realisasi
    ): ?float {
        if ($realisasi === null || $realisasi === '') return null;
        $real   = (float)$realisasi;
        $target = (float)$target;
        $bobot  = (float)$bobot;
        if ($target == 0.0) return null;

        $divU = strtoupper($divisi);
        $stokOpnameLnd = (bool)preg_match('/stock opname/i', $indikator)
            && ($divU === 'LND' || (bool)preg_match('/logistic/i', $divU));
        $piutangOverdue = (bool)preg_match('/pengendalian piutang overdue/i', $indikator);
        $lowerCapped = kpiAchLowerCapped($indikator, $rumus, $divisi, $lower);

        if ($lowerCapped || $stokOpnameLnd) {
            if ($real <= $target) return round($bobot, 2);
            return round(min($bobot, ($target / $real) * $bobot), 2);
        }
        if ($piutangOverdue) {
            if ($real <= 2) return round($bobot, 2);
            return round(min($bobot, ($target / $real) * $bobot), 2);
        }
        if ($real >= $target) return round($bobot, 2);
        return round(($real / $target) * $bobot, 2);
    }
}
