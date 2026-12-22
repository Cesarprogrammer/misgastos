/** Catálogos y utilidades del módulo "Mi auto". */

export const FUEL_TYPES = [
  { value: 'magna', title: 'Gasolina regular (Magna)' },
  { value: 'premium', title: 'Gasolina premium' },
  { value: 'diesel', title: 'Diésel' },
  { value: 'hibrido', title: 'Híbrido' },
  { value: 'electrico', title: 'Eléctrico' },
  { value: 'gas', title: 'Gas LP' },
];

export const SYSTEMS = {
  motor: { title: 'Motor', icon: 'mdi-engine', color: '#E65100' },
  frenos: { title: 'Frenos', icon: 'mdi-car-brake-alert', color: '#C62828' },
  llantas: { title: 'Llantas', icon: 'mdi-tire', color: '#455A64' },
  suspension: { title: 'Suspensión', icon: 'mdi-car-traction-control', color: '#6D4C41' },
  clima: { title: 'Clima (A/C)', icon: 'mdi-snowflake', color: '#0288D1' },
  electrico: { title: 'Eléctrico y batería', icon: 'mdi-car-battery', color: '#F9A825' },
  transmision: { title: 'Transmisión', icon: 'mdi-car-shift-pattern', color: '#5E35B1' },
  enfriamiento: { title: 'Enfriamiento', icon: 'mdi-coolant-temperature', color: '#00897B' },
  carroceria: { title: 'Carrocería y accesorios', icon: 'mdi-car-door', color: '#546E7A' },
  otro: { title: 'Otro', icon: 'mdi-wrench', color: '#757575' },
};
export const SYSTEM_ITEMS = Object.entries(SYSTEMS).map(([value, s]) => ({ value, ...s }));

export const SERVICE_KINDS = [
  { value: 'mantenimiento', title: 'Mantenimiento preventivo', icon: 'mdi-wrench-clock' },
  { value: 'reparacion', title: 'Reparación', icon: 'mdi-car-wrench' },
  { value: 'revision', title: 'Revisión / diagnóstico', icon: 'mdi-clipboard-check-outline' },
  { value: 'otro', title: 'Otro (lavado, accesorios...)', icon: 'mdi-car-wash' },
];

export const DOC_TYPES = [
  { value: 'seguro', title: 'Seguro', icon: 'mdi-shield-car' },
  { value: 'tenencia', title: 'Tenencia / refrendo', icon: 'mdi-bank-outline' },
  { value: 'verificacion', title: 'Verificación', icon: 'mdi-smoke' },
  { value: 'tarjeta_circulacion', title: 'Tarjeta de circulación', icon: 'mdi-card-account-details-outline' },
  { value: 'licencia', title: 'Licencia de manejo', icon: 'mdi-card-account-details-star-outline' },
  { value: 'placas', title: 'Placas', icon: 'mdi-car-info' },
  { value: 'garantia', title: 'Garantía', icon: 'mdi-certificate-outline' },
  { value: 'otro', title: 'Otro', icon: 'mdi-file-document-outline' },
];

export const TIRE_POSITIONS = [
  { value: 'del_izq', title: 'Delantera izquierda', short: 'DI' },
  { value: 'del_der', title: 'Delantera derecha', short: 'DD' },
  { value: 'tras_izq', title: 'Trasera izquierda', short: 'TI' },
  { value: 'tras_der', title: 'Trasera derecha', short: 'TD' },
  { value: 'refaccion', title: 'Refacción', short: 'R' },
];

/** Estados del plan de mantenimiento. */
export const PLAN_STATUS = {
  vencido: { label: 'Toca ya', color: 'error', icon: 'mdi-alert-circle' },
  proximo: { label: 'Próximo', color: 'warning', icon: 'mdi-clock-alert-outline' },
  ok: { label: 'Al día', color: 'success', icon: 'mdi-check-circle-outline' },
  sin_registro: { label: 'Sin registro', color: 'grey', icon: 'mdi-help-circle-outline' },
  inactivo: { label: 'Desactivado', color: 'grey', icon: 'mdi-pause-circle-outline' },
};

export const DOC_STATUS = {
  vencido: { label: 'Vencido', color: 'error' },
  proximo: { label: 'Por vencer', color: 'warning' },
  vigente: { label: 'Vigente', color: 'success' },
  sin_vencimiento: { label: 'Sin vencimiento', color: 'grey' },
};

export const TIRE_STATUS = {
  cambiar: { label: 'Cambiar', color: 'error' },
  revisar: { label: 'Revisar', color: 'warning' },
  ok: { label: 'Bien', color: 'success' },
  retirada: { label: 'Retirada', color: 'grey' },
};

export const km = (v) => (v === null || v === undefined ? '—' : `${Number(v).toLocaleString('es-MX')} km`);

export const vehicleTitle = (v) => [v.brand, v.model, v.version, v.year].filter(Boolean).join(' ');

/** Texto de cuándo toca un concepto del plan. */
export function planDueText(m) {
  const parts = [];
  if (m.km_left !== null && m.km_left !== undefined) {
    parts.push(m.km_left < 0 ? `pasado por ${Math.abs(m.km_left).toLocaleString('es-MX')} km` : `faltan ${m.km_left.toLocaleString('es-MX')} km`);
  }
  if (m.days_left !== null && m.days_left !== undefined) {
    parts.push(m.days_left < 0 ? `vencido hace ${-m.days_left} días` : m.days_left === 0 ? 'vence hoy' : `en ${m.days_left} días`);
  }
  return parts.join(' · ');
}

/** Texto del intervalo de un concepto: "cada 10,000 km o 6 meses". */
export function intervalText(m) {
  const p = [];
  if (m.interval_km) p.push(`${m.interval_km.toLocaleString('es-MX')} km`);
  if (m.interval_months) p.push(m.interval_months % 12 === 0 ? `${m.interval_months / 12} ${m.interval_months === 12 ? 'año' : 'años'}` : `${m.interval_months} meses`);
  return p.length ? `cada ${p.join(' o ')}` : '';
}

/** Forma de pago para registrar el gasto ligado: { expense, method: 'a12' | 'c3', category_id }. */
export function paymentFromRecord(rec) {
  const tx = rec?.transaction;
  return {
    expense: !!rec?.transaction_id,
    method: tx?.account_id ? `a${tx.account_id}` : tx?.credit_card_id ? `c${tx.credit_card_id}` : null,
    category_id: tx?.category_id ?? null,
  };
}

export function paymentPayload(p) {
  return {
    expense: !!p.expense,
    account_id: p.expense && p.method?.startsWith('a') ? Number(p.method.slice(1)) : null,
    credit_card_id: p.expense && p.method?.startsWith('c') ? Number(p.method.slice(1)) : null,
    category_id: p.expense ? p.category_id : null,
  };
}
