<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <div class="orangehrm-dashboard-header">
        <oxd-text type="card-title">Division Detail</oxd-text>
        <oxd-text type="subtitle-2">
          Ringkasan kinerja KPI per divisi. Klik sebuah divisi untuk melihat
          detail indikatornya.
        </oxd-text>
      </div>

      <oxd-divider />

      <div class="orangehrm-dp-filter">
        <oxd-form @submit-valid="onSearch" @reset="onReset">
          <oxd-form-row>
            <oxd-grid :cols="4" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <oxd-input-field
                  v-model="draftDivisi"
                  type="select"
                  :label="'Divisi'"
                  :options="divisionOptions"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="draftTahun"
                  type="select"
                  :label="'Tahun'"
                  :options="tahunOptions"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="draftBulan"
                  type="select"
                  :label="'Bulan'"
                  :options="bulanOptions"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="draftCabang"
                  type="select"
                  :label="'Cabang'"
                  :options="cabangOptions"
                />
              </oxd-grid-item>
            </oxd-grid>
          </oxd-form-row>

          <oxd-divider />

          <oxd-form-actions>
            <oxd-button display-type="ghost" label="Reset" type="reset" />
            <oxd-button
              class="orangehrm-left-space"
              display-type="secondary"
              label="Search"
              type="submit"
            />
            <!-- Tombol Export PDF sengaja dihilangkan (permintaan Pak).
                 Method onClickExportPdf + builder PDF tetap disimpan di file ini
                 supaya mudah diaktifkan lagi kalau nanti dibutuhkan. -->
            <!-- Tombol "Export Excel" (.xlsx, zero-dep). Warna success (hijau)
                 supaya beda dari tombol Search. Diexport = SEMUA baris hasil
                 filter (bukan hanya halaman pagination aktif), isinya mirror
                 tabel + baris total periode. -->
            <oxd-button
              class="orangehrm-left-space"
              display-type="success"
              :label="'Export Excel'"
              type="button"
              :disabled="isLoading || periodeRows.length === 0"
              @click="exportExcel"
            />
          </oxd-form-actions>
        </oxd-form>
      </div>

      <div v-if="ytdValue !== null" class="orangehrm-gauge-card">
        <div class="orangehrm-gauge-header">
          <oxd-text tag="p" class="orangehrm-gauge-title">
            Pencapaian Divisi
          </oxd-text>
          <oxd-text tag="p" class="orangehrm-gauge-sub">
            {{ gaugeSubtitle }}
          </oxd-text>
        </div>

        <div class="orangehrm-gauge-body">
          <svg
            class="orangehrm-gauge-svg"
            viewBox="0 0 220 130"
            xmlns="http://www.w3.org/2000/svg"
          >
            <!-- busur latar (abu) menggunakan track penuh -->
            <path
              :d="gaugeTrackPath"
              fill="none"
              stroke="#e5e7eb"
              stroke-width="16"
              stroke-linecap="round"
            ></path>
            <!-- busur nilai (warna status) -->
            <path
              :d="gaugeArcPath"
              fill="none"
              :stroke="ytdStatus"
              stroke-width="16"
              stroke-linecap="round"
            ></path>
            <!-- jarum -->
            <line
              :x1="gaugeNeedle.x1"
              :y1="gaugeNeedle.y1"
              :x2="gaugeNeedle.x2"
              :y2="gaugeNeedle.y2"
              stroke="#1e293b"
              stroke-width="3"
              stroke-linecap="round"
            ></line>
            <circle cx="110" cy="110" r="6" fill="#1e293b"></circle>
            <!-- nilai -->
            <text
              x="110"
              y="78"
              text-anchor="middle"
              class="orangehrm-gauge-value-text"
            >
              {{ ytdDisplay }}
            </text>
            <text
              x="110"
              y="97"
              text-anchor="middle"
              class="orangehrm-gauge-status-text"
            >
              {{ ytdStatusText }}
            </text>
          </svg>
        </div>

        <div class="orangehrm-gauge-legend">
          <span class="gauge-legend-item">
            <i
              class="gauge-dot"
              :style="{background: statusColors.outstanding}"
            ></i>
            Outstanding
            <em class="gauge-legend-range">≥100</em>
          </span>
          <span class="gauge-legend-item">
            <i class="gauge-dot" :style="{background: statusColors.meet}"></i>
            Meet Expectation
            <em class="gauge-legend-range">90–99</em>
          </span>
          <span class="gauge-legend-item">
            <i
              class="gauge-dot"
              :style="{background: statusColors.attention}"
            ></i>
            Attention
            <em class="gauge-legend-range">80–89</em>
          </span>
          <span class="gauge-legend-item">
            <i
              class="gauge-dot"
              :style="{background: statusColors.warning}"
            ></i>
            Warning
            <em class="gauge-legend-range">&lt;80</em>
          </span>
        </div>
      </div>

      <div v-if="chartData.length" class="orangehrm-chart-card">
        <div class="orangehrm-chart-header">
          <oxd-text tag="p" class="orangehrm-chart-title">
            {{ chartTitle }}
          </oxd-text>
          <div class="orangehrm-chart-legend">
            <span class="chart-legend-item">
              <i
                class="chart-dot"
                :style="{background: statusColors.outstanding}"
              ></i>
              Outstanding
            </span>
            <span class="chart-legend-item">
              <i class="chart-dot" :style="{background: statusColors.meet}"></i>
              Meet
            </span>
            <span class="chart-legend-item">
              <i
                class="chart-dot"
                :style="{background: statusColors.attention}"
              ></i>
              Attention
            </span>
            <span class="chart-legend-item">
              <i
                class="chart-dot"
                :style="{background: statusColors.warning}"
              ></i>
              Warning
            </span>
            <span class="chart-legend-item">
              <i class="chart-dot" :style="{background: statusColors.grey}"></i>
              Belum Diisi
            </span>
          </div>
        </div>
        <oxd-bar-chart
          :data="chartData"
          :aspect-ratio="false"
          wrapper-classes="orangehrm-kpi-chart"
        ></oxd-bar-chart>
      </div>

      <div v-if="isLoading" class="orangehrm-dp-loading">
        <oxd-text>Memuat data…</oxd-text>
      </div>

      <div v-else-if="!yearBlocks.length" class="orangehrm-dp-empty">
        <oxd-text type="subtitle-2">
          Tidak ada data indikator untuk divisi/periode ini.
        </oxd-text>
      </div>

      <div v-else class="orangehrm-year-blocks">
        <div
          v-for="blk in ddPageBlocks"
          :key="`blk-${blk.year}`"
          class="orangehrm-year-block"
        >
          <div class="orangehrm-year-title">Tahun {{ blk.year }}</div>
          <div class="orangehrm-table-wrap">
            <table class="oxd-table-data orangehrm-kpi-year">
              <thead>
                <tr>
                  <th style="width: 22%">Indikator</th>
                  <th>Divisi</th>
                  <th>Cabang</th>
                  <th>Target</th>
                  <th>Bobot</th>
                  <th>Year</th>
                  <th>Schedule</th>
                  <th
                    v-for="(mb, i) in monthLabels"
                    :key="`mh-${blk.year}-${i}`"
                    class="orangehrm-month-head"
                  >
                    {{ mb }}
                  </th>
                  <th class="orangehrm-month-head">AVG Ach</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="g in blk.groups" :key="g.key">
                  <tr v-for="y in g.rows" :key="y.key">
                    <td>
                      <div class="orangehrm-indikator">{{ y.indikator }}</div>
                    </td>
                    <td>
                      <span class="orangehrm-divisi">{{
                        divisiName(y.divisi)
                      }}</span>
                    </td>
                    <td>
                      <span class="orangehrm-cabang">{{
                        y.cabang || 'HO'
                      }}</span>
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ y.target }}{{ y.satuan }}
                    </td>
                    <td class="orangehrm-num orangehrm-bold">{{ y.bobot }}%</td>
                    <td class="orangehrm-num orangehrm-bold">{{ blk.year }}</td>
                    <td class="orangehrm-bold">{{ y.schedule }}</td>
                    <td
                      v-for="m in 12"
                      :key="`c-${y.key}-${m}`"
                      class="orangehrm-num orangehrm-month-cell"
                    >
                      <span v-if="cellAch(y, m) !== ''">{{
                        cellAch(y, m)
                      }}</span>
                      <span v-else class="orangehrm-month-empty">—</span>
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      <span>{{ rowAvgAch(y) }}</span>
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ rowAvg(y) }}
                    </td>
                  </tr>
                  <tr class="orangehrm-total-row">
                    <td class="orangehrm-bold">AVG Ach</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ g.bobotTotal }}%
                    </td>
                    <td></td>
                    <td></td>
                    <td
                      v-for="m in 12"
                      :key="`t-${g.key}-${m}`"
                      class="orangehrm-num orangehrm-bold"
                    >
                      {{ groupMonthAch(g, m) }}
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      <span>{{ groupAvgAch(g) }}</span>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <!-- Tabel kedua: KPI Ach per bulan (permintaan Pak 2026-12-07).
               Data & baris sama dengan tabel di atas, tetapi sel bulan berisi
               KPI Ach indikator (poin bobot) dan kolom akhir hanya AVG KPI Ach.
               Nilai baris TOTAL bulan = JUMLAH KPI Ach indikator bulan itu,
               sama dengan baris "KPI Ach" di Input Realisasi KPI. -->
          <div class="orangehrm-subtable-title">
            <span class="orangehrm-subtable-judul">KPI Ach per Bulan</span>
            <span class="orangehrm-subtable-sub">
              Nilai berbobot tiap indikator (maksimum = total bobot divisi)
            </span>
          </div>
          <div class="orangehrm-table-wrap">
            <table class="oxd-table-data orangehrm-kpi-year">
              <thead>
                <tr>
                  <th style="width: 22%">Indikator</th>
                  <th>Divisi</th>
                  <th>Cabang</th>
                  <th>Target</th>
                  <th>Bobot</th>
                  <th>Year</th>
                  <th>Schedule</th>
                  <th
                    v-for="(mb, i) in monthLabels"
                    :key="`kmh-${blk.year}-${i}`"
                    class="orangehrm-month-head"
                  >
                    {{ mb }}
                  </th>
                  <th class="orangehrm-month-head">AVG KPI Ach</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="g in blk.groups" :key="`kg-${g.key}`">
                  <tr v-for="y in g.rows" :key="`ky-${y.key}`">
                    <td>
                      <div class="orangehrm-indikator">{{ y.indikator }}</div>
                    </td>
                    <td>
                      <span class="orangehrm-divisi">{{
                        divisiName(y.divisi)
                      }}</span>
                    </td>
                    <td>
                      <span class="orangehrm-cabang">{{
                        y.cabang || 'HO'
                      }}</span>
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ y.target }}{{ y.satuan }}
                    </td>
                    <td class="orangehrm-num orangehrm-bold">{{ y.bobot }}%</td>
                    <td class="orangehrm-num orangehrm-bold">{{ blk.year }}</td>
                    <td class="orangehrm-bold">{{ y.schedule }}</td>
                    <td
                      v-for="m in 12"
                      :key="`kc-${y.key}-${m}`"
                      class="orangehrm-num orangehrm-month-cell"
                    >
                      <span v-if="kpiAchCell(y, m) !== ''">{{
                        kpiAchCell(y, m)
                      }}</span>
                      <span v-else class="orangehrm-month-empty">—</span>
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ rowAvg(y) }}
                    </td>
                  </tr>
                  <tr class="orangehrm-total-row">
                    <td class="orangehrm-bold">KPI Ach</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ g.bobotTotal }}%
                    </td>
                    <td></td>
                    <td></td>
                    <td
                      v-for="m in 12"
                      :key="`kt-${g.key}-${m}`"
                      class="orangehrm-num orangehrm-bold"
                    >
                      {{ groupMonth(g, m) }}
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      <span :class="groupAvgClass(g)">{{ groupAvg(g) }}</span>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div v-if="ddUnits.length > 1" class="orangehrm-pager">
        <span class="orangehrm-pager-info">
          Menampilkan divisi {{ ddRange.from }}–{{ ddRange.to }} dari
          {{ ddUnits.length }} · {{ ddPageRowCount }} baris indikator
        </span>
        <div class="orangehrm-pager-controls">
          <label class="orangehrm-pager-size">
            Divisi per halaman
            <select v-model.number="ddPerPage" @change="ddGo(1)">
              <option :value="3">3</option>
              <option :value="5">5</option>
              <option :value="10">10</option>
              <option :value="999">Semua</option>
            </select>
          </label>
          <button
            type="button"
            class="orangehrm-pager-btn"
            :disabled="ddSafePage <= 1"
            @click="ddGo(ddSafePage - 1)"
          >
            ‹ Sebelumnya
          </button>
          <span class="orangehrm-pager-page"
            >Halaman {{ ddSafePage }} / {{ ddPages }}</span
          >
          <button
            type="button"
            class="orangehrm-pager-btn"
            :disabled="ddSafePage >= ddPages"
            @click="ddGo(ddSafePage + 1)"
          >
            Berikutnya ›
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import {OxdBarChart} from '@ohrm/oxd';
import {buildGroupedTablePdf} from '../utils/kpiReportPdf';
import {divisiName as divisiNameOf} from '../utils/divisi';
import {
  downloadXlsx,
  statusStyleForColor,
  XLSX_STYLE,
} from '../utils/xlsxReport';
import Swal from 'sweetalert2';

