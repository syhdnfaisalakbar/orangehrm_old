/**
 * apps_script_kpi_submit.gs — Web App Google Apps Script untuk menerima data
 * "Submit Final KPI" dari OrangeHRM lalu menambahkannya sebagai baris baru di
 * spreadsheet ini, dan meng-update kolom status_approval saat approve/reject.
 *
 * Spreadsheet tujuan (default):
 *   https://docs.google.com/spreadsheets/d/1KNsHPaAV5SINewA4w1X2zzIDehnVVZySD0SClh1ZSRA/edit
 *
 * CARA PASANG / UPDATE:
 *   1. Buka spreadsheet → Extensions → Apps Script.
 *   2. Ganti seluruh isi Code.gs dengan file ini, simpan (Ctrl+S).
 *   3. Kalau ini UPDATE dari versi lama: Deploy → Manage deployments →
 *      ikon pensil (Edit) → Version: "New version" → Deploy. (URL /exec TETAP
 *      sama, tidak perlu ganti config.php.)
 *      Kalau baru pertama kali: Deploy → New deployment → Web app →
 *      Execute as: Me, Who has access: Anyone → Deploy → Authorize.
 *   4. Copy "Web app URL" (berakhiran /exec) → tempel ke web/proxy/config.php:
 *        'google_sheet' => ['kpi_submit_url' => 'URL_DI_SINI'],
 *
 * Data yang dikirim OrangeHRM (JSON POST):
 *   { action: 'append' | 'update_status', id_pengajuan, pengaju, email, divisi,
 *     periode, jumlah_indikator, halaman_approval, status_approval, approved_by,
 *     status_email_approval }
 *   - Submit Final KPI   : action 'append'        status_approval 'Waiting'
 *   - Approve / Reject   : action 'update_status' status_approval
 *                          'Approved' / 'Rejected' + approved_by (nama approver) +
 *                          status_email_approval 'Pending' (default)
 *
 * Kolom: script mencocokkan kolom berdasarkan NAMA HEADER di baris 1 (urutan
 * bebas). Header yang belum ada ditambahkan otomatis di ujung kanan.
 * Header standar: Pengaju | Email | Divisi | Periode |
 *   Jumlah Indikator Diajukan | Halaman Approval | status_approval | approved_by |
 *   id_pengajuan | status_email_approval
 *
 * update_status mencocokkan baris lewat **id_pengajuan** (submit_batch, unik per
 * Submit Final KPI). Kalau id kosong / baris lama belum punya id, fallback ke
 * Pengaju + Divisi + Periode -> Pengaju + Periode -> Pengaju + Divisi dengan
 * status_approval masih kosong/'Waiting' (dulu 'Pending'). Kalau tetap tidak
 * ada, baris baru ditambahkan supaya informasi tidak hilang.
 */

// Kosongkan = pakai sheet pertama (gid=0). Isi nama sheet kalau mau sheet lain.
const SHEET_NAME = '';

const HEADERS = [
  'Pengaju',
  'Email',
  'Divisi',
  'Periode',
  'Jumlah Indikator Diajukan',
  'AVG Ach',
  'AVG KPI Ach',
  'Halaman Approval',
  'status_approval',
  'approved_by',
  'id_pengajuan',
  'status_email_approval',
];

