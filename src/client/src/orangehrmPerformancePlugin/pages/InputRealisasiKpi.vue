<!--
/**
 * OrangeHRM — Input Realisasi KPI (PMS Antar-Departemen)
 *
 * 2026-09-25: filter & kolom Divisi/Periode DILIHAP dari tabel (permintaan
 * user). Data dikelompokkan per Divisi × Periode dalam section header
 * (mis. "Sales & Marketing — September 2026") + subtotal capaian per grup.
 * Kolom baris: Indikator | Divisi | Periode | Cabang | Bobot | Target |
 * Schedule | Achievement | Skor | Status | Sumber Data | Aksi. Simpan jalan per baris (tiap baris masih membawa
 * divisi+periode sendiri ke save_kpi_realisasi.php).
 *
 * 2026-09-28: FILTER Search Divisi + Cabang + Periode DITAMBAHKAN (frontend-only,
 * data sudah lengkap dari get_kpi_realisasi.php). Panel filter standar
 * oxd-table-filter di atas tabel: dropdown Divisi (HANYA admin — non-admin
 * dikunci ke divisi mapping) + dropdown Cabang + tombol Search/Reset.
 * 2026-09-29: filter Periode (dropdown) DIGANTI menjadi From Date + To Date
 * (date picker OX). Rentang tahun-bulan inklusif: From Date -> To Date
 * dipetakan ke periode YYYY-MM (mis. 15 Jan–25 Mar 2026 => Jan s.d. Mar).
 * Tabel menampilkan filteredGroups; tanpa filter aktif = sama seperti
 * sebelumnya (semua baris). Save TIDAK berubah (tetap kirim semua
 * baris supaya tidak ada data yang terlewat).
 *
 * 2026-09-28 (cabang): field CABANG ditambahkan setelah Divisi — kolom tabel
 * (badge abu-abu, NULL/'' = "HO"), dropdown modal Add (opsi "HO"
 * + daftar ohrm_location), read-only modal Edit, + filter Search Cabang.
 * DB: ohrm_kpi_setup.cabang & ohrm_kpi_realisasi.cabang (varchar NULL, 2026-09-28).
 * Proxy get: return cabang (dari setup) + locations[] (dari ohrm_location).
 *
 * Kolom "Sumber Data" (d/h "Bukti") = TEXT INPUT link/URL (mis. Google Drive),
 * v-model r.sumber_data → disimpan ke ohrm_kpi_realisasi.sumber_data via save proxy.
 * Tombol "Buka" muncul kalau terisi (buka link di tab baru). upload_bukti.php
 * & web/uploads/bukti/ TIDAK dipakai lagi di frontend (2026-09-28).
 * Sumber data: web/proxy/get_kpi_realisasi.php & save_kpi_realisasi.php.
 * Scoping: Admin lihat semua divisi; user biasa dikunci ke mapping divisi.
 *
 * 2026-10-14: tombol "Export Excel" DITAMBAHKAN di baris filter (sebelah
 * Search, display-type success). Menghasilkan file .xlsx ASLI (bukan CSV)
 * via generator zero-dep src/orangehrmPerformancePlugin/utils/xlsxReport.js.
 * Yang diexport = SEMUA grup hasil filter (bukan hanya halaman pagination
 * aktif), bentuknya mirror tabel: baris per indikator + baris TOTAL BOBOT &
 * capaian/status per grup. Kolom: Indikator | Divisi | Periode | Cabang |
 * Bobot (%) | Target | Satuan | Schedule | Achievement | Skor (%) | Status |
 * Sumber Data.
 *
 * 2026-10-14 (2): label tombol "Simpan Draft" DIGANTI jadi "Simpan"
 * (fungsinya tetap menyimpan sebagai draft — saveDraft() -> save(false));
 * tombol "Ajukan Verifikasi & Approve" tidak berubah.
 */
-->

<template>
  <div class="orangehrm-background-container">
    <div class="orangehrm-card-container">
      <oxd-text class="orangehrm-main-title" tag="h6">
        Input Realisasi KPI
      </oxd-text>
      <oxd-divider />

      <oxd-table-filter :filter-title="'Filter'">
        <oxd-form @submit-valid="onSearch" @reset="onReset">
          <oxd-form-row>
            <oxd-grid :cols="3" class="orangehrm-full-width-grid">
              <oxd-grid-item v-if="canViewAll">
                <oxd-input-field
                  v-model="filters.division"
                  type="select"
                  :label="'Divisi'"
                  :options="filterDivisionOptions"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="filters.cabang"
                  type="select"
                  :label="'Cabang'"
                  :options="filterCabangOptions"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="filters.year"
                  type="select"
                  :label="'Year'"
                  :options="yearOptions"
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
            <oxd-button
              class="orangehrm-left-space"
              display-type="success"
              label="Export"
              type="button"
              :disabled="isLoading || filteredRowCount === 0"
              @click="exportExcel"
            />
          </oxd-form-actions>
        </oxd-form>
      </oxd-table-filter>
      <br />

      <div class="orangehrm-header-container">
        <oxd-button
          v-if="selectedKeys.length"
          display-type="danger"
          icon-name="trash"
          :label="`Delete (${selectedKeys.length})`"
          @click="confirmDeleteSelected"
        />
        <oxd-button
          v-if="selectedKeys.length"
          display-type="secondary"
          :label="`Duplicate (${dupSetups.length})`"
          @click="openDuplicate"
        />
        <oxd-button
          icon-name="plus"
          display-type="secondary"
          label="Add Indikator"
          @click="toggleAdd"
        />
      </div>

      <oxd-dialog
        v-if="showAdd"
        :style="{width: '90%', maxWidth: '700px'}"
        @update:show="onAddCancel"
      >
        <div class="orangehrm-modal-header">
          <oxd-text type="card-title">Add Indikator KPI</oxd-text>
        </div>
        <oxd-divider />
        <oxd-form :loading="isLoading" @submit-valid="onAddSubmit">
          <oxd-form-row>
            <oxd-input-field
              v-model.trim="addForm.indikator"
              :label="'Indikator KPI'"
              required
              :rules="rules.indikator"
              autocomplete="off"
            />
          </oxd-form-row>
          <oxd-form-row>
            <oxd-grid :cols="3" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <oxd-input-field
                  v-model="addForm.division"
                  type="select"
                  :label="'Divisi'"
                  :options="writeDivisionOptions"
                  required
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="addForm.cabang"
                  type="select"
                  :label="'Cabang'"
                  :options="locationOptions"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="addForm.target"
                  :label="'Target'"
                  required
                  :rules="rules.target"
                  autocomplete="off"
                />
              </oxd-grid-item>
            </oxd-grid>
          </oxd-form-row>
          <oxd-form-row>
            <oxd-grid :cols="3" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <oxd-input-field
                  v-model.number="addForm.bobot"
                  :label="'Bobot (%)'"
                  required
                  :rules="rules.bobot"
                  autocomplete="off"
                />
                <!-- Total bobot divisi melebihi 100% -> teks merah tepat di
                     bawah kolom Bobot (permintaan Pak 2026-11-25). -->
                <oxd-text
                  v-if="addBobotError"
                  tag="p"
                  class="ohrm-bobot-error ohrm-bobot-error--inline"
                >
                  {{ addBobotError }}
                </oxd-text>
              </oxd-grid-item>
              <oxd-grid-item>
                <!-- Schedule wajib dipilih (permintaan Pak 2026-12-14): tanda *
                     + validasi, default kosong seperti field Year. -->
                <oxd-input-field
                  v-model="addForm.schedule"
                  type="select"
                  :label="'Schedule'"
                  :options="scheduleOptions"
                  required
                  :rules="rules.schedule"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="addForm.periode"
                  type="select"
                  :label="'Periode'"
                  :options="addPeriodeOptions"
                />
              </oxd-grid-item>
            </oxd-grid>
          </oxd-form-row>
          <!-- Year indikator (permintaan Pak 2026-12-08): mengikat indikator ke
               satu tahun, jadi tidak muncul di tahun lain. Wajib dipilih. -->
          <oxd-form-row>
            <oxd-grid :cols="2" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <oxd-input-field
                  v-model="addForm.tahun"
                  type="select"
                  :label="'Year'"
                  :options="yearPickOptions"
                  required
                  :rules="rules.tahun"
                />
              </oxd-grid-item>
            </oxd-grid>
          </oxd-form-row>
          <!-- Rumus Perhitungan Skor (permintaan Pak): menentukan arah rasio
               pencapaian yang dipakai menghitung kolom Skor indikator ini. -->
          <oxd-form-row>
            <oxd-input-field
              v-model="addForm.rumus"
              type="select"
              :label="'Rumus Perhitungan KPI Ach'"
              :options="rumusOptions"
              required
            />
          </oxd-form-row>
          <oxd-divider />
          <oxd-form-actions class="orangehrm-form-action">
            <required-text />
            <oxd-button
              display-type="ghost"
              label="Batal"
              type="button"
              @click="onAddCancel"
            />
            <oxd-button display-type="secondary" label="Simpan" type="submit" />
          </oxd-form-actions>
        </oxd-form>
      </oxd-dialog>

      <!-- Duplicate indikator (permintaan Pak 2026-12-08): salin definisi
           indikator yang dicentang ke Divisi/Cabang/Year lain. -->
      <oxd-dialog
        v-if="showDup"
        :style="{width: '90%', maxWidth: '700px'}"
        @update:show="dupCancel"
      >
        <div class="orangehrm-modal-header">
          <oxd-text type="card-title">Duplicate Indikator KPI</oxd-text>
        </div>
        <oxd-divider />
        <oxd-form :loading="dupSaving" @submit-valid="onDupSubmit">
          <oxd-form-row>
            <oxd-text type="card-body" class="orangehrm-dup-source">
              {{ dupSourceText }}
            </oxd-text>
          </oxd-form-row>
          <oxd-form-row>
            <oxd-grid :cols="3" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <oxd-input-field
                  v-model="dupForm.division"
                  type="select"
                  :label="'Divisi'"
                  :options="writeDivisionOptions"
                  required
                  :rules="rules.division"
                  @update:model-value="fetchDupCtx"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="dupForm.cabang"
                  type="select"
                  :label="'Cabang'"
                  :options="locationOptions"
                  required
                  :rules="rules.cabang"
                  @update:model-value="fetchDupCtx"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="dupForm.tahun"
                  type="select"
                  :label="'Year'"
                  :options="yearPickOptions"
                  required
                  :rules="rules.tahun"
                  @update:model-value="fetchDupCtx"
                />
              </oxd-grid-item>
            </oxd-grid>
          </oxd-form-row>
          <!-- Bobot tujuan melebihi 100% -> teks merah, Simpan diblokir. -->
          <oxd-form-row v-if="dupBobotError">
            <oxd-text tag="p" class="ohrm-bobot-error">
              {{ dupBobotError }}
            </oxd-text>
          </oxd-form-row>
          <oxd-divider />
          <oxd-form-actions class="orangehrm-form-action">
            <required-text />
            <oxd-button
              display-type="ghost"
              label="Batal"
              type="button"
              @click="dupCancel"
            />
            <oxd-button display-type="secondary" label="Simpan" type="submit" />
          </oxd-form-actions>
        </oxd-form>
      </oxd-dialog>

      <oxd-dialog
        v-if="showEdit && editForm"
        :style="{width: '90%', maxWidth: '700px'}"
        @update:show="editCancel"
      >
        <div class="orangehrm-modal-header">
          <oxd-text type="card-title">Edit Indikator KPI</oxd-text>
        </div>
        <oxd-divider />
        <oxd-form :loading="isLoading" @submit-valid="onEditSubmit">
          <oxd-form-row>
            <oxd-grid :cols="3" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <label class="orangehrm-modal-label">Indikator KPI</label>
                <oxd-text type="card-body">{{ editForm.indikator }}</oxd-text>
              </oxd-grid-item>
              <oxd-grid-item>
                <!-- Divisi DIBUAT NON-AKTIF untuk SEMUA role (admin & ESS),
                     permintaan Pak 2026-12-08. Memindah indikator ke divisi lain
                     lewat Edit akan memecah konteks bobot 100% per divisi/cabang. -->
                <label class="orangehrm-modal-label">Divisi</label>
                <oxd-input-field
                  v-model="editForm.division"
                  type="select"
                  :options="writeDivisionOptions"
                  :disabled="true"
                />
                <oxd-text tag="p" class="orangehrm-field-hint">
                  Divisi tidak dapat diubah saat edit.
                </oxd-text>
              </oxd-grid-item>
              <oxd-grid-item>
                <label class="orangehrm-modal-label">Cabang</label>
                <oxd-text type="card-body">{{ editForm.cabang }}</oxd-text>
              </oxd-grid-item>
            </oxd-grid>
          </oxd-form-row>
          <!-- Pemilihan bulan (permintaan Pak 2026-12-10): Target/Bobot yang
               diubah hanya berlaku untuk bulan ini, bulan lain tidak berubah.
               Sejak 2026-12-10 ESS juga memilih bulan; hasilnya diajukan ke
               Approval (BOD) dan baru berlaku di bulan itu setelah disetujui. -->
          <oxd-form-row>
            <oxd-grid :cols="2" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <oxd-input-field
                  v-model="editForm.tahun"
                  type="select"
                  :label="'Year'"
                  :options="editTahunOptions"
                  :clearable="false"
                  required
                  :rules="rules.tahun"
                  @update:model-value="syncEditMonth"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="editForm.bulan"
                  type="select"
                  :label="'Bulan'"
                  :options="editBulanOptions"
                  :clearable="false"
                  required
                  :rules="rules.tahun"
                  @update:model-value="syncEditMonth"
                />
              </oxd-grid-item>
            </oxd-grid>
            <oxd-text tag="p" class="orangehrm-field-hint">
              <template v-if="isAdmin">
                Target/Bobot yang diubah hanya berlaku untuk bulan yang dipilih.
                Bulan lain tetap memakai nilai sebelumnya.
              </template>
              <template v-else>
                Perubahan diajukan ke Approval (BOD) dan hanya berlaku untuk
                bulan yang dipilih setelah disetujui. Bulan lain tidak berubah.
              </template>
            </oxd-text>
          </oxd-form-row>
          <oxd-form-row>
            <oxd-grid :cols="3" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <oxd-input-field
                  v-model="editForm.target"
                  :label="'Target'"
                  required
                  :rules="rules.target"
                  autocomplete="off"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model.number="editForm.bobot"
                  :label="'Bobot (%)'"
                  required
                  :rules="rules.bobot"
                  autocomplete="off"
                />
              </oxd-grid-item>
              <oxd-grid-item>
                <oxd-input-field
                  v-model="editForm.schedule"
                  type="select"
                  :label="'Schedule'"
                  :options="scheduleOptions"
                  @update:model-value="onEditScheduleChange"
                />
              </oxd-grid-item>
            </oxd-grid>
          </oxd-form-row>
          <oxd-form-row>
            <oxd-grid :cols="1" class="orangehrm-full-width-grid">
              <oxd-grid-item>
                <oxd-input-field
                  v-model="editForm.rumus"
                  type="select"
                  label="Rumus Perhitungan KPI Ach"
                  :options="rumusOptions"
                  required
                  :rules="rules.rumus"
                />
              </oxd-grid-item>
            </oxd-grid>
          </oxd-form-row>
          <oxd-divider />
          <oxd-form-actions class="orangehrm-form-action">
            <required-text />
            <oxd-button
              display-type="ghost"
              label="Batal"
              type="button"
              @click="editCancel"
            />
            <oxd-button display-type="secondary" label="Simpan" type="submit" />
          </oxd-form-actions>
        </oxd-form>
      </oxd-dialog>

      <oxd-dialog
        v-if="showHistory"
        :style="{width: '90%', maxWidth: '760px'}"
        @update:show="closeHistory"
      >
        <div class="orangehrm-modal-header">
          <oxd-text type="card-title">
            History Achievement — {{ historyIndikator }}
          </oxd-text>
        </div>
        <oxd-text type="subtitle-2">
          {{ historyPeriodeText() }}
        </oxd-text>
        <oxd-divider />
        <div v-if="historyRows.length" class="orangehrm-table-wrap">
          <table class="oxd-table-data orangehrm-kpi-table">
            <thead>
              <tr>
                <th style="width: 22%">Waktu</th>
                <th style="width: 26%">Oleh</th>
                <th style="width: 52%">Perubahan Achievement</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="h in historyRows" :key="h.id">
                <td class="orangehrm-periode">
                  {{ formatDateTime(h.changed_at) }}
                </td>
                <td>{{ h.changer_name }}</td>
                <td class="orangehrm-change-cell">
                  {{ historyValue(h.old_value) }} →
                  {{ historyValue(h.new_value) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="orangehrm-dp-empty">
          <oxd-text type="subtitle-2">
            Belum ada perubahan nilai Achievement.
          </oxd-text>
        </div>
        <oxd-divider />
        <div class="orangehrm-form-action">
          <oxd-button
            display-type="ghost"
            label="Tutup"
            @click="closeHistory"
          />
        </div>
      </oxd-dialog>

      <oxd-dialog
        v-if="sumberModal"
        :style="{width: '90%', maxWidth: '620px'}"
        @update:show="closeSumber"
      >
        <div class="orangehrm-modal-header">
          <oxd-text type="card-title">Sumber Data</oxd-text>
        </div>
        <oxd-text type="subtitle-2">{{ sumberModal.label }}</oxd-text>
        <oxd-divider />
        <div v-if="sumberInfo" class="orangehrm-sumber-info">
          <div class="orangehrm-sumber-row">
            <span>Indikator</span>
            <b>{{ sumberInfo.indikator }}</b>
          </div>
          <div
            class="orangehrm-sumber-row orangehrm-sumber-kpi"
            :class="{'orangehrm-sumber-kpi-max': sumberInfo.capped}"
          >
            <span>KPI Ach</span>
            <b>{{ sumberInfo.kpi }}</b>
          </div>
        </div>
        <oxd-divider />
        <oxd-input-field
          v-model.trim="sumberModal.sumber_data"
          :label="'Link Sumber Data'"
          :disabled="sumberModal.locked"
          placeholder="Tempel link (mis. Google Drive)"
          autocomplete="off"
        />
        <oxd-text
          v-if="sumberModal.locked"
          tag="p"
          class="orangehrm-editpending"
        >
          Bulan ini sudah diajukan / di luar jadwal — link tidak bisa diubah.
        </oxd-text>
        <oxd-divider />
        <div class="orangehrm-form-action">
          <oxd-button
            display-type="ghost"
            label="Batal"
            type="button"
            @click="closeSumber"
          />
          <oxd-button
            display-type="secondary"
            label="Simpan"
            type="button"
            :disabled="sumberModal.locked"
            :loading="sumberSaving"
            @click="saveSumber"
          />
        </div>
      </oxd-dialog>

      <oxd-form :loading="isLoading" @submit-valid="onSubmit">
        <div
          v-if="rows.length && yearRows.length"
          class="orangehrm-kpi-section"
        >
          <div class="orangehrm-kpi-summary">
            <oxd-text type="subtitle-2">
              {{ yearRows.length }} indikator •
              {{ yearGroups.length }} divisi/cabang • tahun {{ applied.year }}
            </oxd-text>
            <span class="orangehrm-sumber-hint">
              Klik ikon &#128279; di dalam sel bulan untuk mengisi link Sumber
              Data bulan tersebut.
            </span>
            <span
              v-if="!isAdmin && currentDivision"
              class="orangehrm-scope-tag"
            >
              Anda mengisi divisi: <b>{{ divisiName(currentDivision) }}</b>
            </span>
          </div>

          <div class="orangehrm-table-wrap">
            <table
              class="oxd-table-data orangehrm-kpi-table orangehrm-kpi-year"
            >
              <thead>
                <tr>
                  <th
                    style="width: 3%"
                    class="orangehrm-delete-cell orangehrm-delete-head"
                  >
                    <input
                      type="checkbox"
                      :checked="allYearsMarked"
                      :disabled="!selectableYears.length"
                      :indeterminate.prop="someYearsMarked && !allYearsMarked"
                      :title="
                        allYearsMarked
                          ? 'Batalkan pilih semua indikator'
                          : 'Pilih semua indikator yang belum diajukan'
                      "
                      @change="toggleDeleteAll"
                    />
                  </th>
                  <th style="width: 18%">Indikator</th>
                  <th style="width: 9%">Divisi</th>
                  <th style="width: 7%">Cabang</th>
                  <th style="width: 6%">Target</th>
                  <th style="width: 5%">Bobot</th>
                  <th style="width: 5%">Year</th>
                  <th style="width: 7%">Schedule</th>
                  <th
                    v-for="m in 12"
                    :key="'mh' + m"
                    class="orangehrm-month-head"
                  >
                    {{ monthShort[m - 1] }}
                  </th>
                  <th style="width: 7%">AVG Ach</th>
                  <th style="width: 8%">AVG KPI Ach</th>
                  <th style="width: 8%">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="g in visibleGroups" :key="g.key">
                  <tr v-for="y in g.rows" :key="y.key">
                    <td class="orangehrm-delete-cell">
                      <!-- Ceklis dihilangkan untuk indikator yang sudah
                           diajukan (permintaan Pak 2026-12-16): setelah
                           Submit Final KPI sukses barisnya terkunci & tidak
                           bisa diajukan lagi. Baris ditolak (submitted=0)
                           tetap bisa dicentang untuk pengajuan ulang. -->
                      <input
                        v-if="!ySubmitted(y) && rowWritable(y)"
                        type="checkbox"
                        class="oxd-input"
                        :checked="yearMarked(y)"
                        :title="
                          yearMarked(y)
                            ? 'Batalkan pilih indikator ini'
                            : 'Pilih indikator ini (untuk Ajukan Verifikasi atau Hapus)'
                        "
                        @change="toggleDeleteYear(y)"
                      />
                    </td>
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
                      {{ fmtTarget(yTarget(y)) }}{{ y.satuan }}
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ yBobot(y) }}%
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ y.tahun || applied.year }}
                    </td>
                    <td class="orangehrm-bold">{{ ySchedule(y) }}</td>
                    <td
                      v-for="m in 12"
                      :key="'mc' + m + y.key"
                      class="orangehrm-num orangehrm-month-cell"
                    >
                      <template v-if="cellOf(y, m)">
                        <input
                          class="oxd-input orangehrm-real"
                          type="text"
                          inputmode="decimal"
                          autocomplete="off"
                          :value="
                            y.months[m].realisasi === null ||
                            y.months[m].realisasi === undefined
                              ? ''
                              : y.months[m].realisasi
                          "
                          :disabled="cellLocked(y, m)"
                          :title="cellLockHint(y, m)"
                          @input="onAchInput(y, m, $event)"
                          @blur="onAchBlur(y, m, $event)"
                        />
                        <button
                          type="button"
                          class="orangehrm-sumber-btn"
                          :class="{
                            'orangehrm-sumber-filled':
                              !!y.months[m].sumber_data,
                          }"
                          :title="
                            y.months[m].sumber_data
                              ? 'Sumber Data: ' + y.months[m].sumber_data
                              : 'Tempel link Sumber Data'
                          "
                          @click="openSumber(y, m)"
                        >
                          <i class="oxd-icon bi-link-45deg"></i>
                        </button>
                      </template>
                      <!-- Sel di luar jadwal Schedule: tampil KOSONG (permintaan
                           Pak 2026-12-14, dulu ada tanda —), penjelasan via tooltip. -->
                      <span
                        v-else
                        class="orangehrm-month-empty"
                        :title="cellLockHint(y, m)"
                      ></span>
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      <span>{{ yAvgAchDisplay(y) }}</span>
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      <span>{{ yScoreDisplay(y) }}</span>
                    </td>
                    <td class="orangehrm-aksi-cell">
                      <!-- Badge status verifikasi achievement TIDAK ditampilkan
                           (permintaan Pak 2026-12-10): statusnya cukup dilihat di
                           menu Approval tab Realisasi, kolom Aksi fokus ke
                           pengajuan Target/Bobot + tombol Edit. -->
                      <span
                        v-if="pendingEdit(y.ref)"
                        class="orangehrm-editpending orangehrm-editpending-link"
                        title="Pengajuan Target/Bobot sudah masuk Approval KPI (tab Edit Indikator), menunggu keputusan BOD/Admin. Klik untuk membuka."
                        @click="openApprovalPending()"
                        >&#9203; Target/Bobot: Waiting</span
                      >
                      <oxd-icon-button
                        v-else-if="rowWritable(y)"
                        class="orangehrm-edit"
                        :with-container="false"
                        name="pencil-fill"
                        :title="'Edit'"
                        @click="openEdit(y.ref)"
                      />
                      <span
                        v-if="hasDraftEdit(y) && !pendingEdit(y.ref)"
                        class="orangehrm-draftedit"
                        title="Perubahan Target/Bobot sudah disimpan tapi belum diajukan ke Approval"
                        >&#9203; Target/Bobot: Draft</span
                      >
                      <oxd-icon-button
                        v-if="yearHasValue(y)"
                        class="orangehrm-hist"
                        :with-container="false"
                        name="clock-fill"
                        :title="'History Achievement'"
                        @click="openHistoryYear(y)"
                      />
                    </td>
                  </tr>
                  <tr class="orangehrm-total-row">
                    <td></td>
                    <td class="orangehrm-bold">KPI Ach</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td class="orangehrm-num orangehrm-bold">
                      {{ yGroupBobot(g) }}%
                    </td>
                    <td></td>
                    <td></td>
                    <td
                      v-for="m in 12"
                      :key="`gt-${m}`"
                      class="orangehrm-num orangehrm-bold orangehrm-total-month"
                    >
                      {{ yGroupMonthDisplay(g, m) }}
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      <span>{{ yGroupAvgAchDisplay(g) }}</span>
                    </td>
                    <td class="orangehrm-num orangehrm-bold">
                      <span :class="skorClassOf(yGroupScore(g))">{{
                        yGroupScoreDisplay(g)
                      }}</span>
                    </td>
                    <td></td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>

          <!-- Pagination per divisi/cabang (dipindah ke bawah tabel, Pak 2026-12-08) -->
          <div v-if="yearGroups.length" class="orangehrm-pagination">
            <oxd-button
              display-type="ghost"
              class="orangehrm-btn-kuning orangehrm-pager-btn"
              :label="'Sebelumnya'"
              type="button"
              :disabled="showAllGroups || currentGroupIndex <= 1"
              @click="prevGroup"
            />
            <oxd-text tag="p" class="orangehrm-pagination-label">
              <template v-if="showAllGroups">
                Semua divisi/cabang ({{ groupCount }})
              </template>
              <template v-else>
                {{ groupPageLabel }} · {{ currentGroupLabel }}
              </template>
            </oxd-text>
            <oxd-button
              display-type="ghost"
              class="orangehrm-btn-kuning orangehrm-pager-btn"
              :label="'Berikutnya'"
              type="button"
              :disabled="showAllGroups || currentGroupIndex >= groupCount"
              @click="nextGroup"
            />
            <oxd-button
              display-type="secondary"
              :label="showAllGroups ? 'Halaman per Cabang' : 'Tampilkan Semua'"
              type="button"
              @click="toggleShowAll"
            />
          </div>
        </div>

        <div
          v-else-if="rows.length && !yearRows.length"
          class="orangehrm-empty-filter"
        >
          <oxd-text type="subtitle-2">
            Tidak ada data untuk filter ini. Ubah filter atau klik Reset.
          </oxd-text>
        </div>

        <oxd-divider v-if="yearRows.length" />

        <oxd-form-actions v-if="yearRows.length">
          <required-text />
          <oxd-button
            class="orangehrm-btn-kuning"
            display-type="warning"
            :label="'Simpan'"
            type="button"
            @click="saveDraft"
          />
          <!-- Tombol baru (permintaan Pak 2026-12-15): "Submit Final KPI".
               Selalu tampil di samping Simpan, DISABLE selama belum ada
               indikator yang dicentang, dan mengirim nilai indikator tercentang
               ke antrian approval (BOD) — aksi yang sama dengan tombol lama
               "Ajukan Verifikasi & Approve" (onSubmit -> save(true)). -->
          <oxd-button
            class="orangehrm-left-space orangehrm-btn-kuning"
            display-type="warning"
            label="Submit Final KPI"
            type="submit"
            :disabled="!hasSelection"
          />
        </oxd-form-actions>
      </oxd-form>
    </div>
  </div>
