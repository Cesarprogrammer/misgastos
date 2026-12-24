/** Súper: áreas del catálogo (en el orden de un recorrido típico de la tienda) y unidades. */
export const AREAS = {
    frutas: { title: 'Frutas y verduras', icon: 'mdi-fruit-cherries', color: '#16A34A' },
    panaderia: { title: 'Tortillería y panadería', icon: 'mdi-baguette', color: '#B45309' },
    carnes: { title: 'Carnes y salchichonería', icon: 'mdi-food-drumstick', color: '#DC2626' },
    lacteos: { title: 'Lácteos y huevo', icon: 'mdi-cheese', color: '#D97706' },
    despensa: { title: 'Despensa', icon: 'mdi-basket', color: '#1E4FD8' },
    bebidas: { title: 'Bebidas', icon: 'mdi-bottle-soda', color: '#0891B2' },
    lavanderia: { title: 'Lavandería', icon: 'mdi-washing-machine', color: '#4F46E5' },
    limpieza: { title: 'Limpieza del hogar', icon: 'mdi-spray-bottle', color: '#7C3AED' },
    higiene: { title: 'Higiene personal', icon: 'mdi-toothbrush', color: '#DB2777' },
    bebe: { title: 'Bebé', icon: 'mdi-baby-bottle-outline', color: '#0F9D8A' },
    mascotas: { title: 'Mascotas', icon: 'mdi-paw', color: '#65A30D' },
    otros: { title: 'Otros', icon: 'mdi-dots-horizontal-circle', color: '#64748B' },
};
export const AREA_ITEMS = Object.entries(AREAS).map(([value, a]) => ({ value, ...a }));
export const areaInfo = (a) => AREAS[a] || AREAS.otros;

export const UNITS = [
    { value: 'pza', title: 'Pieza / paquete' },
    { value: 'kg', title: 'Kilo' },
    { value: 'L', title: 'Litro' },
];

/** "2 pza", "1.5 kg". */
export const qtyText = (qty, unit = 'pza') => `${Number(qty).toLocaleString('es-MX', { maximumFractionDigits: 2 })} ${unit}`;

/** Diferencia real vs estimado en %, con signo. */
export const diffPct = (real, est) => (est > 0 ? (real / est - 1) * 100 : null);

/** Semáforo de salud de la guía de compra (de la más a la menos saludable). */
export const HEALTH = {
    recomendado: { label: 'Recomendado', short: 'Saludable', color: 'success', icon: 'mdi-heart' },
    moderado: { label: 'Con moderación', short: 'Moderación', color: 'warning', icon: 'mdi-scale-balance' },
    ocasional: { label: 'De vez en cuando', short: 'Ocasional', color: 'error', icon: 'mdi-alert-circle-outline' },
};
export const healthRank = (level) => ({ recomendado: 0, moderado: 1, ocasional: 2 })[level] ?? 3;

/** Texto para buscar un producto: nombre, tamaño, tu marca y todas las marcas de su guía ("ariel" encuentra el detergente). */
export const searchText = (p) => [p.name, p.presentation, p.brand,
  ...(p.guide?.options || []).flatMap((o) => [o.variant, ...o.brands])].filter(Boolean).join(' ').toLowerCase()
  .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
export const normalize = (q) => (q || '').toLowerCase().trim().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

/** "Ariel, Persil, Ace…": las primeras marcas de la guía, para saber qué hay sin abrir el producto. */
export const brandHint = (p, n = 3) => {
  const all = [...new Set((p.guide?.options || []).flatMap((o) => o.brands))];
  return all.length ? all.slice(0, n).join(', ') + (all.length > n ? '…' : '') : '';
};

/** Texto de la marca elegida a partir de una opción de la guía: "Descremada · Lala". */
export const brandText = (variant, brand) => [variant, brand].filter(Boolean).join(' · ');

// ---- Presentaciones: precio por litro / kilo / rollo (igual que App\Support\Size) ----

const MEASURE = (n, u) => {
  if (!(n > 0)) return null;
  if (u === 'ml') return { amount: n / 1000, unit: 'L', noun: 'litro' };
  if (['l', 'lt', 'litro', 'litros'].includes(u)) return { amount: n, unit: 'L', noun: 'litro' };
  if (['g', 'gr'].includes(u)) return { amount: n / 1000, unit: 'kg', noun: 'kilo' };
  return { amount: n, unit: 'kg', noun: 'kilo' };
};
const NOUNS = { pieza: 'pieza', rollo: 'rollo', bolsa: 'bolsa', lata: 'lata', tableta: 'tableta', sobre: 'sobre', toalla: 'toalla', cápsula: 'cápsula', capsula: 'cápsula' };

