/**
 * Lista del súper para compartir: PDF (descargar, imprimir o mandar por WhatsApp) y texto para WhatsApp.
 */
import { jsPDF } from 'jspdf';
import autoTable from 'jspdf-autotable';
import { date, money } from '@/utils/format';
import { AREAS, areaInfo, qtyText } from '@/utils/super';

/** Renglones agrupados por tienda o por pasillo, en el orden del recorrido. */
export function shareGroups(list, stores, { groupBy = 'area', includeChecked = false } = {}) {
  const items = list.items.filter((i) => includeChecked || !i.checked || list.status !== 'abierta');
  const map = new Map();
  const storeOrder = [...stores.map((s) => `s${s.id}`), 's0'];
  for (const i of items) {
    const key = groupBy === 'store' ? `s${i.store_id ?? 0}` : i.area || 'otros';
    if (!map.has(key)) {
      const s = stores.find((x) => `s${x.id}` === key);
      map.set(key, { key, title: groupBy === 'store' ? s?.name || 'Sin tienda' : areaInfo(key).title, items: [] });
    }
    map.get(key).items.push(i);
  }
  const order = groupBy === 'store' ? storeOrder : Object.keys(AREAS);
  return [...map.values()]
    .sort((a, b) => order.indexOf(a.key) - order.indexOf(b.key))
    .map((g) => ({ ...g, items: g.items.sort((a, b) => a.name.localeCompare(b.name, 'es')), total: g.items.reduce((s, i) => s + sub(i), 0) }));
}

const sub = (i) => i.qty * (i.estimated_price ?? 0);
const qtyOf = (i) => (i.unit === 'pza' ? `${Number(i.qty).toLocaleString('es-MX')}` : qtyText(i.qty, i.unit));
/** Marca corta: "Cloro · Cloralex" en "Cloro 3.75 L" → "Cloralex"; "Uso general · Ariel" → "Ariel (uso general)". */
function brandOf(i) {
  if (!i.brand) return '';
  const k = i.brand.indexOf(' · ');
  if (k < 0) return i.brand;
  const [variant, brand] = [i.brand.slice(0, k), i.brand.slice(k + 3)];
  return i.name.toLowerCase().includes(variant.toLowerCase()) ? brand : `${brand} (${variant.toLowerCase()})`;
}

/** Las fuentes del PDF solo traen caracteres latinos: cambia los que no (≈, –, ★). */
const safe = (s) => String(s ?? '').replace(/[–—]/g, '-').replace(/≈/g, '~').replace(/[★☆]/g, '*').replace(/[^\x20-\xFF\n]/g, '');