</template>

<script>
import {
  required,
  shouldNotExceedCharLength,
  numberShouldBeBetweenMinAndMaxValue,
} from '@ohrm/core/util/validation/rules';
import {OxdDialog} from '@ohrm/oxd';
import Swal from 'sweetalert2';
import useDateFormat from '@/core/util/composable/useDateFormat';
// Export tombol Export = file .xlsx asli (zero-dep), bukan CSV
// (permintaan Pak 2026-12-14).
import {downloadXlsx, XLSX_STYLE} from '../utils/xlsxReport';
import {
  divisiCode as divisiCodeOf,
  divisiName as divisiNameOf,
} from '../utils/divisi';

// Validasi angka desimal untuk Target — oxd bawaan (numberShouldBeBetweenMinAndMaxValue)
// pakai digitsOnly (/^\d+$/) sehingga menolak desimal (0.025 gagal). Rule lokal ini
// menerima desimal, pesan tetap sama: "Should be a number between 0.01-1000000".
const numberBetweenMinMax = (min, max) => (value) => {
  const v =
    value === '' || value === null || value === undefined ? NaN : Number(value);
  if (Number.isNaN(v)) return `Should be a number between ${min}-${max}`;
  return (v >= min && v <= max) || `Should be a number between ${min}-${max}`;
};

// Format angka Target untuk TAMPILAN. Bilangan bulat tampil apa adanya, pecahan
// minimal 2 desimal (maks 3; desimal ke-3 dibuang kalau nol) — supaya target
// yang diisi "0.20" tidak tampil "0.2" (permintaan Pak 2026-12-07).
// Contoh: 90 -> "90", 0.2 -> "0.20", 0.25 -> "0.25", 0.025 -> "0.025",
// 0.002 -> "0.002", 2.000 -> "2".
const fmtTargetValue = (v) => {
  if (v === null || v === undefined || String(v).trim() === '') return '';
  const n = Number(String(v).replace(',', '.'));
  if (!Number.isFinite(n)) return String(v);
  if (Number.isInteger(n)) return String(n);
  const s3 = n.toFixed(3);
  return s3.endsWith('0') ? n.toFixed(2) : s3;
};

