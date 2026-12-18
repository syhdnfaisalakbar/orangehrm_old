<!--
/**
 * OrangeHRM — Approval KPI (PMS Antar-Departemen)
 *
 * Halaman persetujuan realisasi KPI yang sudah diajukan (submitted=1).
 * Data dari web/proxy/get_approval.php & update_approval.php.
 *
 * Alur: User Input Realisasi -> Simpan Draft (belum terlihat) -> Ajukan
 * Verifikasi & Approve (submitted=1, approval_status='Waiting') -> baris
 * muncul di halaman ini -> Admin Approve (Approved) / Reject (Rejected +
 * alasan).
 *
 * Approval/Reject PER BARIS (setup_id+periode). Tombol Approve/Reject HANYA
 * aktif untuk baris berstatus 'Waiting'; status lain tampil read-only agar
 * riwayat disetujui/ditolak tetap terlihat.
 */
-->
<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text class="orangehrm-main-title" tag="h6">Approval KPI</oxd-text>
      <oxd-text
        v-if="!isAdmin"
        type="subtitle-2"
        class="orangehrm-readonly-note"
      >
        Anda hanya dapat melihat riwayat pengajuan (read-only). Aksi
        setujui/tolak hanya untuk Admin.
      </oxd-text>
      <oxd-divider />

      <!-- Tab: Realisasi | Edit Indikator -->
      <div class="orangehrm-tabs">
        <!-- Tab Realisasi DIBUKA kembali (permintaan Pak 2026-12-15) untuk
             role BOD (kpiIsFullScope: Admin + BOD). Sebelumnya tombol ini
             di-disable permanen di template. -->
        <button
          type="button"
          class="orangehrm-tab"
          :class="{'is-active': activeTab === 'realisasi'}"
          @click="switchTab('realisasi')"
        >
          Finalisasi KPI
        </button>
        <button
          type="button"
          class="orangehrm-tab"
          :class="{'is-active': activeTab === 'edit'}"
          @click="switchTab('edit')"
        >
          Indikator
          <span v-if="editPendingCount" class="orangehrm-tab-count">{{
            editPendingCount
          }}</span>
        </button>
      </div>
      <br />

      <template v-if="activeTab === 'realisasi'">
        <!-- Filter (frontend-only) -->
        <oxd-table-filter :filter-title="'Filter'">
          <oxd-form @submit-valid="onSearch" @reset="onReset">
            <oxd-form-row>
              <oxd-grid
                :cols="isAdmin || canViewAll ? 4 : 3"
                class="orangehrm-full-width-grid"
              >
                <oxd-grid-item v-if="isAdmin || canViewAll">
                  <oxd-input-field
                    v-model="filters.division"
                    type="select"
                    :label="'Divisi'"
                    :options="filterDivisionOptions"
                  />
                </oxd-grid-item>
                <oxd-grid-item>
                  <oxd-input-field
                    v-model="filters.indikator"
                    :label="'Indikator'"
                    :placeholder="'Cari indikator…'"
                    autocomplete="off"
                  />
                </oxd-grid-item>
                <oxd-grid-item>
                  <oxd-input-field
                    v-model="filters.approval"
                    type="select"
                    :label="'Status Approval'"
                    :options="approvalOptions"
                  />
                </oxd-grid-item>
                <oxd-grid-item>
                  <oxd-input-field
                    v-model="filters.periode"
                    type="select"
                    :label="'Periode'"
                    :options="periodeOptions"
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
            </oxd-form-actions>
          </oxd-form>
        </oxd-table-filter>
        <br />

        <div v-if="loading" class="orangehrm-loading">
          <oxd-text type="subtitle-2">Memuat data...</oxd-text>
        </div>

        <div v-else-if="!filteredGroups.length" class="orangehrm-empty">
          <oxd-text type="subtitle-2">Tidak ada data approval.</oxd-text>
        </div>

        <div v-else class="orangehrm-approval-table-wrap">
          <oxd-text type="subtitle-2" class="orangehrm-count">
            Waiting: {{ pendingGroups.length }} · Approved:
            {{ approvedGroups.length
            }}<span v-if="rejectedGroups.length">
              · Rejected: {{ rejectedGroups.length }}</span
            >
          </oxd-text>
          <oxd-text
            v-if="!verifikasiEnabled"
            tag="p"
            class="orangehrm-verif-off"
          >
            Proses verifikasi achievement sedang dinonaktifkan — tombol
            Approve/Reject disembunyikan sementara.
          </oxd-text>

          <div
            v-if="isAdmin && verifikasiEnabled && selectedIds.length"
            class="orangehrm-bulk-actions"
          >
            <oxd-text type="subtitle-2" class="orangehrm-bulk-info"
              >{{ selectedGroupCount }} pengajuan dipilih ({{
                selectedIds.length
              }}
              indikator/bulan)</oxd-text
            >
            <oxd-button
              display-type="success"
              label="Approve"
              type="button"
              @click="approveSelected"
            />
            <oxd-button
              class="orangehrm-left-space"
              display-type="danger"
              label="Reject"
              type="button"
              @click="rejectSelected"
            />
          </div>

          <table class="orangehrm-approval-table">
            <thead>
              <tr>
                <th style="width: 4%" class="orangehrm-check-cell">
                  <!-- Checkbox pilih pengajuan hanya untuk role yang boleh
                       approve/reject (Admin/BOD). Admin PMS read-only. -->
                  <input
                    v-if="isAdmin"
                    type="checkbox"
                    class="oxd-input"
                    :checked="isAllPendingChecked"
                    :disabled="!pendingGroupsPage.length"
                    @change="toggleSelectAll"
                  />
                </th>
                <th style="width: 4%"></th>
                <th style="width: 20%">Requester</th>
                <th style="width: 12%">Divisi</th>
                <th style="width: 18%">Periode</th>
                <th style="width: 20%">Jumlah Indikator Diajukan</th>
                <th style="width: 12%">Status</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="g in paginatedGroups" :key="g.key">
                <tr>
                  <td class="orangehrm-check-cell">
                    <input
                      v-if="isAdmin && g.status === 'Waiting'"
                      type="checkbox"
                      class="oxd-input"
                      :checked="isGroupChecked(g)"
                      @change="toggleGroup(g)"
                    />
                  </td>
                  <td>
                    <button
                      type="button"
                      class="orangehrm-expand-btn"
                      :title="'Detail indikator'"
                      @click="toggleExpand(g.key)"
                    >
                      {{ isExpanded(g.key) ? '▾' : '▸' }}
                    </button>
                  </td>
                  <td class="orangehrm-indikator">{{ g.requester }}</td>
                  <td>
                    <span class="orangehrm-divisi-badge">{{
                      divisiLabel(g.divisi)
                    }}</span>
                  </td>
                  <td>{{ g.periodeLabel }}</td>
                  <td class="orangehrm-num">{{ g.jumlahIndikator }}</td>
                  <td>
                    <span
                      class="orangehrm-status-badge"
                      :class="approvalClass(g.status)"
                    >
                      {{ g.status || 'Belum diajukan' }}
                    </span>
                  </td>
                </tr>
                <tr v-if="isExpanded(g.key)" class="orangehrm-detail-row">
                  <td colspan="7">
                    <table class="orangehrm-detail-table">
                      <thead>
                        <tr>
                          <th>Indikator</th>
                          <th>Periode</th>
                          <th>Cabang</th>
                          <th>Achievement</th>
                          <th>KPI Ach</th>
                          <th>Sumber Data</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="d in pagedDetails(g)" :key="d.id">
                          <td>{{ d.indikator }}</td>
                          <td>{{ d.periode }}</td>
                          <td>{{ d.cabang || 'HO' }}</td>
                          <td class="orangehrm-num">
                            {{ d.realisasi ?? '—' }}
                          </td>
                          <td class="orangehrm-num" :class="scoreClass(d)">
                            <span>{{ d.kpi_ach ?? '—' }}</span>
                          </td>
                          <td>
                            <a
                              v-if="d.sumber_data"
                              :href="d.sumber_data"
                              target="_blank"
                              rel="noopener"
                              class="orangehrm-link"
                            >
                              Buka
                            </a>
                            <span v-else>—</span>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                    <div
                      v-if="detailNeedsPager(g)"
                      class="orangehrm-detail-pagination"
                    >
                      <oxd-button
                        display-type="ghost"
                        class="orangehrm-btn-kuning orangehrm-pager-btn"
                        :label="'Sebelumnya'"
                        type="button"
                        :disabled="detailShowAllOf(g) || detailPageOf(g) <= 1"
                        @click="prevDetail(g)"
                      />
                      <oxd-text tag="p" class="orangehrm-pagination-label">
                        {{ detailInfoLabel(g) }}
                      </oxd-text>
                      <oxd-button
                        display-type="ghost"
                        class="orangehrm-btn-kuning orangehrm-pager-btn"
                        :label="'Berikutnya'"
                        type="button"
                        :disabled="
                          detailShowAllOf(g) ||
                          detailPageOf(g) >= detailTotalPages(g)
                        "
                        @click="nextDetail(g)"
                      />
                      <oxd-button
                        display-type="secondary"
                        :label="
                          detailShowAllOf(g)
                            ? 'Halaman per 10'
                            : 'Tampilkan Semua'
                        "
                        type="button"
                        @click="toggleDetailShowAll(g)"
                      />
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>

          <!-- Pagination tabel Finalisasi KPI: selalu tampil di bawah tabel
               (permintaan Pak 2026-12-18) supaya halaman rapi & konsisten
               dengan Input Realisasi KPI. -->
          <div
            v-if="filteredGroups.length"
            class="orangehrm-bottom-container orangehrm-pagination"
          >
            <oxd-button
              display-type="ghost"
              class="orangehrm-btn-kuning orangehrm-pager-btn"
              :label="'Sebelumnya'"
              type="button"
              :disabled="showAllRealisasi || pageRealisasi <= 1"
              @click="prevRealisasiPage"
            />
            <oxd-text tag="p" class="orangehrm-pagination-label">
              <template v-if="showAllRealisasi">
                Semua pengajuan ({{ filteredGroups.length }})
              </template>
              <template v-else>
                {{ realisasiPageInfo }}
              </template>
            </oxd-text>
            <oxd-button
              display-type="ghost"
              class="orangehrm-btn-kuning orangehrm-pager-btn"
              :label="'Berikutnya'"
              type="button"
              :disabled="showAllRealisasi || pageRealisasi >= realisasiPages"
              @click="nextRealisasiPage"
            />
            <oxd-button
              v-if="realisasiPages > 1 || showAllRealisasi"
              display-type="secondary"
              :label="
                showAllRealisasi ? 'Halaman per ' + pageSize : 'Tampilkan Semua'
              "
              type="button"
              @click="toggleShowAllRealisasi"
            />
          </div>
        </div>
      </template>

      <template v-else>
        <div class="orangehrm-edit-wrap">
          <!-- Filter Search indikator (frontend-only) -->
          <oxd-table-filter :filter-title="'Filter'">
            <oxd-form @submit-valid="onEditSearch" @reset="onEditReset">
              <oxd-form-row>
                <oxd-grid :cols="2" class="orangehrm-full-width-grid">
                  <oxd-grid-item>
                    <oxd-input-field
                      v-model="editFilters.indikator"
                      :label="'Indikator'"
                      :placeholder="'Cari indikator…'"
                      autocomplete="off"
                    />
                  </oxd-grid-item>
                  <oxd-grid-item>
                    <oxd-input-field
                      v-model="editFilters.status"
                      type="select"
                      :label="'Status'"
                      :options="editApprovalOptions"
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
              </oxd-form-actions>
            </oxd-form>
          </oxd-table-filter>
          <br />

          <oxd-text type="subtitle-2" class="orangehrm-count">
            {{ filteredEditRows.length }} pengajuan edit definisi —
            {{ editPendingCount }}
            menunggu
          </oxd-text>

          <div v-if="editLoading" class="orangehrm-loading">
            <oxd-text type="subtitle-2">Memuat data pengajuan...</oxd-text>
          </div>
          <div v-else-if="!filteredEditRows.length" class="orangehrm-empty">
            <oxd-text type="subtitle-2"
              >Tidak ada pengajuan edit definisi.</oxd-text
            >
          </div>

          <table v-else class="orangehrm-approval-table">
            <thead>
              <tr>
                <th style="width: 20%">Indikator</th>
                <th style="width: 10%">Divisi</th>
                <th style="width: 26%">Perubahan (Lama → Baru)</th>
                <th style="width: 11%">Pengaju</th>
                <th style="width: 12%">Tanggal Pengajuan</th>
                <th style="width: 10%">Status</th>
                <th style="width: 18%">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="er in paginatedEditRows" :key="er.id">
                <td class="orangehrm-indikator">{{ er.indikator }}</td>
                <td>
                  <span class="orangehrm-divisi-badge">{{
                    divisiLabel(er.divisi)
                  }}</span>
                </td>
                <td class="orangehrm-change">
                  <!-- Pengajuan PER BULAN (permintaan Pak 2026-12-10): BOD
                       menyetujui target/bobot hanya untuk bulan ini. -->
                  <div v-if="er.periode" class="orangehrm-change-periode">
                    Bulan: {{ fmtPeriode(er.periode) }}
                  </div>
                  <div>Target: {{ er.target_old }} → {{ er.target }}</div>
                  <div>Bobot: {{ er.bobot_old }}% → {{ er.bobot }}%</div>
                  <div>Schedule: {{ er.schedule_old }} → {{ er.schedule }}</div>
                </td>
                <td>{{ er.requester_name || '—' }}</td>
                <td>{{ fmtDateTime(er.requested_at) }}</td>
                <td>
                  <span
                    class="orangehrm-status-badge"
                    :class="approvalClass(er.request_status)"
                  >
                    {{ er.request_status || '—' }}
                  </span>
                </td>
                <td>
                  <template v-if="isAdmin && er.request_status === 'Waiting'">
                    <div class="orangehrm-edit-actions">
                      <oxd-button
                        display-type="success"
                        label="Approve"
                        type="button"
                        @click="decideEdit(er, 'approve')"
                      />
                      <oxd-button
                        class="orangehrm-left-space"
                        display-type="danger"
                        label="Reject"
                        type="button"
                        @click="decideEdit(er, 'reject')"
                      />
                    </div>
                  </template>
                  <span v-else class="orangehrm-done">
                    <template v-if="er.request_status === 'Approved'"
                      >✓ Approved</template
                    >
                    <template v-else-if="er.request_status === 'Rejected'"
                      >✕ Rejected
                      <div v-if="er.reject_reason" class="orangehrm-reason">
                        {{ er.reject_reason }}
                      </div></template
                    >
                    <template v-else>Waiting verifikasi</template>
                  </span>
                </td>
              </tr>
            </tbody>
          </table>

          <div
            v-if="editPages > 1"
            class="orangehrm-bottom-container orangehrm-pagination"
          >
            <oxd-pagination v-model:current="pageEdit" :length="editPages" />
          </div>
        </div>
      </template>
    </div>

    <!-- Modal Riwayat Approval (audit) -->
    <oxd-dialog
      v-if="showHistory"
      :style="{width: '80%', maxWidth: '640px'}"
      @update:show="showHistory = false"
    >
      <div class="orangehrm-modal-header">
        <oxd-text type="card-title">Riwayat Approval</oxd-text>
      </div>
      <oxd-divider />
      <oxd-text
        v-if="historyRow"
        type="subtitle-2"
        class="orangehrm-history-sub"
      >
        {{ historyRow.indikator }} — {{ divisiLabel(historyRow.divisi) }} /
        {{ historyRow.periode }}
      </oxd-text>
      <div v-if="historyLoading" class="orangehrm-loading">
        <oxd-text type="subtitle-2">Memuat riwayat...</oxd-text>
      </div>
      <div v-else-if="!historyEntries.length" class="orangehrm-empty">
        <oxd-text type="subtitle-2"
          >Belum ada riwayat approval untuk indikator ini.</oxd-text
        >
      </div>
      <div v-else class="orangehrm-timeline">
        <div
          v-for="en in historyEntries"
          :key="en.id"
          class="orangehrm-timeline-item"
        >
          <div
            class="orangehrm-timeline-mark"
            :class="timelineActionClass(en.action)"
          ></div>
          <div class="orangehrm-timeline-body">
            <div class="orangehrm-timeline-head">
              <span
                class="orangehrm-timeline-action"
                :class="timelineActionClass(en.action)"
              >
                {{ timelineActionLabel(en.action) }}
              </span>
              <span class="orangehrm-timeline-date">{{
                fmtDateTime(en.acted_at)
              }}</span>
            </div>
            <div class="orangehrm-timeline-detail">
              <span v-if="en.realisasi !== null"
                >Achievement: <b>{{ en.realisasi }}</b></span
              >
              <span v-if="en.kpi_ach !== null">
                · KPI Ach: <b>{{ en.kpi_ach }}</b></span
              >
              <span v-if="en.actor_name">
                · Oleh: <b>{{ en.actor_name }}</b></span
              >
            </div>
            <div v-if="en.note" class="orangehrm-timeline-note">
              {{ en.note }}
            </div>
          </div>
        </div>
      </div>
      <oxd-divider />
      <oxd-form-actions class="orangehrm-form-action">
        <oxd-button
          display-type="ghost"
          label="Tutup"
          type="button"
          @click="showHistory = false"
        />
      </oxd-form-actions>
    </oxd-dialog>
  </div>
