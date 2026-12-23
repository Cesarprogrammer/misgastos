/** Catálogos y utilidades del módulo "Mi casa". */

export const AREAS = {
  clima: { title: 'Clima', icon: 'mdi-snowflake', color: '#0288D1' },
  agua: { title: 'Agua', icon: 'mdi-water', color: '#039BE5' },
  gas: { title: 'Gas', icon: 'mdi-fire', color: '#E65100' },
  electrico: { title: 'Eléctrico', icon: 'mdi-flash', color: '#F9A825' },
  seguridad: { title: 'Seguridad', icon: 'mdi-shield-home', color: '#C62828' },
  plagas: { title: 'Plagas', icon: 'mdi-bug', color: '#6D4C41' },
  estructura: { title: 'Estructura', icon: 'mdi-home-roof', color: '#546E7A' },
  limpieza: { title: 'Aparatos y limpieza', icon: 'mdi-washing-machine', color: '#5E35B1' },
  jardin: { title: 'Jardín', icon: 'mdi-flower', color: '#43A047' },
  otro: { title: 'Otro', icon: 'mdi-wrench', color: '#757575' },
};
export const AREA_ITEMS = Object.entries(AREAS).map(([value, a]) => ({ value, ...a }));

export const EQUIPMENT_TYPES = [
  { value: 'minisplit', title: 'Minisplit / aire acondicionado', icon: 'mdi-air-conditioner' },
  { value: 'boiler', title: 'Boiler / calentador', icon: 'mdi-water-boiler' },
  { value: 'tanque_gas', title: 'Tanque de gas estacionario', icon: 'mdi-gas-cylinder' },
  { value: 'refrigerador', title: 'Refrigerador', icon: 'mdi-fridge-outline' },
  { value: 'lavadora', title: 'Lavadora', icon: 'mdi-washing-machine' },
  { value: 'secadora', title: 'Secadora', icon: 'mdi-tumble-dryer' },
  { value: 'estufa', title: 'Estufa / horno', icon: 'mdi-stove' },
  { value: 'filtro_agua', title: 'Filtro / purificador de agua', icon: 'mdi-water-pump' },
  { value: 'bomba', title: 'Bomba de agua / hidroneumático', icon: 'mdi-pump' },
  { value: 'porton', title: 'Portón eléctrico', icon: 'mdi-gate' },
  { value: 'paneles', title: 'Paneles solares', icon: 'mdi-solar-panel' },
  { value: 'calentador_solar', title: 'Calentador solar', icon: 'mdi-solar-power' },
  { value: 'otro', title: 'Otro', icon: 'mdi-devices' },
];
export const equipmentInfo = (t) => EQUIPMENT_TYPES.find((e) => e.value === t) || EQUIPMENT_TYPES.at(-1);

export const GAS_TYPES = [
  { value: 'estacionario', title: 'Tanque estacionario' },
  { value: 'cilindro', title: 'Cilindro' },
  { value: 'natural', title: 'Gas natural (recibo)' },
  { value: 'ninguno', title: 'No uso gas' },
];

export const OWNERSHIP = [
  { value: 'propia', title: 'Propia' },
  { value: 'rentada', title: 'Rentada' },
  { value: 'prestada', title: 'Prestada / familiar' },
];

/** Tarifas domésticas de CFE (vienen en tu recibo) y su límite de alto consumo (DAC), en kWh al mes. */
export const CFE_TARIFFS = [
  { value: '1', title: 'Tarifa 1 · límite DAC 250 kWh/mes' },
  { value: '1A', title: 'Tarifa 1A · límite DAC 300 kWh/mes' },
  { value: '1B', title: 'Tarifa 1B · límite DAC 400 kWh/mes' },
  { value: '1C', title: 'Tarifa 1C · límite DAC 850 kWh/mes' },
  { value: '1D', title: 'Tarifa 1D · límite DAC 1,000 kWh/mes' },
  { value: '1E', title: 'Tarifa 1E · límite DAC 2,000 kWh/mes' },
  { value: '1F', title: 'Tarifa 1F · límite DAC 2,500 kWh/mes' },
];

export const HOME_DOC_TYPES = [
  { value: 'predial', title: 'Predial', icon: 'mdi-home-city-outline' },
  { value: 'agua_anual', title: 'Agua (pago anual)', icon: 'mdi-water-check' },
  { value: 'seguro', title: 'Seguro de casa', icon: 'mdi-shield-home-outline' },
  { value: 'mantenimiento', title: 'Cuota de mantenimiento / fraccionamiento', icon: 'mdi-home-group' },
  { value: 'escrituras', title: 'Escrituras', icon: 'mdi-file-sign' },
  { value: 'garantia', title: 'Garantía (impermeabilización, obra...)', icon: 'mdi-certificate-outline' },
  { value: 'otro', title: 'Otro', icon: 'mdi-file-document-outline' },
];
export const homeDocInfo = (t) => HOME_DOC_TYPES.find((d) => d.value === t) || HOME_DOC_TYPES.at(-1);

