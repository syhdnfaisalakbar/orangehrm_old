# CHECKLIST RILIS — release-2026-12-01

Audit pra-deploy fork `orangehrm_old` (branch `development`, repo `syhdnfaisalakbar/orangehrm_old`).
Dibuat: 1 Desember 2026. Tag terakhir: **`release-2026-11-04`**.

---

## 0. Titik berangkat: apa yang SUDAH live (dibuktikan, bukan diasumsikan)

Fingerprint bundle yang benar-benar dilayani server prod (`http://172.16.5.206/web/dist/js/app.js`, http 200):

| File | md5 prod | md5 commit | Kesimpulan |
|---|---|---|---|
| `js/app.js` | `10d0e9e267c5abd1db0caa962d292d68` | `4317594` | identik |
| `js/chunk-vendors.js` | `bf4592cecd6eeb2452230ab672cb495f` | `4317594` | identik |

Probe endpoint (read-only, http code):

| Endpoint | Prod | Arti |
|---|---|---|
| `proxy/_google_chat.php`, `proxy/_candidate_import_lib.php`, `proxy/_kpi_scope.php` | 200 | sudah live |
| `proxy/_kpi_lock_helper.php` | **404** | belum live (commit `a617a76`) |
| `proxy/_acumatica_owner_lookup.php`, `proxy/get_acumatica_owner_names.php`, `proxy/sync_acumatica_owner_names.php` | **404** | belum live (commit `13d5b54`) |

**Jadi kode server = commit `4317594` (23 Nov 2026, build `1795424102250`).**
Yang belum masuk live: `a617a76`, `13d5b54`, `c989c2b`, `f80dc6c`.

Catatan status repo: working tree **bersih**, semua commit **sudah di-push** ke
`origin/development`, tetapi **belum ada tag** setelah `release-2026-11-04`
→ belum ada titik rollback untuk pekerjaan 23 Nov–30 Nov.

---

## 1. Perbaikan & penambahan yang akan masuk live (4 commit)

### 1.1 KPI — `a617a76` (25 Nov)

| # | Perubahan | File utama |
|---|---|---|
| 1 | **Kunci bobot/target per bulan.** Kalau bobot/target sebuah indikator diubah, bulan-bulan yang sudah lewat disimpan nilai LAMA (`bobot_snap`, `target_snap`) → angka KPI Ach bulan lalu tidak berubah lagi saat bobot diedit. Bulan berjalan & sesudahnya memakai definisi terbaru. | `web/proxy/_kpi_lock_helper.php` (baru), `save_setup_kpi.php`, `update_setup_edit_request.php`, `get_kpi_realisasi.php`, `InputRealisasiKpi.vue` |
| 2 | **Notifikasi keputusan ke PENGINPUT**, bukan ke approver. Dua jenis entri baru: `kpi_ach_request` (keputusan nilai realisasi) dan `kpi_edit_pending`. | `NotificationController.php`, `Layout.vue` |
| 3 | **Approver edit indikator = Admin + BOD** (sebelumnya Admin saja); badge jumlah pending di tab Edit Indikator; deep-link `approvalKpi?tab=edit` dari badge "Waiting". | `ApprovalKpi.vue`, `NotificationController.php`, `get_approval.php` |
| 4 | **Scope divisi: mapping MENANG atas full-scope.** Admin/BOD yang punya mapping divisi hanya melihat pengajuan divisinya; BOD tetap lintas divisi. | `_kpi_scope.php`, `get_approval.php`, `get_setup_edit_requests.php` |
| 5 | **Simpan pengajuan tidak lagi menunggu SMTP.** Response dikirim dulu (Content-Length) lalu email; saklar `KPI_EMAIL_NOTIFY_ENABLED` + alamat From. Efek: simpan yang tadinya 8–13 detik jadi instan. | `save_setup_edit_request.php`, `save_setup_kpi.php`, `kpi_mailer.php` |
| 6 | **Input Realisasi KPI:** pilih indikator untuk Ajukan Verifikasi / Hapus (label pakai jumlah yang dipilih, bukan jumlah yang ditandai hapus). | `InputRealisasiKpi.vue` |

### 1.2 Manpower / FPTK — `13d5b54` (25 Nov)