function doPost(e) {
  try {
    const data = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    const ss = SpreadsheetApp.getActiveSpreadsheet();
    const sh = SHEET_NAME ? ss.getSheetByName(SHEET_NAME) : ss.getSheets()[0];
    if (!sh) return json_({ok: false, error: 'Sheet tidak ditemukan'});

    // Baris 1 = header. Kalau kosong, tulis header standar.
    if (sh.getLastRow() === 0) {
      sh.getRange(1, 1, 1, HEADERS.length).setValues([HEADERS]);
      sh.getRange(1, 1, 1, HEADERS.length).setFontWeight('bold');
      sh.setFrozenRows(1);
    }

    const lastCol = Math.max(sh.getLastColumn(), HEADERS.length);
    const headers = sh
      .getRange(1, 1, 1, lastCol)
      .getValues()[0]
      .map((h) => String(h).trim());

    // Tambahkan header yang belum ada di spreadsheet (mis. status_approval).
    let headerChanged = false;
    HEADERS.forEach((h) => {
      if (!headers.some((x) => x.toLowerCase() === h.toLowerCase())) {
        headers.push(h);
        headerChanged = true;
      }
    });
    if (headerChanged) {
      sh.getRange(1, 1, 1, headers.length).setValues([headers]);
      sh.getRange(1, 1, 1, headers.length).setFontWeight('bold');
      sh.setFrozenRows(1);
    }

    const idxOf = (name) =>
      headers.findIndex((x) => x.toLowerCase() === name.toLowerCase());
    const norm = (v) => String(v == null ? '' : v).trim().toLowerCase();
    const isOpenStatus = (v) => {
      const s = norm(v);
      return s === '' || s === 'pending' || s === 'waiting';
    };

    // --- update_status: ganti status_approval baris yang sudah ada ----------
    if (String(data.action || '') === 'update_status') {
      const status = String(data.status_approval || '');
      if (!status) return json_({ok: false, error: 'status_approval kosong'});

      const iP = idxOf('Pengaju');
      const iD = idxOf('Divisi');
      const iPer = idxOf('Periode');
      const iS = idxOf('status_approval');
      const iId = idxOf('id_pengajuan');
      const lastRow = sh.getLastRow();
      if (lastRow >= 2 && iS >= 0) {
        const rows = sh.getRange(2, 1, lastRow - 1, headers.length).getValues();
        const wantP = norm(data.pengaju);
        const wantD = norm(data.divisi);
        const wantPer = norm(data.periode);
        const wantId = norm(data.id_pengajuan);

        let hit = -1;
        // 0) UTAMA: cocok id_pengajuan (unik per Submit Final KPI).
        if (wantId !== '' && iId >= 0) {
          for (let i = rows.length - 1; i >= 0; i--) {
            if (norm(rows[i][iId]) === wantId) {
              hit = i;
              break;
            }
          }
        }
        // 1) fallback baris lama tanpa id: Pengaju + Divisi + Periode.
        if (hit < 0 && iP >= 0 && iD >= 0 && iPer >= 0) {
          for (let i = rows.length - 1; i >= 0; i--) {
            if (
              norm(rows[i][iP]) === wantP &&
              norm(rows[i][iD]) === wantD &&
              norm(rows[i][iPer]) === wantPer &&
              isOpenStatus(rows[i][iS])
            ) {
              hit = i;
              break;
            }
          }
        }
        // 2) fallback: Pengaju + Divisi, status masih terbuka.
        // 2) cocok Pengaju + Periode (baris multi-divisi: teks Divisi di sheet
        //    gabungan, jadi abaikan Divisi), status masih terbuka.
        if (hit < 0 && iP >= 0 && iPer >= 0) {
          for (let i = rows.length - 1; i >= 0; i--) {
            if (
              norm(rows[i][iP]) === wantP &&
              norm(rows[i][iPer]) === wantPer &&
              isOpenStatus(rows[i][iS])
            ) {
              hit = i;
              break;
            }
          }
        }
        // 3) fallback: Pengaju + Divisi, status masih terbuka.
        if (hit < 0 && iP >= 0 && iD >= 0) {
          for (let i = rows.length - 1; i >= 0; i--) {
            if (
              norm(rows[i][iP]) === wantP &&
              norm(rows[i][iD]) === wantD &&
              isOpenStatus(rows[i][iS])
            ) {
              hit = i;
              break;
            }
          }
        }
        if (hit >= 0) {
          sh.getRange(hit + 2, iS + 1).setValue(status);
          // Isi kolom approved_by (nama user yang approve/reject).
          const iA = idxOf('approved_by');
          if (iA >= 0 && data.approved_by != null && String(data.approved_by) !== '') {
            sh.getRange(hit + 2, iA + 1).setValue(String(data.approved_by));
          }
          // Kolom status_email_approval: default 'Pending' saat Approve/Reject.
          const iSE = idxOf('status_email_approval');
          if (iSE >= 0) {
            const se = String(data.status_email_approval || 'Pending') || 'Pending';
            sh.getRange(hit + 2, iSE + 1).setValue(se);
          }
          return json_({ok: true, updated: true, row: hit + 2});
        }
      }
      // Tidak ketemu barisnya -> lanjut append baris baru di bawah.
    }

    // --- append: tambah baris baru ------------------------------------------
    const values = {
      'Pengaju': data.pengaju || '',
      'Email': data.email || '',
      'Divisi': data.divisi || '',
      'Periode': data.periode || '',
      'Jumlah Indikator Diajukan':
        data.jumlah_indikator !== '' && data.jumlah_indikator != null
          ? Number(data.jumlah_indikator)
          : '',
      'AVG Ach': data.avg_ach || '',
      'AVG KPI Ach': data.avg_kpi_ach || '',
      'Halaman Approval': data.halaman_approval || '',
      'status_approval': data.status_approval || 'Waiting',
      'approved_by': data.approved_by || '',
      'id_pengajuan': data.id_pengajuan || '',
      'status_email_approval': data.status_email_approval || '',
    };

    // Susun nilai sesuai urutan kolom aktual di sheet (nama header, bukan posisi).
    const row = headers.map((h) => {
      const key = Object.keys(values).find(
        (k) => k.toLowerCase() === h.toLowerCase(),
      );
      return key ? values[key] : '';
    });
    sh.appendRow(row);

    // Kolom Halaman Approval jadi link yang bisa diklik.
    const url = String(data.halaman_approval || '');
    const uIdx = idxOf('Halaman Approval');
    if (uIdx >= 0 && /^https?:\/\//i.test(url)) {
      const r = sh.getLastRow();
      sh.getRange(r, uIdx + 1).setRichTextValue(
        SpreadsheetApp.newRichTextValue().setText(url).setLinkUrl(url).build(),
      );
    }

    return json_({ok: true, appended: true, row: sh.getLastRow()});
  } catch (err) {
    return json_({ok: false, error: String(err)});
  }
}

function doGet() {
  return json_({
    ok: true,
    info: 'KPI Submit Final KPI webhook aktif',
    kolom: HEADERS,
  });
}

function json_(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(
    ContentService.MimeType.JSON,
  );
}
