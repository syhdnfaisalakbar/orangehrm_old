/**
 * apps_script_kpi_submit.gs — Web App Google Apps Script untuk menerima data
 * "Submit Final KPI" dari OrangeHRM lalu menambahkannya sebagai baris baru di
 * spreadsheet ini.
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
 *   { pengaju, email, divisi, periode, jumlah_indikator, halaman_approval }
 *
 * Kolom: script mencocokkan kolom berdasarkan NAMA HEADER di baris 1 (urutan
 * bebas). Header yang belum ada ditambahkan otomatis di ujung kanan.
 * Header standar: Pengaju | Email | Divisi | Periode |
 *                 Jumlah Indikator Diajukan | Halaman Approval
 */

// Kosongkan = pakai sheet pertama (gid=0). Isi nama sheet kalau mau sheet lain.
const SHEET_NAME = '';

const HEADERS = [
  'Pengaju',
  'Email',
  'Divisi',
  'Periode',
  'Jumlah Indikator Diajukan',
  'Halaman Approval',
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

    // Tambahkan header yang belum ada di spreadsheet (mis. Email) di ujung kanan.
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

    const values = {
      'Pengaju': data.pengaju || '',
      'Email': data.email || '',
      'Divisi': data.divisi || '',
      'Periode': data.periode || '',
      'Jumlah Indikator Diajukan':
        data.jumlah_indikator !== '' && data.jumlah_indikator != null
          ? Number(data.jumlah_indikator)
          : '',
      'Halaman Approval': data.halaman_approval || '',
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

    return json_({ok: true});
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