| # | Perubahan | File utama |
|---|---|---|
| 1 | **Kolom Owner menampilkan NAMA, bukan ID numerik Acumatica** (mis. `202263`). Sumber: cache `ohrm_acumatica_owner_name` (harvest Case/Lead/Opportunity/Contact + seed manual + entity/GI dari IT) lalu mapping karyawan. Tidak lagi fallback ke nama Owner Case. | `web/proxy/_acumatica_owner_lookup.php` (baru), `get_acumatica_owner_names.php` (baru), `sync_acumatica_owner_names.php` (baru), `get_manpower_requests.php`, `save_manpower.php`, `ViewManpowerRequest.vue` |
| 2 | **Kolom baru `ohrm_manpower_approval.owner_id`** = Owner ID mentah. Nama bisa diterjemahkan ulang kapan saja tanpa sync ulang. | `save_manpower.php`, `sync_manpower_scheduled.php` |
| 3 | Harvest nama owner ikut dijalankan di akhir sync terjadwal (throttle 12 jam). Kalau config `owner_lookup.entity` kosong → status `disabled`, tidak mengubah apa pun. | `sync_manpower_scheduled.php`, `_config.php`, `config.example.php` |

### 1.3 Build & UI — `c989c2b`, `f80dc6c`

| Commit | Isi |
|---|---|
| `c989c2b` | `vue.config.js`: `parallel=false` (thread-loader gagal spawn di Node 24 Windows) + rebuild `web/dist` |
| `f80dc6c` (30 Nov) | **Dashboard Divisi**: kolom **Aksi** + tombol **"Lihat Detail"** dihapus; subjudul disesuaikan; lebar kolom Divisi/Skor/Status jadi 34/33/33% |

---

## 2. Inventaris file (diff `4317594..HEAD`, hitungan `-w`)

| Kelompok | Jumlah | Rincian |
|---|---|---|
| Backend proxy `web/proxy` | **17** (4 baru + 13 ubah) | baru: `_acumatica_owner_lookup.php`, `_kpi_lock_helper.php`, `get_acumatica_owner_names.php`, `sync_acumatica_owner_names.php` |
| Plugin core `src/plugins` | 1 ubah | `NotificationController.php` |
| Frontend `src/client` | 6 ubah | `Layout.vue`, `InputRealisasiKpi.vue`, `ApprovalKpi.vue`, `DashboardDivisi.vue`, `ViewManpowerRequest.vue`, `vue.config.js` |
| Build `web/dist` | 6 ubah | `build`, `css/app.css`, `js/app.js`, `js/app.js.map`, `js/chunk-vendors.js(+map)` |
| Deploy `deploy/` | 4 | `mpp-vacancy-edit.sql`, `mpp-home-page.sql`, `mpp-hide-quick-launch.sql` (baru), `run-all-2026-11-13.sh` (tambah 1 baris) |
| **Total** | **34 file, +2006 / −272 baris** | |

Identitas build yang ikut:

- `web/dist/build` = **1796008940716**
- `md5 js/app.js` = `faa3c261cbb6ce2ac6e58bebd41b6dd0` (1.837.537 byte)
- `md5 js/chunk-vendors.js` = `91604a8880828482eec238f8f0664a9c`
- `md5 css/app.css` = `8ee522f887fb5955e41aab9036a19eed`
- Gate `check_dist_bundle.sh web/dist "bobotOfMonth"` → syntax app.js OK, syntax chunk-vendors OK,
  **modul mitt CommonJS (sehat)**, marker x4 → **OK**

---

## 3. SQL yang WAJIB dijalankan di server (urutan: SQL dulu, kode belakangan)

### 3.a Sudah ter-commit tapi BELUM ada di server (ditambahkan sesudah `4317594`)

| File | Kalau dilewat |
|---|---|
| `deploy/sql/mpp-vacancy-edit.sql` | MPP klik pensil di tab Vacancies → "Credential Required" / 403 |
| `deploy/sql/mpp-home-page.sql` | login MPP mendarat di Quota Request, bukan Dashboard |
| `deploy/sql/mpp-hide-quick-launch.sql` | widget Quick Launch tetap muncul untuk MPP |

Ketiganya sudah terdaftar di `run-all-2026-11-13.sh`.

### 3.b BELUM ter-commit — kena `*.sql` di `.gitignore` → WAJIB `git add -f`

| File | Wajib? | Kalau dilewat |
|---|---|---|
| `deploy/sql/kpi-bobot-snapshot.sql` | **WAJIB** | kolom `bobot_snap`/`target_snap` tidak ada → `get_kpi_realisasi.php` error, halaman Input Realisasi KPI blank. **Catatan: file ini sudah dipanggil `run-all-2026-11-13.sh`; karena belum di-commit, `run-all` di server akan berhenti dengan `FILE HILANG: kpi-bobot-snapshot.sql`.** |
| `deploy/sql/manpower-approval-owner-id.sql` | **WAJIB** | kolom `owner_id` + tabel `ohrm_acumatica_owner_name` tidak ada → tabel FPTK error / Owner kosong |
| `deploy/sql/acumatica-owner-name.sql` | pelengkap | isinya sama dengan `CREATE TABLE` di file di atas (idempotent) — cukup salah satu |
| `deploy/sql/bod-home-dashboard-divisi.sql` | prasyarat fitur | halaman pertama login BOD bukan Dashboard Divisi |
| `deploy/sql/bod-kpi-revoke.sql` | **hardening — JANGAN masuk run-all** | BOD masih bisa buka URL Performance langsung (menu sudah disembunyikan kode) |
| `deploy/sql/CHECK-STATUS-2026-12-01.sql` | read-only | hanya cek status, tidak mengubah apa pun |