</template>

<script>
import Swal from 'sweetalert2';
import {divisiName} from '../utils/divisi';
import {OxdDialog} from '@ohrm/oxd';

const APPROVAL_STATUS = [
  {id: 0, label: 'Semua'},
  {id: 1, label: 'Waiting'},
  {id: 2, label: 'Approved'},
  {id: 3, label: 'Rejected'},
];

// Jumlah baris per halaman tabel Approval (Realisasi & Edit Indikator).
const PAGE_SIZE = 10;
// Jumlah baris detail indikator per halaman saat satu pengajuan di-expand.
const DETAIL_PAGE_SIZE = 10;

export default {
  name: 'ApprovalKpi',
  components: {
    'oxd-dialog': OxdDialog,
  },
  props: {
    empNumber: {type: Number, default: 0},
  },
  data() {
    return {
      loading: true,
      isAdmin: false,
      // can_view_all: boleh lihat semua divisi (Admin PMS) tanpa hak approve.
      canViewAll: false,
      userRole: '',
      // Saklar server: proses verifikasi achievement aktif/nonaktif.
      verifikasiEnabled: true,
      currentDivision: '',
      divisions: [],
      rows: [],
      selectedIds: [],
      // Key grup pengajuan yang detailnya sedang dibuka (expand).
      expandedKeys: [],
      showHistory: false,
      historyRow: null,
      historyLoading: false,
      historyEntries: [],
      activeTab: 'edit',
      tabFromQuery: '',
      editRows: [],
      editLoading: false,
      // Halaman aktif tabel (pagination per-baris).
      pageRealisasi: 1,
      pageEdit: 1,
      // Jumlah pengajuan per halaman di tab Finalisasi KPI.
      pageSize: PAGE_SIZE,
      // "Tampilkan Semua" untuk tabel Finalisasi KPI.
      showAllRealisasi: false,
      // Halaman detail per grup (key -> nomor halaman / show all).
      detailPage: {},
      detailShowAll: {},
      filters: {
        division: {id: 0, label: 'Semua'},
        approval: {id: 0, label: 'Semua'},
        periode: {id: 0, label: 'Semua'},
        indikator: '',
      },
      applied: {
        division: {id: 0, label: 'Semua'},
        approval: {id: 0, label: 'Semua'},
        periode: {id: 0, label: 'Semua'},
        indikator: '',
      },
      // Filter Search tab Edit Indikator (frontend-only).
      editFilters: {
        indikator: '',
        status: {id: 0, label: 'Semua'},
      },
      editApplied: {
        indikator: '',
        status: {id: 0, label: 'Semua'},
      },
    };
  },
  computed: {
    divisionOptions() {
      // Label dropdown = nama panjang divisi (sama dgn Input Realisasi KPI);
      // `code` tetap kode DB untuk pencocokan filter.
      const list = this.divisions.length ? this.divisions : this.divisions;
      return list.map((d, i) => ({
        id: i + 1,
        code: d,
        label: divisiName(d),
      }));
    },
    filterDivisionOptions() {
      return [{id: 0, code: '', label: 'Semua'}, ...this.divisionOptions];
    },
    approvalOptions() {
      return APPROVAL_STATUS;
    },
    periodeOptions() {
      const set = new Set();
      for (const r of this.rows) set.add(r.periode);
      const list = Array.from(set).sort((a, b) => (a < b ? 1 : -1));
      return [
        {id: 0, label: 'Semua'},
        ...list.map((p, i) => ({id: i + 1, label: p})),
      ];
    },
    // ---- Grup pengajuan (permintaan Pak 2026-12-16): satu baris tabel = satu
    // kali Submit Final KPI (batch_key dari server) berisi Requester, Divisi,
    // Periode, Jumlah Indikator Diajukan, Status. Detail per indikator dibuka
    // lewat tombol expand.
    allGroups() {
      const map = new Map();
      for (const r of this.rows) {
        const key = r.batch_key || `r-${r.id}`;
        if (!map.has(key)) {
          map.set(key, {
            key,
            divisi: r.divisi || '',
            requester: r.requester_name || r.inputer_name || '—',
            batchAt: r.batch_at || '',
            rows: [],
          });
        }
        map.get(key).rows.push(r);
      }
      const groups = [];
      for (const g of map.values()) {
        const sts = g.rows.map((r) => r.approval_status || '');
        let status = '';
        if (sts.some((x) => x === 'Waiting')) status = 'Waiting';
        else if (sts.some((x) => x === 'Rejected')) status = 'Rejected';
        else if (sts.length && sts.every((x) => x === 'Approved')) {
          status = 'Approved';
        } else status = sts.find((x) => x) || '';
        const setupIds = new Set(g.rows.map((r) => r.setup_id));
        const periods = Array.from(
          new Set(g.rows.map((r) => r.periode).filter(Boolean)),
        ).sort();
        groups.push({
          key: g.key,
          divisi: g.divisi,
          requester: g.requester,
          batchAt: g.batchAt,
          status,
          rows: g.rows,
          details: g.rows,
          pendingIds: g.rows
            .filter((r) => r.approval_status === 'Waiting')
            .map((r) => r.id),
          jumlahIndikator: setupIds.size,
          periodeLabel: this.rangePeriodeLabel(periods),
        });
      }
      // Waiting dulu, lalu pengajuan terbaru.
      groups.sort((a, b) => {
        const pa = a.status === 'Waiting' ? 0 : 1;
        const pb = b.status === 'Waiting' ? 0 : 1;
        if (pa !== pb) return pa - pb;
        return String(b.batchAt).localeCompare(String(a.batchAt));
      });
      return groups;
    },
    filteredGroups() {
      const div =
        this.applied.division && this.applied.division.label !== 'Semua'
          ? this.applied.division.code || this.applied.division.label
          : null;
      const appr =
        this.applied.approval?.label !== 'Semua'
          ? this.applied.approval.label
          : null;
      const per =
        this.applied.periode?.label !== 'Semua'
          ? this.applied.periode.label
          : null;
      const ind = String(this.applied.indikator || '')
        .trim()
        .toLowerCase();
      return this.allGroups
        .filter((g) => {
          if (div && g.divisi !== div) return false;
          if (appr && (g.status || '') !== appr) return false;
          if (per && !g.rows.some((r) => r.periode === per)) return false;
          if (
            ind &&
            !g.rows.some((r) =>
              String(r.indikator || '')
                .toLowerCase()
                .includes(ind),
            )
          ) {
            return false;
          }
          return true;
        })
        .map((g) => ({
          ...g,
          details: g.rows.filter((r) => {
            if (per && r.periode !== per) return false;
            if (
              ind &&
              !String(r.indikator || '')
                .toLowerCase()
                .includes(ind)
            ) {
              return false;
            }
            return true;
          }),
        }));
    },
    pendingGroups() {
      return this.filteredGroups.filter((g) => g.status === 'Waiting');
    },
    approvedGroups() {
      return this.filteredGroups.filter((g) => g.status === 'Approved');
    },
    rejectedGroups() {
      return this.filteredGroups.filter((g) => g.status === 'Rejected');
    },
    realisasiPages() {
      return Math.max(1, Math.ceil(this.filteredGroups.length / this.pageSize));
    },
    paginatedGroups() {
      if (this.showAllRealisasi) return this.filteredGroups;
      const start = (this.pageRealisasi - 1) * this.pageSize;
      return this.filteredGroups.slice(start, start + this.pageSize);
    },
    realisasiPageInfo() {
      const total = this.filteredGroups.length;
      if (this.realisasiPages <= 1) return `${total} pengajuan`;
      const start = (this.pageRealisasi - 1) * this.pageSize + 1;
      const end = Math.min(this.pageRealisasi * this.pageSize, total);
      return `Halaman ${this.pageRealisasi} dari ${this.realisasiPages} · ${start}–${end} dari ${total}`;
    },
    // Grup pending pada HALAMAN aktif (utk checkbox "pilih semua" per halaman).
    pendingGroupsPage() {
      return this.paginatedGroups.filter((g) => g.status === 'Waiting');
    },
    selectedGroupCount() {
      return this.filteredGroups.filter(
        (g) =>
          g.pendingIds.length > 0 &&
          g.pendingIds.every((id) => this.selectedIds.includes(id)),
      ).length;
    },
    // Opsi Status untuk filter tab Edit Indikator (request_status).
    editApprovalOptions() {
      return [
        {id: 0, label: 'Semua'},
        {id: 1, label: 'Waiting'},
        {id: 2, label: 'Approved'},
        {id: 3, label: 'Rejected'},
      ];
    },
    // Baris pengajuan edit setelah filter Search indikator + status (frontend-only).
    filteredEditRows() {
      const ind = String(this.editApplied.indikator || '')
        .trim()
        .toLowerCase();
      const st =
        this.editApplied.status && this.editApplied.status.label !== 'Semua'
          ? this.editApplied.status.label
          : null;
      if (!ind && !st) return this.editRows;
      return this.editRows.filter((r) => {
        if (
          ind &&
          !String(r.indikator || '')
            .toLowerCase()
            .includes(ind)
        )
          return false;
        if (st && (r.request_status || '') !== st) return false;
        return true;
      });
    },
    editPendingCount() {
      return this.filteredEditRows.filter((r) => r.request_status === 'Waiting')
        .length;
    },
    editPages() {
      return Math.ceil(this.filteredEditRows.length / PAGE_SIZE);
    },
    paginatedEditRows() {
      const start = (this.pageEdit - 1) * PAGE_SIZE;
      return this.filteredEditRows.slice(start, start + PAGE_SIZE);
    },
    isAllPendingChecked() {
      return (
        this.pendingGroupsPage.length > 0 &&
        this.pendingGroupsPage.every((g) => this.isGroupChecked(g))
      );
    },
  },
  watch: {
    // Clamp halaman aktif supaya tidak melebihi jumlah halaman setelah data
    // berubah (filter/fetch/approve) atau halaman terakhir jadi kosong.
    filteredGroups() {
      if (this.pageRealisasi > this.realisasiPages) {
        this.pageRealisasi = Math.max(1, this.realisasiPages);
      }
    },
    filteredEditRows() {
      if (this.pageEdit > this.editPages) {
        this.pageEdit = Math.max(1, this.editPages);
      }
    },
  },
  mounted() {
    // Dukung deep-link dari badge "Waiting" di Input Realisasi KPI:
    // approvalKpi?tab=edit -> langsung buka tab Edit Indikator.
    // approvalKpi?tab=realisasi -> langsung buka tab Realisasi (link kolom
    // "Halaman Approval" di spreadsheet, permintaan Pak 2026-12-16).
    const q = new URLSearchParams(window.location.search);
    this.tabFromQuery = q.get('tab') || '';
    if (q.get('tab') === 'edit') this.activeTab = 'edit';
    if (q.get('tab') === 'realisasi') this.activeTab = 'realisasi';
    this.fetchData();
    this.fetchEditRequests(); // default tab = Edit Indikator, muat data sejak awal
  },
  methods: {
    // Nama panjang divisi (kode DB seperti QM/FNA/RTL -> Quality Management/
    // Finance & Accounting/Homestory), sama dengan Input Realisasi KPI.
    // Mendukung nilai gabungan multi-divisi dipisah koma.
    divisiLabel(value) {
      const s = String(
        value === null || value === undefined ? '' : value,
      ).trim();
      if (!s) return '';
      return s
        .split(',')
        .map((x) => divisiName(x.trim()))
        .join(', ');
    },
    getBaseUrl() {
      const base = window.appGlobal?.baseUrl || '';
      return base.replace('/index.php', '') || '';
    },
    async fetchData() {
      this.loading = true;
      try {
        const params = new URLSearchParams({emp: String(this.empNumber)});
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/get_approval.php?${params}`,
        );
        const json = await res.json();
        if (json.status === 'success') {
          const d = json.data;
          this.isAdmin = d.is_admin;
          this.canViewAll =
            d.can_view_all !== undefined ? !!d.can_view_all : !!d.is_admin;
          this.userRole = d.user_role || '';
          // Default untuk role BOD: langsung tab Realisasi, kecuali URL
          // sudah menentukan tab (?tab=edit / ?tab=realisasi).
          if (!this.tabFromQuery && this.userRole === 'BOD') {
            this.activeTab = 'realisasi';
          }
          this.verifikasiEnabled = d.verifikasi_enabled !== false;
          this.currentDivision = d.current_division;
          this.divisions = d.divisions || [];
          this.rows = d.rows || [];
        } else {
          await Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: json.message,
            confirmButtonText: 'OK',
          });
        }
      } catch (e) {
        await Swal.fire({
          icon: 'error',
          title: 'Gagal',
          text: 'Tidak dapat memuat data approval.',
          confirmButtonText: 'OK',
        });
      } finally {
        this.loading = false;
      }
    },
    async updateDecision(ids, decision, reason) {
      const idList = Array.isArray(ids) ? ids : [ids];
      if (!idList.length) return false;
      try {
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/update_approval.php`,
          {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
              emp: this.empNumber,
              ids: idList,
              decision,
              reason: reason || '',
            }),
          },
        );
        const json = await res.json();
        if (json.status === 'success') {
          await Swal.fire({
            icon: 'success',
            title: decision === 'approve' ? 'Approved' : 'Rejected',
            text: json.message,
            confirmButtonText: 'OK',
          });
          this.selectedIds = [];
          await this.fetchData();
          return true;
        }
        await Swal.fire({
          icon: 'error',
          title: 'Gagal',
          text: json.message,
          confirmButtonText: 'OK',
        });
        return false;
      } catch (e) {
        await Swal.fire({
          icon: 'error',
          title: 'Gagal',
          text: 'Terjadi kesalahan.',
          confirmButtonText: 'OK',
        });
        return false;
      }
    },
    approve() {
      Swal.fire({
        title: 'Approve Pengajuan Terpilih?',
        text: `${this.selectedGroupCount} pengajuan (${this.selectedIds.length} indikator/bulan) akan disetujui.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Approve',
        cancelButtonText: 'Batal',
      }).then((result) => {
        if (result.isConfirmed) {
          this.updateDecision(this.selectedIds, 'approve');
        }
      });
    },
    reject() {
      Swal.fire({
        title: 'Reject Pengajuan Terpilih',
        text: `${this.selectedGroupCount} pengajuan (${this.selectedIds.length} indikator/bulan) akan ditolak.`,
        input: 'text',
        inputLabel: 'Alasan penolakan',
        inputPlaceholder: 'Isi alasan penolakan...',
        inputValidator: (value) => {
          if (!value || !value.trim()) return 'Alasan penolakan wajib diisi';
          return undefined;
        },
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Reject',
        cancelButtonText: 'Batal',
      }).then((result) => {
        if (result.isConfirmed) {
          this.updateDecision(this.selectedIds, 'reject', result.value);
        }
      });
    },
    approveSelected() {
      if (!this.selectedIds.length) return;
      this.approve();
    },
    rejectSelected() {
      if (!this.selectedIds.length) return;
      this.reject();
    },
    isGroupChecked(g) {
      return (
        g.pendingIds.length > 0 &&
        g.pendingIds.every((id) => this.selectedIds.includes(id))
      );
    },
    toggleGroup(g) {
      const ids = g.pendingIds || [];
      if (!ids.length) return;
      if (this.isGroupChecked(g)) {
        this.selectedIds = this.selectedIds.filter((id) => !ids.includes(id));
      } else {
        const cur = new Set(this.selectedIds);
        ids.forEach((id) => cur.add(id));
        this.selectedIds = Array.from(cur);
      }
    },
    toggleSelectAll() {
      const ids = this.pendingGroupsPage.flatMap((g) => g.pendingIds);
      if (this.isAllPendingChecked) {
        this.selectedIds = this.selectedIds.filter((id) => !ids.includes(id));
      } else {
        const cur = new Set(this.selectedIds);
        ids.forEach((id) => cur.add(id));
        this.selectedIds = Array.from(cur);
      }
    },
    toggleExpand(key) {
      const i = this.expandedKeys.indexOf(key);
      if (i >= 0) this.expandedKeys.splice(i, 1);
      else this.expandedKeys.push(key);
    },
    // ---- Pagination tabel Finalisasi KPI -------------------------------
    prevRealisasiPage() {
      if (this.pageRealisasi > 1) this.pageRealisasi -= 1;
    },
    nextRealisasiPage() {
      if (this.pageRealisasi < this.realisasiPages) this.pageRealisasi += 1;
    },
    toggleShowAllRealisasi() {
      this.showAllRealisasi = !this.showAllRealisasi;
      this.pageRealisasi = 1;
    },
    // ---- Pagination detail indikator di dalam satu pengajuan -----------
    detailPageOf(g) {
      return this.detailPage[g.key] || 1;
    },
    detailShowAllOf(g) {
      return !!this.detailShowAll[g.key];
    },
    detailTotalPages(g) {
      const total = (g.details || []).length;
      return Math.max(1, Math.ceil(total / DETAIL_PAGE_SIZE));
    },
    detailNeedsPager(g) {
      return (g.details || []).length > DETAIL_PAGE_SIZE;
    },
    pagedDetails(g) {
      const rows = g.details || [];
      if (this.detailShowAllOf(g)) return rows;
      const page = Math.min(this.detailPageOf(g), this.detailTotalPages(g));
      const start = (page - 1) * DETAIL_PAGE_SIZE;
      return rows.slice(start, start + DETAIL_PAGE_SIZE);
    },
    detailInfoLabel(g) {
      const total = (g.details || []).length;
      if (this.detailShowAllOf(g)) {
        return `Semua (${total} indikator/bulan)`;
      }
      const page = Math.min(this.detailPageOf(g), this.detailTotalPages(g));
      const start = (page - 1) * DETAIL_PAGE_SIZE + 1;
      const end = Math.min(page * DETAIL_PAGE_SIZE, total);
      return `Halaman ${page} dari ${this.detailTotalPages(
        g,
      )} · ${start}–${end} dari ${total}`;
    },
    setDetailPage(g, page) {
      this.detailPage = {...this.detailPage, [g.key]: page};
    },
    prevDetail(g) {
      const page = this.detailPageOf(g);
      if (page > 1) this.setDetailPage(g, page - 1);
    },
    nextDetail(g) {
      const page = this.detailPageOf(g);
      if (page < this.detailTotalPages(g)) this.setDetailPage(g, page + 1);
    },
    toggleDetailShowAll(g) {
      const next = !this.detailShowAllOf(g);
      this.detailShowAll = {...this.detailShowAll, [g.key]: next};
      if (next) this.setDetailPage(g, 1);
    },
    isExpanded(key) {
      return this.expandedKeys.includes(key);
    },
    // 'YYYY-MM' -> label rentang: ['2026-01','2026-11'] => 'Januari - November 2026'.
    rangePeriodeLabel(periods) {
      const id = [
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
      const ym = [];
      const lain = [];
      for (const p of periods || []) {
        const m = /^(\d{4})-(\d{2})$/.exec(String(p));
        const nM = m ? Number(m[2]) : 0;
        if (m && nM >= 1 && nM <= 12) {
          ym.push([Number(m[1]), nM, id[nM - 1]]);
        } else if (p) {
          lain.push(String(p));
        }
      }
      if (!ym.length) return lain.join(', ');
      ym.sort((a, b) => a[0] - b[0] || a[1] - b[1]);
      const f = ym[0];
      const l = ym[ym.length - 1];
      let teks;
      if (f[0] === l[0] && f[1] === l[1]) teks = `${f[2]} ${f[0]}`;
      else if (f[0] === l[0]) teks = `${f[2]} - ${l[2]} ${f[0]}`;
      else teks = `${f[2]} ${f[0]} - ${l[2]} ${l[0]}`;
      if (lain.length) teks += ', ' + lain.join(', ');
      return teks;
    },
    async openHistory(r) {
      this.historyRow = r;
      this.historyEntries = [];
      this.historyLoading = true;
      this.showHistory = true;
      try {
        const params = new URLSearchParams({
          setup_id: String(r.setup_id),
          periode: r.periode || '',
        });
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/get_approval_history.php?${params}`,
        );
        const json = await res.json();
        if (json.status === 'success') this.historyEntries = json.rows || [];
        else
          await Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: json.message,
            confirmButtonText: 'OK',
          });
      } catch (e) {
        await Swal.fire({
          icon: 'error',
          title: 'Gagal',
          text: 'Tidak dapat memuat riwayat.',
          confirmButtonText: 'OK',
        });
      } finally {
        this.historyLoading = false;
      }
    },
    timelineActionLabel(action) {
      if (action === 'submitted') return 'Diajukan';
      if (action === 'approved') return 'Approved';
      if (action === 'rejected') return 'Rejected';
      return action;
    },
    timelineActionClass(action) {
      if (action === 'submitted') return '--submit';
      if (action === 'approved') return '--approved';
      if (action === 'rejected') return '--rejected';
      return '';
    },
    // 'YYYY-MM' -> 'Oktober 2026' (kolom Bulan pada tab Edit Indikator).
    fmtPeriode(periode) {
      const s = String(periode || '');
      const m = /^(\d{4})-(\d{2})$/.exec(s);
      if (!m) return s;
      const nama = [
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
      return `${nama[Number(m[2]) - 1]} ${m[1]}`;
    },
    fmtDateTime(dt) {
      if (!dt) return '';
      const d = new Date(dt);
      if (isNaN(d)) return dt;
      const pad = (n) => String(n).padStart(2, '0');
      return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(
        d.getDate(),
      )} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
    },
    onSearch() {
      this.pageRealisasi = 1;
      this.applied = {
        division: this.filters.division || null,
        approval: this.filters.approval || null,
        periode: this.filters.periode || null,
        indikator: this.filters.indikator || '',
      };
    },
    onReset() {
      this.pageRealisasi = 1;
      const semua = {id: 0, code: '', label: 'Semua'};
      this.filters.division = semua;
      this.filters.approval = semua;
      this.filters.periode = semua;
      this.filters.indikator = '';
      this.applied = {
        division: semua,
        approval: semua,
        periode: semua,
        indikator: '',
      };
    },
    // Filter tab Edit Indikator (search nama indikator, frontend-only).
    onEditSearch() {
      this.pageEdit = 1;
      this.editApplied = {
        indikator: this.editFilters.indikator || '',
        status: this.editFilters.status || null,
      };
    },
    onEditReset() {
      this.pageEdit = 1;
      this.editFilters.indikator = '';
      this.editFilters.status = {id: 0, label: 'Semua'};
      this.editApplied = {
        indikator: '',
        status: {id: 0, label: 'Semua'},
      };
    },
    scoreClass(r) {
      // Warna dinilai dari persentase pencapaian = kpi_ach / bobot x 100
      // (kpi_ach = poin KPI Achievement bulan itu, pengganti kolom skor).
      if (r.kpi_ach === null || r.kpi_ach === undefined) return '';
      const bobot = Number(r.bobot) || 0;
      const pct = bobot > 0 ? (Number(r.kpi_ach) / bobot) * 100 : 0;
      if (pct >= 100) return 'orangehrm-score-blue';
      if (pct >= 90) return 'orangehrm-score-green';
      if (pct >= 80) return 'orangehrm-score-yellow';
      return 'orangehrm-score-red';
    },
    approvalClass(s) {
      if (s === 'Waiting') return '--pending';
      if (s === 'Approved') return '--approved';
      if (s === 'Rejected') return '--rejected';
      return '';
    },
    switchTab(mode) {
      // Tab Realisasi DIBUKA kembali (permintaan Pak 2026-12-15) untuk role
      // BOD / full-scope (Admin + BOD). Sebelumnya fungsi ini meng-return
      // lebih awal sehingga tab tidak pernah bisa dibuka walau tombolnya
      // tidak disabled.
      this.activeTab = mode;
      if (mode === 'edit') this.fetchEditRequests();
      else this.fetchData();
    },
    async fetchEditRequests() {
      this.editLoading = true;
      try {
        const params = new URLSearchParams({emp: String(this.empNumber)});
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/get_setup_edit_requests.php?${params}`,
        );
        const json = await res.json();
        if (json.status === 'success') this.editRows = json.data.rows || [];
        else
          await Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: json.message,
            confirmButtonText: 'OK',
          });
      } catch (e) {
        await Swal.fire({
          icon: 'error',
          title: 'Gagal',
          text: 'Tidak dapat memuat pengajuan edit.',
          confirmButtonText: 'OK',
        });
      } finally {
        this.editLoading = false;
      }
    },
    async decideEdit(er, decision) {
      const isApprove = decision === 'approve';
      const changeTxt = `Target ${er.target_old}→${er.target}, Bobot ${er.bobot_old}%→${er.bobot}%, Schedule ${er.schedule_old}→${er.schedule}`;
      // Pengajuan per bulan: sebutkan bulannya supaya BOD tahu yang disetujui
      // hanya bulan itu (permintaan Pak 2026-12-10).
      const bulanTxt = er.periode
        ? `Bulan ${this.fmtPeriode(
            er.periode,
          )} — perubahan hanya berlaku di bulan tersebut. `
        : '';
      const conf = await Swal.fire({
        title: isApprove
          ? 'Approve Perubahan Definisi?'
          : 'Reject Perubahan Definisi',
        text: isApprove ? `${bulanTxt}${er.indikator} — ${changeTxt}` : '',
        input: isApprove ? undefined : 'text',
        inputLabel: isApprove ? undefined : 'Alasan penolakan',
        inputPlaceholder: isApprove ? undefined : 'Isi alasan penolakan...',
        inputValidator: isApprove
          ? undefined
          : (value) => {
              if (!value || !value.trim())
                return 'Alasan penolakan wajib diisi';
              return undefined;
            },
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: isApprove ? 'Ya, Approve' : 'Reject',
        cancelButtonText: 'Batal',
      });
      if (!conf.isConfirmed) return;
      try {
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/update_setup_edit_request.php`,
          {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
              emp: this.empNumber,
              ids: [er.id],
              decision,
              reason: isApprove ? '' : conf.value || '',
            }),
          },
        );
        const json = await res.json();
        if (json.status === 'success') {
          await Swal.fire({
            icon: 'success',
            title: 'Sukses',
            text: json.message,
            confirmButtonText: 'OK',
          });
          await this.fetchEditRequests();
          // Refresh lonceng notifikasi segera (Layout.vue mendengarkan event ini),
          // biar notifikasi hasil Approve/Reject langsung muncul tanpa tunggu poll 60s.
          try {
            window.dispatchEvent(new CustomEvent('acumatica-sync-complete'));
          } catch (e) {
            // diabaikan: kegagalan refresh bell tidak boleh menggagalkan keputusan
          }
        } else {
          await Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: json.message,
            confirmButtonText: 'OK',
          });
        }
      } catch (e) {
        await Swal.fire({
          icon: 'error',
          title: 'Gagal',
          text: 'Terjadi kesalahan.',
          confirmButtonText: 'OK',
        });
      }
    },
  },
};
</script>