// Nama bulan Indonesia (dipakai format periode & label jadwal penginputan).
const MONTH_NAMES = [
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

// Nama bulan pendek untuk header kolom tabel per tahun.
const MONTH_SHORT = [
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

// Kolom file Export Spreadsheet (.csv) — mirror kolom tabel + kolom Satuan
// (Target dipisah dari satuannya supaya di spreadsheet tetap angka & bisa dijumlah).
const EXPORT_COLUMNS = [
  {title: 'Indikator', width: 38},
  {title: 'Divisi', width: 16},
  {title: 'Cabang', width: 14},
  {title: 'Target', width: 12},
  {title: 'Satuan', width: 10},
  {title: 'Bobot (%)', width: 10},
  {title: 'Year', width: 8},
  {title: 'Schedule', width: 12},
  ...MONTH_SHORT.map((m) => ({title: m, width: 9})),
  // Urutan mengikuti tabel di layar: AVG Ach dulu, baru AVG KPI Ach
  // (permintaan Pak 2026-12-14). Kolom Status tidak diexport.
  {title: 'AVG Ach (%)', width: 10},
  {title: 'AVG KPI Ach (%)', width: 10},
];

// Daftar divisi korporat ASG — dipakai sebagai pilihan dropdown Divisi di modal Add.
const COMPANY_DIVISIONS = [
  'ADO',
  'After Sales',
  'FNA',
  'HRGA & Lgl',
  'IT',
  'LND',
  'Marcomm',
  'NPD',
  'OPR',
  'PMO',
  'PPIC',
  'PUR',
  'QM',
  'RTL',
  'Sales',
  // Permintaan Pak 2026-12-08: divisi baru untuk tim project sales.
  'Project Sales',
  'Showroom',
  'SAD',
  'TAX',
  'PM',
];

const statusColor = (s) => {
  if (s === null || s === undefined) return 'status-grey';
  if (s >= 100) return 'status-blue';
  if (s >= 90) return 'status-green';
  if (s >= 80) return 'status-yellow';
  return 'status-red';
};
const statusText = (s) => {
  if (s === null || s === undefined) return 'Belum diisi';
  if (s >= 100) return 'Outstanding Performance';
  if (s >= 90) return 'Meet Expectation';
  if (s >= 80) return 'Attention';
  return 'Warning';
};

export default {
  name: 'InputRealisasiKpi',
  components: {
    'oxd-dialog': OxdDialog,
  },
  props: {
    empNumber: {type: Number, default: 0},
  },
  setup() {
    const {userDateFormat, jsDateFormat} = useDateFormat();
    return {userDateFormat, jsDateFormat};
  },
  data() {
    return {
      isLoading: true,
      isAdmin: false,
      // canViewAll: boleh lihat semua divisi (Admin PMS) tetapi tetap
      // non-admin untuk hak input (dibatasi mapping/writeDivisions).
      canViewAll: false,
      // Divisi yang boleh diinput/ditambah (hasil mapping, dari server).
      writeDivisions: [],
      // Saklar dari server: proses verifikasi achievement aktif/nonaktif.
      verifikasiEnabled: true,
      currentDivision: '',
      divisions: [],
      locations: [],
      // mapping cabang yang diizinkan utk non-admin: { divisi: '*' | [cabang,...] } (null = admin)
      allowedCabangs: null,
      showAdd: false,
      showEdit: false,
      // Modal Duplicate indikator (salin ke divisi/cabang/year lain).
      showDup: false,
      dupSaving: false,
      dupForm: {division: null, cabang: null, tahun: null},
      // Konteks bobot di kombinasi tujuan (dari get_kpi_bobot.php):
      // {total, count, indikators[]}. null = belum/belum lengkap.
      dupCtx: null,
      editForm: null,
      addForm: {
        division: null,
        cabang: null,
        indikator: '',
        target: null,
        bobot: null,
        schedule: 1,
        periode: null,
        // Year indikator (permintaan Pak 2026-12-08). Kosong = wajib dipilih.
        tahun: null,
        // Rumus Perhitungan Skor (opsi objek {id,label}); default opsi pertama.
        rumus: null,
      },
      rows: [],
      // Halaman aktif tabel (pagination per grup divisi×periode).
      currentPage: 1,
      // Pagination tabel tahunan: satu halaman = satu divisi/cabang.
      groupPage: 1,
      // true = tampilkan semua grup sekaligus (non-pagination).
      showAllGroups: false,
      // Pasangan "setup_id__periode" yang ditandai utk dihapus (hapus per periode).
      selectedKeys: [],
      // History Achievement (modal ikon jam di kolom Aksi)
      showHistory: false,
      historyRows: [],
      historyIndikator: '',
      historyPeriode: '',
      historyCabang: '',
      // Draft edit definisi (target/bobot/schedule) yg BELUM diajukan ke approval.
      // Diisi saat non-admin klik Simpan di modal Edit; baru dikirim ke
      // save_setup_edit_request.php saat tombol "Ajukan Verifikasi & Approve".
      pendingEdits: [],
      // Filter Search (frontend-only): 'filters' = nilai dropdown (draft),
      // 'applied' = snapshot saat tombol Search diklik (dipakai menampilkan).
      // Sejak 2026-11-17 tabel tampil per TAHUN (kolom Jan..Des), jadi filter
      // rentang tanggal diganti dropdown Year (default tahun berjalan).
      filters: {
        division: {id: 0, label: 'Semua'},
        cabang: {id: 0, label: 'Semua'},
        year: {
          id: String(new Date().getFullYear()),
          label: String(new Date().getFullYear()),
        },
      },
      applied: {
        division: {id: 0, label: 'Semua'},
        cabang: {id: 0, label: 'Semua'},
        year: String(new Date().getFullYear()),
      },
      // Bulan yang diajukan (objek {id,label}) — approval tetap PER BULAN.
      // Modal Sumber Data per sel bulan: {key, label, sumber_data, locked}.
      sumberModal: null,
      sumberSaving: false,
      // Nama bulan pendek untuk header kolom Jan..Des.
      monthShort: MONTH_SHORT,
    };
  },
  computed: {
    divisionLabels() {
      // Filter Divisi: view-all (Admin/Admin PMS) melihat semua divisi korporat.
      return this.canViewAll || this.isAdmin
        ? COMPANY_DIVISIONS
        : this.divisions.length
        ? this.divisions
        : COMPANY_DIVISIONS;
    },
    // Opsi divisi untuk modal Add/Duplicate/Edit: non-admin (termasuk
    // Admin PMS) HANYA divisi yang boleh diinput (mapping/write_divisions).
    writeDivisionLabels() {
      if (this.isAdmin) return COMPANY_DIVISIONS;
      if (this.writeDivisions.length) return this.writeDivisions;
      return this.divisions.length ? this.divisions : COMPANY_DIVISIONS;
    },
    writeDivisionOptions() {
      return this.writeDivisionLabels.map((d, i) => ({
        id: i + 1,
        label: this.divisiName(d),
        code: d,
      }));
    },
    // Pilihan "Rumus Perhitungan Skor" di modal Add.
    // Opsi 1: makin tinggi Achievement dibanding Target, makin tinggi Skor.
    // Opsi 2: kebalikannya (makin rendah pencapaian makin baik, mis. jumlah komplain).
    // Skor tetap ditampilkan dalam persen 0-100 (keputusan Pak 2026-11-15),
    // bobot dipakai di baris TOTAL BOBOT (rata-rata berbobot).
    rumusOptions() {
      // Permintaan Pak 2026-12-04: dua opsi, yaitu rumus umum (makin besar makin
      // baik) dan rumus "Semakin kecil Semakin baik". Tidak ada default: Pak
      // wajib memilih saat menambah indikator (lihat validasi di submitAdd).
      return [
        {
          id: 'ach_target',
          label:
            '(Achievement/Target) x Bobot (Semakin besar angkanya Semakin baik)',
        },
        {
          id: 'target_ach_bobot',
          label:
            '(Target/Achievement) x Bobot (Semakin kecil angkanya Semakin baik)',
        },
      ];
    },
    divisionOptions() {
      // label = nama tampilan, code = kode divisi yang disimpan di DB.
      return this.divisionLabels.map((d, i) => ({
        id: i + 1,
        label: this.divisiName(d),
        code: d,
      }));
    },
    filterDivisionOptions() {
      return [{id: 0, label: 'Semua'}, ...this.divisionOptions];
    },
    locationOptions() {
      // Admin: HO + semua lokasi. Non-admin: dibatasi ke cabang yang ia miliki
      // di mapping (allowedCabangs: { divisi: '*' | [cabang,...] }).
      if (this.isAdmin) {
        return this.fullCabangOptions;
      }
      return this.allowedCabangOptions;
    },
    fullCabangOptions() {
      const labels = [{id: -1, label: 'HO'}];
      this.locations.forEach((l, i) => labels.push({id: i + 1, label: l.name}));
      return labels;
    },
    // true jika user non-admin boleh semua cabang pada minimal satu divisi mapping
    hasWildcardCabang() {
      if (!this.allowedCabangs) return false;
      return Object.values(this.allowedCabangs).some((v) => v === '*');
    },
    // himpunan nama cabang eksplisit yang diizinkan (tanpa '*')
    allowedCabangNames() {
      const set = new Set();
      if (!this.allowedCabangs) return set;
      for (const v of Object.values(this.allowedCabangs)) {
        if (v === '*') continue;
        if (Array.isArray(v)) v.forEach((c) => set.add(c));
      }
      return set;
    },
    allowedCabangOptions() {
      // Untuk dropdown Cabang (add + filter) non-admin. Kalau ada '*' -> semua
      // lokasi + HO. Kalau tidak -> hanya cabang yang ia miliki (termasuk HO
      // bila '' ada, untuk indikator level-HO). Urut sesuai ohrm_location.
      if (this.hasWildcardCabang) return this.fullCabangOptions;
      const names = this.allowedCabangNames;
      const labels = [];
      if (names.has('')) labels.push({id: -1, label: 'HO'});
      this.locations.forEach((l, i) => {
        if (names.has(l.name)) labels.push({id: i + 1, label: l.name});
      });
      return labels;
    },
    filterCabangOptions() {
      // View-all (Admin PMS) boleh memfilter semua cabang; filter ini hanya
      // untuk menampilkan (bukan hak input — input tetap dibatasi mapping).
      const opts = this.canViewAll
        ? this.fullCabangOptions
        : this.locationOptions;
      return [{id: 0, label: 'Semua'}, ...opts];
    },
    // ==== Modal Edit: pilihan Year + Bulan (permintaan Pak 2026-12-10) ====
    // Year: tahun yang ada datanya + tahun filter aktif + tahun berjalan.
    editTahunOptions() {
      const set = new Set();
      this.rows.forEach((r) => {
        const y = String(r.periode || '').slice(0, 4);
        if (/^\d{4}$/.test(y)) set.add(y);
      });
      if (this.applied && this.applied.year) set.add(String(this.applied.year));
      set.add(String(new Date().getFullYear()));
      return Array.from(set)
        .sort((a, b) => Number(b) - Number(a))
        .map((y) => ({id: y, label: y}));
    },
    // Bulan: hanya bulan jadwal indikator (Bulanan = 12, Triwulan/Semester/
    // Annual mengikuti schedule).
    editBulanOptions() {
      const sch = this.editForm && this.editForm.schedule;
      const label = sch && sch.label ? sch.label : '';
      const months = this.scheduleMonths(label) || [
        1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12,
      ];
      return months.map((m) => ({id: m, label: MONTH_NAMES[m - 1]}));
    },
    // Periode terpilih di modal Edit (YYYY-MM).
    editPeriode() {
      const f = this.editForm;
      if (!f) return '';
      const y = f.tahun && typeof f.tahun === 'object' ? f.tahun.id : f.tahun;
      const m = f.bulan && typeof f.bulan === 'object' ? f.bulan.id : f.bulan;
      if (!y || !m) return '';
      return `${y}-${String(m).padStart(2, '0')}`;
    },
    scheduleOptions() {
      return [
        {id: 1, label: 'Bulanan'},
        {id: 2, label: 'Triwulan'},
        {id: 3, label: 'Semester'},
        // 'Tahunan' dihapus (duplikat arti dengan 'Annual' & tidak dipakai data).
        {id: 4, label: 'Annual'},
      ];
    },
    periodeOptions() {
      // Opsi periode (YYYY-MM) untuk dropdown Periode modal Add.
      // Rentang bulan TETAP (rolling): 12 bulan terakhir s.d. bulan berjalan
      // + bulan depan, digabung semua periode yang sudah ada datanya / sudah
      // didefinisikan di setup (biar periode historis selalu tersedia).
      // 'Semua Periode' (id '') = berlaku semua periode (perilaku lama).
      // CATATAN: daftar final untuk modal Add disaring lagi oleh
      // addPeriodeOptions() sesuai Schedule yang dipilih.
      const now = new Date();
      const curYm = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(
        2,
        '0',
      )}`;
      const set = new Set([curYm]);
      for (let i = -11; i <= 1; i++) {
        const d = new Date(now.getFullYear(), now.getMonth() + i, 1);
        set.add(
          `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`,
        );
      }
      for (const r of this.rows) if (r.periode) set.add(r.periode);
      const options = Array.from(set)
        .sort()
        .reverse()
        .map((ym) => ({id: ym, label: this.formatPeriode(ym)}));
      return [{id: '', label: 'Semua Periode'}, ...options];
    },
    // Label Schedule yang sedang dipilih di modal Add (bisa objek atau id).
    addScheduleLabel() {
      const sch = this.addForm.schedule;
      if (sch && typeof sch === 'object') return sch.label || '';
      const found = this.scheduleOptions.find((o) => o.id == sch);
      return found ? found.label : '';
    },
    // Opsi Periode untuk modal Add. Sejak permintaan Pak 2026-12-07 dropdown ini
    // HANYA berisi "Semua Periode" — opsi bulan jadwal ke depan dan periode
    // lampau yang sudah ada datanya dihapus dari daftar. Satu indikator dibuat
    // sekali untuk semua periode, sedangkan pengisian realisasinya tetap
    // dibatasi jadwal lewat cellLocked() (Semester -> Juni & Desember,
    // Triwulan -> Mar/Jun/Sep/Des, Annual -> Desember).
    // Logika lama (forward = bulan jadwal ke depan, existing = periode lampau
    // yang sudah ada datanya) sengaja DIBIARKAN di forwardPeriodeOptions() dan
    // existingPeriodeOptions() supaya gampang diaktifkan lagi kalau Pak berubah
    // pikiran — cukup kembalikan isi fungsi ini seperti sebelumnya.
    addPeriodeOptions() {
      return [{id: '', label: 'Semua Periode'}];
    },
    // Opsi divisi yang sedang dipilih di modal Add (bisa objek atau id/kode/label).
    addDivisiOption() {
      const f = this.addForm.division;
      if (!f) return null;
      if (typeof f === 'object') return f;
      return (
        this.writeDivisionOptions.find((o) => o.id == f) ||
        this.writeDivisionOptions.find((o) => o.code === f) ||
        this.writeDivisionOptions.find((o) => o.label === f) ||
        null
      );
    },
    // Id periode (YYYY-MM) yang dipilih; '' = 'Semua Periode' (tanpa batas).
    addPeriodeId() {
      const p = this.addForm.periode;
      if (!p) return null;
      const id = typeof p === 'object' ? p.id : p;
      return id ? String(id) : null;
    },
    addPeriodeLabel() {
      return this.addPeriodeId ? this.formatPeriode(this.addPeriodeId) : '';
    },
    // Total bobot terpakai untuk DIVISI yang dipilih.
    // - Periode dipilih  -> bobot efektif divisi pada periode itu.
    // - "Semua Periode"  -> indikator baru berlaku di SEMUA periode, jadi yang
    //   dipakai adalah periode dengan bobot terberat (max), bukan jumlah semua
    //   periode (itu akan selalu >100% karena tiap periode punya daftarnya).
    // Dedupe setup_id wajib: satu setup muncul di banyak baris cabang.
    addBobotTerpakai() {
      const s = this.addBobotKonteks;
      return s ? s.total : 0;
    },
    // Tahun yang sedang dipilih di modal +Add Indikator ('' = belum dipilih).
    addYearId() {
      const t = this.addForm.tahun;
      if (!t) return '';
      return typeof t === 'object' ? String(t.id || '') : String(t);
    },
    // Nilai cabang yang sedang dipilih di modal +Add Indikator.
    // 'HO' dan kosong diperlakukan SAMA (''), karena setup menyimpan HO sebagai ''.
    addCabangValue() {
      const c = this.addForm.cabang;
      if (!c) return '';
      const label = typeof c === 'object' ? c.label : String(c);
      if (!label) return '';
      return label === 'HO' ? '' : String(label);
    },
    addBobotKonteks() {
      const div = this.addDivisiOption;
      if (!div || !div.code) return null;
      // Aturan Pak (2026-12-08): batas 100% dihitung HANYA untuk kombinasi
      // DIVISI + TAHUN + CABANG yang sama. Beda salah satu -> indikator itu
      // punya kuota bobot sendiri, jadi boleh diisi walau kombinasi lain penuh.
      // '' = belum dipilih / HO (dianggap sama dengan semua cabang)
      const th = this.addYearId;
      const cb = this.addCabangValue;
      const seen = new Set();
      let total = 0;
      for (const r of this.rows) {
        if (r.divisi !== div.code) continue;
        const rTahun = r.tahun ? String(r.tahun) : '';
        if (th && rTahun && rTahun !== th) continue;
        const rCabRaw = String(r.cabang || '');
        const rCab = rCabRaw === 'HO' ? '' : rCabRaw;
        if (rCab !== cb) continue;
        // Satu setup dihitung sekali walau muncul di banyak bulan/periode.
        const key = String(r.setup_id);
        if (seen.has(key)) continue;
        seen.add(key);
        total += Number(r.bobot) || 0;
      }
      return {total, tahun: th, cabang: cb};
    },
    // Teks merah di bawah kolom Bobot. Kosong = valid / belum bisa dihitung.
    // Teks dipersingkat atas permintaan Pak (2026-11-25): cukup satu kalimat.
    addBobotError() {
      const raw = this.addForm.bobot;
      const input = Number(raw);
      if (!raw || !Number.isFinite(input) || input < 0) return '';
      const ctx = this.addBobotKonteks;
      if (!ctx) return '';
      if (ctx.total + input <= 100) return '';
      const cb = ctx.cabang ? ctx.cabang : 'HO / semua cabang';
      const th = ctx.tahun ? ctx.tahun : '-';
      return `Total bobot melebihi batas 100% (terpakai ${ctx.total}% di ${cb} / ${th}).`;
    },
    rules() {
      return {
        indikator: [required, shouldNotExceedCharLength(255)],
        target: [required, numberBetweenMinMax(0.01, 1000000)],
        bobot: [required, numberShouldBeBetweenMinAndMaxValue(0, 100)],
        division: [required],
        cabang: [required],
        tahun: [required],
        schedule: [required],
        rumus: [required],
      };
    },
    groups() {
      const map = new Map();
      for (const r of this.rows) {
        const key = `${r.divisi}||${r.periode}`;
        if (!map.has(key)) {
          map.set(key, {
            key,
            divisi: r.divisi,
            periode: r.periode,
            rows: [],
          });
        }
        map.get(key).rows.push(r);
      }
      return Array.from(map.values());
    },
    filteredGroups() {
      const div =
        this.applied.division && this.applied.division.label !== 'Semua'
          ? this.divisiCode(this.applied.division)
          : null;
      const cab =
        this.applied.cabang && this.applied.cabang.label !== 'Semua'
          ? this.applied.cabang.label
          : null;
      // Filter TAHUN (YYYY) — menggantikan From/To Date sejak 2026-11-17.
      const year = this.applied.year ? String(this.applied.year) : '';
      if (!div && !cab && !year) return this.groups;
      const map = new Map();
      for (const r of this.rows) {
        if (div && r.divisi !== div) continue;
        if (cab) {
          const isPusat = cab === 'HO';
          if (isPusat ? (r.cabang || '') !== '' : r.cabang !== cab) continue;
        }
        if (year && String(r.periode).slice(0, 4) !== year) continue;
        const key = `${r.divisi}||${r.periode}`;
        if (!map.has(key)) {
          map.set(key, {
            key,
            divisi: r.divisi,
            periode: r.periode,
            rows: [],
          });
        }
        map.get(key).rows.push(r);
      }
      return Array.from(map.values());
    },
    // Bulan berjalan (YYYY-MM) — bulan yang belum berjalan tidak bisa diisi
    // (aturan server save_kpi_realisasi; Admin dikecualikan).
    currentYm() {
      const n = new Date();
      return `${n.getFullYear()}-${String(n.getMonth() + 1).padStart(2, '0')}`;
    },
    // Data yang ditampilkan di modal Sumber Data: indikator + KPI Achievement
    // bulan itu (otomatis dari achievement, target, dan bobot).
    sumberInfo() {
      const s = this.sumberModal;
      if (!s) return null;
      const y = this.yearRows.find((r) => r.key === s.yKey);
      if (!y) return null;
      // Permintaan Pak 2026-11-23: bulan yang sudah lewat memakai snapshot
      // bobot/target-nya sendiri, jadi angka popup tidak ikut berubah saat bobot diedit.
      const target = this.targetOfMonth(y, s.m);
      const bobot = this.bobotOfMonth(y, s.m);
      const ach = this.achNumOf(y, s.m);
      const kpi = this.kpiAchOfPopup(y, s.m);
      const satuan = y.satuan || '';
      const num = (v, unit = '') =>
        v === null || v === undefined || v === ''
          ? '—'
          : `${Math.round(Number(v) * 100) / 100}${unit}`;
      const pct =
        ach !== null && Number(target) ? (ach / Number(target)) * 100 : null;
      return {
        indikator: y.indikator,
        divisi: y.divisi,
        cabang: y.cabang || '-',
        bulan: `${MONTH_NAMES[s.m - 1]} ${this.applied.year}`,
        target: `${fmtTargetValue(target)}${
          satuan && String(target).trim() !== '' ? ` ${satuan}` : ''
        }`,
        bobot: num(bobot, '%'),
        ach: num(ach, satuan ? ` ${satuan}` : ''),
        achPct: pct === null ? '—' : `${Math.round(pct * 100) / 100}%`,
        // Satuan % ditambahkan (permintaan Pak 2026-11-19): angka KPI Ach di popup
        // Sumber Data tampil sebagai "30%", bukan "30".
        kpi: num(kpi, '%'),
        // Sorotan "KPI Ach maksimal" dihitung dari hasil akhirnya, bukan dari
        // achievement >= target, supaya indikator lower-is-better (mis.
        // Pengendalian Piutang Overdue) tidak ikut tersorot saat angkanya besar.
        capped:
          kpi !== null && bobot !== null && bobot !== undefined
            ? Number(kpi) >= Number(bobot)
            : false,
      };
    },
    filteredRowCount() {
      return this.filteredGroups.reduce((a, g) => a + g.rows.length, 0);
    },
    // Pilihan tahun: tahun berjalan ±1 + tahun yang ada di data.
    yearOptions() {
      const now = new Date().getFullYear();
      const set = new Set([String(now - 1), String(now), String(now + 1)]);
      for (const r of this.rows) {
        if (r.periode) set.add(String(r.periode).slice(0, 4));
        if (r.tahun) set.add(String(r.tahun));
      }
      return Array.from(set)
        .sort()
        .reverse()
        .map((y) => ({id: y, label: y}));
    },
    // Opsi dropdown Year di modal +Add Indikator: rentang now-2 .. now+3 plus
    // tahun yang sudah ada di data, supaya indikator tahun depan bisa dibuat.
    yearPickOptions() {
      const now = new Date().getFullYear();
      const set = new Set();
      for (let i = -2; i <= 3; i += 1) set.add(String(now + i));
      for (const o of this.yearOptions) set.add(String(o.id));
      return Array.from(set)
        .sort()
        .reverse()
        .map((y) => ({id: y, label: y}));
    },
    // Indikator unik dari checkbox terpilih (dipakai tombol Duplicate).
    dupSetups() {
      const seen = new Set();
      const out = [];
      for (const key of this.selectedKeys) {
        const r = this.rows.find((x) => this.rowKey(x) === key);
        if (!r || seen.has(r.setup_id)) continue;
        seen.add(r.setup_id);
        out.push(r);
      }
      return out;
    },
    // Kunci kombinasi tujuan Duplicate: divisi|cabang|tahun ('' = belum lengkap).
    dupKey() {
      const d = this.dupForm.division;
      const c = this.dupForm.cabang;
      const y = this.dupForm.tahun;
      const div = d && d.code ? d.code : '';
      const cab = c && c.label ? (c.label === 'HO' ? '' : c.label) : '';
      const th = y && y.id ? String(y.id) : '';
      return div && th ? `${div}|${cab}|${th}` : '';
    },
    // Indikator terpilih yang BENAR-BENAR akan dibuat (yang sudah ada di tujuan
    // akan dilewati backend oleh anti-duplikat, jadi bobotnya tidak dihitung).
    dupEffectiveSetups() {
      const ctx = this.dupCtx;
      if (!ctx) return this.dupSetups;
      const ada = new Set(
        (ctx.indikators || []).map((n) => String(n).trim().toLowerCase()),
      );
      return this.dupSetups.filter(
        (r) => !ada.has(String(r.indikator).trim().toLowerCase()),
      );
    },
    dupAddBobot() {
      return this.dupEffectiveSetups.reduce(
        (a, r) => a + (Number(r.bobot) || 0),
        0,
      );
    },
    // Teks merah di modal Duplicate (aturan 100% per divisi+cabang+tahun).
    dupBobotError() {
      const ctx = this.dupCtx;
      if (!ctx || !this.dupKey) return '';
      if (!this.dupEffectiveSetups.length) return '';
      if (ctx.total + this.dupAddBobot <= 100) return '';
      const parts = this.dupKey.split('|');
      const cab = parts[1] ? parts[1] : 'HO / semua cabang';
      const th = parts[2] || '-';
      return (
        'Total bobot melebihi batas 100% (terpakai ' +
        `${ctx.total}% + duplikat ${this.dupAddBobot}% di ${cab} / ${th}).`
      );
    },
    dupSourceText() {
      const names = this.dupSetups.map((r) => r.indikator);
      if (!names.length) return 'Tidak ada indikator yang dipilih.';
      const tampil = names.slice(0, 3).join(', ');
      const sisa = names.length > 3 ? `, +${names.length - 3} lainnya` : '';
      return `${names.length} indikator akan diduplikat: ${tampil}${sisa}`;
    },
    // Baris tabel versi TAHUN: satu baris = satu indikator × cabang, dengan
    // 12 sel bulan (Jan..Des). Sel kosong = belum ada baris DB utk bulan itu,
    // tapi tetap bisa diisi karena save proxy melakukan upsert.
    yearRows() {
      // Satu baris = satu NAMA indikator × cabang (bukan per setup_id): setup
      // umum (semua periode) dan setup periode khusus untuk indikator yang sama
      // DIGABUNG jadi satu baris, sehingga sel Desember diisi setup khusus dan
      // bulan lainnya oleh setup umum — tidak muncul dua baris kembar.
      const map = new Map();
      for (const g of this.filteredGroups) {
        for (const r of g.rows) {
          const key = `${r.divisi}||${r.cabang || ''}||${String(
            r.indikator,
          ).toLowerCase()}`;
          let y = map.get(key);
          if (!y) {
            y = {
              key,
              divisi: r.divisi,
              cabang: r.cabang || '',
              setup_id: r.setup_id,
              indikator: r.indikator,
              satuan: r.satuan || '',
              tahun: r.tahun || null,
              ref: r,
              months: {},
            };
            map.set(key, y);
          }
          const m = Number(String(r.periode).slice(5, 7));
          if (m < 1 || m > 12) continue;
          const prev = y.months[m];
          // Utamakan baris dari setup PERIODE KHUSUS (periode tidak kosong) —
          // itulah definisi yang berlaku untuk bulan tersebut.
          if (!prev) {
            y.months[m] = r;
          }
          y.setupIds = y.setupIds || new Set();
          y.setupIds.add(r.setup_id);
        }
      }
      return Array.from(map.values());
    },
    // --- Pagination per grup divisi/cabang (tabel tahunan) ---
    groupCount() {
      return this.yearGroups.length;
    },
    // Nomor halaman yang benar-benar dipakai (dijepit ke 1..groupCount).
    currentGroupIndex() {
      const total = Math.max(1, this.groupCount);
      const n = Number(this.groupPage) || 1;
      if (n < 1) return 1;
      return n > total ? total : n;
    },
    currentGroup() {
      return this.yearGroups[this.currentGroupIndex - 1] || null;
    },
    // Grup yang dirender: satu grup (halaman aktif) atau semuanya.
    visibleGroups() {
      if (this.showAllGroups) return this.yearGroups;
      return this.currentGroup ? [this.currentGroup] : [];
    },
    // Baris indikator yang tampil di halaman aktif (dipakai "pilih semua").
    visibleYearRows() {
      return this.visibleGroups.reduce((acc, g) => acc.concat(g.rows), []);
    },
    currentGroupLabel() {
      const g = this.currentGroup;
      if (!g) return '';
      return `${this.divisiName(g.divisi)} / ${g.cabang || 'HO'}`;
    },
    groupPageLabel() {
      return `Halaman ${this.currentGroupIndex} dari ${Math.max(
        1,
        this.groupCount,
      )}`;
    },
    // Grup per DIVISI + CABANG (permintaan Pak 2026-12-08): baris KPI Ach /
    // TOTAL BOBOT dipisah per cabang, jadi ADO punya satu baris untuk HO dan
    // satu untuk Aceh — total bobot tiap cabang berdiri sendiri.
    yearGroups() {
      const map = new Map();
      for (const y of this.yearRows) {
        const cab = y.cabang || '';
        const key = `${y.divisi}||${cab}`;
        if (!map.has(key)) {
          map.set(key, {
            key: `div-${y.divisi}-${cab || 'HO'}`,
            divisi: y.divisi,
            cabang: cab,
            rows: [],
          });
        }
        map.get(key).rows.push(y);
      }
      return Array.from(map.values());
    },
    // Daftar periode yang ada datanya (unik, terbaru di atas) — satu periode
    // menjadi satu halaman tabel.
    periodeList() {
      const list = [];
      this.filteredGroups.forEach((g) => {
        if (g.periode && !list.includes(g.periode)) list.push(g.periode);
      });
      return list.sort((a, b) => String(b).localeCompare(String(a)));
    },
    // Jumlah halaman = jumlah periode.
    pages() {
      return Math.max(1, this.periodeList.length);
    },
    currentPeriode() {
      return this.periodeList[this.currentPage - 1] || null;
    },
    currentPeriodeLabel() {
      const total = this.periodeList.length;
      if (!total || !this.currentPeriode) return '';
      return `${this.formatPeriode(this.currentPeriode)} · ${
        this.currentPage
      } dari ${total}`;
    },
    // Halaman aktif = SEMUA grup (divisi × cabang) pada periode itu, utuh,
    // supaya baris TOTAL BOBOT tidak terpecah ke halaman lain.
    paginatedGroups() {
      const periode = this.currentPeriode;
      if (!periode) return [];
      return this.filteredGroups.filter((g) => g.periode === periode);
    },
    // --- "Pilih semua" di header tabel (permintaan Pak 2026-11-18) ---
    // Hanya baris yang boleh dihapus yang ikut tercentang; baris yang sudah
    // punya nilai/pengajuan tetap dilewati supaya server tidak menolak.
    // Baris yang boleh dihapus — dipakai HANYA oleh tombol Delete.
    // Sejak 2026-11-23 checkbox = "pilih indikator" (dipakai juga oleh tombol
    // Ajukan Verifikasi), jadi centang tidak lagi dibatasi baris yang bisa dihapus.
    deletableYears() {
      return this.yearRows.filter((y) => this.yearDeletable(y));
    },
    // Baris yang masih boleh dicentang (belum pernah diajukan).
    selectableYears() {
      return this.visibleYearRows.filter(
        (y) => !this.ySubmitted(y) && this.rowWritable(y),
      );
    },
    allYearsMarked() {
      const rows = this.selectableYears;
      return rows.length > 0 && rows.every((y) => this.yearMarked(y));
    },
    someYearsMarked() {
      return this.selectableYears.some((y) => this.yearMarked(y));
    },
    // Ada indikator dicentang? Dipakai untuk enable/disable tombol Ajukan.
    hasSelection() {
      return this.selectedKeys.length > 0;
    },
  },
  watch: {
    // Saat filter berubah (Search/Reset) atau data dimuat ulang, pastikan
    // halaman aktif tidak melebihi jumlah halaman baru.
    filteredGroups() {
      if (this.pages < 1) this.currentPage = 1;
      else if (this.currentPage > this.pages) this.currentPage = this.pages;
      // Filter berubah -> kembali ke halaman pertama daftar grup.
      this.groupPage = 1;
    },
    yearGroups() {
      // Jumlah grup menyusut (mis. setelah hapus) -> jepit halaman aktif.
      if (this.groupCount < 1) {
        this.groupPage = 1;
      } else if (this.groupPage > this.groupCount) {
        this.groupPage = this.groupCount;
      }
    },
    // Schedule diganti di modal Add -> daftar Periode menyempit, pilihan yang
    // tidak sah (mis. 'Semua Periode' atau bulan bukan ke-3 triwulan) diganti.
    'addForm.schedule'() {
      this.syncAddPeriode();
    },
  },
  mounted() {
    // Default "Rumus Perhitungan KPI Ach" sengaja KOSONG (permintaan Pak):
    // user harus memilih sendiri supaya tidak salah rumus.
    this.fetchData();
  },
  methods: {
    // Badge "Waiting" diklik -> buka Approval KPI langsung di tab Edit Indikator.
    openApprovalPending() {
      const base = String(this.getBaseUrl() || '').replace(/\/+$/, '');
      window.location.href = `${base}/performance/approvalKpi?tab=edit`;
    },
    getBaseUrl() {
      const base = window.appGlobal?.baseUrl || '';
      return base.replace('/index.php', '') || '';
    },
    // Nama tampilan divisi dari kode (DB tetap menyimpan kode: FNA, PM, SAD, ...).
    divisiName(code) {
      return divisiNameOf(code);
    },
    // Boleh INPUT (simpan/edit/centang) untuk divisi+cabang ini?
    // Admin/BOD (isAdmin) = semua; role lain (termasuk Admin PMS yang
    // view-all) = hanya sesuai mapping (allowedCabangs + writeDivisions).
    scopeWritable(divisi, cabang) {
      if (this.isAdmin) return true;
      const map = this.allowedCabangs || {};
      if (!Object.prototype.hasOwnProperty.call(map, divisi)) return false;
      const allowed = map[divisi];
      if (allowed === '*') return true;
      return Array.isArray(allowed) && allowed.includes(cabang || '');
    },
    rowWritable(y) {
      return y ? this.scopeWritable(y.divisi, y.cabang || '') : false;
    },
    // Kode divisi dari opsi dropdown (atau string kode langsung).
    divisiCode(opt) {
      return divisiCodeOf(opt);
    },
    // Geser halaman per divisi/cabang.
    prevGroup() {
      if (this.showAllGroups) return;
      if (this.currentGroupIndex > 1) {
        this.groupPage = this.currentGroupIndex - 1;
      }
    },
    nextGroup() {
      if (this.showAllGroups) return;
      if (this.currentGroupIndex < this.groupCount) {
        this.groupPage = this.currentGroupIndex + 1;
      }
    },
    toggleShowAll() {
      this.showAllGroups = !this.showAllGroups;
    },
    // Geser halaman per periode.
    prevPeriode() {
      if (this.currentPage > 1) this.currentPage -= 1;
    },
    nextPeriode() {
      if (this.currentPage < this.pages) this.currentPage += 1;
    },
    locked(r) {
      return !!r.submitted;
    },
    // --- Jadwal penginputan (Triwulan / Semester) ---
    // Indikator Triwulan diisi 3 bulan sekali, yaitu pada bulan ke-3 tiap
    // triwulan: Maret, Juni, September, Desember.
    // Indikator Semester diisi 6 bulan sekali: Juni dan Desember.
    // Di luar jendela itu, input Achievement & Sumber Data di-disable.
    // Admin tidak dibatasi (bisa mengisi kapan saja untuk koreksi).
    scheduleMonths(schedule) {
      const s = String(schedule || '')
        .trim()
        .toLowerCase();
      if (s === 'triwulan') return [3, 6, 9, 12];
      if (s === 'semester') return [6, 12];
      // Annual: periodenya akhir tahun (Desember). Jendela input Desember–Januari
      // (lihat rowInputWindow), karena data realisasi baru tersedia awal tahun.
      if (s === 'annual') return [12];
      return null; // Bulanan -> tidak dibatasi jadwal
    },
    monthsLabel(months) {
      return months.map((m) => MONTH_NAMES[m - 1]).join(' / ');
    },
    // `count` bulan jadwal berikutnya, mulai dari bulan berjalan (kalau bulan
    // berjalan termasuk jadwal) sampai beberapa periode ke depan.
    // Method (bukan computed) karena dipanggil dengan parameter.
    forwardPeriodeOptions(months, count) {
      const out = [];
      const now = new Date();
      let tahun = now.getFullYear();
      let bulan = now.getMonth() + 1;
      for (let i = 0; i < 60 && out.length < count; i++) {
        if (months.includes(bulan)) {
          const ym = `${tahun}-${String(bulan).padStart(2, '0')}`;
          out.push({id: ym, label: this.formatPeriode(ym)});
        }
        bulan++;
        if (bulan > 12) {
          bulan = 1;
          tahun++;
        }
      }
      return out;
    },
    // Periode yang sudah ada datanya dan bulannya termasuk jadwal (mis. baris
    // Triwulan periode Juni 2026 yang sudah pernah dibuat).
    existingPeriodeOptions(months) {
      const set = new Set();
      for (const r of this.rows) {
        const ym = String(r.periode || '');
        if (!/^\d{4}-\d{2}$/.test(ym)) continue;
        const bulan = parseInt(ym.slice(5, 7), 10);
        if (!months.includes(bulan)) continue;
        set.add(ym);
      }
      return Array.from(set)
        .sort()
        .reverse()
        .map((ym) => ({id: ym, label: this.formatPeriode(ym)}));
    },
    // Status jendela penginputan untuk satu baris: {open, reason, future}.
    rowInputWindow(r) {
      const periode = String(r.periode || '');
      const tahun = parseInt(periode.slice(0, 4), 10);
      const bulan = parseInt(periode.slice(5, 7), 10);
      if (!tahun || !bulan) {
        return {open: false, reason: `Periode "${periode}" tidak valid`};
      }
      const now = new Date();
      const rowKey = tahun * 100 + bulan;
      const curKey = now.getFullYear() * 100 + (now.getMonth() + 1);
      // Aturan umum (berlaku untuk SEMUA schedule): periode yang belum berjalan
      // belum bisa diisi — otomatis terbuka saat bulan periode itu tiba.
      // Contoh: periode Desember 2026 saat sekarang Oktober 2026 -> terkunci.
      if (rowKey > curKey) {
        return {
          open: false,
          future: true,
          reason: `Periode ${this.formatPeriode(
            periode,
          )} belum berjalan — baru bisa diisi mulai 1 ${this.monthsLabel([
            bulan,
          ])} ${tahun}`,
        };
      }
      const schedule = String(this.rowSchedule(r) || '').trim();
      const months = this.scheduleMonths(schedule);
      if (!months) return {open: true, reason: ''};
      if (!months.includes(bulan)) {
        return {
          open: false,
          reason: `Indikator ${schedule}: pengisian hanya pada ${this.monthsLabel(
            months,
          )} — periode ${this.formatPeriode(periode)} tidak dipakai`,
        };
      }
      const open = now.getFullYear() === tahun && now.getMonth() + 1 === bulan;
      const isAnnual = schedule.toLowerCase() === 'annual';
      if (isAnnual) {
        // Annual: Desember tahun periode s/d Januari tahun berikutnya.
        const nowY = now.getFullYear();
        const nowM = now.getMonth() + 1;
        const openAnnual =
          (nowY === tahun && nowM === 12) || (nowY === tahun + 1 && nowM === 1);
        return {
          open: openAnnual,
          future: false,
          reason: openAnnual
            ? ''
            : `Pengisian periode ${this.formatPeriode(
                periode,
              )} dibuka Desember ${tahun} – Januari ${tahun + 1}`,
        };
      }
      return {
        open,
        future: false,
        reason: open
          ? ''
          : `Pengisian periode ${this.formatPeriode(
              periode,
            )} dibuka pada ${this.monthsLabel([bulan])} ${tahun}`,
      };
    },
    // true = input Achievement & Sumber Data dikunci untuk baris ini.
    inputLocked(r) {
      if (this.isAdmin) return false;
      return !this.rowInputWindow(r).open;
    },
    inputLockHint(r) {
      if (this.isAdmin) return 'Admin: pengisian tidak dibatasi jadwal';
      const w = this.rowInputWindow(r);
      if (w.open) return '';
      return `${w.reason}. Admin tetap bisa mengisi.`;
    },
    // true bila indikator sudah terisi realisasi (skor jadi ada angka).
    hasScore(r) {
      return this.scoreOf(r) !== null;
    },
    // Baris yang masih menunggu keputusan approver (submitted=1, status Waiting).
    awaitingApproval(r) {
      return (
        !!r.submitted &&
        /waiting|pending/i.test(String(r.approval_status || ''))
      );
    },
    // Sudah final: disetujui approver -> tidak boleh dihapus siapa pun.
    approvalApproved(r) {
      return !!r.submitted && /approved/i.test(String(r.approval_status || ''));
    },
    // Checkbox hapus:
    // - ada pengajuan edit definisi -> terkunci
    // - DISETUJUI -> terkunci (data penilaian final)
    // - Pending/Rejected -> boleh dihapus ADMIN (pengajuan dibatalkan, nilai ikut
    //   dihapus permanen); user biasa tidak boleh
    // - belum diajukan -> admin boleh; user hanya bila belum ada nilai
    isRowDeletable(r) {
      if (!this.scopeWritable(r.divisi, r.cabang || '')) return false;
      if (this.setupHasPendingEdit(r.setup_id)) return false;
      if (this.approvalApproved(r)) return false;
      if (this.locked(r)) return this.isAdmin && this.awaitingApproval(r);
      return this.isAdmin || !this.hasScore(r);
    },
    pendingEdit(r) {
      // Indikator sedang menunggu persetujuan edit definisi -> tidak bisa diedit.
      return !!r.edit_pending;
    },
    editApproved(r) {
      // Indikator pernah punya pengajuan edit yang sudah disetujui.
      return !!r.edit_approved;
    },
    setupHasPendingEdit(setupId) {
      return (
        this.rows.filter((x) => x.setup_id === setupId && x.edit_pending)
          .length > 0
      );
    },
    setupLocked(setupId) {
      // Indikator (setup) terkunci jika ada periode yang sudah diajukan/menunggu
      return (
        this.rows.filter((x) => x.setup_id === setupId && !!x.submitted)
          .length > 0
      );
    },
    // --- Draft edit definisi yg belum diajukan ke approval (2026-10) ---
    getDraft(setupId) {
      return this.pendingEdits.find((d) => d.setup_id === setupId);
    },
    draftOf(r) {
      return this.getDraft(r.setup_id);
    },
    setupHasDraft(setupId) {
      return !!this.getDraft(setupId);
    },
    // Nilai yang DITAMPILKAN di baris: timpa dengan draft edit bila ada,
    // selain itu nilai asli dari server.
    rowBobot(r) {
      const d = this.draftOf(r);
      return d ? d.bobot : r.bobot;
    },
    rowTarget(r) {
      const d = this.draftOf(r);
      return d ? d.target : r.target;
    },
    rowSchedule(r) {
      const d = this.draftOf(r);
      return d ? d.schedule : r.schedule;
    },

    // ===== Tabel per TAHUN (permintaan Pak, 2026-11-17) =====
    // Satu baris = satu indikator × cabang, dengan 12 sel bulan.
    skorClassOf(score) {
      const map = {
        'status-blue': 'orangehrm-skor-blue',
        'status-green': 'orangehrm-skor-green',
        'status-yellow': 'orangehrm-skor-yellow',
        'status-red': 'orangehrm-skor-red',
        'status-grey': 'orangehrm-skor-grey',
      };
      return map[statusColor(score)] || 'orangehrm-skor-grey';
    },
    cellOf(y, m) {
      return y.months[m] || null;
    },
    // Angka achievement sebuah sel (null kalau kosong / bukan angka).
    // Nilai Achievement selalu tampil 2 desimal (7.40) agar konsisten saat
    // diisi maupun setelah dimuat dari server.
    fmtAch(v) {
      if (v === null || v === undefined || String(v).trim() === '') return '';
      const n = Number(String(v).replace(',', '.'));
      if (Number.isNaN(n)) return String(v);
      // 2 desimal HANYA kalau tidak menghilangkan presisi. Angka kecil (mis.
      // Stock Opname 0.002 dengan target 0.025) harus tetap 0.002 — kalau
      // dipaksa 0.00 nilainya hilang dan skornya jadi salah.
      const r2 = Math.round(n * 100) / 100;
      return Math.abs(n - r2) < 1e-9 ? r2.toFixed(2) : String(n);
    },
    // Hanya izinkan angka + satu titik desimal, maksimal 6 desimal. Tanda minus
    // di depan dipertahankan (permintaan Pak 2026-12-07: Bad Stock Ratio FNA
    // April bisa negatif, mis. -0.08).
    onAchInput(y, m, ev) {
      let v = String(ev.target.value)
        .replace(/[\u2212\u2013]/g, '-')
        .replace(',', '.');
      v = v.replace(/[^0-9.-]/g, '');
      const neg = v.startsWith('-');
      v = v.replace(/-/g, '');
      if (neg) v = '-' + v;
      const parts = v.split('.');
      if (parts.length > 2) v = `${parts[0]}.${parts.slice(1).join('')}`;
      if (v.includes('.')) {
        const [a, b] = v.split('.');
        // Maksimal 6 desimal: cukup untuk angka kecil (0.002) tanpa memotong
        // presisi seperti kalau dipaksa 2 desimal.
        v = `${a}.${b.slice(0, 6)}`;
      }
      if (ev.target.value !== v) ev.target.value = v;
      y.months[m].realisasi = v;
    },
    // Saat keluar dari sel, rapikan menjadi 2 desimal (7.4 -> 7.40).
    onAchBlur(y, m, ev) {
      const raw = String(ev.target.value).replace(',', '.').trim();
      let out = '';
      if (raw !== '' && !Number.isNaN(Number(raw))) {
        const n = Number(raw);
        const r2 = Math.round(n * 100) / 100;
        // Lihat fmtAch(): 2 desimal hanya bila presisinya utuh, supaya angka
        // kecil seperti 0.002 tidak berubah menjadi 0.00.
        out = Math.abs(n - r2) < 1e-9 ? r2.toFixed(2) : String(n);
      }
      y.months[m].realisasi = out;
      ev.target.value = out;
    },
    achNumOf(y, m) {
      const c = this.cellOf(y, m);
      if (!c) return null;
      const v = String(c.realisasi ?? '').replace(',', '.');
      if (v === '') return null;
      const n = Number(v);
      return Number.isNaN(n) ? null : n;
    },
    // KPI Achievement sebuah sel bulan:
    //   achievement >= target  -> bobot penuh (nilai maksimal)
    //   achievement <  target  -> (achievement / target) x bobot
    // Dipakai di modal Sumber Data. Indikator lain bisa memakai rumus berbeda
    // (rumus per indikator), jadi perhitungan dipusatkan di sini.
    // Aturan khusus per indikator di popup Sumber Data (sekaligus dipakai kolom
    // AVG KPI Ach & baris TOTAL supaya angkanya konsisten):
    // 1) Pengendalian Piutang Overdue (2026-11-19):
    //      achievement <= 2 -> bobot penuh; > 2 -> (target / achievement) x bobot
    // 2) Stock Opname divisi Logistic & Distribution (2026-11-25):
    //      indikator lower-is-better, target 0.025, bobot 40.
    //      realisasi <= target -> KPI Ach = bobot penuh (40)
    //      realisasi >  target -> KPI Ach = (target / realisasi) x bobot
    //    Sengaja dibatasi divisi LND; indikator bernama sama di divisi lain
    //    (mis. FNA, target 80) tetap memakai rumus umum kpiAchOf().
    // Rumus "makin kecil makin bagus" dengan cap bobot (permintaan Pak 2026-12-04):
    //   realisasi <= target -> bobot penuh
    //   realisasi >  target -> (target / realisasi) × bobot
    // Aktif bila rumus indikator memakai label '(Target/Realisasi) × Bobot (cap
    // bobot)' ATAU (sementara, sebelum datanya diubah) divisi After Sales pada
    // indikator Pengendalian Biaya.
    isLowerCapped(indikator, rumus, divisi, lower) {
      // Flag lower_better dari DB (kolom ohrm_kpi_setup.lower_better) adalah
      // sumber utama (perbaikan 2026-12-12). Setup PER BULAN hasil edit Target/
      // Bobot (mis. Bad Stock Ratio FNA 2026-10) menyimpan rumus netral
      // "(Realisasi ÷ Target) × 100%" padahal lower_better = 1 — dulu indikator
      // itu dihitung "semakin besar" sehingga realisasi -0.29 menghasilkan
      // KPI Ach -2.17% (harusnya bobot penuh 15%).
      if (lower === true || lower === 1 || String(lower) === '1') return true;
      if (/semakin kecil|cap bobot/i.test(String(rumus || ''))) return true;
      const div = String(divisi || '').toUpperCase();
      return (
        /pengendalian biaya/i.test(String(indikator || '')) &&
        /after\s*sales/i.test(div)
      );
    },
    kpiAchOfPopup(y, m) {
      const nama = String(y.indikator || '');
      const divisi = String(y.divisi || '').toUpperCase();
      const sel = (y.months && y.months[m]) || null;
      const rumus = (sel && sel.rumus) || y.rumus || (y.ref && y.ref.rumus);
      // lower diambil dari sel bulan itu (setup per-bulan) atau baris indikator.
      const lower = sel ? !!sel.lower : !!(y.ref && y.ref.lower);
      const stokOpnameLnd =
        /stock opname/i.test(nama) &&
        (divisi === 'LND' || /logistic/i.test(divisi));
      const piutangOverdue = /pengendalian piutang overdue/i.test(nama);
      const lowerCapped = this.isLowerCapped(nama, rumus, divisi, lower);
      if (!stokOpnameLnd && !piutangOverdue && !lowerCapped) {
        return this.kpiAchOf(y, m);
      }
      const ach = this.achNumOf(y, m);
      const target = Number(this.targetOfMonth(y, m));
      const bobot = this.bobotOfMonth(y, m);
      if (ach === null || !target || bobot === null || bobot === undefined) {
        return null;
      }
      if (lowerCapped) {
        if (ach <= target) return Number(bobot);
        return Math.min(Number(bobot), (target / ach) * Number(bobot));
      }
      if (stokOpnameLnd) {
        if (ach <= target) return Number(bobot);
        return Math.min(Number(bobot), (target / ach) * Number(bobot));
      }
      if (ach <= 2) return Number(bobot);
      return Math.min(Number(bobot), (target / ach) * Number(bobot));
    },
    kpiAchOf(y, m) {
      const ach = this.achNumOf(y, m);
      const target = Number(this.targetOfMonth(y, m));
      const bobot = this.bobotOfMonth(y, m);
      if (ach === null || !target || bobot === null || bobot === undefined) {
        return null;
      }
      if (ach >= target) return Number(bobot);
      return (ach / target) * Number(bobot);
    },
    // Sejak 2026-11-24 draft edit TIDAK dipakai untuk tampilan: angka
    // target/bobot/total baru berubah setelah pengajuan di-approve admin.
    yBobot(y) {
      return y.ref.bobot;
    },
    // Angka Target di tabel & form: pakai fmtTargetValue supaya "0.20" tidak
    // tampil "0.2" (permintaan Pak 2026-12-07).
    fmtTarget(v) {
      return fmtTargetValue(v);
    },
    yTarget(y) {
      return y.ref.target;
    },
    // Bobot & target yang BERLAKU untuk bulan m (permintaan Pak 2026-11-23).
    // Server mengirim `bobot_fix`/`target_fix` untuk bulan yang sudah dikunci
    // (periode < bulan berjalan saat definisi diubah). Kalau terisi, pakai nilai
    // itu -> bulan lalu TIDAK berubah walau bobot/target diedit.
    // Bulan berjalan / belum punya snapshot -> pakai definisi terkini (termasuk
    // draft edit yang belum diajukan), itulah yang membuat bulan ini ikut berubah.
    // True kalau bulan m sudah lewat (sebelum bulan berjalan).
    monthIsPast(y, m) {
      const c = y.months[m];
      const ym =
        c && c.periode
          ? String(c.periode)
          : `${this.applied.year}-${String(m).padStart(2, '0')}`;
      return ym < this.currentYm;
    },
    bobotOfMonth(y, m) {
      const c = y.months[m];
      if (c && c.bobot_fix !== null && c.bobot_fix !== undefined) {
        return Number(c.bobot_fix);
      }
      // Bulan yang sudah lewat SELALU memakai definisi tersimpan di server,
      // bukan draft edit yang sedang dibuka -> pratinjau edit bobot tidak lagi
      // menggeser angka bulan lalu (permintaan Pak 2026-11-23).
      if (this.monthIsPast(y, m)) {
        return Number(y.ref.bobot);
      }
      return this.yBobot(y);
    },
    targetOfMonth(y, m) {
      const c = y.months[m];
      if (c && c.target_fix !== null && c.target_fix !== undefined) {
        return Number(c.target_fix);
      }
      if (this.monthIsPast(y, m)) {
        return Number(y.ref.target);
      }
      return this.yTarget(y);
    },
    ySchedule(y) {
      // Sama: jadwal baru berlaku setelah pengajuan edit disetujui.
      return y.ref.schedule;
    },
    // Bulan yang boleh diisi sesuai Schedule (null = semua bulan).
    yScheduleMonths(y) {
      return this.scheduleMonths(this.ySchedule(y));
    },
    // Sel terkunci bila: belum ada baris data, bulan itu sudah diajukan, atau
    // bulannya di luar jadwal indikator (Triwulan/Semester/Annual).
    cellLocked(y, m) {
      const c = this.cellOf(y, m);
      if (!c) return true;
      // View-all role (Admin PMS): baris divisi lain hanya bisa dilihat.
      if (!this.rowWritable(y)) return true;
      if (c.submitted) return true;
      const months = this.yScheduleMonths(y);
      if (months && !months.includes(m)) return true;
      // Bulan yang belum berjalan dikunci (kecuali Admin) — server menolak
      // menyimpan periode yang belum berjalan.
      if (!this.isAdmin && String(c.periode) > this.currentYm) return true;
      return false;
    },
    cellLockHint(y, m) {
      const c = this.cellOf(y, m);
      if (!c) return 'Bulan ini belum punya baris data';
      if (!this.rowWritable(y)) {
        return 'Hanya bisa input untuk divisi yang menjadi wewenang Anda.';
      }
      if (c.submitted) return 'Bulan ini sudah diajukan untuk approval';
      const months = this.yScheduleMonths(y);
      if (months && !months.includes(m)) {
        return `Jadwal ${this.ySchedule(
          y,
        )} hanya diisi bulan ${this.monthsLabel(months)}`;
      }
      if (!this.isAdmin && String(c.periode) > this.currentYm) {
        return 'Bulan belum berjalan — belum bisa diisi';
      }
      return 'Achievement bulan ini';
    },
    // Skor satu sel = persen 0-100 (bobot TIDAK dikali) — sama dengan aturan
    // kolom Skor sebelumnya.
    cellScore(c) {
      if (
        !c ||
        c.realisasi === null ||
        c.realisasi === undefined ||
        c.realisasi === ''
      ) {
        return null;
      }
      // Snapshot target bulan itu (kalau ada) supaya persen achievement bulan
      // lalu tidak bergeser saat target definisi diubah (permintaan Pak 2026-11-23).
      const target =
        Number(
          c.target_fix !== null && c.target_fix !== undefined
            ? c.target_fix
            : c.target,
        ) || 0;
      const real = Number(c.realisasi) || 0;
      if (!target) return null;
      // Arah "semakin kecil lebih baik": flag lower_better ATAU teks rumus
      // (perbaikan 2026-12-12) — setup lama bisa flag=0 padahal rumusnya
      // "(Target/Achievement) x Bobot (Semakin kecil angkanya Semakin baik)".
      const lower =
        !!c.lower || /semakin kecil|cap bobot/i.test(String(c.rumus || ''));
      if (lower) {
        // Realisasi <= 0 sudah lebih baik dari target apa pun -> 100%.
        // Dulu (target / realisasi) menghasilkan minus raksasa, mis. Bad Stock
        // Ratio -0.08 -> -2500%.
        return real <= 0 ? 100 : Math.min(100, (target / real) * 100);
      }
      return Math.min(100, (real / target) * 100);
    },
    // Average (aturan Pak, 2026-11-17):
    //   Average = (jumlah KPI Ach pada bulan jadwal) / jumlah bulan jadwal
    //   - Bulanan  -> 12 bulan, dibagi 12
    //   - Triwulan -> Mar/Jun/Sep/Des, dibagi 4
    //   - Semester -> Jun/Des, dibagi 2
    //   - Annual   -> Des, dibagi 1
    // KPI Ach tiap bulan sudah berbobot (lihat kpiAchOf), jadi kalau semua
    // target tercapai nilainya 100 (sesuai total bobot divisi).
    yScore(y) {
      const months = this.yScheduleMonths(y);
      const divisor = months && months.length ? months.length : 12;
      let sum = 0;
      let filled = false;
      for (let m = 1; m <= 12; m += 1) {
        if (months && !months.includes(m)) continue;
        // Sejak 2026-11-19 kolom AVG KPI Ach ikut memakai rumus popup
        // (kpiAchOfPopup) agar angkanya sama dengan angka KPI Ach yang dilihat
        // user di ikon klip - termasuk aturan khusus Pengendalian Piutang
        // Overdue: <=2 bobot penuh, >2 (target/achievement) x bobot.
        const k = this.kpiAchOfPopup(y, m);
        if (k === null) continue;
        sum += k;
        filled = true;
      }
      if (!filled) return null;
      return sum / divisor;
    },
    yScoreDisplay(y) {
      const s = this.yScore(y);
      // Dua angka di belakang koma (permintaan Pak 2026-11-19), mis. 41.67%.
      return s === null ? '—' : `${s.toFixed(2)}%`;
    },
    // AVG Ach (permintaan Pak 2026-11-20, revisi rumus 2026-11-20):
    //   Ach bulan = (Achievement ÷ Target) × 100, dibatasi maksimal 100.
    //   AVG Ach   = rata-rata Ach selama setahun HANYA dari bulan yang terisi —
    //               bulan jadwal yang belum diisi TIDAK ikut jadi pembagi
    //               (dulu dibagi jumlah bulan jadwal sehingga angka tampak kecil,
    //               mis. LND 16.48% padahal bulan yang ada nilainya ~99%).
    // Indikator ber-rumus (Target/Achievement) tetap ikut aturannya lewat
    // cellScore(), sama seperti skor bulanan. Warna: >=100 biru, >=90 hijau,
    // >=80 kuning, <80 merah (skorClassOf).
    yAvgAch(y) {
      const months = this.yScheduleMonths(y);
      let sum = 0;
      let count = 0;
      for (let m = 1; m <= 12; m += 1) {
        if (months && !months.includes(m)) continue;
        const s = this.cellScore(this.cellOf(y, m));
        if (s === null) continue;
        sum += s;
        count += 1;
      }
      if (!count) return null;
      return sum / count;
    },
    yAvgAchDisplay(y) {
      const s = this.yAvgAch(y);
      return s === null ? '—' : `${s.toFixed(2)}%`;
    },
    yAvgAchClass(y) {
      return this.skorClassOf(this.yAvgAch(y));
    },
    // Baris TOTAL (permintaan Pak 2026-11-20, revisi ke-3):
    //   tiap indikator -> AVG Ach (achievement per bulan ÷ target × 100, maks 100)
    //   TOTAL = jumlah AVG Ach indikator grup ÷ jumlah indikator yang SUDAH ADA
    //   NILAI-nya. Indikator kosong tidak ikut jadi pembagi (kontribusi 0 hanya
    //   kalau memang belum ada nilai). Grup = kombinasi divisi + cabang.
    yGroupAvgAch(g) {
      let sum = 0;
      let count = 0;
      for (const y of g.rows) {
        const v = this.yAvgAch(y);
        if (v === null) continue;
        sum += v;
        count += 1;
      }
      // Tidak ada satu pun indikator yang terisi -> '—' (bukan 0.00%).
      if (!count) return null;
      return sum / count;
    },
    yGroupAvgAchDisplay(g) {
      const s = this.yGroupAvgAch(g);
      return s === null ? '—' : `${s.toFixed(2)}%`;
    },
    yGroupAvgAchClass(g) {
      return this.skorClassOf(this.yGroupAvgAch(g));
    },
    yStatusLabel(y) {
      return statusText(this.yScore(y));
    },
    yBadge(y) {
      return `orangehrm-status ${statusColor(this.yScore(y))}`;
    },
    yScoreColorClass(y) {
      return this.skorClassOf(this.yScore(y));
    },
    // Total bobot & skor per divisi (baris TOTAL BOBOT).
    yGroupBobot(g) {
      return g.rows.reduce((a, y) => a + (Number(this.yBobot(y)) || 0), 0);
    },
    // Total divisi = jumlah Average tiap indikator (bobot tiap indikator sudah
    // masuk ke KPI Ach, jadi total maksimalnya = total bobot divisi).
    yGroupScore(g) {
      let sum = 0;
      let filled = false;
      for (const y of g.rows) {
        const s = this.yScore(y);
        if (s === null) continue;
        sum += s;
        filled = true;
      }
      return filled ? sum : null;
    },
    // Baris KPI Ach kolom bulan (permintaan Pak 2026-12-05): angkanya adalah
    // JUMLAH KPI Ach tiap indikator bulan itu, memakai rumus yang sama dengan
    // ikon klip (kpiAchOfPopup — termasuk aturan "Semakin kecil" & aturan khusus
    // Piutang Overdue / Stock Opname LND).
    // KPI Ach satu indikator sudah dalam satuan poin bobot, jadi total satu
    // bulan maksimal = total bobot divisi (bukan 100% per indikator).
    // Indikator yang belum diisi bulan itu dihitung 0 (tidak menambah poin).
    // Bulan tanpa nilai sama sekali → '—'.
    yGroupMonthScore(g, m) {
      let sum = 0;
      let filled = false;
      for (const y of g.rows) {
        const k = this.kpiAchOfPopup(y, m);
        if (k === null) continue;
        sum += k;
        filled = true;
      }
      return filled ? sum : null;
    },
    // Bulan tanpa nilai -> KOSONG (permintaan Pak 2026-12-14, dulu '—').
    yGroupMonthDisplay(g, m) {
      const s = this.yGroupMonthScore(g, m);
      return s === null ? '' : `${s.toFixed(2)}%`;
    },
    yGroupScoreDisplay(g) {
      const s = this.yGroupScore(g);
      return s === null ? '—' : `${s.toFixed(2)}%`;
    },
    yGroupStatus(g) {
      const s = this.yGroupScore(g);
      return s === null ? 'Belum diisi' : statusText(s);
    },
    yGroupBadge(g) {
      return `orangehrm-status ${statusColor(this.yGroupScore(g))}`;
    },
    yGroupScoreClass(g) {
      return this.skorClassOf(this.yGroupScore(g));
    },
    // Ada nilai Achievement di salah satu bulan? (untuk ikon History)
    yearHasValue(y) {
      for (let m = 1; m <= 12; m += 1) {
        if (this.cellScore(this.cellOf(y, m)) !== null) return true;
      }
      return false;
    },
    openHistoryYear(y) {
      for (let m = 1; m <= 12; m += 1) {
        const c = this.cellOf(y, m);
        if (this.cellScore(c) !== null) {
          this.openHistory(c);
          return;
        }
      }
    },
    // --- Hapus indikator (semua bulan pada tahun yang tampil) ---
    yearRowKeys(y) {
      const keys = [];
      for (let m = 1; m <= 12; m += 1) {
        const c = this.cellOf(y, m);
        if (c) keys.push(this.rowKey(c));
      }
      return keys;
    },
    yearMarked(y) {
      return this.yearRowKeys(y).some((k) => this.selectedKeys.includes(k));
    },
    yearDeletable(y) {
      return this.yearRowKeys(y).some((k) => {
        const c = this.rows.find((r) => this.rowKey(r) === k);
        return c ? this.isRowDeletable(c) : false;
      });
    },
    // Centang / lepas SEMUA indikator sekaligus dari checkbox di header tabel.
    toggleDeleteAll() {
      if (this.allYearsMarked) {
        this.selectedKeys = [];
        return;
      }
      const all = [];
      this.selectableYears.forEach((y) => all.push(...this.yearRowKeys(y)));
      this.selectedKeys = Array.from(new Set(all));
    },
    // Indikator yang sudah diajukan (ada minimal satu bulan submitted=1):
    // ceklisnya dihilangkan supaya tidak bisa diajukan dua kali.
    // Baris yang ditolak (submitted direset 0) tetap bisa diajukan ulang.
    ySubmitted(y) {
      for (let m = 1; m <= 12; m += 1) {
        const c = this.cellOf(y, m);
        if (c && c.submitted) return true;
      }
      return false;
    },
    toggleDeleteYear(y) {
      if (this.ySubmitted(y) || !this.rowWritable(y)) return;
      const keys = this.yearRowKeys(y);
      if (this.yearMarked(y)) {
        this.selectedKeys = this.selectedKeys.filter((k) => !keys.includes(k));
        return;
      }
      this.selectedKeys = Array.from(new Set([...this.selectedKeys, ...keys]));
    },
    // Baris ini termasuk yang dicentang?
    rowSelectedNow(r) {
      return this.selectedKeys.includes(this.rowKey(r));
    },
    // Indikator (setup_id) yang dicentang. Dipakai untuk menyaring draft
    // perubahan target/bobot yang ikut diajukan — draft indikator yang tidak
    // dicentang TIDAK dikirim.
    selectedSetupIds() {
      const ids = new Set();
      this.rows.forEach((r) => {
        if (this.rowSelectedNow(r)) ids.add(Number(r.setup_id));
      });
      return ids;
    },
    // --- Sumber Data per sel bulan (modal kecil) ---
    openSumber(y, m) {
      const c = this.cellOf(y, m);
      if (!c) return;
      this.sumberModal = {
        key: this.rowKey(c),
        yKey: y.key,
        m,
        label: `${y.indikator} — ${MONTH_NAMES[m - 1]} ${this.applied.year}`,
        sumber_data: c.sumber_data || '',
        locked: this.cellLocked(y, m),
      };
    },
    closeSumber() {
      this.sumberModal = null;
    },
    // Simpan link Sumber Data: langsung dikirim ke server (draft) untuk baris
    // bulan itu saja, lalu tampilkan pesan berhasil.
    async saveSumber() {
      if (!this.sumberModal) return;
      const s = this.sumberModal;
      if (s.locked) {
        this.sumberModal = null;
        return;
      }
      const r = this.rows.find((x) => this.rowKey(x) === s.key);
      const link = String(s.sumber_data || '').trim();
      if (!r) {
        this.sumberModal = null;
        return;
      }
      if (link === '') {
        this.$toast.error({
          title: 'Link Sumber Data kosong',
          message: 'Isi link terlebih dahulu, lalu klik Simpan.',
        });
        return;
      }
      this.sumberSaving = true;
      try {
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/save_kpi_realisasi.php`,
          {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
              emp: this.empNumber,
              submit: false,
              rows: [
                {
                  setup_id: r.setup_id,
                  divisi: r.divisi,
                  cabang: r.cabang || '',
                  periode: r.periode,
                  realisasi: r.realisasi,
                  sumber_data: link,
                },
              ],
            }),
          },
        );
        const json = await res.json();
        if (json.status === 'success' && Number(json.saved) > 0) {
          r.sumber_data = link;
          this.sumberModal = null;
          await Swal.fire({
            icon: 'success',
            title: 'Berhasil Disimpan',
            html:
              'Link Sumber Data berhasil disimpan.' +
              `<br><span style="font-size:12px;color:#6b7280">${this.escapeHtml(
                link,
              )}</span>`,
            confirmButtonText: 'OK',
          });
        } else {
          // Server menolak (mis. bulan di luar jadwal) — simpan sementara di
          // tabel supaya tidak hilang, tapi beri tahu Pak bahwa belum masuk DB.
          r.sumber_data = link;
          this.sumberModal = null;
          this.$toast.warning({
            title: 'Belum tersimpan ke server',
            message:
              json.message ||
              'Link disimpan di tabel. Klik Simpan di bawah tabel untuk mencoba lagi.',
          });
        }
      } catch (e) {
        this.$toast.error({
          title: 'Gagal menyimpan',
          message: e.message,
        });
      } finally {
        this.sumberSaving = false;
      }
    },
    escapeHtml(v) {
      return String(v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    },
    scoreOf(r) {
      if (
        r.realisasi === null ||
        r.realisasi === undefined ||
        r.realisasi === ''
      ) {
        return null;
      }
      const lower = !!r.lower;
      const s = lower
        ? (r.target / (r.realisasi || 1)) * 100
        : ((r.realisasi || 0) / r.target) * 100;
      return Math.min(100, s);
    },
    displayScore(r) {
      const s = this.scoreOf(r);
      return s === null ? '—' : s.toFixed(1) + '%';
    },
    badgeClass(r) {
      return `orangehrm-status ${statusColor(this.scoreOf(r))}`;
    },
    scoreColorClass(r) {
      const map = {
        'status-blue': 'orangehrm-skor-blue',
        'status-green': 'orangehrm-skor-green',
        'status-yellow': 'orangehrm-skor-yellow',
        'status-red': 'orangehrm-skor-red',
        'status-grey': 'orangehrm-skor-grey',
      };
      return map[statusColor(this.scoreOf(r))] || 'orangehrm-skor-grey';
    },
    groupScoreColorClass(g) {
      const map = {
        'status-blue': 'orangehrm-skor-blue',
        'status-green': 'orangehrm-skor-green',
        'status-yellow': 'orangehrm-skor-yellow',
        'status-red': 'orangehrm-skor-red',
        'status-grey': 'orangehrm-skor-grey',
      };
      return map[statusColor(this.groupSkor(g))] || 'orangehrm-skor-grey';
    },
    statusLabel(r) {
      return statusText(this.scoreOf(r));
    },
    // Ada draft perubahan target/bobot (tersimpan lokal, belum diajukan)?
    hasDraftEdit(y) {
      if (!this.pendingEdits || !this.pendingEdits.length) return false;
      const ids = new Set();
      if (y.ref && y.ref.setup_id) ids.add(Number(y.ref.setup_id));
      for (let m = 1; m <= 12; m += 1) {
        const c = this.cellOf(y, m);
        if (c && c.setup_id) ids.add(Number(c.setup_id));
      }
      return this.pendingEdits.some((d) => ids.has(Number(d.setup_id)));
    },
    // Ringkasan status approval Achievement satu indikator pada tahun aktif,
    // dipakai badge di kolom Aksi: {Approved: [bulan...], Rejected: [...], Pending: [...]}.
    // Nilai status di DB: 'Waiting' | 'Approved' | 'Rejected' (2026-12-16,
    // 'Pending' -> 'Waiting').
    yApprovalMonths(y) {
      const map = {Approved: [], Rejected: [], Waiting: []};
      for (let m = 1; m <= 12; m += 1) {
        const c = this.cellOf(y, m);
        const s = c ? c.approval_status : null;
        if (s && map[s]) map[s].push(m);
      }
      return map;
    },
    // Prioritas label: ada yang Rejected > masih Waiting > semua Approved.
    // Diberi awalan "Verifikasi:" supaya tidak tertukar dengan pengajuan
    // target/bobot (permintaan Pak 2026-12-10).
    yApprovalLabel(y) {
      const a = this.yApprovalMonths(y);
      if (a.Rejected.length) return 'Verifikasi: Rejected';
      if (a.Waiting.length) return 'Verifikasi: Waiting';
      if (a.Approved.length) return 'Verifikasi: Approved';
      return '';
    },
    yApprovalClass(y) {
      const l = this.yApprovalLabel(y);
      if (l.indexOf('Rejected') !== -1) return 'status-red';
      if (l.indexOf('Waiting') !== -1) return 'status-yellow';
      if (l.indexOf('Approved') !== -1) return 'status-green';
      return '';
    },
    // Tooltip: rincian bulan per status (biar tahu bulan mana yang sudah approve).
    yApprovalTitle(y) {
      const a = this.yApprovalMonths(y);
      const nm = (ms) => ms.map((m) => this.monthShort[m - 1]).join(', ');
      const parts = [];
      if (a.Approved.length) parts.push(`Approved: ${nm(a.Approved)}`);
      if (a.Waiting.length) parts.push(`Waiting: ${nm(a.Waiting)}`);
      if (a.Rejected.length) parts.push(`Rejected: ${nm(a.Rejected)}`);
      // Jelas bahwa ini status VERIFIKASI ACHIEVEMENT, bukan target/bobot.
      return parts.length
        ? `Verifikasi Achievement — ${parts.join(' • ')}`
        : '';
    },
    approvalBadgeClass(r) {
      // Badge status approval per baris: Waiting(kuning)/Approved(hijau)/
      // Rejected(merah). Belum diajukan (null/'') = abu-abu.
      const s = r.approval_status;
      if (s === 'Approved') return 'orangehrm-status status-green';
      if (s === 'Rejected') return 'orangehrm-status status-red';
      if (s === 'Waiting') return 'orangehrm-status status-yellow';
      return 'orangehrm-status status-grey';
    },
    approvalLabel(r) {
      const s = r.approval_status;
      if (s === 'Approved') return 'Approved';
      if (s === 'Rejected') return 'Rejected';
      if (s === 'Waiting') return 'Waiting';
      return 'Belum diajukan';
    },
    formatPeriode(ym) {
      // "2026-09" -> "September 2026"
      if (!ym || typeof ym !== 'string') return ym || '';
      const parts = ym.split('-');
      if (parts.length !== 2) return ym;
      const m = parseInt(parts[1], 10);
      const namaBulan = MONTH_NAMES[m - 1];
      return namaBulan ? `${namaBulan} ${parts[0]}` : ym;
    },
    groupBobot(g) {
      return g.rows.reduce((a, r) => a + (r.bobot || 0), 0);
    },
    groupSkor(g) {
      let wsum = 0;
      let w = 0;
      for (const r of g.rows) {
        const s = this.scoreOf(r);
        if (s === null) continue;
        wsum += (r.bobot || 0) * s;
        w += r.bobot || 0;
      }
      return w > 0 ? wsum / w : null;
    },
    groupSkorDisplay(g) {
      const s = this.groupSkor(g);
      return s === null ? '—' : s.toFixed(1) + '%';
    },
    groupStatus(g) {
      const s = this.groupSkor(g);
      return s === null ? 'Belum diisi' : statusText(s);
    },
    groupBadge(g) {
      const s = this.groupSkor(g);
      return `orangehrm-status ${statusColor(s)}`;
    },
    // --- Export Excel (.xlsx asli, zero-dep) ----------------------------
    // Diexport = SEMUA grup hasil filter (bukan hanya halaman pagination
    // aktif), bentuknya mirror tabel: baris indikator + baris TOTAL BOBOT.
    // File .xlsx — angka tetap angka, header berwarna, baris TOTAL di-bold,
    // freeze pane + AutoFilter aktif (permintaan Pak 2026-12-14: .xlsx).
    exportExcel() {
      const groups = this.yearGroups;
      if (!groups.length) return;
      const teks = (v) => ({
        v: v === null || v === undefined ? '' : String(v),
        s: XLSX_STYLE.CELL,
      });
      const kepala = (v) => ({
        v: v === null || v === undefined ? '' : v,
        s: XLSX_STYLE.HEADER,
      });
      const angka = (v, s = XLSX_STYLE.NUM) => ({
        v: v === null || v === undefined || v === '' ? '' : Number(v),
        s,
      });
      const matrix = [EXPORT_COLUMNS.map((c) => kepala(c.title))];
      const monthCells = (y) =>
        Array.from({length: 12}, (_, i) => {
          const c = this.cellOf(y, i + 1);
          if (!c) return '';
          if (c.realisasi === null || c.realisasi === undefined) return '';
          const raw = String(c.realisasi).trim();
          if (raw === '') return '';
          const n = Number(raw.replace(',', '.'));
          return Number.isNaN(n) ? raw : n;
        });
      for (const g of groups) {
        for (const y of g.rows) {
          const skor = this.yScore(y);
          matrix.push([
            teks(y.indikator),
            teks(this.divisiName(y.divisi)),
            teks(y.cabang || 'HO'),
            angka(this.yTarget(y)),
            teks(y.satuan || ''),
            angka(this.yBobot(y)),
            angka(this.applied.year),
            teks(this.ySchedule(y) || ''),
            ...monthCells(y).map((v) => (v === '' ? teks('') : angka(v))),
            // Urutan = tabel di layar: AVG Ach dulu, lalu AVG KPI Ach.
            angka(
              this.yAvgAch(y) === null
                ? ''
                : Math.round(this.yAvgAch(y) * 100) / 100,
              XLSX_STYLE.PCT,
            ),
            angka(
              skor === null ? '' : Math.round(skor * 100) / 100,
              XLSX_STYLE.PCT,
            ),
          ]);
        }
        const gskor = this.yGroupScore(g);
        const totalTeks = (v) => ({v, s: XLSX_STYLE.TOTAL_LABEL});
        matrix.push([
          totalTeks('TOTAL'),
          totalTeks(this.divisiName(g.divisi)),
          totalTeks(g.cabang || 'HO'),
          totalTeks(''),
          totalTeks(''),
          angka(
            Math.round(this.yGroupBobot(g) * 100) / 100,
            XLSX_STYLE.TOTAL_NUM,
          ),
          angka(this.applied.year, XLSX_STYLE.TOTAL_NUM),
          totalTeks(''),
          ...Array.from({length: 12}, (_, i) => {
            const gv = this.yGroupMonthScore(g, i + 1);
            return angka(
              gv === null ? '' : Math.round(gv * 100) / 100,
              XLSX_STYLE.TOTAL_NUM,
            );
          }),
          angka(
            this.yGroupAvgAch(g) === null
              ? ''
              : Math.round(this.yGroupAvgAch(g) * 100) / 100,
            XLSX_STYLE.TOTAL_PCT,
          ),
          angka(
            gskor === null ? '' : Math.round(gskor * 100) / 100,
            XLSX_STYLE.TOTAL_PCT,
          ),
        ]);
      }
      downloadXlsx({
        fileName: `Input_Realisasi_KPI_${this.applied.year}_${this.exportStamp(
          'file',
        )}.xlsx`,
        sheetName: `KPI ${this.applied.year}`,
        columns: EXPORT_COLUMNS,
        rows: matrix,
      });
    },
    // Label filter aktif untuk baris meta di file (mengikuti filter Search).
    exportFilterText() {
      const div =
        this.applied.division && this.applied.division.label !== 'Semua'
          ? this.applied.division.label
          : 'Semua';
      const cab =
        this.applied.cabang && this.applied.cabang.label !== 'Semua'
          ? this.applied.cabang.label
          : 'Semua';
      let per = 'Semua';
      if (this.applied.fromDate || this.applied.toDate) {
        const f = this.applied.fromDate
          ? this.formatPeriode(String(this.applied.fromDate).slice(0, 7))
          : 'Awal';
        const t = this.applied.toDate
          ? this.formatPeriode(String(this.applied.toDate).slice(0, 7))
          : 'Akhir';
        per = `${f} s.d. ${t}`;
      }
      return `Divisi: ${div} • Cabang: ${cab} • Periode: ${per}`;
    },
    // 'file' -> YYYYMMDD (nama file), default -> DD-MM-YYYY HH:MM (isi file).
    exportStamp(kind) {
      const d = new Date();
      const p = (n) => String(n).padStart(2, '0');
      if (kind === 'file') {
        return `${d.getFullYear()}${p(d.getMonth() + 1)}${p(d.getDate())}`;
      }
      return `${p(d.getDate())}-${p(d.getMonth() + 1)}-${d.getFullYear()} ${p(
        d.getHours(),
      )}:${p(d.getMinutes())}`;
    },
    async fetchData() {
      this.isLoading = true;
      try {
        const params = new URLSearchParams({
          emp: String(this.empNumber),
          year: String(this.applied.year || new Date().getFullYear()),
        });
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/get_kpi_realisasi.php?${params}`,
        );
        const json = await res.json();
        if (json.status === 'success') {
          const d = json.data;
          this.isAdmin = d.is_admin;
          this.canViewAll =
            d.can_view_all !== undefined ? !!d.can_view_all : !!d.is_admin;
          this.writeDivisions = Array.isArray(d.write_divisions)
            ? d.write_divisions
            : [];
          this.verifikasiEnabled = d.verifikasi_enabled !== false;
          this.currentDivision = d.current_division;
          this.divisions = d.divisions || [];
          this.locations = d.locations || [];
          this.allowedCabangs = d.allowed_cabangs || null;
          if (!this.addForm.division) {
            this.addForm.division = this.writeDivisionOptions[0] || null;
          }
          if (!this.addForm.cabang) {
            this.addForm.cabang = this.locationOptions[0] || null;
          }
          // Simpan nilai asli per baris supaya saat Simpan hanya sel yang
          // benar-benar diubah yang dikirim (menghindari ratusan baris bulan
          // lain/ masa depan ikut terkirim dan "dilewati" server).
          this.rows = (d.rows || []).map((r) => ({
            ...r,
            // Nilai Achievement ditampilkan dengan 2 angka di belakang koma
            // (permintaan Pak 2026-11-19), mis. 7.4 -> 7.40. Nilai asli server
            // tetap disimpan di _origRealisasi untuk deteksi perubahan.
            realisasi: this.fmtAch(r.realisasi),
            _origRealisasi: r.realisasi,
            _origBukti: r.sumber_data,
          }));
        } else {
          console.error('Server:', json.message);
        }
      } catch (e) {
        console.error('Gagal memuat KPI:', e);
      } finally {
        this.isLoading = false;
      }
    },
    // Baris dianggap berubah bila nilai Achievement atau link bukti berbeda
    // dari data terakhir yang dimuat dari server.
    isRowDirty(r) {
      const txt = (v) =>
        v === null || v === undefined ? '' : String(v).trim();
      if (txt(r.sumber_data) !== txt(r._origBukti)) return true;
      const num = (v) => {
        if (v === null || v === undefined || String(v).trim() === '')
          return null;
        const n = Number(String(v).replace(',', '.'));
        return Number.isNaN(n) ? String(v).trim() : n;
      };
      const a = num(r.realisasi);
      const b = num(r._origRealisasi);
      if (a === null && b === null) return false;
      return a !== b;
    },
    async save(flag) {
      // Sejak tabel per tahun (2026-11-17):
      // - Simpan draft -> kirim semua sel tahun aktif yang belum diajukan.
      // - Ajukan       -> semua sel terisi pada tahun aktif. Dropdown "Bulan
      //                   Pengajuan" dihapus atas permintaan Pak; approval tetap
      //                   per bulan karena tiap baris membawa periode sendiri
      //                   dan server memvalidasi jendela input per periode.
      const year = String(this.applied.year || '');
      const source = this.rows.filter(
        (r) => !year || String(r.periode).slice(0, 4) === year,
      );
      const payload = {
        emp: this.empNumber,
        submit: flag,
        rows: source
          .filter((r) => !r.submitted)
          // Pengajuan (permintaan Pak 2026-11-23): HANYA indikator yang dicentang.
          .filter((r) => (flag ? this.rowSelectedNow(r) : true))
          .filter((r) =>
            flag
              ? r.realisasi !== null &&
                r.realisasi !== undefined &&
                r.realisasi !== ''
              : this.isRowDirty(r),
          )
          .map((r) => ({
            setup_id: r.setup_id,
            divisi: r.divisi,
            cabang: r.cabang || '',
            periode: r.periode,
            realisasi: r.realisasi,
            sumber_data: r.sumber_data,
          })),
      };
      // Draft perubahan target/bobot hanya ikut untuk indikator yang dicentang.
      const editDrafts = flag
        ? this.pendingEdits.filter((d) =>
            this.selectedSetupIds().has(Number(d.setup_id)),
          )
        : [];
      // Boleh mengajukan perubahan target/bobot saja, tanpa nilai Achievement.
      const onlyEdits =
        flag && payload.rows.length === 0 && editDrafts.length > 0;
      if (flag && !payload.rows.length && !editDrafts.length) {
        this.$toast.error({
          title: 'Tidak ada yang diajukan',
          message: !this.hasSelection
            ? 'Centang dulu indikator yang mau diajukan (checkbox paling kiri pada tabel).'
            : 'Indikator yang dicentang belum punya nilai baru dan tidak punya perubahan target/bobot. Isi minimal satu sel atau ubah target/bobot lewat ikon pensil.',
        });
        return;
      }
      try {
        let json = {status: 'success', message: '', skippedJadwal: 0};
        if (!onlyEdits) {
          const res = await fetch(
            `${this.getBaseUrl()}/proxy/save_kpi_realisasi.php`,
            {
              method: 'POST',
              headers: {'Content-Type': 'application/json'},
              body: JSON.stringify(payload),
            },
          );
          json = await res.json();
        }
        if (json.status === 'success') {
          if (flag) {
            // Kirim draft edit definisi HANYA untuk indikator yang dicentang.
            const failedEdits = await this.submitPendingEdits(editDrafts);
            const okEdits = editDrafts.length - failedEdits;
            const parts = [];
            if (json.message) parts.push(json.message);
            if (okEdits > 0) {
              parts.push(`${okEdits} perubahan target/bobot diajukan`);
            }
            if (failedEdits > 0)
              parts.push(`${failedEdits} edit gagal diajukan`);
            // Popup SweetAlert (samakan pola dgn Save Draft/Add) — pengganti toast.
            await Swal.fire({
              icon:
                failedEdits || Number(json.skippedJadwal || 0) > 0
                  ? 'warning'
                  : 'success',
              title: 'Berhasil Diajukan',
              text:
                parts.join(' — ') +
                '. Bulan sebelum bulan berjalan tetap memakai target/bobot lama.',
              confirmButtonText: 'OK',
            });
            // Baris yang sudah diajukan terkunci -> lepas centangnya supaya
            // pilihan berikutnya tidak mencampur baris yang tak bisa diajukan.
            this.selectedKeys = [];
            await this.fetchData();
          } else {
            // Jangan tampilkan "sukses" polos kalau ada baris yang dilewati
            // server (mis. periode masa depan) — nilainya tidak tersimpan.
            await Swal.fire({
              icon: Number(json.skippedJadwal || 0) > 0 ? 'warning' : 'success',
              title:
                Number(json.skippedJadwal || 0) > 0
                  ? 'Sebagian Belum Tersimpan'
                  : 'Save Successfully',
              text: json.message || 'Draft disimpan.',
              confirmButtonText: 'OK',
            });
            // Tandai nilai terkirim sebagai baseline baru.
            this.rows.forEach((r) => {
              r._origRealisasi = r.realisasi;
              r._origBukti = r.sumber_data;
            });
          }
        } else {
          this.$toast.error(json.message || 'Gagal menyimpan');
        }
      } catch (e) {
        this.$toast.error('Gagal menyimpan: ' + e.message);
      }
    },
    saveDraft() {
      this.save(false);
    },
    // Kirim semua draft edit definisi (target/bobot/schedule) ke
    // save_setup_edit_request.php sbg request 'Pending'. Yang berhasil
    // dikirim keluar dari pendingEdits; yang gagal dipertahankan biar bisa
    // dicoba lagi. Return jumlah draft yang gagal.
    async submitPendingEdits(drafts) {
      const orig = drafts ? [...drafts] : [...this.pendingEdits];
      if (!orig.length) return 0;
      const failed = [];
      for (const d of orig) {
        try {
          const res = await fetch(
            `${this.getBaseUrl()}/proxy/save_setup_edit_request.php`,
            {
              method: 'POST',
              headers: {'Content-Type': 'application/json'},
              body: JSON.stringify({
                emp: this.empNumber,
                setup_id: d.setup_id,
                divisi: d.divisi,
                bobot: d.bobot,
                target: d.target,
                schedule: d.schedule,
              }),
            },
          );
          const json = await res.json();
          if (!json || json.status !== 'success') failed.push(d);
        } catch (e) {
          failed.push(d);
        }
      }
      // Hanya yang berhasil dihapus dari draft; yang gagal tetap tersimpan.
      const failedIds = new Set(failed.map((d) => d.setup_id));
      if (failed.length)
        this.pendingEdits = this.pendingEdits.filter((d) =>
          failedIds.has(d.setup_id),
        );
      else this.pendingEdits = [];
      return failed.length;
    },
    onSubmit() {
      // Konfirmasi dulu sebelum Submit Final KPI (permintaan Pak 2026-12-15):
      // data terkunci setelah disetujui manajemen.
      Swal.fire({
        title: 'Submit Final KPI?',
        text: 'Pastikan data sudah benar karena tidak bisa diubah kembali jika sudah disetujui oleh manajemen',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Submit',
        cancelButtonText: 'Batal',
      }).then((result) => {
        if (!result.isConfirmed) return;
        // Tombol "Ajukan Verifikasi & Approve" AKTIF kembali (2026-10-06) —
        // mengirim submit=true ke save_kpi_realisasi.php (mengunci baris terisi).
        this.save(true);
      });
    },
    onSearch() {
      // Snapshot filter -> tampilan. Year dipakai juga untuk memuat 12 bulan
      // tahun itu dari server (biar kolom Jan..Des selalu lengkap).
      const tahun = this.filters.year?.id
        ? String(this.filters.year.id)
        : String(new Date().getFullYear());
      this.applied = {
        division: this.filters.division || null,
        cabang: this.filters.cabang || null,
        year: tahun,
      };
      this.fetchData();
    },
    onReset() {
      const semua = {id: 0, label: 'Semua'};
      const tahun = String(new Date().getFullYear());
      this.filters.division = semua;
      this.filters.cabang = semua;
      this.filters.year = {id: tahun, label: tahun};
      this.applied = {
        division: semua,
        cabang: semua,
        year: tahun,
      };
      this.fetchData();
    },
    toggleAdd() {
      this.showAdd = true;
      this.resetAddForm();
    },
    // --- Duplicate indikator (permintaan Pak 2026-12-08) ---------------------
    // Menyalin definisi indikator terpilih ke Divisi/Cabang/Year lain. Tujuan
    // utamanya: indikator sama dipakai di cabang berbeda (mis. Sales).
    openDuplicate() {
      if (!this.dupSetups.length) {
        this.$toast.error({
          title: 'Tidak ada indikator',
          message: 'Centang indikator yang mau diduplikat terlebih dahulu.',
        });
        return;
      }
      const first = this.dupSetups[0];
      const div =
        this.writeDivisionOptions.find((o) => o.code === first.divisi) ||
        this.writeDivisionOptions[0] ||
        null;
      const thId = String(first.tahun || this.applied.year);
      const th =
        this.yearPickOptions.find((o) => String(o.id) === thId) ||
        this.yearPickOptions[0] ||
        null;
      // Cabang sengaja dikosongkan: user wajib memilih cabang tujuan.
      this.dupForm = {division: div, cabang: null, tahun: th};
      this.dupSaving = false;
      this.dupCtx = null;
      this.showDup = true;
      this.fetchDupCtx();
    },
    dupCancel() {
      this.showDup = false;
      this.dupSaving = false;
      this.dupCtx = null;
    },
    // Ambil total bobot kombinasi tujuan (divisi+cabang+tahun) untuk validasi.
    fetchDupCtx() {
      const key = this.dupKey;
      clearTimeout(this._dupCtxTimer);
      if (!key) {
        this.dupCtx = null;
        return;
      }
      const parts = key.split('|');
      this._dupCtxTimer = setTimeout(async () => {
        try {
          const q = new URLSearchParams({
            emp: this.empNumber,
            divisi: parts[0],
            cabang: parts[1],
            tahun: parts[2],
          });
          const res = await fetch(
            `${this.getBaseUrl()}/proxy/get_kpi_bobot.php?${q}`,
          );
          const json = await res.json();
          if (this.dupKey !== key) return; // jawaban basi, abaikan
          this.dupCtx = json.status === 'ok' ? json.data : null;
        } catch (e) {
          if (this.dupKey === key) this.dupCtx = null;
        }
      }, 250);
    },
    async onDupSubmit() {
      const div = this.dupForm.division;
      const cab = this.dupForm.cabang;
      const th = this.dupForm.tahun;
      if (!div || !div.code) {
        this.$toast.error({
          title: 'Divisi wajib dipilih',
          message: 'Pilih divisi tujuan duplikat.',
        });
        return;
      }
      if (!cab || !cab.label) {
        this.$toast.error({
          title: 'Cabang wajib dipilih',
          message: 'Pilih cabang tujuan duplikat.',
        });
        return;
      }
      if (!th || !th.id) {
        this.$toast.error({
          title: 'Year wajib dipilih',
          message: 'Pilih year tujuan duplikat.',
        });
        return;
      }
      if (this.dupBobotError) {
        this.$toast.error({
          title: 'Bobot melebihi batas',
          message: this.dupBobotError,
        });
        return;
      }
      this.dupSaving = true;
      try {
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/duplicate_setup_kpi.php`,
          {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
              emp: this.empNumber,
              setup_ids: this.dupSetups.map((r) => r.setup_id),
              divisi: div.code,
              cabang: cab.label,
              tahun: Number(th.id),
            }),
          },
        );
        const json = await res.json();
        if (json.status !== 'success') {
          this.dupSaving = false;
          this.$toast.error({
            title: 'Gagal duplicate',
            message: json.message || 'Terjadi kesalahan saat menduplikat.',
          });
          return;
        }
        const d = json.data || {};
        const dibuat = (d.created || []).length;
        const dilewati = (d.skipped || []).length;
        const pesanSkip = (d.skipped || [])
          .map((s) => `• ${s.indikator} — ${s.reason}`)
          .join('<br/>');
        const bobot = Number(d.bobot_total || 0);
        const pesanBobot =
          bobot > 100
            ? `<br/><b>Perhatian:</b> total bobot ${div.code} / ${cab.label} / ${th.id} sekarang ${bobot}% (di atas 100%).`
            : '';
        const barisSkip = dilewati
          ? `<br/><br/><b>${dilewati} dilewati:</b><br/>${pesanSkip}`
          : '';
        const pesanHtml =
          `<b>${dibuat}</b> indikator dibuat di ` +
          `${div.code} / ${cab.label} / ${th.id}.` +
          barisSkip +
          pesanBobot;
        this.showDup = false;
        this.selectedKeys = [];
        await Swal.fire({
          icon: dilewati ? 'warning' : 'success',
          title: dilewati ? 'Sebagian Duplicated' : 'Duplicated',
          html: pesanHtml,
          confirmButtonText: 'OK',
        });
        // Tampilkan tahun tujuan supaya hasilnya langsung kelihatan.
        if (String(th.id) !== String(this.applied.year)) {
          this.filters.year = {id: String(th.id), label: String(th.id)};
          this.applied.year = String(th.id);
          this.currentPage = 1;
        }
        await this.fetchData();
      } catch (e) {
        this.$toast.error({
          title: 'Gagal duplicate',
          message: 'Tidak dapat menghubungi server.',
        });
      } finally {
        this.dupSaving = false;
      }
    },
    rowKey(r) {
      // Kunci unik per baris = (setup_id, periode, cabang) — indikator sama bisa
      // diisi per cabang berbeda (realisasi dibedakan per cabang). Include cabang
      // supaya delete & react :key tidak bentrok antar cabang.
      return `${r.setup_id}__${r.periode}__${r.cabang || ''}`;
    },
    toggleDelete(r) {
      const key = this.rowKey(r);
      const idx = this.selectedKeys.indexOf(key);
      if (idx >= 0) this.selectedKeys.splice(idx, 1);
      else this.selectedKeys.push(key);
    },
    confirmDeleteSelected() {
      if (!this.selectedKeys.length) return;
      // Sejak checkbox dipakai juga untuk pengajuan, centang bisa berisi baris
      // yang TIDAK boleh dihapus (sudah diajukan / punya pengajuan edit).
      const hitOf = (key) => this.rows.find((x) => this.rowKey(x) === key);
      const deletableKeys = this.selectedKeys.filter((key) => {
        const hit = hitOf(key);
        return hit ? this.isRowDeletable(hit) : false;
      });
      if (!deletableKeys.length) {
        this.$toast.error({
          title: 'Tidak bisa dihapus',
          message:
            'Indikator yang dicentang sudah DISETUJUI approver atau punya pengajuan edit definisi. Lepas centangnya lalu pilih indikator lain.',
        });
        return;
      }
      // Baris yang sudah punya nilai ATAU sedang menunggu approval: boleh
      // dihapus admin, tapi nilainya/pengajuannya ikut dihapus PERMANEN ->
      // konfirmasi dua lapis (permintaan Pak 2026-11-25 & 2026-12-04).
      const withScore = deletableKeys.filter((key) => {
        const hit = hitOf(key);
        return hit ? this.hasScore(hit) : false;
      });
      const withApproval = deletableKeys.filter((key) => {
        const hit = hitOf(key);
        return hit ? this.awaitingApproval(hit) : false;
      });
      const purge =
        this.isAdmin && (withScore.length > 0 || withApproval.length > 0);
      const alasan = [];
      if (withScore.length)
        alasan.push(`${withScore.length} sudah punya nilai`);
      if (withApproval.length) {
        alasan.push(`${withApproval.length} masih menunggu approval`);
      }
      const skipped = this.selectedKeys.length - deletableKeys.length;
      const nama = deletableKeys
        .map((key) => {
          const [sid, per] = key.split('__');
          const hit = this.rows.find(
            (x) => x.setup_id === Number(sid) && x.periode === per,
          );
          return hit
            ? `${hit.indikator} (${this.formatPeriode(per)})`
            : `#${sid} ${per}`;
        })
        .join(', ');
      // Admin selalu diberi pilihan eksplisit "Hapus permanen" (permintaan Pak
      // 2026-12-15). Default tercentang kalau baris sudah punya nilai / menunggu
      // approval, karena data itu tetap harus dibuang supaya tidak jadi sampah.
      const bolehPilihPurge = this.isAdmin;
      Swal.fire({
        title: 'Hapus Indikator?',
        text:
          `Indikator berikut akan dihapus untuk periode terpilih: ${nama}` +
          (skipped
            ? ` — ${skipped} pilihan lain dilewati karena sudah disetujui/pengajuan edit.`
            : '') +
          (purge ? ` — ${alasan.join(', ')}.` : ''),
        icon: 'warning',
        input: bolehPilihPurge ? 'checkbox' : undefined,
        inputLabel: bolehPilihPurge
          ? 'Hapus permanen — definisi indikator + seluruh nilai/riwayatnya dibuang. Kalau tidak dicentang, indikator hanya disembunyikan dari tabel dan nama yang sama bisa dipakai lagi.'
          : undefined,
        inputValue: bolehPilihPurge ? purge : undefined,
        // Nilai checkbox dibaca eksplisit dari DOM: beberapa versi SweetAlert
        // tidak mengirim result.value utk input checkbox yang diubah program.
        preConfirm: () =>
          bolehPilihPurge
            ? !!document.querySelector('.swal2-popup input[type=checkbox]')
                ?.checked
            : true,
        showCancelButton: true,
        confirmButtonText: purge ? 'Lanjut' : 'Ya, Hapus',
        cancelButtonText: 'Batal',
      }).then((result) => {
        if (!result.isConfirmed) return;
        // purge = dicentang admin ATAU kondisi lama (punya nilai/menunggu approval).
        const purgeNow = purge || result.value === true;
        if (!purgeNow) {
          this.deleteSelected(deletableKeys, false);
          return;
        }
        Swal.fire({
          title: 'Hapus Permanen?',
          html:
            (withScore.length
              ? `<b>${withScore.length} indikator</b> sudah punya nilai realisasi.<br/>`
              : '') +
            (withApproval.length
              ? `<b>${withApproval.length} indikator</b> masih menunggu approval — pengajuannya akan <b>DIBATALKAN</b>.<br/>`
              : '') +
            'Nilai realisasi, riwayat perubahannya, dan definisi indikator untuk periode itu ' +
            'akan <b>DIHAPUS PERMANEN</b> dan tidak bisa dikembalikan.',
          icon: 'error',
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus Permanen',
          cancelButtonText: 'Batal',
          confirmButtonColor: '#d33',
        }).then((r2) => {
          if (r2.isConfirmed) this.deleteSelected(deletableKeys, true);
        });
      });
    },
    async deleteSelected(keys, purge = false) {
      const items = keys.map((key) => {
        const [sid, per] = key.split('__');
        return {setup_id: Number(sid), periode: per};
      });
      try {
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/delete_setup_kpi.php`,
          {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
              emp: this.empNumber,
              items,
              purge_data: !!purge,
            }),
          },
        );
        const json = await res.json();
        if (json.status === 'success') {
          await Swal.fire({
            icon: 'success',
            title: 'Deleted',
            text: json.message,
            confirmButtonText: 'OK',
          });
          this.selectedKeys = [];
          // Bersihkan draft edit untuk setup yang dihapus (mencegah draft
          // mengacu ke indikator yang sudah dinonaktifkan).
          const delSetupIds = new Set(items.map((i) => i.setup_id));
          if (delSetupIds.size) {
            this.pendingEdits = this.pendingEdits.filter(
              (d) => !delSetupIds.has(d.setup_id),
            );
          }
          await this.fetchData();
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
          text: 'Terjadi kesalahan: ' + e.message,
          confirmButtonText: 'OK',
        });
      }
    },
    onAddCancel() {
      this.showAdd = false;
      this.resetAddForm();
    },
    resetAddForm() {
      this.addForm = {
        division: this.writeDivisionOptions[0] || null,
        cabang: this.locationOptions[0] || null,
        indikator: '',
        target: null,
        bobot: null,
        // Schedule wajib dipilih manual (permintaan Pak 2026-12-14): default kosong.
        schedule: null,
        periode: this.addPeriodeOptions[0] || null,
        // Year wajib dipilih manual (keputusan Pak 2026-12-08): default kosong.
        tahun: null,
        rumus: null,
      };
    },
    // Pastikan addForm.periode selalu ada di daftar opsi yang berlaku.
    syncAddPeriode() {
      const opts = this.addPeriodeOptions;
      const cur = this.addForm.periode;
      const curId = cur && typeof cur === 'object' ? cur.id : cur;
      if (!opts.some((o) => String(o.id) === String(curId))) {
        this.addForm.periode = opts[0] || null;
      }
    },
    async onAddSubmit() {
      const f = this.addForm;
      const div =
        f.division && typeof f.division === 'object'
          ? f.division
          : this.writeDivisionOptions.find((o) => o.id == f.division) ||
            this.writeDivisionOptions.find((o) => o.code === f.division) ||
            this.writeDivisionOptions.find((o) => o.label === f.division);
      const sch =
        f.schedule && typeof f.schedule === 'object'
          ? f.schedule
          : this.scheduleOptions.find((o) => o.id == f.schedule);
      const cab =
        f.cabang && typeof f.cabang === 'object'
          ? f.cabang
          : this.locationOptions.find((o) => o.id == f.cabang);
      const per = f.periode && typeof f.periode === 'object' ? f.periode : null;
      // Year wajib dipilih manual (keputusan Pak 2026-12-08).
      const th =
        f.tahun && typeof f.tahun === 'object'
          ? f.tahun
          : this.yearPickOptions.find((o) => String(o.id) === String(f.tahun));
      if (!th || !th.id) {
        this.$toast.error({
          title: 'Year wajib dipilih',
          message: 'Pilih Year indikator terlebih dahulu.',
        });
        return;
      }
      const rumus = f.rumus && typeof f.rumus === 'object' ? f.rumus : null;
      if (!rumus) {
        this.$toast.error({
          title: 'Rumus wajib dipilih',
          message: 'Pilih Rumus Perhitungan KPI Ach terlebih dahulu.',
        });
        return;
      }
      if (!sch) {
        this.$toast.error({
          title: 'Schedule wajib dipilih',
          message: 'Pilih Schedule indikator terlebih dahulu.',
        });
        return;
      }
      if (!f.indikator || !div || !div.label) {
        this.$toast.error('Indikator dan Divisi wajib diisi.');
        return;
      }
      if (
        !f.target ||
        f.target <= 0 ||
        !f.bobot ||
        f.bobot < 0 ||
        f.bobot > 100
      ) {
        this.$toast.error('Target wajib > 0 dan Bobot wajib 0–100.');
        return;
      }
      // Validasi total bobot divisi × periode (maksimal 100%).
      // OXD hanya mengenal $toast.error({title, message}); kalau dikirim string,
      // toast tampil kosong (judul & pesan undefined).
      if (this.addBobotError) {
        this.$toast.error({
          title: 'Bobot melebihi batas',
          message: this.addBobotError,
        });
        return;
      }
      const body = {
        emp: this.empNumber,
        divisi: this.divisiCode(div),
        cabang: cab && cab.label !== 'HO' ? cab.label : '',
        periode: per && per.id ? per.id : null,
        tahun: Number(th.id),
        indikator: f.indikator,
        target: Number(f.target),
        bobot: Number(f.bobot),
        schedule: sch ? sch.label : 'Monthly',
        // Opsi "(Target / Pencapaian)" = indikator makin rendah makin baik
        // -> lower_better 1 (dipakai server & semua halaman utk hitung Skor).
        // Catatan: id opsi yang benar adalah 'target_ach_bobot' (sebelumnya
        // tertulis 'target_ach' sehingga pilihan "semakin kecil" tidak pernah
        // tersimpan sebagai lower_better = 1).
        lower_better: rumus.id === 'target_ach_bobot' ? 1 : 0,
        rumus: rumus.label,
      };
      try {
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/save_setup_kpi.php`,
          {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(body),
          },
        );
        const json = await res.json();
        if (json.status === 'success') {
          await Swal.fire({
            icon: 'success',
            title: 'Created Successfully',
            text: json.message || 'Indikator KPI berhasil ditambahkan.',
            confirmButtonText: 'OK',
          });
          this.showAdd = false;
          this.resetAddForm();
          await this.fetchData();
        } else {
          this.$toast.error(json.message || 'Gagal menambahkan indikator.');
        }
      } catch (e) {
        this.$toast.error('Gagal menambahkan indikator: ' + e.message);
      }
    },
    scheduleToOption(s) {
      const map = {
        Monthly: 'Bulanan',
        Quarterly: 'Triwulan',
        Semester: 'Semester',
        // 'Tahunan' sudah tidak ada di dropdown -> arahkan ke 'Annual'.
        Yearly: 'Annual',
      };
      const label = map[s] || s;
      return (
        this.scheduleOptions.find((o) => o.label === label) ||
        this.scheduleOptions[0]
      );
    },
    // Petakan baris data -> opsi dropdown Rumus (2 opsi yang tersedia).
    // Prioritas: cocokkan label tersimpan; kalau label lama/tidak dikenal pakai
    // flag lower_better (1 = "semakin kecil semakin baik").
    rumusOptionOf(r) {
      if (!r) return null;
      const byLabel = this.rumusOptions.find((o) => o.label === r.rumus);
      if (byLabel) return byLabel;
      const lower =
        r.lower === true || r.lower === 1 || String(r.lower) === '1';
      return (
        this.rumusOptions.find(
          (o) => (o.id === 'target_ach_bobot') === lower,
        ) || null
      );
    },
    // Baris (setup) yang memiliki sel untuk bulan terpilih. Satu indikator bisa
    // punya setup berbeda per bulan (mis. setup periode 2026-10 vs setup umum),
    // jadi target/bobot per bulan harus disimpan pada setup bulan itu.
    findEditMonthRow(periode) {
      const f = this.editForm;
      if (!f || !periode) return null;
      const ind = String(f.indikator || '')
        .trim()
        .toLowerCase();
      const cab = f.cabangRaw || '';
      return (
        this.rows.find(
          (r) =>
            r.divisi === f.divisi &&
            (r.cabang || '') === cab &&
            String(r.periode || '') === periode &&
            String(r.indikator || '')
              .trim()
              .toLowerCase() === ind,
        ) || null
      );
    },
    // Setelah Year/Bulan/Schedule diganti: tampilkan Target & Bobot efektif
    // bulan itu (snapshot kalau ada, kalau tidak nilai setup bulan tersebut).
    syncEditMonth() {
      const f = this.editForm;
      if (!f) return;
      const periode = this.editPeriode;
      if (!periode) return;
      const row = this.findEditMonthRow(periode);
      if (!row) return;
      const tgt =
        row.target_fix !== null && row.target_fix !== undefined
          ? row.target_fix
          : row.target;
      const bbt =
        row.bobot_fix !== null && row.bobot_fix !== undefined
          ? row.bobot_fix
          : row.bobot;
      f.setup_id = row.setup_id;
      f.target = fmtTargetValue(tgt);
      f.bobot = bbt;
      f.orig = {
        ...(f.orig || {}),
        target: String(f.target ?? ''),
        bobot: String(f.bobot ?? ''),
      };
    },
    // Schedule diganti: bulan terpilih dijepit ke bulan jadwal baru.
    onEditScheduleChange() {
      const f = this.editForm;
      if (!f) return;
      const label = f.schedule && f.schedule.label ? f.schedule.label : '';
      const months = this.scheduleMonths(label) || [
        1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12,
      ];
      const cur = f.bulan && typeof f.bulan === 'object' ? f.bulan.id : f.bulan;
      if (!months.includes(Number(cur))) {
        const b = months[0];
        f.bulan = {id: b, label: MONTH_NAMES[b - 1]};
      }
      this.syncEditMonth();
    },
    openEdit(r) {
      const d = this.getDraft(r.setup_id);
      const origTarget = fmtTargetValue(d ? d.target : r.target);
      const origBobot = d ? d.bobot : r.bobot;
      const origSchedule = d ? d.schedule : r.schedule;
      // Default Year/Bulan modal Edit: ikut periode baris yang diklik, lalu
      // dijepit ke bulan yang diizinkan Schedule indikator.
      const schOpt = this.scheduleToOption(origSchedule);
      const ALL_MONTHS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
      const schedMonths =
        this.scheduleMonths(schOpt && schOpt.label ? schOpt.label : '') ||
        ALL_MONTHS;
      const perRow = /^\d{4}-\d{2}$/.test(String(r.periode || ''))
        ? String(r.periode)
        : '';
      const tahunAwal = perRow
        ? perRow.slice(0, 4)
        : String(this.applied.year || new Date().getFullYear());
      let bulanAwal = perRow
        ? Number(perRow.slice(5, 7))
        : new Date().getMonth() + 1;
      if (!schedMonths.includes(bulanAwal)) bulanAwal = schedMonths[0];
      this.editForm = {
        setup_id: r.setup_id,
        indikator: r.indikator,
        divisi: r.divisi,
        // Cabang mentah (NULL/'' = HO) — dipakai simpan target/bobot per bulan.
        cabangRaw: r.cabang || '',
        // Bulan yang akan diubah target/bobot-nya (admin).
        tahun: {id: tahunAwal, label: tahunAwal},
        bulan: {id: bulanAwal, label: MONTH_NAMES[bulanAwal - 1]},
        // Opsi divisi utk dropdown edit (ADMIN saja). Untuk non-admin tetap
        // dipakai divisi string read-only.
        division:
          this.writeDivisionOptions.find((o) => o.code === r.divisi) ||
          this.writeDivisionOptions.find((o) => o.label === r.divisi) ||
          null,
        cabang: r.cabang || 'HO',
        bobot: origBobot,
        target: origTarget,
        schedule: schOpt,
        // Rumus Perhitungan KPI Ach (permintaan Pak 2026-12-07) — bisa diubah
        // di modal Edit oleh admin MAUPUN user ESS.
        rumus: this.rumusOptionOf(r),
        // Nilai awal utk mendeteksi field mana yang benar-benar berubah
        // (dipakai memisahkan simpan langsung vs pengajuan approval).
        orig: {
          target: String(origTarget ?? ''),
          bobot: String(origBobot ?? ''),
          schedule: String(origSchedule ?? ''),
          rumus: String(r.rumus ?? ''),
          lower:
            r.lower === true || r.lower === 1 || String(r.lower) === '1'
              ? 1
              : 0,
        },
      };
      // Samakan setup_id + Target/Bobot dengan bulan default yang terpilih.
      this.syncEditMonth();
      this.showEdit = true;
    },
    editCancel() {
      this.showEdit = false;
      this.editForm = null;
    },
    // Buka modal riwayat perubahan nilai Achievement utk satu baris.
    async openHistory(r) {
      this.historyIndikator = r.indikator;
      this.historyPeriode = r.periode;
      this.historyCabang = r.cabang || 'HO';
      this.historyRows = [];
      this.showHistory = true;
      try {
        const params = new URLSearchParams({
          emp: String(this.empNumber),
          setup_id: String(r.setup_id),
          periode: r.periode,
          cabang: r.cabang || '',
        });
        const res = await fetch(
          `${this.getBaseUrl()}/proxy/get_kpi_realisasi_history.php?${params}`,
        );
        const json = await res.json();
        this.historyRows =
          json.status === 'success' ? json.data?.sejarah || [] : [];
        if (json.status !== 'success') {
          this.$toast.error(json.message || 'Gagal memuat history.');
        }
      } catch (e) {
        this.$toast.error('Gagal memuat history: ' + e.message);
      }
    },
    closeHistory() {
      this.showHistory = false;
      this.historyRows = [];
    },
    // Teks subjudul modal: periode + cabang.
    historyPeriodeText() {
      if (!this.historyPeriode) return '';
      return `Periode: ${this.formatPeriode(this.historyPeriode)} • Cabang: ${
        this.historyCabang
      }`;
    },
    // Nilai kolom Perubahan (old → new), null = '—'.
    historyValue(v) {
      return v === null || v === undefined || v === '' ? '—' : String(v);
    },
    formatDateTime(dt) {
      if (!dt) return '—';
      // 'YYYY-MM-DD HH:MM:SS' -> 'DD-MM-YYYY HH:MM'
      const m = /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/.exec(String(dt));
      if (!m) return String(dt);
      return `${m[3]}-${m[2]}-${m[1]} ${m[4]}:${m[5]}`;
    },
    async onEditSubmit() {
      const f = this.editForm;
      const sch =
        f.schedule && typeof f.schedule === 'object'
          ? f.schedule
          : this.scheduleOptions.find((o) => o.id == f.schedule);
      // Resolve divisi. ADMIN boleh memilih divisi baru lewat dropdown (edit);
      // non-admin TETAP pakai divisi asli baris (tidak bisa pindah divisi).
      const dOpt =
        this.isAdmin && f.division && typeof f.division === 'object'
          ? f.division
          : null;
      const divisi = dOpt ? this.divisiCode(dOpt) : f.divisi;
      if (!f.setup_id || !f.indikator || !divisi) {
        this.$toast.error('Data indikator tidak valid.');
        return;
      }
      if (
        !f.target ||
        f.target <= 0 ||
        f.bobot === null ||
        f.bobot === undefined ||
        f.bobot < 0 ||
        f.bobot > 100
      ) {
        this.$toast.error('Target wajib > 0 dan Bobot wajib 0–100.');
        return;
      }
      const rumus = f.rumus && typeof f.rumus === 'object' ? f.rumus : null;
      if (!rumus) {
        this.$toast.error({
          title: 'Rumus wajib dipilih',
          message: 'Pilih Rumus Perhitungan KPI Ach terlebih dahulu.',
        });
        return;
      }
      const lowerNew = rumus.id === 'target_ach_bobot' ? 1 : 0;
      const schedNew = sch && sch.label ? sch.label : 'Monthly';
      const body = {
        emp: this.empNumber,
        setup_id: f.setup_id,
        divisi: divisi,
        bobot: Number(f.bobot),
        target: Number(f.target),
        schedule: schedNew,
        rumus: rumus.label,
        lower_better: lowerNew,
      };
      // Rumus Perhitungan KPI Ach boleh diubah LANGSUNG oleh admin maupun ESS
      // (permintaan Pak 2026-12-07). Target/bobot/schedule tetap memakai alur
      // lama: admin langsung simpan, ESS masuk pengajuan Approval.
      const o = f.orig || {};
      const rumusChanged =
        String(o.rumus ?? '') !== String(rumus.label) ||
        Number(o.lower ?? 0) !== lowerNew;
      const otherChanged =
        String(o.target ?? '') !== String(f.target ?? '') ||
        String(o.bobot ?? '') !== String(f.bobot ?? '') ||
        String(o.schedule ?? '') !== schedNew;
      if (!rumusChanged && !otherChanged) {
        this.editCancel();
        await Swal.fire({
          icon: 'info',
          title: 'Tidak ada perubahan',
          text: 'Tidak ada nilai yang diubah pada indikator ini.',
          confirmButtonText: 'OK',
        });
        return;
      }
      // Bulan (Year + Bulan) wajib dipilih: target/bobot berlaku per bulan.
      const periode = this.editPeriode;
      if (!periode) {
        this.$toast.error('Year dan Bulan wajib dipilih.');
        return;
      }
      const bulanTeks =
        MONTH_NAMES[Number(periode.slice(5, 7)) - 1] +
        ' ' +
        periode.slice(0, 4);
      try {
        if (this.isAdmin) {
          // Admin (permintaan Pak 2026-12-10): Target & Bobot disimpan PER BULAN
          // lewat save_kpi_periode_override.php (snapshot), jadi KPI Ach bulan
          // lain TIDAK berubah. Schedule & Rumus tetap di level indikator
          // (save_setup_kpi.php) dan dikirim dengan target/bobot LAMA supaya
          // definisi global tidak ikut bergeser.
          const schedChanged = String(o.schedule ?? '') !== schedNew;
          const targetChanged =
            String(o.target ?? '') !== String(f.target ?? '');
          const bobotChanged = String(o.bobot ?? '') !== String(f.bobot ?? '');
          let pesan = '';
          if (targetChanged || bobotChanged) {
            const ores = await fetch(
              `${this.getBaseUrl()}/proxy/save_kpi_periode_override.php`,
              {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                  emp: this.empNumber,
                  setup_id: f.setup_id,
                  divisi: divisi,
                  cabang: f.cabangRaw || '',
                  periode: periode,
                  target: Number(f.target),
                  bobot: Number(f.bobot),
                }),
              },
            );
            const ojson = await ores.json();
            if (!ojson || ojson.status !== 'success') {
              this.$toast.error(
                (ojson && ojson.message) ||
                  'Gagal menyimpan target/bobot bulan ini.',
              );
              return;
            }
            pesan = ojson.message || 'Target/bobot bulan tersimpan.';
          }
          if (schedChanged || rumusChanged) {
            const res = await fetch(
              `${this.getBaseUrl()}/proxy/save_setup_kpi.php`,
              {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                  ...body,
                  // target/bobot lama: jangan ubah definisi global.
                  target: Number(o.target),
                  bobot: Number(o.bobot),
                }),
              },
            );
            const json = await res.json();
            if (!json || json.status !== 'success') {
              this.$toast.error(
                (json && json.message) || 'Gagal memperbarui indikator.',
              );
              return;
            }
            pesan = pesan ? pesan : json.message;
          }
          // Popup berhasil (permintaan Pak 2026-12-10): konfirmasi eksplisit
          // setelah simpan, bukan toast yang cepat hilang.
          this.editCancel();
          await this.fetchData();
          await Swal.fire({
            icon: 'success',
            title: 'Berhasil Disimpan',
            text: pesan || 'Perubahan indikator berhasil disimpan.',
            confirmButtonText: 'OK',
          });
        } else {
          // ESS: rumus DISIMPAN LANGSUNG (tanpa approval). Target/bobot/schedule
          // (kalau ikut diubah) tetap diajukan ke Approval KPI.
          let rumusApplied = false;
          if (rumusChanged) {
            const rres = await fetch(
              `${this.getBaseUrl()}/proxy/save_kpi_rumus.php`,
              {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(body),
              },
            );
            const rjson = await rres.json();
            if (!rjson || rjson.status !== 'success') {
              this.$toast.error(
                (rjson && rjson.message) || 'Gagal menyimpan rumus.',
              );
              return;
            }
            rumusApplied = true;
          }
          if (!otherChanged) {
            this.editCancel();
            await Swal.fire({
              icon: 'success',
              title: 'Rumus diperbarui',
              text: 'Rumus Perhitungan KPI Ach berhasil diubah dan langsung berlaku. Angka bulan yang sudah tersimpan tidak ikut berubah sampai bulan tersebut diinput ulang.',
              confirmButtonText: 'OK',
            });
            await this.fetchData();
            return;
          }
          // Non-admin (permintaan Pak 2026-11-24): Simpan edit LANGSUNG masuk
          // pengajuan Approval (tab Edit Indikator) — bukan draft lokal.
          // Angka target/bobot/total TIDAK berubah sampai admin approve; selama
          // menunggu kolom Aksi menampilkan "Waiting".
          const res = await fetch(
            `${this.getBaseUrl()}/proxy/save_setup_edit_request.php`,
            {
              method: 'POST',
              headers: {'Content-Type': 'application/json'},
              body: JSON.stringify({
                ...body,
                // Pengajuan PER BULAN (permintaan Pak 2026-12-10): BOD
                // menyetujui target/bobot untuk bulan ini saja.
                periode: periode,
                cabang: f.cabangRaw || '',
              }),
            },
          );
          const json = await res.json();
          if (json && json.status === 'success') {
            this.editCancel();
            await Swal.fire({
              icon: 'success',
              title: rumusApplied
                ? 'Rumus diperbarui, target/bobot masuk Approval'
                : 'Masuk Approval',
              text: rumusApplied
                ? `Rumus Perhitungan KPI Ach sudah langsung tersimpan. Perubahan target/bobot untuk ${bulanTeks} diajukan ke Approval KPI (menu Approval, tab Edit Indikator) dan baru berlaku setelah disetujui BOD.`
                : `Perubahan target/bobot untuk ${bulanTeks} sudah diajukan ke Approval KPI (menu Approval, tab Edit Indikator). Angka bulan itu baru berubah setelah disetujui BOD; bulan lain tetap memakai nilai sebelumnya.`,
              confirmButtonText: 'OK',
            });
            await this.fetchData();
          } else {
            this.$toast.error(
              (json && json.message) || 'Gagal mengajukan perubahan.',
            );
          }
        }
      } catch (e) {
        this.$toast.error('Gagal memperbarui indikator: ' + e.message);
      }
    },
  },
};
</script>

