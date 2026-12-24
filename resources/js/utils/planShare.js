/**
 * Plan de una quincena para compartir: texto para WhatsApp y PDF (descargar, imprimir o compartir).
 */
import { jsPDF } from 'jspdf';
import autoTable from 'jspdf-autotable';
import { money, parseDate, shortDate } from '@/utils/format';

const fmt = (s, o) => parseDate(s).toLocaleDateString('es-MX', o);
export function periodLabel(p) {
  const a = parseDate(p.from);
  const b = parseDate(p.to);
  return a.getMonth() === b.getMonth()
    ? `${a.getDate()} al ${b.getDate()} de ${fmt(p.to, { month: 'long' })}`
    : `${fmt(p.from, { day: 'numeric', month: 'short' })} al ${fmt(p.to, { day: 'numeric', month: 'short' })}`;
}
export const STATUS_TEXT = { deficit: 'No alcanza', justa: 'Justa', bien: 'Bien' };
const statusOf = (p) => (p.status === 'deficit' ? 'No alcanza' : p.status === 'justa' ? 'Justa' : p.heavy ? 'Pesada' : 'Bien');

/** Renglones del plan: lo que entra y lo que sale, en orden. */
export function planRows(p, { details = true } = {}) {
  const incomes = [
    ...p.income.received_items.map((r) => ({ name: r.description, date: r.date, amount: r.amount, state: 'recibido' })),
    ...p.income.expected.map((e) => ({ name: e.name, date: e.date, amount: e.amount, state: e.late ? 'atrasado' : 'por llegar' })),
  ];
  const payments = p.items.map((it) => ({
    name: it.name, date: it.date, amount: it.amount,
    state: it.overdue ? 'atrasado' : it.via_card ? 'con tarjeta' : it.via_saved ? 'ya apartado' : '',
    counts: !it.via_card && !it.via_saved,
  }));
  const others = [
    p.current && p.spent ? { key: 'spent', name: 'Ya gastado', amount: p.spent } : null,
    p.super.pending ? { key: 'super', name: 'Súper', amount: p.super.pending } : null,
    p.goals.pending ? { key: 'goals', name: 'Apartar para metas', amount: p.goals.pending } : null,
    p.events.pending ? { key: 'events', name: 'Apartar para eventos del año', amount: p.events.pending } : null,
    p.usual.left ? { key: 'usual', name: 'Gasto del día a día', amount: p.usual.left } : null,
  ].filter(Boolean);
  return { incomes, payments: details ? payments : [], others, status: statusOf(p) };
}

const ICON = { spent: '💸', super: '🛒', goals: '🐷', events: '🎉', usual: '☕' };

/** Texto para WhatsApp con *negritas*. */
export function planText(p, opts = {}) {
  const { incomes, payments, others, status } = planRows(p, opts);
  const L = [`📅 *Plan de la quincena*`, `${periodLabel(p)}`, ''];
  L.push(`${p.free_after_usual < 0 ? '🔴' : status === 'Bien' ? '🟢' : '🟡'} *${p.current ? 'Te queda' : 'Te quedaría'}: ${money(p.free_after_usual)}* (${status})`, '');

  L.push(`*Ingresos*  +${money(p.income.total)}`);
  if (!incomes.length) L.push('_Sin ingresos en esta quincena_');
  for (const r of incomes) L.push(`${r.state === 'recibido' ? '✅' : r.state === 'atrasado' ? '⚠️' : '🕐'} ${shortDate(r.date)} · ${r.name} ${money(r.amount)}${r.state === 'por llegar' ? '' : ` _(${r.state})_`}`);
  L.push('');

  L.push(`*Pagos*  −${money(p.committed)}`);
  if (opts.details !== false) {
    if (!payments.length) L.push('_Sin pagos en esta quincena_');
    for (const r of payments) {
      const icon = r.state === 'atrasado' ? '⚠️' : r.state === 'con tarjeta' ? '💳' : r.state === 'ya apartado' ? '🐷' : '▫️';
      const amt = r.amount !== null ? money(r.amount) : 'sin monto';
      L.push(`${icon} ${shortDate(r.date)} · ${r.name} ${r.counts ? amt : `~${amt}~`}${r.state ? ` _(${r.state})_` : ''}`);
    }
  }
  L.push('');
  for (const o of others) L.push(`${ICON[o.key]} ${o.name}  −${money(o.amount)}`);
  if (others.length) L.push('');
  L.push(`💰 *${p.current ? 'Te queda' : 'Te quedaría'}: ${money(p.free_after_usual)}*`);
  if (p.free_after_usual < 0) L.push(`_Faltan ${money(-p.free_after_usual)}: pasa algún pago a otra quincena o recorta algo._`);
  return L.join('\n');
}