/** "3.75 L" → { amount: 3.75, unit: 'L', noun: 'litro' }; "12 rollos" → 12 rollos; "6 × 1 L" → 6 L. Null si no se entiende. */
export function parseSize(text) {
  if (!text) return null;
  const t = String(text).toLowerCase().replace(/,/g, '.').trim();
  if (/(^|\s)(kg|kilo)$/.test(t) && !/\d/.test(t)) return MEASURE(1, 'kg');
  if (/^(l|litro)$/.test(t)) return MEASURE(1, 'l');
  const num = '(\\d+(?:\\.\\d+)?)';
  let m = t.match(new RegExp(`${num}\\s*[x×]\\s*${num}\\s*(ml|l|lt|litros?|g|gr|kg|kilos?)\\b`));
  if (m) {
    const one = MEASURE(Number(m[2]), m[3]);
    return one ? { ...one, amount: Number(m[1]) * one.amount } : null;
  }
  m = t.match(new RegExp(`${num}\\s*(ml|l|lt|litros?|g|gr|kg|kilos?)\\b`));
  if (m) return MEASURE(Number(m[1]), m[2]);
  m = t.match(new RegExp(`${num}\\s*(rollos?|piezas?|pzas?|bolsas?|latas?|tabletas?|sobres?|toallas?|cápsulas?|capsulas?)(?![a-zá-ú])`));
  if (m) {
    const n = m[2].replace(/^pzas?$/, 'pieza').replace(/s$/, '');
    return { amount: Number(m[1]), unit: 'pza', noun: NOUNS[n] || 'pieza' };
  }
  return null;
}

/** Precio por unidad: { value, noun } ("$16.53 por litro") o null. */
export function unitPrice(price, presentation) {
  const s = parseSize(presentation);
  return s && price > 0 ? { value: price / s.amount, noun: s.noun } : null;
}

/** Lleva un precio de una presentación a otra comparable (1 L → 3.75 L). Null si no se puede. */
export function scalePrice(price, from, to) {
  if ((from || null) === (to || null)) return price;
  const a = parseSize(from);
  const b = parseSize(to);
  if (!a || !b || a.unit !== b.unit || (a.unit === 'pza' && a.noun !== b.noun)) return null;
  return Math.round((price / a.amount) * b.amount * 100) / 100;
}

/** Qué tan distintos son dos tamaños (0 = iguales, siempre menos de 1). */
function sizeDistance(a, b) {
  const x = parseSize(a);
  const y = parseSize(b);
  if (a === b || !x || !y) return 0;
  const d = Math.abs(Math.log(x.amount / y.amount));
  return d / (1 + d);
}

/**
 * Estimado con el precio registrado que más se parezca: mismo tamaño, luego marca, luego tienda (el más reciente en empate),
 * ajustado al tamaño elegido (en empate, el tamaño más parecido). Sin precios reales usa los aproximados. Igual que Product::estimate.
 */
export function estimatePrice(records = [], { presentation, brand, storeId } = {}) {
  for (const approx of [false, true]) {
    let best = null;
    let bestScore = -1;
    for (const r of records.filter((x) => !!x.approx === approx)) {
      const v = scalePrice(r.price, r.presentation, presentation);
      if (v === null) continue;
      const score = (r.presentation === presentation ? 4 : 0) + (brand && r.brand === brand ? 2 : 0) + (storeId && r.store_id === storeId ? 1 : 0)
        - sizeDistance(r.presentation, presentation);
      if (score > bestScore) {
        best = v;
        bestScore = score;
      }
    }
    if (best !== null) return best;
  }
  return null;
}

/** Cada cuánto se compra un producto (en quincenas), igual que Product::FREQUENCIES. */
export const FREQUENCIES = [
  { value: 1, title: 'Cada quincena', short: 'cada quincena' },
  { value: 2, title: 'Cada mes', short: 'cada mes' },
  { value: 3, title: 'Cada mes y medio', short: 'cada mes y medio' },
  { value: 4, title: 'Cada 2 meses', short: 'cada 2 meses' },
  { value: 6, title: 'Cada 3 meses', short: 'cada 3 meses' },
  { value: 8, title: 'Cada 4 meses', short: 'cada 4 meses' },
];
export const frequencyText = (n) => FREQUENCIES.find((f) => f.value === Number(n || 1))?.short || 'cada quincena';