// Kolom file Export Excel (.xlsx) — mirror kolom tabel Division Detail.
const EXPORT_COLUMNS = [
  {title: 'Indikator', width: 38},
  {title: 'Periode', width: 14},
  {title: 'Cabang', width: 12},
  {title: 'Divisi', width: 18},
  {title: 'Skor', width: 10},
  {title: 'Status', width: 26},
];

// Jumlah BARIS per halaman tabel Division Detail. Pagination dipotong per BARIS
// supaya halaman tetap pendek/rapi walau satu periode berisi banyak indikator
// (mis. filter "Semua Divisi"). Baris "Total Skor Rata-rata" tiap periode tetap
// ditampilkan di bawah potongan barisnya, dihitung dari SELURUH baris grup itu.
const PAGE_SIZE = 10;

const STATUS_COLOR = {
  outstanding: '#1d4ed8',
  meet: '#15803d',
  attention: '#f59e0b',
  warning: '#dc2626',
  grey: '#94a3b8',
};

const statusColor = (s) => {
  if (s === null || s === undefined) return STATUS_COLOR.grey;
  if (s >= 100) return STATUS_COLOR.outstanding;
  if (s >= 90) return STATUS_COLOR.meet;
  if (s >= 80) return STATUS_COLOR.attention;
  return STATUS_COLOR.warning;
};

const statusInfo = (s) => {
  if (s === null || s === undefined)
    return {text: 'Belum diisi', cls: 'status-grey'};
  if (s >= 100) return {text: 'Outstanding Performance', cls: 'status-blue'};
  if (s >= 90) return {text: 'Meet Expectation', cls: 'status-green'};
  if (s >= 80) return {text: 'Attention', cls: 'status-yellow'};
  return {text: 'Warning', cls: 'status-red'};
};
const BULAN = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
];