<style lang="scss" scoped>
/* Teks ringkasan indikator yang akan diduplikat (modal Duplicate) */
.orangehrm-dup-source {
  display: block;
  color: #64748b;
  font-size: 13px;
  line-height: 1.5;
}
/* Teks merah validasi total bobot (modal Add Indikator) */
.ohrm-bobot-error {
  margin: -0.25rem 0 0.5rem;
  color: #eb0910;
  font-size: 12px;
  line-height: 1.5;
}

/* Versi inline: tepat di bawah input Bobot, tidak menggeser baris di bawahnya */
.ohrm-bobot-error--inline {
  margin: 0.2rem 0 0;
}

.orangehrm-header-container {
  display: flex;
  justify-content: flex-start;
  margin-bottom: 0.5rem;
}
.orangehrm-kpi-section {
  margin-top: 0.25rem;
}
.orangehrm-kpi-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 0.75rem;
}
.orangehrm-scope-tag {
  font-size: 12px;
  color: #4338ca;
}

.orangehrm-empty-filter {
  padding: 1.25rem 0.75rem;
  text-align: center;
  color: #929baa;
}

.orangehrm-table-wrap {
  overflow-x: auto;
  border: 1px solid #e4e6ea;
  border-radius: 8px;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}

/* Pagination tabel Input Realisasi KPI — center & beri jarak dari tabel */
.orangehrm-pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.75rem;
  margin-top: 0.75rem;
}