### 3.c Sudah ada di tag `4317594` (kemungkinan sudah jalan) — pastikan lewat cek read-only

`bod-kpi-access.sql`, `dashboard-rf-widget-role.sql`, `home-page-ess-dashboard-divisi.sql`,
`manpower-owner-acumatica.sql`, `candidate-acumatica-task.sql`, `mpp-recruitment-full.sql`,
`mpp-recruitment-workflow.sql`, `supervisor-*.sql`, `user-role-*.sql`.

**Verifikasi dulu (read-only, tidak mengubah apa pun):**

```bash
cd /var/www/orangehrm
DB_NAME=$(php -r 'require "lib/confs/Conf.php"; echo (new Conf())->getDbName();')
mysql -h 127.0.0.1 -u orangehrm -p "$DB_NAME" < deploy/sql/CHECK-STATUS-2026-12-01.sql
```

15 query, tiap baris mencetak `SUDAH` / `BELUM -> nama-file.sql`. Sudah diuji di DB lokal:
semua `SUDAH`, tanpa error sintaks.

**Perubahan yang disarankan di `run-all-2026-11-13.sh`** (2 baris, supaya tidak perlu diingat manual):
`manpower-approval-owner-id.sql` dan `bod-home-dashboard-divisi.sql` — keduanya idempotent.
`bod-kpi-revoke.sql` tetap dijalankan manual setelah run-all (kebijakan, bukan prasyarat teknis).

### 3.d TEMUAN KEAMANAN — `web/_probe.php` ter-commit & sudah ada di server

`web/_probe.php` **ter-track git sejak commit baseline** (`8850a31`) dan ikut di tag `release-2026-11-04`
maupun commit `4317594` → file ini **sudah ada di server prod dan bisa diakses dari browser**
(`http://172.16.5.206/web/_probe.php`).

Isinya skrip probe lama: koneksi DB `root` tanpa password, **mengganti password user `admin` menjadi
`TempPass123!`**, login, lalu mengembalikannya. Kalau koneksi `root` di server gagal, hasilnya error
fatal (tidak merusak); kalau kebetulan berhasil, password admin sempat menjadi nilai yang diketahui
publik selama skrip berjalan. Risikonya kecil tetapi tidak ada alasan file ini ikut rilis.

**Tindakan pada rilis ini:** `git rm web/_probe.php`, lalu setelah deploy pastikan di server:
`ls -l /var/www/orangehrm/web/_probe.php` → harus *No such file or directory*.
Jangan mengetesnya dengan membuka URL-nya di prod (skrip langsung dieksekusi).


---

## 4. Urutan deploy

```bash
# 1. LAPTOP — commit + tag + push
cd /mnt/c/Users/LENOVO/Project/Backup/orangehrm_old   # (Windows: C:\Users\LENOVO\Project\Backup\orangehrm_old)
git rm web/_probe.php             # temuan keamanan, lihat 3.d
git add -A
git add -f deploy/sql/kpi-bobot-snapshot.sql deploy/sql/manpower-approval-owner-id.sql \
            deploy/sql/acumatica-owner-name.sql deploy/sql/bod-home-dashboard-divisi.sql \
            deploy/sql/bod-kpi-revoke.sql deploy/sql/CHECK-STATUS-2026-12-01.sql
git status --porcelain            # pastikan bersih & SQL muncul sebagai A
git commit -m "release 2026-12-01: KPI lock bobot/target, owner Acumatica FPTK, dashboard divisi"
git tag -a release-2026-12-01 -m "KPI lock bobot, notifikasi pengaju, owner FPTK, dashboard divisi"
git push origin development && git push origin release-2026-12-01

# 2. SERVER — backup DB
cd /var/www/orangehrm
DB_NAME=$(php -r 'require "lib/confs/Conf.php"; echo (new Conf())->getDbName();')
mysqldump -h 127.0.0.1 -u orangehrm -p --single-transaction "$DB_NAME" \
  > /var/backups/orangehrm-pre-2026-12-01-$(date +%F_%H%M).sql

# 3. SERVER — cek status (read-only), lalu SQL dari tag (tanpa mengubah working tree)
git fetch --tags
mkdir -p /tmp/sql-2026-12-01
git archive release-2026-12-01 deploy/sql | tar -x -C /tmp/sql-2026-12-01 --strip-components=2
mysql -h 127.0.0.1 -u orangehrm -p "$DB_NAME" < /tmp/sql-2026-12-01/CHECK-STATUS-2026-12-01.sql
cd /tmp/sql-2026-12-01 && ./run-all-2026-11-13.sh
mysql -h 127.0.0.1 -u orangehrm -p "$DB_NAME" < bod-kpi-revoke.sql   # hardening, manual

# 4. SERVER — kode
cd /var/www/orangehrm
./deploy/git-deploy.sh --check
./deploy/git-deploy.sh --deploy release-2026-12-01

# 5. Semua user: logout → login (menu/izin/home page dibaca dari session), lalu Ctrl+Shift+R
```