<style lang="scss" scoped>
.orangehrm-readonly-note {
  display: block;
  margin-top: 4px;
  color: #929baa;
}
.orangehrm-approval-table-wrap {
  .orangehrm-count {
    margin-bottom: 0.75rem;
  }
}

/* Pagination tabel Approval — center & beri jarak dari tabel */
.orangehrm-pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 0.6rem;
  margin-top: 0.9rem;
}
.orangehrm-detail-pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 0.6rem;
  margin-top: 0.65rem;
}
.orangehrm-pagination-label {
  font-size: 12px;
  font-weight: 700;
  color: #64748b;
  min-width: 160px;
  text-align: center;
  white-space: nowrap;
}
.orangehrm-pagination .orangehrm-pager-btn,
.orangehrm-detail-pagination .orangehrm-pager-btn {
  min-width: 92px;
  border-radius: 6px;
}
/* Kuning seperti tombol Sebelumnya/Berikutnya di Input Realisasi KPI */
.orangehrm-btn-kuning {
  background-color: #ffc107 !important;
  border-color: #ffc107 !important;
  color: #202020 !important;
  font-weight: 600;
  &:hover:not(:disabled),
  &:focus:not(:disabled) {
    background-color: #e8ae00 !important;
    border-color: #e8ae00 !important;
    color: #202020 !important;
  }
  &:active:not(:disabled) {
    background-color: #cf9b00 !important;
    border-color: #cf9b00 !important;
  }
  &:disabled {
    background-color: #ffe6a3 !important;
    border-color: #ffe6a3 !important;
    color: #8a7a3d !important;
    cursor: not-allowed;
  }
}
.orangehrm-tab-count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  height: 18px;
  margin-left: 6px;
  padding: 0 5px;
  border-radius: 9px;
  background: #f59e0b;
  color: #ffffff;
  font-size: 11px;
  font-weight: 700;
  line-height: 1;
}