// Keterangan kecil di bawah field yang dinonaktifkan.
.orangehrm-field-hint {
  margin-top: 0.25rem;
  font-size: 11px;
  color: #929baa;
}

// Tombol Sebelumnya/Berikutnya ikut kuning seperti Simpan & Ajukan Verifikasi.
.orangehrm-pagination .orangehrm-pager-btn {
  min-width: 104px;
  border-radius: 6px;
}

.orangehrm-pagination-label {
  font-size: 13px;
  font-weight: 700;
  color: #64748b;
  min-width: 180px;
  text-align: center;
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

.orangehrm-modal-label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  color: #64728c;
  margin-bottom: 4px;
}
.orangehrm-edit {
  color: #fd7e14;
}
.orangehrm-hist {
  color: #64728c;
  margin-left: 0.6rem;
}
// Kolom Aksi: ikon pencil + history berjajar ke samping (tidak turun ke bawah),
// diberi jarak supaya tidak berdesakan, dan sel-nya menempel di kanan tabel
// (lihat `.orangehrm-kpi-year` -> th/td:last-child) agar tetap terlihat saat
// tabel 12 bulan digeser horizontal.
.orangehrm-aksi-cell {
  white-space: nowrap;
  text-align: center;
  padding: 4px 10px !important;

  > * {
    vertical-align: middle;
  }
}
.orangehrm-change-cell {
  font-weight: 600;
  color: #303030;
  white-space: nowrap;
}
.orangehrm-editpending {
  display: inline-block;
  padding: 3px 10px;
  border-radius: 20px;
  font-size: 11px;
  font-weight: 600;
  background: #dbeafe;
  color: #1d4ed8;
  white-space: nowrap;
}
.orangehrm-editapproved {
  display: inline-block;
  padding: 3px 10px;
  border-radius: 20px;
  font-size: 11px;
  font-weight: 600;
  background: #dcfce7;
  color: #15803d;
  white-space: nowrap;
}
.orangehrm-editdraft {
  display: inline-block;
  padding: 3px 10px;
  border-radius: 20px;
  font-size: 11px;
  font-weight: 600;
  background: #fef3c7;
  color: #b45309;
  white-space: nowrap;
}
.orangehrm-group-header {
  background: #f3f4f6;
  td {
    border-bottom: 1px solid #e4e6ea;
    padding: 0.6rem 0.75rem;
  }
}
.orangehrm-group-title {
  font-weight: 700;
  font-size: 13px;
  color: #303030;
}
.orangehrm-group-sub {
  font-size: 11px;
  color: #929baa;
  margin-top: 2px;
}

