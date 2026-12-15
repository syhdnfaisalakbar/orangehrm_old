/**
 * apps_script_kpi_submit.gs — Web App Google Apps Script untuk menerima data
 * "Submit Final KPI" dari OrangeHRM lalu menambahkannya sebagai baris baru di
 * spreadsheet ini.
 *
 * Spreadsheet tujuan (default):
 *   https://docs.google.com/spreadsheets/d/1KNsHPaAV5SINewA4w1X2zzIDehnVVZySD0SClh1ZSRA/edit
 *
 * CARA PASANG (sekali saja):
 *   1. Buka spreadsheet di atas → menu Extensions → Apps Script.
 *   2. Hapus isi Code.gs, tempel seluruh file ini, simpan (Ctrl+S).
 *   3. Deploy → New deployment → pilih type "Web app":
 *        - Execute as       : Me
 *        - Who has access   : Anyone
 *      → Deploy → Authorize access (pilih akun Google pemilik sheet).
 *   4. Copy "Web app URL" (berakhiran /exec).
 *   5. Tempel ke web/proxy/config.php pada:
 *        'google_sheet' => ['kpi_submit_url' => 'URL_DI_SINI'],
 *
 * Data yang dikirim OrangeHRM (JSON POST):
 *   { pengaju, divisi, periode, jumlah_indikator, halaman_approval }
 *
 * Kolom spreadsheet (baris 1 dibuat otomatis kalau masih kosong):
 *   Pengaju | Divisi | Periode | Jumlah Indikator Diajukan | Halaman Approval
 */

// Kosongkan = pakai sheet pertama (gid=0). Isi nama sheet kalau mau sheet lain.
const SHEET_NAME = '';

const HEADERS = [
  'Pengaju',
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

    if (sh.getLastRow() === 0) {
      sh.appendRow(HEADERS);
      sh.getRange(1, 1, 1, HEADERS.length).setFontWeight('bold');
      sh.setFrozenRows(1);
    }

    const url = String(data.halaman_approval || '');
    sh.appendRow([
      data.pengaju || '',
      data.divisi || '',
      data.periode || '',
      data.jumlah_indikator != null && data.jumlah_indikator !== ''
        ? Number(data.jumlah_indikator)
        : '',
      url,
    ]);

    // Jadikan kolom Halaman Approval link yang bisa diklik.
    if (/^https?:\/\//i.test(url)) {
      const row = sh.getLastRow();
      const cell = sh.getRange(row, HEADERS.length);
      cell.setRichTextValue(
        SpreadsheetApp.newRichTextValue()
          .setText(url)
          .setLinkUrl(url)
          .build(),
      );
    }

    return json_({ok: true});
  } catch (err) {
    return json_({ok: false, error: String(err)});
  }
}

function doGet() {
  return json_({ok: true, info: 'KPI Submit Final KPI webhook aktif'});
}

function json_(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(
    ContentService.MimeType.JSON,
  );
}
