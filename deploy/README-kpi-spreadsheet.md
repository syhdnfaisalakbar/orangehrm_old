# Push "Submit Final KPI" ke Google Spreadsheet

Saat user menekan **Submit Final KPI** di menu Performance → Input Realisasi KPI,
selain menyimpan data & notifikasi Google Chat, aplikasi mengirim satu baris ke
spreadsheet:

https://docs.google.com/spreadsheets/d/1KNsHPaAV5SINewA4w1X2zzIDehnVVZySD0SClh1ZSRA/edit?gid=0#gid=0

Kolom yang diisi (baris 1 = header, dibuat otomatis). Script mencocokkan kolom
berdasarkan NAMA HEADER, jadi urutan kolom bebas dan header baru (mis. Email)
ditambahkan otomatis di ujung kanan:

| Pengaju | Email | Divisi | Periode | Jumlah Indikator Diajukan | AVG Ach | AVG KPI Ach | Halaman Approval | status_approval | approved_by | id_pengajuan | status_email_approval |
|---|---|---|---|---|---|---|---|---|---|

Contoh isi: `Syahdan Akbar | syahdan.faisal@aditya.co.id | QM | Januari - November 2026 | 2 | http://…/performance/approvalKpi`

Email = `emp_work_email` user yang login (kalau kosong pakai `emp_oth_email`).
Periode ditulis rentang: "Januari - November 2026" (satu bulan: "Desember 2026").

Kolom `AVG Ach` & `AVG KPI Ach` (kolom F & G, permintaan Pak 2026-12-17):
- Dihitung hanya dari indikator & bulan yang diajukan pada Submit Final KPI itu.
- `AVG Ach` = rata-rata Ach% bulan yang diajukan per indikator, lalu dirata-rata antar indikator unik.
- `AVG KPI Ach` = jumlah (total `kpi_ach` bulan yang diajukan / jumlah bulan jadwal setahun: Bulanan 12 / Triwulan 4 / Semester 2 / Annual 1) per indikator unik.
- Format teks persen 2 desimal, mis. `85.50%` / `2.83%`.
- Apps Script mencocokkan kolom lewat nama header; paste ulang `apps_script_kpi_submit.gs` + Deploy → New version wajib supaya kolom baru ikut terisi.

Kolom `status_approval` & `approved_by`:
- Submit Final KPI -> baris baru dengan status_approval = `Waiting` (dulu `Pending`).
- Approve / Reject di tab Approval (role BOD/admin) -> baris pengajuan yang sama
  di-update: `status_approval` jadi `Approved` / `Rejected`, dan `approved_by`
  diisi nama user yang klik Approve/Reject (permintaan Pak 2026-12-16).
  Tidak menambah baris baru; pencocokan UTAMA lewat `id_pengajuan` (submit_batch
  unik per Submit Final KPI; diisi otomatis saat submit). Baris lama tanpa id:
  fallback Pengaju+Divisi+Periode -> Pengaju+Periode -> Pengaju+Divisi.
  Saat Approve/Reject kolom `status_email_approval` juga diisi default `Pending`
  (bukan saat Submit Final KPI) — permintaan Pak 2026-12-16.
- Kalau kolom `approved_by` belum ada di sheet, Apps Script menambahkannya
  otomatis di kanan header saat request pertama masuk.
- Script versi ini wajib di-paste ulang + Deploy "New version" (URL /exec tetap).

Satu klik Submit = satu baris (kalau submit 2 bulan sekaligus, periode digabung
koma dan jumlah = total baris yang diajukan pada klik itu).

## Sekali pasang (di Google, ±2 menit)

1. Buka spreadsheet di atas → menu **Extensions → Apps Script**.
2. Hapus isi `Code.gs`, tempel seluruh isi `deploy/apps_script_kpi_submit.gs`, simpan.
3. Kalau UPDATE dari versi lama: **Deploy → Manage deployments → ikon pensil
   (Edit) → Version: New version → Deploy** (URL `/exec` tetap sama, config
   tidak perlu diubah). Kalau pertama kali: **Deploy → New deployment → Web app**:
   - Execute as: **Me**
   - Who has access: **Anyone**
   - Deploy → Authorize access (akun pemilik sheet).
4. Copy **Web app URL** (berakhiran `/exec`).
5. Tempel ke `web/proxy/config.php` (di folder app yang dipakai Apache):

   ```php
   'google_sheet' => [
       'kpi_submit_url' => 'https://script.google.com/macros/s/XXXX/exec',
   ],
   ```

   Lokal: `C:\xampp\htdocs\orangehrm\web\proxy\config.php`.
   Server: `config.php` di server juga (file ini tidak ikut git).

Selesai — tidak ada perubahan di sisi tampilan.

## Catatan

- Best-effort: kalau URL belum diisi / Google error / internet mati, Submit Final
  KPI tetap sukses; kegagalan hanya masuk `error_log` PHP (`[kpi-sheet] ...`).
- Kalau sheet belum ada header, Apps Script menulis header di baris 1 (bold, freeze).
- Kolom Halaman Approval dibuat jadi link yang bisa diklik.
- Kalau mau uji coba dulu tanpa mengisi sheet asli, arahkan `kpi_submit_url` ke
  URL lain yang menerima POST JSON.
- Kode PHP: `web/proxy/_google_sheet.php` (dipanggil dari `save_kpi_realisasi.php`
  dan `update_approval.php` lewat `google_sheet_sync_approval()`).