.orangehrm-delete-cell {
  text-align: center;
  width: 4%;
  input[type='checkbox'] {
    width: 16px;
    height: 16px;
    accent-color: #de350b;
    cursor: pointer;
    margin: 0;
  }
}
// Checkbox "pilih semua" di header: sedikit lebih kecil + warna abu netral
// supaya tidak terbaca sebagai baris yang ikut terhapus.
.orangehrm-delete-head input[type='checkbox'] {
  width: 15px;
  height: 15px;
  accent-color: #64728c;
}
.orangehrm-indikator {
  font-weight: 600;
  color: #303030;
}
.orangehrm-divisi,
.orangehrm-cabang {
  display: inline-block;
  padding: 3px 12px;
  border-radius: 20px;
  font-size: 12px;
  // ditebalkan (permintaan Pak 2026-11-18): 600 -> 700
  font-weight: 700;
  background: #f1f5f9;
  color: #475569;
  white-space: nowrap;
}
.orangehrm-subrow {
  font-size: 11px;
  color: #929baa;
  margin-top: 2px;
}
.orangehrm-num {
  text-align: right;
  font-variant-numeric: tabular-nums;
}
.orangehrm-skor-blue {
  color: #1d4ed8;
  font-weight: 600;
}
.orangehrm-skor-green {
  color: #15803d;
  font-weight: 600;
}
.orangehrm-skor-yellow {
  color: #a16207;
  font-weight: 600;
}
.orangehrm-skor-red {
  color: #b91c1c;
  font-weight: 600;
}
.orangehrm-skor-grey {
  color: #64748b;
  font-weight: 600;
}
.orangehrm-bold {
  font-weight: 700;
}