export default {
  name: 'DivisionDetail',
  components: {
    'oxd-bar-chart': OxdBarChart,
  },
  props: {
    empNumber: {type: Number, default: 0},
  },
  data() {
    return {
      isLoading: true,
      rows: [],
      selectedDivisi: null,
      draftDivisi: null,
      selectedTahun: null,
      draftTahun: null,
      selectedBulan: null,
      draftBulan: null,
      selectedCabang: null,
      draftCabang: null,
      currentPage: 1,
      // Pagination tabel indikator × 12 bulan (dipotong per GRUP DIVISI).
      ddPage: 1,
      ddPerPage: 3,
    };
  },
  computed: {
    statusColors() {
      return STATUS_COLOR;
    },
    // Label filter aktif — dipakai header print (Export PDF).
    divisiLabel() {
      return this.selectedDivisi?.label || 'Semua Divisi';
    },
    cabangLabel() {
      return this.selectedCabang?.label || 'Semua Cabang';
    },
    tahunLabel() {
      return this.selectedTahun?.label || 'Semua Tahun';
    },
    bulanLabel() {
      return this.selectedBulan?.label || 'Semua Bulan';
    },
    exportDateLabel() {
      const d = new Date();
      const tgl = d.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
      });
      const jam = d.toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
      });
      return `${tgl} ${jam}`;
    },
    chartTahun() {
      // Tahun yang dipakai chart/gauge: tahun terpilih, jika ada; jika belum,
      // tahun terbaru dari baris yang sudah kena filter (divisi+periode).
      const thn = this.selectedTahun?.id ?? this.selectedTahun ?? 'all';
      if (thn !== 'all') return parseInt(String(thn), 10);
      // Tanpa filter tahun: pakai tahun TERBARU yang benar-benar punya
      // realisasi pada scope divisi+cabang. Kalau hanya mengambil periode
      // terbesar, baris jadwal tahun depan (mis. 2027-06 tanpa nilai) membuat
      // chart 2027 tampil kosong padahal data 2026 ada.
      let tahun = null;
      this.achScopeRows.forEach((r) => {
        const m = String(r.periode || '').match(/^(\d{4})-\d{2}$/);
        if (!m) return;
        if (String(r.realisasi ?? '').trim() === '') return;
        const y = parseInt(m[1], 10);
        if (!Number.isNaN(y) && (tahun === null || y > tahun)) tahun = y;
      });
      return tahun;
    },
    // Bulan terpilih pada filter ("all" bila belum dipilih spesifik). Dipakai
    // utk menyempitkan chart jadi 1 bar.
    activeBulan() {
      const id = this.selectedBulan?.id ?? this.selectedBulan ?? 'all';
      return id === 'all' ? 'all' : parseInt(String(id), 10);
    },
    // Rata-rata PER DIVISI dari baris yang sedang terfilter (divisi + tahun +
    // bulan): tiap divisi dihitung rata-rata dulu, lalu dirata-rata antar divisi
    // (tiap divisi berbobot sama). SAMA dengan metode Dashboard Divisi, jadi
    // angkanya identik saat filter = Semua Divisi / Semua Tahun / Semua Bulan.
    // (Keputusan Pak 2026-10-07; sebelumnya rata-rata per BARIS + Year-to-Date.)
    // Baris yang masuk hitungan gauge/grafik: scope divisi + tahun + cabang.
    // Filter BULAN ditangani terpisah supaya AVG tetap memakai semua bulan.
    achScopeRows() {
      const thn = this.selectedTahun?.id ?? this.selectedTahun ?? 'all';
      const kab = this.selectedCabang?.id ?? this.selectedCabang ?? 'all';
      return this.divisiRows.filter((r) => {
        const m = String(r.periode || '').match(/^(\d{4})-\d{2}$/);
        if (!m) return false;
        if (thn !== 'all' && m[1] !== String(thn)) return false;
        if (kab !== 'all' && (r.cabang || 'HO') !== String(kab)) return false;
        return true;
      });
    },
    achScopeYears() {
      const set = new Set();
      this.achScopeRows.forEach((r) => {
        const m = String(r.periode || '').match(/^(\d{4})-\d{2}$/);
        if (!m) return;
        // Hanya tahun yang punya nilai realisasi. Baris jadwal masa depan yang
        // masih kosong tidak boleh menambah pembagi AVG (kalau ikut, angka
        // "Semua Tahun" terlihat separuh dari tahun yang berjalan).
        if (String(r.realisasi ?? '').trim() === '') return;
        set.add(m[1]);
      });
      return Array.from(set).sort();
    },
    // Gauge = angka kolom AVG KPI Ach (baris KPI Ach) pada tabel (permintaan Pak
    // 2026-12-05). Per divisi: divAchAvg() = jumlah AVG KPI Ach tiap indikator,
    // persis kolom AVG KPI Ach. Bila beberapa divisi terpilih, dirata-rata antar
    // divisi (tiap divisi berbobot sama). Filter Bulan menyempitkan ke satu bulan
    // (divAchMonth = isi sel bulan baris KPI Ach).
    ytdValue() {
      const tahun = this.chartTahun;
      if (tahun === null) return null;
      const kab = this.selectedCabang?.id ?? this.selectedCabang ?? 'all';
      const rows = this.divisiRows.filter((r) => {
        const m = String(r.periode || '').match(/^(\d{4})-(\d{2})$/);
        if (!m || parseInt(m[1], 10) !== tahun) return false;
        if (kab !== 'all' && (r.cabang || 'HO') !== String(kab)) return false;
        return true;
      });
      if (!rows.length) return null;
      const map = this.achGroupMap(rows);
      const bln = this.activeBulan;
      const nilaiDivisi = [];
      map.forEach((g) => {
        const v =
          bln === 'all'
            ? this.divAchAvg(g, [String(tahun)])
            : this.divAchMonth(g, `${tahun}-${String(bln).padStart(2, '0')}`);
        if (v === null) return;
        nilaiDivisi.push(v);
      });
      if (!nilaiDivisi.length) return null;
      const avg = nilaiDivisi.reduce((a, b) => a + b, 0) / nilaiDivisi.length;
      return Math.round(avg * 100) / 100;
    },
    // Teks angka gauge: 2 desimal, sama formatnya dengan Dashboard Divisi.
    ytdDisplay() {
      return this.ytdValue === null ? '—' : this.ytdValue.toFixed(2) + '%';
    },
    // Subjudul gauge ikut menyebut filter periode yang sedang aktif.
    gaugeSubtitle() {
      if (
        this.tahunLabel === 'Semua Tahun' &&
        this.bulanLabel === 'Semua Bulan'
      )
        return 'KPI Ach seluruh divisi (semua periode)';
      return `KPI Ach seluruh divisi (${this.bulanLabel}, ${this.tahunLabel})`;
    },
    ytdStatus() {
      return this.ytdValue === null ? null : statusColor(this.ytdValue);
    },
    ytdStatusText() {
      const s = this.ytdValue;
      if (s === null) return 'Belum ada data';
      return statusInfo(s).text;
    },
    // Nilai YTD stabil sbg angka (null/undefined → 0), utk dipakai geometri SVG.
    safeYtdValue() {
      const v = Number(this.ytdValue);
      if (Number.isNaN(v)) return 0;
      return Math.min(100, Math.max(0, v));
    },
    // Geometri gauge: busur separuh lingkaran (kiri→atas→kanan) di koordinat SVG.
    // buildArc hidup di methods (berargumen, dipanggil imperatif) — JANGAN taruh
    // di computed karena computed getter tidak boleh dipanggil dengan argumen
    // (menyebabkan "Cannot convert object to primitive value" saat render).
    gaugeArcPath() {
      const v = this.safeYtdValue;
      return this.buildArc(v, 90);
    },
    gaugeTrackPath() {
      return this.buildArc(100, 90);
    },
    gaugeNeedle() {
      const v = this.safeYtdValue;
      const cx = 110;
      const cy = 110;
      const r = 66;
      const rad = (deg) => (deg * Math.PI) / 180;
      const end = 180 - (180 * v) / 100;
      const penunjuk = {
        x: cx + r * Math.cos(rad(end)),
        y: cy - r * Math.sin(rad(end)),
      };
      return {
        x1: cx,
        y1: cy,
        x2: penunjuk.x.toFixed(2),
        y2: penunjuk.y.toFixed(2),
      };
    },
    divisionOptions() {
      const set = new Set();
      this.rows.forEach((r) => r.divisi && set.add(r.divisi));
      const divisiList = Array.from(set)
        .sort()
        .map((d) => ({id: d, label: this.divisiName(d)}));
      // Opsi "Semua Divisi" selalu pertama → juga jadi default saat halaman dibuka.
      return [{id: 'all', label: 'Semua Divisi'}, ...divisiList];
    },
    divisiRows() {
      const d = this.selectedDivisi;
      if (!d) return [];
      const id = d.id ?? d; // oxd select: v-model = object opsi {id,label}
      if (id === 'all') return this.rows;
      return this.rows.filter((r) => r.divisi === id);
    },
    tahunOptions() {
      // Ambil dari divisiRows (seluruh scope divisi), BUKAN periodeRows, supaya
      // semua tahun tetap tampil walau sudah terpilih/pilih tahun tertentu.
      const set = new Set();
      this.divisiRows.forEach((r) => {
        if (/^\d{4}-/.test(String(r.periode || '')))
          set.add(String(r.periode).slice(0, 4));
      });
      const tahunList = Array.from(set)
        .sort((a, b) => Number(b) - Number(a))
        .map((y) => ({id: y, label: y}));
      return [{id: 'all', label: 'Semua Tahun'}, ...tahunList];
    },
    bulanOptions() {
      // Selalu 12 bulan penuh (bulan tanpa data tetap tampil; nilainya 0).
      const bulanList = Array.from({length: 12}, (_, i) => ({
        id: String(i + 1),
        label: BULAN[i],
      }));
      return [{id: 'all', label: 'Semua Bulan'}, ...bulanList];
    },
    // Cabang unik dari baris divisi terpilih (NULL/'' ditampilkan sebagai 'HO').
    // Ambil dari divisiRows (bukan rows mentah) supaya saat divisi dipilih,
    // daftar cabang ikut menyempit — konsisten dgn cara tahunOptions diambil.
    cabangOptions() {
      const set = new Set();
      this.divisiRows.forEach((r) => set.add(r.cabang || 'HO'));
      const cabangList = Array.from(set)
        .sort()
        .map((c) => ({id: c, label: c}));
      return [{id: 'all', label: 'Semua Cabang'}, ...cabangList];
    },
    // Baris divisi terpilih yang juga sudah difilter tahun, bulan & cabang.
    periodeRows() {
      const thn = this.selectedTahun?.id ?? this.selectedTahun ?? 'all';
      const bln = this.selectedBulan?.id ?? this.selectedBulan ?? 'all';
      const kab = this.selectedCabang?.id ?? this.selectedCabang ?? 'all';
      return this.divisiRows.filter((r) => {
        const mP = String(r.periode || '').match(/^(\d{4})-(\d{2})$/);
        if (thn !== 'all') {
          if (!mP || mP[1] !== String(thn)) return false;
        }
        if (bln !== 'all') {
          if (!mP || mP[2] !== String(bln).padStart(2, '0')) return false;
        }
        if (kab !== 'all' && (r.cabang || 'HO') !== String(kab)) return false;
        return true;
      });
    },
    // Judul chart dinamis: menyempit jadi "Rata-rata Skor KPI — Bulan Tahun"
    // bila bulan spesifik dipilih, selain itu judul per-bulan setahun.
    chartTitle() {
      const thn = this.chartTahun;
      const bln = this.activeBulan;
      if (thn === null) return 'KPI Ach';
      if (bln !== 'all') {
        const ym = `${thn}-${String(bln).padStart(2, '0')}`;
        return `KPI Ach — ${this.formatPeriode(ym)} (rata-rata per divisi)`;
      }
      return `KPI Ach per Bulan (rata-rata per divisi, ${thn})`;
    },
    // ==== Tabel gaya tahunan (permintaan Pak 2026-11-19) ====
    // Kolom & isi mengikuti tabel Input Realisasi KPI (12 kolom bulan + AVG KPI
    // Ach) tetapi TANPA kolom Aksi. Filter Bulan tidak memengaruhi tabel (hanya
    // gauge/grafik); filter Tahun menentukan blok tabel yang tampil.
    monthLabels() {
      return [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'Mei',
        'Jun',
        'Jul',
        'Agu',
        'Sep',
        'Okt',
        'Nov',
        'Des',
      ];
    },
    yearBlocks() {
      const thn = this.selectedTahun?.id ?? this.selectedTahun ?? 'all';
      const kab = this.selectedCabang?.id ?? this.selectedCabang ?? 'all';
      const rows = this.divisiRows.filter((r) => {
        const m = String(r.periode || '').match(/^(\d{4})-(\d{2})$/);
        if (!m) return false;
        if (thn !== 'all' && m[1] !== String(thn)) return false;
        if (kab !== 'all' && (r.cabang || 'HO') !== String(kab)) return false;
        return true;
      });
      const byYear = new Map();
      for (const r of rows) {
        const year = String(r.periode).slice(0, 4);
        const mm = parseInt(String(r.periode).slice(5, 7), 10);
        if (!byYear.has(year)) byYear.set(year, new Map());
        const byDiv = byYear.get(year);
        const divKey = r.divisi || '';
        if (!byDiv.has(divKey)) byDiv.set(divKey, new Map());
        const byInd = byDiv.get(divKey);
        // Nama indikator dinormalisasi: buang tanda kutip/spasi liar di ujung.
        // Data lama sempat tersimpan dengan tanda kutip (mis. `"Employee
        // Satisfaction ...`), sehingga satu indikator bisa muncul dua kali.
        const namaInd = this.cleanIndikator(r.indikator);
        const indKey = `${String(
          r.cabang || '',
        ).toLowerCase()}|${namaInd.toLowerCase()}`;
        if (!byInd.has(indKey)) {
          byInd.set(indKey, {
            key: `${year}|${divKey}|${indKey}`,
            indikator: namaInd,
            divisi: r.divisi,
            cabang: r.cabang || '',
            target: r.target,
            satuan: r.satuan || '',
            bobot: r.bobot,
            rumus: r.rumus,
            schedule: r.schedule,
            months: {},
          });
        }
        const item = byInd.get(indKey);
        item.months[mm] = r;
        // Metadata (Target/Bobot/Schedule) diambil dari setup UMUM (periode
        // NULL) supaya sama dengan tabel Input Realisasi KPI; setup periode
        // khusus hanya menyumbang nilai realisasi bulan itu.
        if (!r.periode) {
          item.target = r.target;
          item.bobot = r.bobot;
          item.rumus = r.rumus;
          item.schedule = r.schedule;
          item.satuan = r.satuan || '';
        }
      }
      const out = [];
      Array.from(byYear.keys())
        .sort((a, b) => String(b).localeCompare(String(a)))
        .forEach((year) => {
          const groups = [];
          byYear.get(year).forEach((byInd, divKey) => {
            const list = Array.from(byInd.values());
            const bobotTotal =
              Math.round(
                list.reduce((a, y) => a + (Number(y.bobot) || 0), 0) * 100,
              ) / 100;
            groups.push({
              key: `${year}|${divKey}`,
              divisi: divKey,
              bobotTotal,
              rows: list,
            });
          });
          // Urutan grup DIVISI mengikuti urutan data dari proxy (sama dengan
          // menu Performance > Input Realisasi KPI), bukan alfabetis.
          out.push({year, groups});
        });
      // Tahun yang belum punya realisasi sama sekali tidak perlu ditampilkan
      // (mis. 2027 yang baru berisi jadwal) - kecuali dipilih eksplisit di filter.
      const dipilih = thn !== 'all' ? String(thn) : null;
      return out.filter((blk) => {
        if (dipilih && blk.year === dipilih) return true;
        return blk.groups.some((g) =>
          g.rows.some((y) =>
            Object.keys(y.months).some(
              (m) => this.achValueOf(y, Number(m)) !== null,
            ),
          ),
        );
      });
    },
    periodeGroups() {
      const map = new Map();
      for (const r of this.periodeRows) {
        const key = r.periode || '';
        if (!map.has(key)) map.set(key, {periode: r.periode, rows: []});
        map.get(key).rows.push(r);
      }
      return Array.from(map.values()).sort((a, b) =>
        String(b.periode).localeCompare(String(a.periode)),
      );
    },
    // Datar baris (row) beserta grup periodenya — dasar pagination per BARIS.
    flatRows() {
      const out = [];
      this.periodeGroups.forEach((g) => {
        g.rows.forEach((r) => out.push({g, r}));
      });
      return out;
    },
    // Jumlah halaman = ceil(jumlah BARIS / PAGE_SIZE).
    pages() {
      return Math.max(1, Math.ceil(this.flatRows.length / PAGE_SIZE));
    },
    // Potong per BARIS, lalu bentuk ulang grup periode dari baris halaman ini.
    // Tiap grup membawa `full` (grup periode LENGKAP) supaya baris "Total Skor
    // Rata-rata" tetap dihitung dari seluruh baris grup, bukan cuma potongan.
    paginatedPeriodGroups() {
      const start = (this.currentPage - 1) * PAGE_SIZE;
      const slice = this.flatRows.slice(start, start + PAGE_SIZE);
      const groups = [];
      let cur = null;
      for (const item of slice) {
        if (!cur || cur.full !== item.g) {
          cur = {periode: item.g.periode, rows: [], full: item.g};
          groups.push(cur);
        }
        cur.rows.push(item.r);
      }
      return groups;
    },
    // --- Pagination tabel divisi × indikator × 12 bulan (permintaan Pak
    // 2026-11-25) ---
    // Dipotong per GRUP DIVISI (bukan per baris) supaya baris TOTAL tiap divisi
    // selalu menempel dengan indikatornya dan tidak terpecah ke halaman lain.
    ddUnits() {
      const out = [];
      this.yearBlocks.forEach((blk) => {
        blk.groups.forEach((g) => out.push({year: blk.year, g}));
      });
      return out;
    },
    ddSize() {
      const n = Number(this.ddPerPage);
      return Number.isFinite(n) && n > 0 ? n : 3;
    },
    ddPages() {
      return Math.max(1, Math.ceil(this.ddUnits.length / this.ddSize));
    },
    ddSafePage() {
      return Math.min(Math.max(1, Number(this.ddPage) || 1), this.ddPages);
    },
    // Potongan grup halaman aktif, dibentuk ulang per tahun supaya judul
    // "Tahun YYYY" tetap benar walau berada di tengah daftar (filter Semua Tahun).
    ddPageBlocks() {
      const start = (this.ddSafePage - 1) * this.ddSize;
      const slice = this.ddUnits.slice(start, start + this.ddSize);
      const blocks = [];
      let cur = null;
      slice.forEach((u) => {
        if (!cur || cur.year !== u.year) {
          cur = {year: u.year, groups: []};
          blocks.push(cur);
        }
        cur.groups.push(u.g);
      });
      return blocks;
    },
    ddRange() {
      const total = this.ddUnits.length;
      if (!total) return {from: 0, to: 0};
      const from = (this.ddSafePage - 1) * this.ddSize + 1;
      return {from, to: Math.min(total, this.ddSafePage * this.ddSize)};
    },
    ddPageRowCount() {
      return this.ddPageBlocks.reduce(
        (n, blk) => n + blk.groups.reduce((m, g) => m + g.rows.length, 0),
        0,
      );
    },
    // Diagram batang: satu batang per bulan = rata-rata antar divisi dari
    // RATA-RATA ACHIEVEMENT divisi pada bulan itu (permintaan Pak 2026-11-22) —
    // nilainya sama dengan sel bulan baris TOTAL tabel: tiap indikator
    // achievement ÷ target × 100 (maks 100), dijumlahkan lalu dibagi jumlah
    // indikator yang achievement bulan itu terisi.
    chartData() {
      const BULAN_S = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'Mei',
        'Jun',
        'Jul',
        'Agu',
        'Sep',
        'Okt',
        'Nov',
        'Des',
      ];
      const tahun = this.chartTahun;
      if (tahun === null) return [];
      const kab = this.selectedCabang?.id ?? this.selectedCabang ?? 'all';
      const rows = this.divisiRows.filter((r) => {
        const m = String(r.periode || '').match(/^(\d{4})-(\d{2})$/);
        if (!m || parseInt(m[1], 10) !== tahun) return false;
        if (kab !== 'all' && (r.cabang || 'HO') !== String(kab)) return false;
        return true;
      });
      if (!rows.length) return [];
      const map = this.achGroupMap(rows);
      const bar = (i) => {
        const ym = `${tahun}-${String(i + 1).padStart(2, '0')}`;
        const values = [];
        map.forEach((g) => {
          // Bar = isi sel bulan baris KPI Ach (jumlah KPI Ach tiap indikator),
          // dirata-rata antar divisi bila lebih dari satu divisi.
          const v = this.divAchMonth(g, ym);
          if (v !== null) values.push(v);
        });
        if (!values.length) {
          return {value: 0, label: BULAN_S[i], color: statusColor(null)};
        }
        const avg = values.reduce((a, b) => a + b, 0) / values.length;
        return {
          value: Math.round(avg * 100) / 100,
          label: BULAN_S[i],
          color: statusColor(avg),
        };
      };
      // Bulan spesifik dipilih -> tampilkan HANYA 1 bar bulan tsb.
      const bln = this.activeBulan;
      if (bln !== 'all') return [bar(bln - 1)];
      // Selain itu 12 bulan penuh (bulan kosong tampil 0).
      return BULAN_S.map((_, i) => bar(i));
    },
  },
  watch: {
    // Saat filter berubah (Search/Reset) atau data dimuat ulang, pastikan halaman
    // aktif tidak melebihi jumlah halaman baru.
    periodeGroups() {
      if (this.pages < 1) this.currentPage = 1;
      else if (this.currentPage > this.pages) this.currentPage = this.pages;
    },
  },
  mounted() {
    this.fetchData();
  },
  methods: {
    // ==== Perhitungan KPI Ach (dipakai gauge, grafik, dan tabel) ====
    achOfCell(cell) {
      if (!cell) return null;
      const raw = String(cell.realisasi ?? '').trim();
      if (raw === '') return null;
      const n = Number(raw.replace(',', '.'));
      return Number.isNaN(n) ? null : n;
    },
    // Rumus KPI Ach per indikator - sama dengan kpiAchOfPopup() di Input
    // Realisasi KPI, termasuk aturan khusus per indikator:
    //   - Pengendalian Piutang Overdue: ach <= 2 -> bobot penuh, else (t/ach) x b
    //   - Stock Opname divisi LND (2026-11-25): realisasi <= target -> bobot penuh,
    //     realisasi > target -> (target / realisasi) x bobot
    // Rumus "makin kecil makin bagus" dengan cap bobot (permintaan Pak 2026-12-04):
    //   realisasi <= target -> bobot penuh
    //   realisasi >  target -> (target / realisasi) × bobot
    // Aktif bila kolom rumus memakai label '(Target/Achievement) x Bobot (Semakin kecil angkanya Semakin baik)'
    // ATAU divisi After Sales pada indikator Pengendalian Biaya. Harus SAMA dengan
    // isLowerCapped() di InputRealisasiKpi.vue.
    isLowerCapped(indikator, rumus, divisi) {
      if (/semakin kecil|cap bobot/i.test(String(rumus || ''))) return true;
      const div = String(divisi || '').toUpperCase();
      return (
        /pengendalian biaya/i.test(String(indikator || '')) &&
        /after\s*sales/i.test(div)
      );
    },
    kpiAchCalc(indikator, ach, target, bobot, divisi, rumus) {
      const t = Number(target);
      const b = Number(bobot);
      if (ach === null || !t || Number.isNaN(b)) return null;
      const nama = String(indikator || '');
      const div = String(divisi || '').toUpperCase();
      if (this.isLowerCapped(nama, rumus, div)) {
        return ach <= t ? b : Math.min(b, (t / ach) * b);
      }
      const stokOpnameLnd =
        /stock opname/i.test(nama) && (div === 'LND' || /logistic/i.test(div));
      if (stokOpnameLnd) {
        return ach <= t ? b : Math.min(b, (t / ach) * b);
      }
      if (/pengendalian piutang overdue/i.test(nama)) {
        return ach <= 2 ? b : Math.min(b, (t / ach) * b);
      }
      return ach >= t ? b : (ach / t) * b;
    },
    // Kelompokkan baris per DIVISI -> indikator (nama + cabang). Bulan disimpan
    // berkunci 'YYYY-MM' supaya bisa dihitung lintas tahun.
    achGroupMap(rows) {
      const map = new Map();
      rows.forEach((r) => {
        const divKey = r.divisi || '';
        if (!map.has(divKey))
          map.set(divKey, {divisi: divKey, items: new Map()});
        const g = map.get(divKey);
        const nama = this.cleanIndikator(r.indikator);
        const key = `${String(
          r.cabang || '',
        ).toLowerCase()}|${nama.toLowerCase()}`;
        if (!g.items.has(key)) {
          g.items.set(key, {
            indikator: nama,
            cabang: r.cabang || '',
            target: r.target,
            bobot: r.bobot,
            rumus: r.rumus,
            schedule: r.schedule,
            months: {},
          });
        }
        const item = g.items.get(key);
        item.months[String(r.periode)] = r;
        // Metadata diambil dari setup dengan jadwal terpanjang (setup umum),
        // bukan setup periode khusus yang jadwal/targetnya bisa berbeda.
        if (
          this.scheduleMonthsOf(r.schedule).length >
          this.scheduleMonthsOf(item.schedule).length
        ) {
          item.target = r.target;
          item.bobot = r.bobot;
          item.rumus = r.rumus;
          item.schedule = r.schedule;
        }
      });
      return map;
    },
    // Σ KPI Ach seluruh indikator divisi pada satu bulan ('YYYY-MM').
    divAchMonth(g, ym) {
      let sum = 0;
      let filled = false;
      g.items.forEach((item) => {
        const cell = item.months[ym];
        if (!cell) return;
        const v = this.kpiAchCalc(
          item.indikator,
          this.achOfCell(cell),
          item.target,
          item.bobot,
          g.divisi,
          item.rumus,
        );
        if (v === null) return;
        sum += v;
        filled = true;
      });
      return filled ? sum : null;
    },
    // Σ AVG KPI Ach indikator divisi (persis kolom AVG KPI Ach baris TOTAL):
    // tiap indikator = Σ KPI Ach bulan jadwal ÷ jumlah bulan jadwal.
    divAchAvg(g, years) {
      const th = years && years.length ? years : [''];
      let sum = 0;
      let filled = false;
      g.items.forEach((item) => {
        const sched = this.scheduleMonthsOf(item.schedule);
        const keys = [];
        th.forEach((y) => {
          if (!y) return;
          sched.forEach((m) => keys.push(`${y}-${String(m).padStart(2, '0')}`));
        });
        let s = 0;
        let f = false;
        keys.forEach((k) => {
          const cell = item.months[k];
          if (!cell) return;
          const v = this.kpiAchCalc(
            item.indikator,
            this.achOfCell(cell),
            item.target,
            item.bobot,
            g.divisi,
            item.rumus,
          );
          if (v === null) return;
          s += v;
          f = true;
        });
        if (!f || !keys.length) return;
        sum += s / keys.length;
        filled = true;
      });
      return filled ? sum : null;
    },
    // Bersihkan nama indikator: buang kutip/spasi di awal & akhir, rapikan spasi.
    cleanIndikator(v) {
      return String(v || '')
        .replace(/^[\s"']+/, '')
        .replace(/[\s"']+$/, '')
        .replace(/\s+/g, ' ')
        .trim();
    },
    // Bulan-bulan yang masuk jadwal indikator (dipakai sebagai pembagi AVG).
    scheduleMonthsOf(schedule) {
      const s = String(schedule || '').toLowerCase();
      if (s.startsWith('triwulan') || s.includes('quarter'))
        return [3, 6, 9, 12];
      if (s.startsWith('semester')) return [6, 12];
      if (s.startsWith('annual') || s.startsWith('tahunan')) return [12];
      return [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
    },
    achValueOf(row, m) {
      const c = row.months[m];
      if (!c) return null;
      const raw = String(c.realisasi ?? '').trim();
      if (raw === '') return null;
      const n = Number(raw.replace(',', '.'));
      return Number.isNaN(n) ? null : n;
    },
    // Sama dengan kpiAchOfPopup() di Input Realisasi KPI, termasuk aturan khusus
    // Pengendalian Piutang Overdue (<=2 bobot penuh, >2 (target/ach) x bobot).
    kpiAchOfRow(row, m) {
      return this.kpiAchCalc(
        row.indikator,
        this.achValueOf(row, m),
        row.target,
        row.bobot,
        row.divisi,
        row.rumus,
      );
    },
    // Desimal sel realisasi bulan. Default 2; Stock Opname divisi LND memakai 3
    // desimal (permintaan Pak 2026-11-25) karena targetnya 0.025 — kalau 2
    // desimal nilainya tampil 0.00 dan tidak terbaca.
    achDecimalsOf(row) {
      const nama = String(row.indikator || '');
      const div = String(row.divisi || '').toUpperCase();
      if (
        /stock opname/i.test(nama) &&
        (div === 'LND' || /logistic/i.test(div))
      ) {
        return 3;
      }
      return 2;
    },
    cellAch(row, m) {
      const ach = this.achValueOf(row, m);
      if (ach === null) return '';
      return ach.toFixed(this.achDecimalsOf(row));
    },
    rowAvg(row) {
      const months = this.scheduleMonthsOf(row.schedule);
      let sum = 0;
      let filled = false;
      for (let m = 1; m <= 12; m += 1) {
        if (!months.includes(m)) continue;
        const k = this.kpiAchOfRow(row, m);
        if (k === null) continue;
        sum += k;
        filled = true;
      }
      return filled ? `${(sum / months.length).toFixed(2)}%` : '—';
    },
    // Sel bulan baris KPI Ach — SAMA dengan Input Realisasi KPI (commit d79bea6):
    // JUMLAH KPI Ach tiap indikator bulan itu (rumus popup klip / kpiAchCalc,
    // termasuk aturan "Semakin kecil" & aturan khusus). Satuannya poin bobot,
    // jadi maksimum = total bobot divisi. Indikator kosong bulan itu = 0 poin;
    // bulan tanpa nilai sama sekali → '—'.
    groupMonth(g, m) {
      let sum = 0;
      let filled = false;
      for (const y of g.rows) {
        const k = this.kpiAchOfRow(y, m);
        if (k === null) continue;
        sum += k;
        filled = true;
      }
      return filled ? `${sum.toFixed(2)}%` : '—';
    },
    // Sel bulan tabel KEDUA ("KPI Ach per Bulan"): nilai KPI Ach indikator itu
    // pada bulan tersebut (poin bobot, 2 desimal). Kosong = '' supaya template
    // menampilkan '—'. Nilainya sama dengan kpiAchOfPopup() di Input Realisasi
    // KPI, jadi angkanya harus identik.
    kpiAchCell(row, m) {
      const v = this.kpiAchOfRow(row, m);
      return v === null ? '' : `${v.toFixed(2)}%`;
    },
    // Sel bulan baris TOTAL tabel PERTAMA (achievement): rata-rata achievement
    // indikator yang TERISI bulan itu (maks 100), bukan jumlah KPI Ach.
    // Dipisah 2026-12-07 supaya isi tabel konsisten dengan sel indikatornya;
    // jumlah KPI Ach per bulan kini ada di tabel kedua (groupMonth()).
    groupMonthAch(g, m) {
      let sum = 0;
      let count = 0;
      for (const y of g.rows) {
        const v = this.achPctOf(y, m);
        if (v === null) continue;
        sum += v;
        count += 1;
      }
      return count ? `${(sum / count).toFixed(2)}%` : '—';
    },
    groupAvgValue(g) {
      let sum = 0;
      let filled = false;
      for (const y of g.rows) {
        const months = this.scheduleMonthsOf(y.schedule);
        let s = 0;
        let f = false;
        for (let m = 1; m <= 12; m += 1) {
          if (!months.includes(m)) continue;
          const k = this.kpiAchOfRow(y, m);
          if (k === null) continue;
          s += k;
          f = true;
        }
        if (!f) continue;
        sum += s / months.length;
        filled = true;
      }
      return filled ? sum : null;
    },
    groupAvg(g) {
      const v = this.groupAvgValue(g);
      return v === null ? '—' : `${v.toFixed(2)}%`;
    },
    // Warna angka AVG KPI Ach baris KPI Ach: >=100 biru, >=90 hijau,
    // >=80 kuning, <80 merah (sama dengan Input Realisasi KPI).
    groupAvgClass(g) {
      return this.achClassOf(this.groupAvgValue(g));
    },
    // ==== Kolom AVG Ach (sama persis dengan Input Realisasi KPI) ====
    // Ach bulan = achievement ÷ target × 100, maks 100 (indikator ber-rumus
    // Target/Achievement dibalik arahnya). AVG Ach indikator = rata-rata hanya
    // dari bulan jadwal yang TERISI. AVG Ach baris TOTAL = jumlah AVG Ach
    // indikator ÷ jumlah indikator yang sudah ada nilainya.
    achPctOf(row, m) {
      const ach = this.achValueOf(row, m);
      const cell = row.months ? row.months[m] : null;
      const target = Number((cell && cell.target) || row.target) || 0;
      if (ach === null || !target) return null;
      const lower = cell ? !!cell.lower : !!row.lower;
      const s = lower ? (target / (ach || 1)) * 100 : (ach / target) * 100;
      return Math.min(100, s);
    },
    // Versi achPctOf untuk item hasil achGroupMap (bulan berkunci 'YYYY-MM'),
    // dipakai chart batang.
    achPctOfYm(item, ym) {
      const cell = item.months ? item.months[ym] : null;
      if (!cell) return null;
      const ach = this.achOfCell(cell);
      const target = Number((cell && cell.target) || item.target) || 0;
      if (ach === null || !target) return null;
      const lower = cell ? !!cell.lower : false;
      const s = lower ? (target / (ach || 1)) * 100 : (ach / target) * 100;
      return Math.min(100, s);
    },
    // Satu divisi, satu bulan: rata-rata achievement indikator yang terisi
    // (sama dengan sel bulan baris TOTAL tabel untuk divisi itu).
    divMonthAchAvg(g, ym) {
      let sum = 0;
      let count = 0;
      g.items.forEach((item) => {
        const v = this.achPctOfYm(item, ym);
        if (v === null) return;
        sum += v;
        count += 1;
      });
      return count ? sum / count : null;
    },
    rowAvgAchValue(row) {
      const months = this.scheduleMonthsOf(row.schedule);
      let sum = 0;
      let count = 0;
      for (let m = 1; m <= 12; m += 1) {
        if (!months.includes(m)) continue;
        const v = this.achPctOf(row, m);
        if (v === null) continue;
        sum += v;
        count += 1;
      }
      return count ? sum / count : null;
    },
    rowAvgAch(row) {
      const v = this.rowAvgAchValue(row);
      return v === null ? '—' : `${v.toFixed(2)}%`;
    },
    rowAvgAchClass(row) {
      return this.achClassOf(this.rowAvgAchValue(row));
    },
    groupAvgAchValue(g) {
      let sum = 0;
      let count = 0;
      for (const y of g.rows) {
        const v = this.rowAvgAchValue(y);
        if (v === null) continue;
        sum += v;
        count += 1;
      }
      return count ? sum / count : null;
    },
    groupAvgAch(g) {
      const v = this.groupAvgAchValue(g);
      return v === null ? '—' : `${v.toFixed(2)}%`;
    },
    groupAvgAchClass(g) {
      return this.achClassOf(this.groupAvgAchValue(g));
    },
    // Warna angka AVG Ach: >=100 biru, >=90 hijau, >=80 kuning, <80 merah.
    achClassOf(v) {
      if (v === null || v === undefined) return 'orangehrm-skor-grey';
      if (v >= 100) return 'orangehrm-skor-blue';
      if (v >= 90) return 'orangehrm-skor-green';
      if (v >= 80) return 'orangehrm-skor-yellow';
      return 'orangehrm-skor-red';
    },
    // Nama tampilan divisi (nilai DB tetap kode: FNA, PM, SAD, ...).
    divisiName(code) {
      return divisiNameOf(code);
    },
    // Export PDF: generate file PDF langsung dari DATA (bukan dari DOM/print
    // browser) lalu auto-download. Isi PDF = tabelnya saja (Indikator, Periode,
    // Cabang, Divisi, Skor, Status + baris total per periode) — gauge & chart
    // sengaja TIDAK ikut. Zero dependency: pakai util buildGroupedTablePdf.
    async onClickExportPdf() {
      try {
        const groups = this.periodeGroups.map((g) => ({
          label: `Periode: ${this.formatPeriode(g.periode)}`,
          rows: g.rows.map((r) => [
            r.indikator,
            this.formatPeriode(r.periode),
            r.cabang || 'HO',
            r.divisi,
            this.skorDisplayRow(r),
            this.statusTextFor(r.skor),
          ]),
          total: [
            `Total Skor Rata-rata (${this.formatPeriode(g.periode)})`,
            this.formatPeriode(g.periode),
            '',
            '',
            this.groupSkorDisplay(g),
            this.groupStatus(g),
          ],
        }));

        if (!groups.length) {
          this.$toast.error('Tidak ada data untuk di-export.');
          return;
        }

        const bytes = buildGroupedTablePdf({
          title: 'Division Detail - Laporan KPI',
          info: [
            `Divisi: ${this.divisiLabel}    Tahun: ${this.tahunLabel}    Bulan: ${this.bulanLabel}    Cabang: ${this.cabangLabel}`,
            `Dicetak: ${this.exportDateLabel}`,
          ],
          columns: [
            {label: 'Indikator', width: 300},
            {label: 'Periode', width: 75},
            {label: 'Cabang', width: 65},
            {label: 'Divisi', width: 95},
            {label: 'Skor', width: 60, align: 'right'},
            {label: 'Status', width: 199},
          ],
          groups,
          footer: 'OrangeHRM - PMS KPI',
        });

        const blob = new Blob([bytes], {type: 'application/pdf'});
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = this.buildExportFileName();
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(() => URL.revokeObjectURL(url), 2000);
        await Swal.fire({
          icon: 'success',
          title: 'Export Berhasil',
          text: 'File PDF berhasil dibuat.',
          confirmButtonText: 'OK',
        });
      } catch (e) {
        this.$toast.error('Gagal membuat PDF: ' + e.message);
      }
    },
    buildExportFileName(ext = 'pdf') {
      const slug = (value) =>
        String(value || '')
          .replace(/[^A-Za-z0-9]+/g, '-')
          .replace(/^-+|-+$/g, '');
      const stamp = new Date().toISOString().slice(0, 10).replace(/-/g, '');
      return `Division-Detail-KPI-${slug(this.divisiLabel)}-${slug(
        this.tahunLabel,
      )}-${slug(this.bulanLabel)}-${slug(this.cabangLabel)}-${stamp}.${ext}`;
    },
    // --- Export Excel (.xlsx, zero-dep) ---------------------------------
    // Diexport = SEMUA baris hasil filter (bukan hanya halaman pagination
    // aktif), bentuknya mirror tabel: baris indikator + baris "Total Skor
    // Rata-rata" tiap periode. Zero dependency: pakai util xlsxReport.
    exportExcel() {
      const groups = this.periodeGroups;
      if (!groups.length) {
        this.$toast.error('Tidak ada data untuk di-export.');
        return;
      }
      const rows = [];
      rows.push([{v: 'Division Detail - Laporan KPI', s: XLSX_STYLE.TITLE}]);
      rows.push([
        {
          v: `Divisi: ${this.divisiLabel}    Tahun: ${this.tahunLabel}    Bulan: ${this.bulanLabel}    Cabang: ${this.cabangLabel}`,
          s: XLSX_STYLE.META,
        },
      ]);
      rows.push([{v: `Dicetak: ${this.exportDateLabel}`, s: XLSX_STYLE.META}]);
      rows.push([]);
      rows.push(
        EXPORT_COLUMNS.map((c) => ({v: c.title, s: XLSX_STYLE.HEADER})),
      );
      for (const g of groups) {
        for (const r of g.rows) rows.push(this.exportDataRow(r));
        rows.push(this.exportTotalRow(g));
      }
      downloadXlsx({
        fileName: this.buildExportFileName('xlsx'),
        sheetName: 'Division Detail',
        columns: EXPORT_COLUMNS,
        rows,
      });
    },
    // Baris indikator: nilai yang TAMPIL di tabel (Skor dari computeScoreOf,
    // Status dari skor server) supaya file == layar == Export PDF.
    exportDataRow(r) {
      const skor = this.computeScoreOf(r);
      return [
        {v: r.indikator || '', s: XLSX_STYLE.CELL},
        {v: this.formatPeriode(r.periode), s: XLSX_STYLE.CENTER},
        {v: r.cabang || 'HO', s: XLSX_STYLE.CENTER},
        {v: this.divisiName(r.divisi), s: XLSX_STYLE.CELL},
        {v: skor === null ? '' : Math.round(skor * 10) / 10, s: XLSX_STYLE.PCT},
        {
          v: this.statusTextFor(r.skor),
          s: statusStyleForColor(statusInfo(r.skor).cls),
        },
      ];
    },
    // Baris TOTAL per periode (pita abu) + skor rata-rata & statusnya.
    exportTotalRow(g) {
      const grey = {v: '', s: XLSX_STYLE.TOTAL_LABEL};
      const skor = this.groupSkor(g);
      return [
        {
          v: `Total Skor Rata-rata (${this.formatPeriode(g.periode)})`,
          s: XLSX_STYLE.TOTAL_LABEL,
        },
        {...grey},
        {...grey},
        {...grey},
        {
          v: skor === null ? '' : Math.round(skor * 10) / 10,
          s: XLSX_STYLE.TOTAL_PCT,
        },
        {
          v: this.groupStatus(g),
          s: statusStyleForColor(statusInfo(skor).cls),
        },
      ];
    },
    // Susun busur dome kiri(180°)→atas(90°)→kanan(0°) sbg polyline (dialamatkan
    // hanya dari computed gauge — dipanggil dengan argumen eksplisit).
    buildArc(value, r) {
      const cx = 110;
      const cy = 110;
      const rad = (deg) => (deg * Math.PI) / 180;
      const end = 180 - (180 * Number(value)) / 100;
      const n = 48;
      const pts = [];
      for (let i = 0; i <= n; i++) {
        const deg = 180 - ((180 - end) * i) / n;
        const x = cx + Number(r) * Math.cos(rad(deg));
        const y = cy - Number(r) * Math.sin(rad(deg));
        pts.push(`${x.toFixed(2)} ${y.toFixed(2)}`);
      }
      return `M ${pts.join(' L ')}`;
    },
    getBaseUrl() {
      const base = window.appGlobal?.baseUrl || '';
      return base.replace('/index.php', '') || '';
    },
    skorClass(s) {
      return `orangehrm-skor ${statusInfo(s).cls}`;
    },
    statusClass(s) {
      return `orangehrm-status ${statusInfo(s).cls}`;
    },
    statusTextFor(s) {
      return statusInfo(s).text;
    },
    skorDisplayRow(r) {
      const s = this.computeScoreOf(r);
      return s === null ? '—' : s.toFixed(1) + '%';
    },
    computeScoreOf(r) {
      if (
        r.realisasi === null ||
        r.realisasi === '' ||
        r.realisasi === undefined
      ) {
        return null;
      }
      const lower = !!r.lower;
      const target = Number(r.target) || 0;
      const real = Number(r.realisasi);
      if (target <= 0) return null;
      const s = lower ? (target / (real || 1)) * 100 : (real / target) * 100;
      return Math.min(100, s);
    },
    // Rata-rata PER DIVISI untuk satu periode (grup tabel): tiap divisi
    // dirata-rata dulu, lalu dirata-rata antar divisi — jadi baris "Total Skor
    // Rata-rata (Periode X)" angkanya sama dengan batang bulan X di diagram.
    groupSkor(g) {
      const perDivisi = new Map();
      for (const r of g.rows) {
        if (!r.divisi) continue;
        const s = this.computeScoreOf(r);
        if (s === null || s === undefined) continue;
        if (!perDivisi.has(r.divisi))
          perDivisi.set(r.divisi, {sum: 0, count: 0});
        const d = perDivisi.get(r.divisi);
        d.sum += s;
        d.count += 1;
      }
      if (!perDivisi.size) return null;
      const avgPerDivisi = Array.from(perDivisi.values()).map(
        (d) => d.sum / d.count,
      );
      return avgPerDivisi.reduce((a, b) => a + b, 0) / avgPerDivisi.length;
    },
    groupSkorDisplay(g) {
      const s = this.groupSkor(g);
      return s === null ? '—' : s.toFixed(1) + '%';
    },
    groupStatus(g) {
      const s = this.groupSkor(g);
      return s === null ? 'Belum diisi' : statusInfo(s).text;
    },
    groupBadge(g) {
      const s = this.groupSkor(g);
      return `orangehrm-status ${statusInfo(s).cls}`;
    },
    groupScoreColorClass(g) {
      const map = {
        'status-blue': 'orangehrm-skor-blue',
        'status-green': 'orangehrm-skor-green',
        'status-yellow': 'orangehrm-skor-yellow',
        'status-red': 'orangehrm-skor-red',
        'status-grey': 'orangehrm-skor-grey',
      };
      const s = this.groupSkor(g);
      return map[statusInfo(s).cls] || 'orangehrm-skor-grey';
    },
    formatPeriode(ym) {
      if (!ym) return '—';
      const p = String(ym).split('-');
      if (p.length !== 2) return ym;
      const m = parseInt(p[1], 10);
      if (Number.isNaN(m) || m < 1 || m > 12) return ym;
      return `${BULAN[m - 1]} ${p[0]}`;
    },
    formatBulan(m) {
      if (!m || m < 1 || m > 12) return m || '';
      return BULAN[m - 1];
    },
    async fetchData() {
      this.isLoading = true;
      try {
        const params = new URLSearchParams({emp: String(this.empNumber)});
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/get_kpi_realisasi.php?${params}`,
        );
        const json = await res.json();
        this.rows = json.status ? json.data?.rows || [] : [];
        // default divisi = Semua Divisi (draft + applied), simpan object opsi
        if (this.divisionOptions.length) {
          const semua = this.divisionOptions[0];
          this.draftDivisi = semua;
          this.selectedDivisi = semua;
        }
        // default periode = Semua Tahun + Semua Bulan (tampilan utuh saat dibuka)
        const thnDef = this.tahunOptions[0] || {
          id: 'all',
          label: 'Semua Tahun',
        };
        const blnDef = this.bulanOptions[0] || {
          id: 'all',
          label: 'Semua Bulan',
        };
        this.draftTahun = thnDef;
        this.selectedTahun = thnDef;
        this.draftBulan = blnDef;
        this.selectedBulan = blnDef;
        // default cabang = Semua Cabang
        const kabDef = this.cabangOptions[0] || {
          id: 'all',
          label: 'Semua Cabang',
        };
        this.draftCabang = kabDef;
        this.selectedCabang = kabDef;
      } catch (e) {
        this.$toast.error('Gagal memuat data: ' + e.message);
        this.rows = [];
      } finally {
        this.isLoading = false;
      }
    },
    onSearch() {
      // Terapkan pilihan divisi & periode (tahun/bulan) & cabang dari dropdown
      // ke tampilan.
      this.currentPage = 1;
      this.ddPage = 1;
      this.selectedDivisi = this.draftDivisi || this.divisionOptions[0];
      this.selectedTahun = this.draftTahun || this.tahunOptions[0];
      this.selectedBulan = this.draftBulan || this.bulanOptions[0];
      this.selectedCabang = this.draftCabang || this.cabangOptions[0];
    },
    // Pindah halaman tabel indikator (clamp 1..ddPages).
    ddGo(p) {
      const n = Number(p);
      this.ddPage = Math.min(
        Math.max(1, Number.isFinite(n) ? Math.round(n) : 1),
        this.ddPages,
      );
    },
    onReset() {
      const semua = this.divisionOptions[0] || {
        id: 'all',
        label: 'Semua Divisi',
      };
      const thnDef = this.tahunOptions[0] || {id: 'all', label: 'Semua Tahun'};
      const blnDef = this.bulanOptions[0] || {id: 'all', label: 'Semua Bulan'};
      const kabDef = this.cabangOptions[0] || {
        id: 'all',
        label: 'Semua Cabang',
      };
      this.currentPage = 1;
      this.ddPage = 1;
      this.draftDivisi = semua;
      this.selectedDivisi = semua;
      this.draftTahun = thnDef;
      this.selectedTahun = thnDef;
      this.draftBulan = blnDef;
      this.selectedBulan = blnDef;
      this.draftCabang = kabDef;
      this.selectedCabang = kabDef;
    },
  },
};
</script>

<style lang="scss" scoped>
.orangehrm-dashboard-header {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}
.orangehrm-dp-filter {
  margin-bottom: 1rem;
}
.orangehrm-left-space {
  margin-left: 0.5rem;
}
.orangehrm-dp-loading,
.orangehrm-dp-empty {
  padding: 2rem 0.5rem;
}
/* ---- Chart KPI ---- */
.orangehrm-gauge-card {
  background: #ffffff;
  border: 1px solid #e4e6ea;
  border-radius: 8px;
  padding: 1rem 1.25rem;
  margin-bottom: 1.25rem;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
  display: flex;
  flex-direction: column;
}
.orangehrm-gauge-header {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 0.5rem;
}
.orangehrm-gauge-title {
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  font-size: 14px;
  font-weight: 700;
  color: #1e293b;
}
.orangehrm-gauge-sub {
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  font-size: 12px;
  color: #64728c;
}
.orangehrm-gauge-body {
  display: flex;
  justify-content: center;
  padding-top: 0.5rem;
}
.orangehrm-gauge-svg {
  width: 100%;
  max-width: 340px;
  height: auto;
}
.orangehrm-gauge-value-text {
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  font-size: 30px;
  font-weight: 800;
  fill: #1e293b;
}
.orangehrm-gauge-status-text {
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  font-size: 12px;
  font-weight: 600;
  fill: #64728c;
}
.orangehrm-gauge-legend {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
  justify-content: center;
  margin-top: 0.75rem;
}
.gauge-legend-item {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  font-size: 12px;
  font-weight: 600;
  color: #334155;
}
.gauge-dot {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  display: inline-block;
}
.gauge-legend-range {
  font-style: normal;
  font-weight: 500;
  font-size: 11px;
  color: #94a3b8;
}
.orangehrm-chart-card {
  background: #ffffff;
  border: 1px solid #e4e6ea;
  border-radius: 8px;
  padding: 1rem 1.25rem;
  margin-bottom: 1.25rem;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}
.orangehrm-chart-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.75rem;
}
.orangehrm-chart-title {
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  font-size: 14px;
  font-weight: 700;
  color: #1e293b;
}
.orangehrm-chart-legend {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
}
.chart-legend-item {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 11px;
  color: #64728c;
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
}
.chart-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  display: inline-block;
}
.orangehrm-kpi-chart {
  height: 320px;
  width: 100%;
}
.orangehrm-table-wrap {
  overflow-x: auto;
  border: 1px solid #e4e6ea;
  border-radius: 8px;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}
.oxd-table-data {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  th {
    text-align: left;
    color: #929baa;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    padding: 0.8rem 0.6rem;
    border-bottom: 1px solid #e4e6ea;
    background: #ffffff;
    white-space: nowrap;
  }
  td {
    padding: 0.75rem 0.6rem;
    border-bottom: 1px solid #eceef0;
    color: #64728c;
    vertical-align: middle;
  }
  tbody tr:hover {
    background: #f7f9fb;
  }
}
.orangehrm-num {
  text-align: right;
}
.orangehrm-divisi,
.orangehrm-cabang {
  display: inline-block;
  padding: 3px 12px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 600;
  background: #f1f5f9;
  color: #64748b;
  white-space: nowrap;
}
.orangehrm-periode {
  white-space: nowrap;
}
.orangehrm-indikator {
  font-weight: 600;
  color: #303030;
}
.orangehrm-skor.status-blue {
  color: #1d4ed8;
  font-weight: 600;
}
.orangehrm-skor.status-green {
  color: #15803d;
  font-weight: 600;
}
.orangehrm-skor.status-yellow {
  color: #a16207;
  font-weight: 600;
}
.orangehrm-skor.status-red {
  color: #b91c1c;
  font-weight: 600;
}
.orangehrm-skor.status-grey {
  color: #64748b;
  font-weight: 600;
}
.orangehrm-status.status-blue {
  background: #dbeafe;
  color: #1d4ed8;
  padding: 3px 10px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 500;
  white-space: nowrap;
}
.orangehrm-status.status-green {
  background: #dcfce7;
  color: #15803d;
  padding: 3px 10px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 500;
  white-space: nowrap;
}
.orangehrm-status.status-yellow {
  background: #fef9c3;
  color: #a16207;
  padding: 3px 10px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 500;
  white-space: nowrap;
}
.orangehrm-status.status-red {
  background: #fef2f2;
  color: #b91c1c;
  padding: 3px 10px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 500;
  white-space: nowrap;
}
.orangehrm-status.status-grey {
  background: #f1f5f9;
  color: #64748b;
  padding: 3px 10px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 500;
  white-space: nowrap;
}
.orangehrm-sumber-link {
  color: #1d4ed8;
  font-weight: 600;
}
.orangehrm-modal-header {
  margin-bottom: 0.5rem;
}
.orangehrm-form-action {
  display: flex;
  justify-content: flex-end;
}
.orangehrm-total-row {
  background: #f8fafc;
  td {
    border-bottom: 2px solid #e4e6ea;
    color: #475569;
    font-size: 15px !important;
  }
}
.orangehrm-bold {
  font-weight: 700;
}
.orangehrm-skor-blue {
  color: #1d4ed8;
  font-weight: 700;
}
.orangehrm-skor-green {
  color: #15803d;
  font-weight: 700;
}
.orangehrm-skor-yellow {
  color: #a16207;
  font-weight: 700;
}
.orangehrm-skor-red {
  color: #b91c1c;
  font-weight: 700;
}
.orangehrm-skor-grey {
  color: #64748b;
  font-weight: 700;
}
.orangehrm-bottom-container {
  display: flex;
  justify-content: flex-end;
  padding: 1rem;
}
/* ==== Tabel gaya tahunan (permintaan Pak 2026-11-19) ====
   12 kolom bulan + AVG KPI Ach, tanpa kolom Aksi. */
.orangehrm-year-blocks {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
}
.orangehrm-year-title {
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  font-size: 13px;
  font-weight: 700;
  color: #303030;
  margin-bottom: 0.4rem;
}

/* Judul tabel kedua: KPI Ach per Bulan (permintaan Pak 2026-12-07) */
.orangehrm-subtable-title {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.5rem;
  /* Jarak antar dua tabel (permintaan Pak 2026-12-07 lanjutan): tabel
     achievement dan tabel KPI Ach diberi ruang lebih lega + garis pemisah. */
  margin: 2rem 0 0.6rem;
  padding-top: 1.1rem;
  border-top: 1px dashed #e4e6ea;

  .orangehrm-subtable-judul {
    font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
    font-size: 13px;
    font-weight: 700;
    color: #303030;
  }

  .orangehrm-subtable-sub {
    font-size: 11px;
    color: #64728c;
  }
}

/* Pagination tabel indikator × 12 bulan (per grup divisi) */
.orangehrm-pager {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.6rem;
  margin-top: 0.8rem;
  padding: 0.6rem 0.8rem;
  border: 1px solid #e8eaef;
  border-radius: 6px;
  background: #fff;

  &-info {
    font-size: 12px;
    color: #64728c;
  }

  &-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
  }

  &-size {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 12px;
    color: #64728c;

    select {
      height: 30px;
      padding: 0 0.4rem;
      border: 1px solid #d3d7de;
      border-radius: 4px;
      background: #fff;
      font-size: 12px;
      color: #303030;
    }
  }

  &-btn {
    height: 30px;
    padding: 0 0.7rem;
    border: 1px solid #d3d7de;
    border-radius: 4px;
    background: #fff;
    font-size: 12px;
    font-weight: 600;
    color: #303030;
    cursor: pointer;

    &:hover:not(:disabled) {
      background: #f4f6fa;
    }

    &:disabled {
      opacity: 0.45;
      cursor: not-allowed;
    }
  }

  &-page {
    font-size: 12px;
    font-weight: 700;
    color: #303030;
  }
}
.orangehrm-kpi-year {
  min-width: 1560px;
  thead th {
    font-weight: 700;
    color: #4b5563;
  }
  /* Kolom Indikator menempel di kiri saat tabel digeser horizontal. */
  th:first-child,
  td:first-child {
    position: sticky;
    left: 0;
    z-index: 2;
    background: #fff;
    box-shadow: 1px 0 0 #e4e6ea;
  }
  thead th:first-child {
    z-index: 3;
  }
  .orangehrm-total-row td {
    font-size: 13px !important;
    border-top: 2px solid #e4e6ea;
    background: #f3f4f6;
    color: #303030;
  }
  .orangehrm-total-row td:first-child {
    background: #f3f4f6;
  }
}
.orangehrm-month-head {
  text-align: center !important;
  white-space: nowrap;
}
.orangehrm-month-cell {
  padding: 0.6rem 0.5rem !important;
  text-align: center;
  white-space: nowrap;
}
.orangehrm-month-empty {
  color: #b7bcc4;
}
.orangehrm-divisi,
.orangehrm-cabang {
  font-weight: 700;
  color: #475569;
}
</style>