.orangehrm-tabs {
  display: flex;
  gap: 0.5rem;
}
.orangehrm-tab {
  border: 1px solid #e4e6ea;
  background: #fff;
  color: #64728c;
  padding: 0.45rem 1.1rem;
  border-radius: 6px;
  font-weight: 600;
  font-size: 13px;
  cursor: pointer;
  transition: background 0.15s ease, color 0.15s ease;
  &.is-active {
    background: #ff9f1a;
    border-color: #ff9f1a;
    color: #fff;
  }
  &.is-disabled,
  &[disabled] {
    opacity: 0.5;
    cursor: not-allowed;
    pointer-events: none;
  }
}
// Keterangan saat proses verifikasi achievement dinonaktifkan.
.orangehrm-verif-off {
  margin: 0 0 0.5rem;
  color: #b45309;
  font-size: 12px;
  font-weight: 600;
}

.orangehrm-change {
  color: #303030;
  font-size: 12px;
  line-height: 1.55;
}
// Bulan pengajuan (pengajuan target/bobot per bulan)
.orangehrm-change-periode {
  font-weight: 700;
  color: #1d4ed8;
}
.orangehrm-edit-actions {
  display: flex;
  align-items: center;
  flex-wrap: nowrap;
}
.orangehrm-approval-table {
  width: 100%;
  border-collapse: collapse;
  font-family: var(--oxd-interface-font-family, 'Nunito Sans', sans-serif);
  th {
    text-align: left;
    color: #929baa;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 0.6rem 0.75rem;
    border-bottom: 1px solid #e4e6ea;
    background: #fff;
  }
  td {
    padding: 0.75rem;
    color: #64728c;
    border-bottom: 1px solid #eceef0;
    font-size: 13px;
    vertical-align: middle;
  }
  tr:hover td {
    background: #f7f9fb;
  }
}
.orangehrm-indikator {
  color: #303030;
  font-weight: 600;
}
.orangehrm-check-cell {
  text-align: center !important;
  width: 4%;
  input[type='checkbox'] {
    width: 16px;
    height: 16px;
    accent-color: #ff9f1a;
    cursor: pointer;
    margin: 0;
  }
}
.orangehrm-bulk-actions {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.75rem;
  .orangehrm-bulk-info {
    margin-right: 0.5rem;
    font-weight: 600;
  }
}
.orangehrm-num {
  font-variant-numeric: tabular-nums;
}
.orangehrm-divisi-badge {
  display: inline-block;
  padding: 3px 12px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 600;
  background: #f1f5f9;
  color: #64748b;
  white-space: nowrap;
}
.orangehrm-status-badge {
  display: inline-block;
  padding: 3px 12px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  &.--pending {
    background: #fef9c3;
    color: #a16207;
  }
  &.--approved {
    background: #dcfce7;
    color: #15803d;
  }
  &.--rejected {
    background: #fee2e2;
    color: #b91c1c;
  }
}
.orangehrm-link {
  color: #0056b3;
  text-decoration: underline;
  cursor: pointer;
}
.orangehrm-btn-approve {
  color: #15803d;
  & + & {
    margin-left: 0.4rem;
  }
}
.orangehrm-btn-reject {
  color: #b91c1c;
}
.orangehrm-done {
  color: #64748b;
  font-size: 12px;
}
.orangehrm-reason {
  color: #b91c1c;
  font-size: 11px;
  max-width: 180px;
  white-space: normal;
}
.orangehrm-score-blue {
  color: #1d4ed8;
  font-weight: 600;
}
.orangehrm-score-green {
  color: #15803d;
  font-weight: 600;
}
.orangehrm-score-yellow {
  color: #a16207;
  font-weight: 600;
}
.orangehrm-score-red {
  color: #b91c1c;
  font-weight: 600;
}
.orangehrm-btn-history {
  color: #475569;
}
.orangehrm-history-sub {
  margin-bottom: 0.75rem;
  color: #475569;
}
.orangehrm-timeline {
  padding: 0.25rem 0;
  .orangehrm-timeline-item {
    display: flex;
    gap: 0.75rem;
    padding: 0.4rem 0;
    position: relative;
  }
  .orangehrm-timeline-mark {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    flex-shrink: 0;
    margin-top: 5px;
    &.--submit {
      background: #a16207;
    }
    &.--approved {
      background: #15803d;
    }
    &.--rejected {
      background: #b91c1c;
    }
  }
  .orangehrm-timeline-body {
    flex: 1;
  }
  .orangehrm-timeline-head {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
  }
  .orangehrm-timeline-action {
    font-weight: 700;
    font-size: 13px;
    &.--submit {
      color: #a16207;
    }
    &.--approved {
      color: #15803d;
    }
    &.--rejected {
      color: #b91c1c;
    }
  }
  .orangehrm-timeline-date {
    font-size: 12px;
    color: #64748b;
  }
  .orangehrm-timeline-detail {
    font-size: 12px;
    color: #64748b;
  }
  .orangehrm-timeline-note {
    font-size: 12px;
    color: #b91c1c;
    font-style: italic;
    margin-top: 2px;
  }
}
.orangehrm-empty {
  padding: 1rem 0;
}
.orangehrm-loading {
  padding: 1rem 0;
}
.orangehrm-expand-btn {
  background: none;
  border: none;
  cursor: pointer;
  font-size: 20px;
  font-weight: 600;
  line-height: 1;
  color: #64728c;
  padding: 2px 6px;
}
.orangehrm-detail-row td {
  background: #f8fafc;
  padding: 0.5rem 0.75rem 0.75rem 2.2rem;
}
.orangehrm-detail-table {
  width: 100%;
  border-collapse: collapse;
  th {
    text-align: left;
    color: #929baa;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    padding: 0.35rem 0.5rem;
    border-bottom: 1px solid #e4e6ea;
    background: transparent;
  }
  td {
    padding: 0.35rem 0.5rem;
    font-size: 12px;
    color: #64728c;
    border-bottom: 1px solid #eef0f2;
  }
}
</style>