.orangehrm-real {
  width: 74px;
  text-align: center;
}

.orangehrm-sumber {
  display: flex;
  align-items: center;
  gap: 6px;
}
.orangehrm-sumber-input {
  width: 100%;
  min-width: 150px;
  font-size: 12px;
}
.orangehrm-sumber-link {
  font-size: 12px;
  color: #1d4ed8;
  text-decoration: none;
  white-space: nowrap;
  &:hover {
    text-decoration: underline;
  }
}

.orangehrm-open {
  color: #15803d;
  font-size: 13px;
}

.orangehrm-total-row {
  background: #f3f4f6;
  td {
    border-top: 2px solid #e4e6ea;
    font-weight: 700;
    color: #303030;
  }
}

.orangehrm-editpending-link {
  cursor: pointer;
  text-decoration: underline dotted;
}

.orangehrm-draftedit {
  display: inline-block;
  margin-right: 6px;
  padding: 1px 6px;
  border-radius: 10px;
  background: #eef2ff;
  color: #3b4cca;
  font-size: 10px;
  font-weight: 700;
  line-height: 1.5;
  text-transform: uppercase;
  letter-spacing: 0.02em;
  white-space: nowrap;
  vertical-align: middle;
}

.orangehrm-ach-approval {
  display: inline-block;
  margin-right: 6px;
  padding: 1px 6px;
  border-radius: 10px;
  font-size: 10px;
  font-weight: 700;
  line-height: 1.5;
  text-transform: uppercase;
  letter-spacing: 0.02em;
  white-space: nowrap;
  vertical-align: middle;
}
.orangehrm-ach-approval.status-green {
  background: #e6f4ea;
  color: #1e7e34;
}
.orangehrm-ach-approval.status-red {
  background: #fdecea;
  color: #c62828;
}
.orangehrm-ach-approval.status-yellow {
  background: #fff6e0;
  color: #a8690b;
}