/** Las fuentes del PDF solo traen caracteres latinos. */
const safe = (s) => String(s ?? '').replace(/[–—]/g, '-').replace(/[^\x20-\xFF\n]/g, '');

export function planPdf(p, opts = {}) {
  const { incomes, payments, others, status } = planRows(p, opts);
  const doc = new jsPDF({ unit: 'pt', format: 'letter' });
  const W = doc.internal.pageSize.getWidth();
  const M = 40;
  const red = p.free_after_usual < 0;
  doc.setFont('helvetica', 'bold').setFontSize(18).setTextColor(30, 79, 216).text('Plan de la quincena', M, 50);
  doc.setFont('helvetica', 'normal').setFontSize(11).setTextColor(60).text(safe(periodLabel(p)), M, 68);
  doc.setFontSize(10).setTextColor(110).text(safe(p.current ? 'Te queda' : 'Te quedaria'), W - M, 44, { align: 'right' });
  doc.setFont('helvetica', 'bold').setFontSize(20).setTextColor(...(red ? [211, 47, 47] : status === 'Bien' ? [46, 125, 50] : [239, 108, 0]))
    .text(safe(money(p.free_after_usual)), W - M, 66, { align: 'right' });
  doc.setDrawColor(220).line(M, 80, W - M, 80);

  let y = 92;
  const table = (title, total, body) => {
    autoTable(doc, {
      startY: y, margin: { left: M, right: M }, theme: 'plain',
      head: [[{ content: safe(title.toUpperCase()), colSpan: 3 }, { content: safe(total), styles: { halign: 'right' } }]],
      body: body.length ? body : [[{ content: 'Nada en esta quincena', colSpan: 4, styles: { textColor: 140 } }]],
      styles: { fontSize: 10, cellPadding: 5, textColor: 40 },
      headStyles: { fontStyle: 'bold', fontSize: 9, textColor: 90, fillColor: [241, 245, 249] },
      columnStyles: { 0: { cellWidth: 60 }, 2: { cellWidth: 90, textColor: 120, fontSize: 9 }, 3: { cellWidth: 90, halign: 'right' } },
    });
    y = doc.lastAutoTable.finalY + 14;
  };
  table('Ingresos', `+ ${money(p.income.total)}`, incomes.map((r) => [safe(shortDate(r.date)), safe(r.name), safe(r.state), safe(money(r.amount))]));
  if (opts.details !== false) {
    table('Pagos', `- ${money(p.committed)}`, payments.map((r) => [safe(shortDate(r.date)), safe(r.name), safe(r.state),
      r.amount !== null ? safe((r.counts ? '' : '(') + money(r.amount) + (r.counts ? '' : ')')) : 'sin monto']));
  } else {
    table('Pagos', `- ${money(p.committed)}`, []);
  }
  table('Otros gastos y apartados', '', others.map((o) => ['', safe(o.name), '', safe(`- ${money(o.amount)}`)]));

  doc.setFont('helvetica', 'bold').setFontSize(13).setTextColor(30)
    .text(safe(`${p.current ? 'Te queda' : 'Te quedaria'}: ${money(p.free_after_usual)}  (${status})`), W - M, y + 6, { align: 'right' });
  if (payments.some((r) => !r.counts)) {
    doc.setFont('helvetica', 'normal').setFontSize(8).setTextColor(140)
      .text(safe('Entre parentesis: pagos con tarjeta o ya apartados, no se descuentan otra vez.'), W - M, y + 20, { align: 'right' });
  }
  doc.setFontSize(8).setTextColor(150).text('Mis Gastos', M, doc.internal.pageSize.getHeight() - 20);
  return doc;
}

export const planPdfName = (p) => `Plan quincena ${p.from}.pdf`;