/** Crea el PDF. opts: { prices: bool, groupBy, includeChecked, stores }. */
export function listPdf(list, stores, opts = {}) {
  const prices = opts.prices !== false;
  const groups = shareGroups(list, stores, opts);
  const doc = new jsPDF({ unit: 'pt', format: 'letter' });
  const W = doc.internal.pageSize.getWidth();
  const M = 40;

  // Encabezado
  doc.setFont('helvetica', 'bold').setFontSize(18).setTextColor(30, 79, 216);
  doc.text(safe('Lista del súper'), M, 50);
  doc.setFont('helvetica', 'normal').setFontSize(11).setTextColor(60);
  doc.text(safe(`${list.name} · ${date(list.date)}`), M, 68);
  const count = groups.reduce((n, g) => n + g.items.length, 0);
  const total = groups.reduce((s, g) => s + g.total, 0);
  doc.setFontSize(10).setTextColor(110);
  doc.text(safe(`${count} producto(s)${prices ? ` · Estimado ${money(total)}` : ''}`), W - M, 50, { align: 'right' });
  doc.setDrawColor(220).line(M, 80, W - M, 80);

  let y = 92;
  for (const g of groups) {
    autoTable(doc, {
      startY: y,
      margin: { left: M, right: M },
      head: [[{ content: safe(g.title.toUpperCase()), colSpan: prices ? 4 : 3, styles: { halign: 'left' } },
        ...(prices ? [{ content: g.total ? safe(money(g.total)) : '', styles: { halign: 'right' } }] : [])]],
      body: g.items.map((i) => [
        '',
        safe(i.name) + (brandOf(i) ? `\n${safe(brandOf(i))}` : ''),
        safe(qtyOf(i)),
        ...(prices ? [i.estimated_price !== null ? safe(money(i.estimated_price)) : '-', i.estimated_price !== null ? safe(money(sub(i))) : '-'] : []),
      ]),
      theme: 'plain',
      styles: { fontSize: 10, cellPadding: { top: 5, bottom: 5, left: 4, right: 4 }, textColor: 40, valign: 'middle' },
      headStyles: { fontStyle: 'bold', fontSize: 9, textColor: 90, fillColor: [241, 245, 249] },
      columnStyles: {
        0: { cellWidth: 22 },
        2: { cellWidth: 60, halign: 'center' },
        ...(prices ? { 3: { cellWidth: 70, halign: 'right' }, 4: { cellWidth: 75, halign: 'right', fontStyle: 'bold' } } : {}),
      },
      // Cuadrito para palomear y la marca en gris.
      didParseCell: (d) => {
        if (d.section === 'body' && d.column.index === 1) d.cell.styles.fontStyle = 'normal';
      },
      didDrawCell: (d) => {
        if (d.section === 'body' && d.column.index === 0) {
          doc.setDrawColor(120).setLineWidth(0.8).rect(d.cell.x + 5, d.cell.y + d.cell.height / 2 - 5.5, 11, 11);
        }
        if (d.section === 'body') {
          doc.setDrawColor(232).setLineWidth(0.5).line(d.cell.x, d.cell.y + d.cell.height, d.cell.x + d.cell.width, d.cell.y + d.cell.height);
        }
      },
    });
    y = doc.lastAutoTable.finalY + 14;
  }

  if (!groups.length) {
    doc.setFontSize(11).setTextColor(120).text(safe('La lista está vacía.'), M, y + 10);
  } else if (prices) {
    if (y > doc.internal.pageSize.getHeight() - 60) {
      doc.addPage();
      y = 50;
    }
    doc.setFont('helvetica', 'bold').setFontSize(12).setTextColor(30);
    doc.text(safe(`Total estimado: ${money(total)}`), W - M, y + 6, { align: 'right' });
    doc.setFont('helvetica', 'normal').setFontSize(8).setTextColor(140);
    doc.text(safe('Precios estimados con tus últimas compras; pueden variar en la tienda.'), W - M, y + 20, { align: 'right' });
  }

  // Pie con número de página
  const pages = doc.getNumberOfPages();
  for (let p = 1; p <= pages; p++) {
    doc.setPage(p);
    doc.setFontSize(8).setTextColor(150);
    doc.text(safe(`Mis Gastos · ${list.name}`), M, doc.internal.pageSize.getHeight() - 20);
    doc.text(`${p} / ${pages}`, W - M, doc.internal.pageSize.getHeight() - 20, { align: 'right' });
  }
  return doc;
}

export const pdfName = (list) => `Lista ${list.name}`.replace(/[\\/:*?"<>|]/g, '-').replace(/\s+/g, ' ').trim() + '.pdf';

/** Texto para WhatsApp: *negritas* por grupo y ▫️ para palomear. */
export function listText(list, stores, opts = {}) {
  const prices = opts.prices !== false;
  const groups = shareGroups(list, stores, opts);
  const total = groups.reduce((s, g) => s + g.total, 0);
  const lines = [`🛒 *${list.name}*`, ''];
  for (const g of groups) {
    lines.push(`*${g.title}*`);
    for (const i of g.items) {
      const brand = brandOf(i) ? ` (${brandOf(i)})` : '';
      const price = prices && i.estimated_price !== null ? ` - ${money(sub(i))}` : '';
      lines.push(`▫️ ${qtyOf(i)} × ${i.name}${brand}${price}`);
    }
    lines.push('');
  }
  if (prices && groups.length) lines.push(`💰 Total estimado: *${money(total)}*`);
  return lines.join('\n').trim();
}
