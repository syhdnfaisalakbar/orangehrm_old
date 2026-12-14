/**
 * xlsReport.js — generator file .xls (Excel 97-2003 XML Spreadsheet) TANPA
 * dependency, dipakai tombol "Export" di halaman Input Realisasi KPI
 * (permintaan Pak 2026-12-14: format file harus .xls, bukan .csv).
 *
 * Kenapa SpreadsheetML 2003: satu file XML yang dibuka Excel/WPS/LibreOffice
 * sebagai workbook asli — header berwarna, angka tetap angka (bisa dijumlah),
 * freeze pane + AutoFilter jalan, dan tetap zero-dep (tanpa ZIP seperti .xlsx).
 *
 * Pemakaian:
 *   import {downloadXls, XLS_STYLE} from '../utils/xlsReport';
 *   downloadXls({
 *     fileName: 'Report.xls',
 *     sheetName: 'Sheet1',
 *     columns: [{title: 'Indikator', width: 38}],   // width dalam karakter
 *     rows: [[{v: 'Header', s: XLS_STYLE.HEADER}], ['teks', 12.5]],
 *     freezeRows: 1,
 *   });
 *
 * Sel boleh nilai primitif (string/number) atau {v, s} dengan s = XLS_STYLE.
 */

export const XLS_STYLE = {
  DEFAULT: 'sDefault',
  HEADER: 'sHeader',
  CELL: 'sCell',
  NUM: 'sNum',
  PCT: 'sPct',
  TOTAL: 'sTotal',
  TOTAL_NUM: 'sTotalNum',
  TOTAL_PCT: 'sTotalPct',
};

const MIME = 'application/vnd.ms-excel';

const esc = (s) =>
  String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&apos;');

const BORDER =
  '<Borders>' +
  ['Left', 'Top', 'Right', 'Bottom']
    .map(
      (s) =>
        `<Border ss:Position="${s}" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#BFBFBF"/>`,
    )
    .join('') +
  '</Borders>';

const STYLES =
  '<Styles>' +
  '<Style ss:ID="sDefault" ss:Name="Normal">' +
  '<Alignment ss:Vertical="Bottom"/>' +
  '<Font ss:FontName="Calibri" ss:Size="10"/>' +
  '</Style>' +
  '<Style ss:ID="sHeader">' +
  '<Alignment ss:Horizontal="Center" ss:Vertical="Center" ss:WrapText="1"/>' +
  '<Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>' +
  '<Interior ss:Color="#1F4E79" ss:Pattern="Solid"/>' +
  BORDER +
  '</Style>' +
  '<Style ss:ID="sCell">' +
  '<Alignment ss:Vertical="Center" ss:WrapText="1"/>' +
  '<Font ss:FontName="Calibri" ss:Size="10"/>' +
  BORDER +
  '</Style>' +
  '<Style ss:ID="sNum">' +
  '<Alignment ss:Horizontal="Right" ss:Vertical="Center"/>' +
  '<Font ss:FontName="Calibri" ss:Size="10"/>' +
  '<NumberFormat ss:Format="General"/>' +
  BORDER +
  '</Style>' +
  '<Style ss:ID="sPct">' +
  '<Alignment ss:Horizontal="Right" ss:Vertical="Center"/>' +
  '<Font ss:FontName="Calibri" ss:Size="10"/>' +
  '<NumberFormat ss:Format="0.00&quot;%&quot;"/>' +
  BORDER +
  '</Style>' +
  '<Style ss:ID="sTotal">' +
  '<Alignment ss:Vertical="Center"/>' +
  '<Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/>' +
  '<Interior ss:Color="#D9E1F2" ss:Pattern="Solid"/>' +
  BORDER +
  '</Style>' +
  '<Style ss:ID="sTotalNum">' +
  '<Alignment ss:Horizontal="Right" ss:Vertical="Center"/>' +
  '<Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/>' +
  '<Interior ss:Color="#D9E1F2" ss:Pattern="Solid"/>' +
  '<NumberFormat ss:Format="General"/>' +
  BORDER +
  '</Style>' +
  '<Style ss:ID="sTotalPct">' +
  '<Alignment ss:Horizontal="Right" ss:Vertical="Center"/>' +
  '<Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/>' +
  '<Interior ss:Color="#D9E1F2" ss:Pattern="Solid"/>' +
  '<NumberFormat ss:Format="0.00&quot;%&quot;"/>' +
  BORDER +
  '</Style>' +
  '</Styles>';