---

## 5. Verifikasi setelah deploy

1. **Bundle benar-benar terpasang:**
   ```bash
   curl -s -o /tmp/prod_app.js http://172.16.5.206/web/dist/js/app.js && md5sum /tmp/prod_app.js
   # harus faa3c261cbb6ce2ac6e58bebd41b6dd0
   ```
2. **Backend baru ada:** `curl -s -o /dev/null -w "%{http_code}\n" http://172.16.5.206/web/proxy/_kpi_lock_helper.php` → 200 (sebelumnya 404).
3. **KPI:** ubah bobot satu indikator di Setup KPI → angka KPI Ach bulan-bulan lalu **tidak berubah**;
   lonceng notifikasi di user pengaju menampilkan keputusan approve/tolak.
4. **FPTK:** tabel Manpower Request, kolom Owner berisi nama (bukan angka); modal Approval Tasks juga nama.
5. **BOD:** login → Dashboard Divisi; tabel tidak lagi punya kolom Aksi/tombol Lihat Detail;
   URL `/performance/searchKpi` langsung → tidak boleh terbuka (bod-kpi-revoke).
6. **MPP:** login → Dashboard; Quick Launch tidak ada; pensil di Vacancies membuka form edit.
7. Log: `/var/log/apache2/orangehrm-error.log`, `src/log/`, `web/proxy/*_log.txt`.

---

## 6. Rollback

```bash
cd /var/www/orangehrm
./deploy/git-deploy.sh --rollback release-2026-11-04
```

Kalau hanya UI yang bermasalah: `git checkout 4317594 -- web/dist` (bundle 23 Nov),
**jangan** `DROP COLUMN` — `bobot_snap`, `target_snap`, `owner_id` sudah berisi data user.
Mematikan fitur cukup lewat config: `ACUMATICA_OWNER_LOOKUP_ENTITY` kosong = terjemahan nama owner mati,
`KPI_EMAIL_NOTIFY_ENABLED = false` = email KPI mati; kode tetap jalan.

---

## 7. Risiko yang perlu keputusan Pak

1. **`kpi-bobot-snapshot.sql` dkk. belum pernah di-commit.** Kalau dirilis tanpa `git add -f`,
   `run-all` di server **berhenti** (`FILE HILANG`) dan kolom snapshot tidak pernah dibuat → halaman KPI error.
2. **Tiga SQL 23 Nov (`mpp-*`) tidak ada di checkout server** (ditambahkan sesudah commit yang live).
   Kalau dulu SQL-nya dijalankan manual oleh Pak, aman; kalau belum, gejalanya pensil Vacancies 403.
   `CHECK-STATUS-2026-12-01.sql` menjawab ini tanpa menebak.
3. **SQL 11-13 Nov (`dashboard-rf-widget-role`, `home-page-ess-dashboard-divisi`, `manpower-owner-acumatica`,
   `candidate-acumatica-task`, `bod-kpi-access`) belum bisa dipastikan sudah jalan di prod** — deploy
   kode 23 Nov tidak otomatis berarti SQL-nya ikut. Jalankan cek read-only dulu.
4. **Config server (gitignored) perlu diisi manual kalau fitur owner mau aktif:**
   `web/proxy/config.php` → `'acumatica' => ['owner_lookup' => ['entity' => ..., 'id_field' => ..., 'name_field' => ...]]`.
   Kosong = fitur mati (kolom Owner kembali menampilkan ID). `config.example.php` sudah diperbarui di repo.
5. **Rilis ini kecil dibanding rilis 23 Nov**, tetapi menyentuh KPI (bobot/target) dan tabel FPTK —
   dua layar yang paling sering dipakai. Uji 4 poin di bagian 5 pada data asli sebelum mengumumkan selesai.