.orangehrm-status {
  display: inline-block;
  padding: 3px 12px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  &.status-blue {
    background: #dbeafe;
    color: #1d4ed8;
  }
  &.status-green {
    background: #dcfce7;
    color: #15803d;
  }
  &.status-yellow {
    background: #fef9c3;
    color: #a16207;
  }
  &.status-red {
    background: #fef2f2;
    color: #b91c1c;
  }
  &.status-grey {
    background: #f1f5f9;
    color: #64748b;
  }
}

// ==== Tabel Input Realisasi KPI per TAHUN (2026-11-17) ====
// 12 kolom bulan + kolom tetap; tabel dilebarkan dan bisa digeser horizontal
// (pembungkus .orangehrm-table-wrap sudah overflow-x: auto).
.orangehrm-kpi-year {
  min-width: 1480px;
  // Nama kolom dibuat tebal (permintaan Pak, 2026-11-17) + warna lebih gelap
  // supaya terbaca jelas di atas 12 kolom bulan.
  thead th {
    font-weight: 700;
    color: #4b5563;
  }
  // Kolom Indikator menempel di kiri saat tabel digeser horizontal (12 bulan),
  // supaya nama indikator tetap terlihat.
  th:nth-child(2),
  td:nth-child(2) {
    position: sticky;
    left: 0;
    z-index: 2;
    background: #fff;
    box-shadow: 1px 0 0 #e4e6ea;
  }
  thead th:nth-child(2) {
    z-index: 3;
  }
  .orangehrm-total-row td:nth-child(2) {
    background: #f3f4f6;
  }
  // Kolom Aksi menempel di KANAN: ikon tetap terlihat tanpa harus menggeser
  // tabel ke ujung, dan tidak berdesakan lagi.
  th:last-child,
  td:last-child {
    position: sticky;
    right: 0;
    z-index: 2;
    background: #fff;
    box-shadow: -1px 0 0 #e4e6ea;
  }
  th:last-child {
    z-index: 3;
    min-width: 86px;
  }
  .orangehrm-total-row td:last-child {
    background: #f3f4f6;
  }
}
// Tombol bawah tabel (Simpan & Ajukan Verifikasi) dibuat KUNING pekat
// (permintaan Pak 2026-11-18). OXD tidak punya varian kuning, jadi di-override
// di scoped style komponen — kode OXD tidak diubah.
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
.orangehrm-month-head {
  text-align: center !important;
  white-space: nowrap;
}
.orangehrm-month-cell {
  padding: 3px 4px !important;
  position: relative;
  text-align: center;
  white-space: nowrap;
  .orangehrm-real {
    // ikon klip sekarang 15px & bold: kotaknya melebar ~23px, jadi input
    // dilebarkan + padding kanan ditambah supaya angka tidak tertimpa ikon.
    width: 70px;
    padding-right: 26px;
    text-align: right;
  }
}
.orangehrm-month-empty {
  color: #b7bcc4;
}
// Ikon klip (Sumber Data) ditebalkan (permintaan Pak 2026-11-18):
// emoji tidak punya ketebalan font, jadi ukuran dinaikkan + digambar ulang
// dengan stroke tipis (text-stroke/shadow) supaya terlihat bold dan jelas.
.orangehrm-sumber-btn {
  position: absolute;
  right: 2px;
  top: 50%;
  transform: translateY(-50%);
  border: 0;
  background: transparent;
  padding: 0 2px;
  // Ikon vektor (bukan emoji) supaya bisa dicetak tebal: emoji mengabaikan
  // color/font-weight, ikon font mengikuti keduanya.
  font-size: 16px;
  line-height: 1;
  cursor: pointer;
  color: #1d4ed8;
  opacity: 1;
  -webkit-text-stroke: 0.45px currentColor;
  &:hover {
    color: #1e40af;
    -webkit-text-stroke: 0.6px currentColor;
  }
}
.orangehrm-sumber-filled {
  opacity: 1;
  color: #1d4ed8;
}
.orangehrm-sumber-hint {
  font-size: 12px;
  color: #6b7280;
  margin-right: 12px;
}
.orangehrm-sumber-info {
  margin: 0.4rem 0 0.6rem;
  border: 1px solid #e4e6ea;
  border-radius: 6px;
  overflow: hidden;
}
.orangehrm-sumber-row {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  padding: 6px 10px;
  font-size: 12.5px;
  border-bottom: 1px solid #f0f1f3;
  span {
    color: #6b7280;
    white-space: nowrap;
  }
  b {
    color: #303030;
    text-align: right;
    word-break: break-word;
  }
  &:last-child {
    border-bottom: 0;
  }
}
.orangehrm-sumber-kpi {
  background: #f7f8fa;
  b {
    font-size: 14px;
    color: #2463eb;
  }
}
.orangehrm-sumber-kpi-max {
  b {
    color: #12a150;
  }
}
.orangehrm-sumber-note {
  margin: 0 0 0.4rem;
  font-size: 11.5px;
  color: #8b95a5;
  line-height: 1.45;
}
.orangehrm-submit-month {
  display: inline-block;
  min-width: 200px;
  margin-right: 12px;
  vertical-align: bottom;
}
</style>