export const TRADES = [
  { value: 'plomero', title: 'Plomero', icon: 'mdi-pipe-wrench' },
  { value: 'electricista', title: 'Electricista', icon: 'mdi-flash' },
  { value: 'minisplit', title: 'Técnico de minisplits', icon: 'mdi-air-conditioner' },
  { value: 'gas', title: 'Gas', icon: 'mdi-gas-cylinder' },
  { value: 'cerrajero', title: 'Cerrajero', icon: 'mdi-key' },
  { value: 'fumigador', title: 'Fumigador', icon: 'mdi-bug' },
  { value: 'impermeabilizador', title: 'Impermeabilizador', icon: 'mdi-home-roof' },
  { value: 'albanil', title: 'Albañil', icon: 'mdi-wall' },
  { value: 'pintor', title: 'Pintor', icon: 'mdi-format-paint' },
  { value: 'jardinero', title: 'Jardinero', icon: 'mdi-flower' },
  { value: 'herrero', title: 'Herrero', icon: 'mdi-gate' },
  { value: 'carpintero', title: 'Carpintero', icon: 'mdi-saw-blade' },
  { value: 'electrodomesticos', title: 'Reparación de electrodomésticos', icon: 'mdi-washing-machine' },
  { value: 'limpieza', title: 'Limpieza', icon: 'mdi-broom' },
  { value: 'otro', title: 'Otro', icon: 'mdi-account-wrench' },
];
export const tradeInfo = (t) => TRADES.find((x) => x.value === t) || TRADES.at(-1);

export const UTILITIES = {
  luz: { title: 'Luz', unit: 'kWh', icon: 'mdi-flash', color: '#F59E0B' },
  agua: { title: 'Agua', unit: 'm³', icon: 'mdi-water', color: '#0EA5E9' },
  gas: { title: 'Gas', unit: 'L', icon: 'mdi-fire', color: '#EF4444' },
};

export const gasUnit = (home) => (home.gas_type === 'cilindro' ? 'kg' : home.gas_type === 'natural' ? 'm³' : 'L');

/** Texto de cuándo toca un concepto del plan de la casa. */
export function homeDueText(m) {
  if (m.days_left === null || m.days_left === undefined) return '';
  return m.days_left < 0 ? `vencido hace ${-m.days_left} días` : m.days_left === 0 ? 'toca hoy' : `toca en ${m.days_left} días`;
}

export function monthsText(n) {
  if (!n) return '';
  if (n === 1) return 'cada mes';
  if (n % 12 === 0) return n === 12 ? 'cada año' : `cada ${n / 12} años`;
  return `cada ${n} meses`;
}

// ---- Patrimonio ----

export const LENDERS = [
  { value: 'infonavit', title: 'Infonavit' },
  { value: 'fovissste', title: 'Fovissste' },
  { value: 'cofinavit', title: 'Cofinavit (Infonavit + banco)' },
  { value: 'banco', title: 'Banco' },
  { value: 'otro', title: 'Otro' },
];
export const VALUATION_KINDS = [
  { value: 'compra', title: 'Precio de compra', icon: 'mdi-key-variant' },
  { value: 'avaluo', title: 'Avalúo', icon: 'mdi-file-certificate-outline' },
  { value: 'estimado', title: 'Estimado (casas similares en venta)', icon: 'mdi-home-search-outline' },
];
export const valuationInfo = (k) => VALUATION_KINDS.find((v) => v.value === k) || VALUATION_KINDS.at(-1);

/**
 * Simula el crédito desde un saldo: mismo cálculo que el servidor (HomeMortgage::projection).
 * Devuelve { months, interest, grows }. extra: pago adicional al mes.
 */
export function simulateMortgage(m, balance, extra = 0) {
  const r = m.annual_rate / 100 / 12;
  const toCredit = Math.max(0, m.payment - (m.insurance || 0)) + (m.employer_contribution || 0) + extra;
  if (balance * r >= toCredit) return { months: null, interest: null, grows: true };
  let b = balance;
  let months = 0;
  let interest = 0;
  while (b > 0.005 && months < 600) {
    const i = b * r;
    interest += i;
    b -= Math.min(b, toCredit - i);
    months++;
  }
  return { months, interest, grows: false };
}

/** "26 años 4 meses". */
export function yearsText(months) {
  if (months === null || months === undefined) return '—';
  const y = Math.floor(months / 12);
  const mo = months % 12;
  return [y ? `${y} año${y === 1 ? '' : 's'}` : '', mo ? `${mo} mes${mo === 1 ? '' : 'es'}` : ''].filter(Boolean).join(' ') || '0 meses';
}

// ---- Proyectos ----

export const PROJECT_CATEGORIES = [
  { value: 'remodelacion', title: 'Remodelación', icon: 'mdi-hammer-wrench' },
  { value: 'ampliacion', title: 'Ampliación / construcción', icon: 'mdi-home-plus-outline' },
  { value: 'mejora', title: 'Mejora (instalar algo nuevo)', icon: 'mdi-arrow-up-bold-box-outline' },
  { value: 'reparacion', title: 'Reparación mayor', icon: 'mdi-wrench' },
  { value: 'decoracion', title: 'Decoración / muebles', icon: 'mdi-sofa-outline' },
  { value: 'jardin', title: 'Jardín / exterior', icon: 'mdi-flower-outline' },
  { value: 'otro', title: 'Otro', icon: 'mdi-dots-horizontal-circle-outline' },
];
export const projectCategory = (c) => PROJECT_CATEGORIES.find((x) => x.value === c) || PROJECT_CATEGORIES.at(-1);
export const PROJECT_STATUSES = [
  { value: 'idea', title: 'Idea', color: 'grey', icon: 'mdi-lightbulb-outline' },
  { value: 'cotizando', title: 'Cotizando', color: 'info', icon: 'mdi-file-document-multiple-outline' },
  { value: 'en_curso', title: 'En obra', color: 'warning', icon: 'mdi-progress-wrench' },
  { value: 'terminado', title: 'Terminado', color: 'success', icon: 'mdi-check-circle-outline' },
  { value: 'cancelado', title: 'Cancelado', color: 'error', icon: 'mdi-cancel' },
];
export const projectStatus = (s) => PROJECT_STATUSES.find((x) => x.value === s) || PROJECT_STATUSES[0];