/** Satu `<Cell>`; sel kosong tetap ditulis supaya border/gaya rata. */
const cellXml = (cell) => {
  const obj = cell !== null && typeof cell === 'object' ? cell : {v: cell};
  const style = obj.s || XLS_STYLE.CELL;
  const v = obj.v;
  if (v === null || v === undefined || v === '') {
    return `<Cell ss:StyleID="${style}"/>`;
  }
  const isNum = typeof v === 'number' && Number.isFinite(v);
  return `<Cell ss:StyleID="${style}"><Data ss:Type="${
    isNum ? 'Number' : 'String'
  }">${isNum ? v : esc(v)}</Data></Cell>`;
};

const sheetName = (name) =>
  String(name || 'Sheet1')
    .replace(/[[\]:*?/\\]/g, ' ')
    .slice(0, 31) || 'Sheet1';

export const buildXls = ({
  sheetName: name = 'Sheet1',
  columns = [],
  rows = [],
  freezeRows = 1,
  autoFilter = true,
}) => {
  const jumlahKolom = Math.max(
    1,
    columns.length,
    ...rows.map((r) => (Array.isArray(r) ? r.length : 0)),
  );
  const kolomXml = Array.from({length: jumlahKolom}, (_, i) => {
    const w = columns[i] && columns[i].width ? columns[i].width : 14;
    // Satuan ss:Width = poin (1 karakter ~ 6.5 poin pada Calibri 10).
    return `<Column ss:AutoFitWidth="0" ss:Width="${Math.round(w * 6.5)}"/>`;
  }).join('');
  const barisXml = rows
    .map((r) => {
      const cells = Array.isArray(r) ? r : [r];
      return `<Row>${cells.map(cellXml).join('')}</Row>`;
    })
    .join('');

  const freeze =
    freezeRows > 0
      ? '<FreezePanes/><FrozenNoSplit/>' +
        `<SplitHorizontal>${freezeRows}</SplitHorizontal>` +
        `<TopRowBottomPane>${freezeRows}</TopRowBottomPane>` +
        '<ActivePane>2</ActivePane>'
      : '';
  const filter = autoFilter
    ? `<AutoFilter x:Range="R1C1:R${rows.length}C${jumlahKolom}" xmlns="urn:schemas-microsoft-com:office:excel"/>`
    : '';

  return (
    '<?xml version="1.0" encoding="UTF-8"?>\n' +
    '<?mso-application progid="Excel.Sheet"?>\n' +
    '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' +
    ' xmlns:o="urn:schemas-microsoft-com:office:office"' +
    ' xmlns:x="urn:schemas-microsoft-com:office:excel"' +
    ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"' +
    ' xmlns:html="http://www.w3.org/TR/REC-html40">' +
    '<DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">' +
    '<Version>16.00</Version>' +
    '</DocumentProperties>' +
    STYLES +
    `<Worksheet ss:Name="${esc(sheetName(name))}">` +
    `<Table ss:DefaultRowHeight="15">${kolomXml}${barisXml}</Table>` +
    '<WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">' +
    '<PageSetup><Layout x:Orientation="Landscape"/></PageSetup>' +
    '<FitToPage/>' +
    '<Print><ValidPrinterInfo/><PaperSizeIndex>9</PaperSizeIndex><Scale>55</Scale></Print>' +
    '<Selected/>' +
    freeze +
    '<ProtectObjects>False</ProtectObjects>' +
    '<ProtectScenarios>False</ProtectScenarios>' +
    '</WorksheetOptions>' +
    filter +
    '</Worksheet>' +
    '</Workbook>'
  );
};

/** Unduh file .xls (Excel XML Spreadsheet 2003). */
export const downloadXls = (opts) => {
  const xml = buildXls(opts);
  const blob = new Blob([xml], {type: `${MIME};charset=utf-8;`});
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = opts.fileName || 'Report.xls';
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
};
