// The print view of a grid (Grid::export('print')): a table wider than the page is printed
// in landscape and scaled down to fit, instead of being cut at the right edge.

// The printable width of a page, with 10 mm margins: A4 or Letter, whichever is narrower.
const PORTRAIT_MM = 190;
const LANDSCAPE_MM = 257;
// Below this scale the text is too small to read: long values wrap instead.
const MIN_ZOOM = 0.5;

const PRINT_STYLE = `@page { margin: 10mm; }
body.dt-print-view { margin: 0; }
body.dt-print-view table { width: 100% !important; font-size: 10pt; }
body.dt-print-view th, body.dt-print-view td { padding: 0.25rem 0.4rem; overflow-wrap: break-word; }
@media print { body.dt-print-view thead { display: table-header-group; } body.dt-print-view tr { break-inside: avoid; } }`;

// Millimetres in CSS pixels of the given document (96 per inch).
function millimetres(doc, mm) {
  const probe = doc.createElement('div');
  probe.style.cssText = `position:absolute;visibility:hidden;width:${mm}mm`;
  doc.body.append(probe);
  const width = probe.getBoundingClientRect().width;
  probe.remove();
  return width;
}

// The narrowest the table can be laid out without breaking words.
function minContentWidth(table) {
  const { width } = table.style;
  table.style.setProperty('width', 'min-content', 'important');
  const min = table.scrollWidth;
  table.style.width = width;
  return min;
}

// Sets the print view so the table fits the page's width: landscape when portrait is too
// narrow, then a smaller scale, then long values broken anywhere.
export function fitPrintView(win) {
  const doc = win.document;
  const table = doc.querySelector('table');
  const style = doc.createElement('style');
  style.textContent = PRINT_STYLE;
  doc.head.append(style);
  if (!table) {
    return;
  }
  const fit = () => {
    table.style.zoom = '';
    doc.getElementById('caelrik-print-fit')?.remove();
    const needed = minContentWidth(table);
    const portrait = millimetres(doc, PORTRAIT_MM);
    if (needed <= portrait) {
      return;
    }
    const landscape = millimetres(doc, LANDSCAPE_MM);
    const rules = ['@page { size: landscape; }'];
    const zoom = Math.max(MIN_ZOOM, Math.min(1, landscape / needed));
    if (zoom < 1) {
      table.style.zoom = String(Math.floor(zoom * 100) / 100);
    }
    if (landscape / needed < MIN_ZOOM) {
      rules.push('body.dt-print-view th, body.dt-print-view td { overflow-wrap: anywhere; }');
    }
    const fitStyle = doc.createElement('style');
    fitStyle.id = 'caelrik-print-fit';
    fitStyle.textContent = rules.join('\n');
    doc.head.append(fitStyle);
  };
  // The page's stylesheets, copied into the print view, may still be loading: fit again
  // when they are, and just before printing.
  fit();
  win.addEventListener('load', fit);
  win.addEventListener('beforeprint', fit);
  doc.querySelectorAll('link[rel="stylesheet"]').forEach((link) => link.addEventListener('load', fit));
}
