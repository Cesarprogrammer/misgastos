const currency = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
const compact = new Intl.NumberFormat('es-MX', { notation: 'compact', maximumFractionDigits: 1 });

export const money = (v) => currency.format(Number(v || 0));
export const moneyCompact = (v) => '$' + compact.format(Number(v || 0));
export const pct = (v, d = 1) => `${Number(v || 0).toFixed(d)}%`;

/** 'YYYY-MM-DD' → fecha local sin desfase de zona horaria. */
export const parseDate = (s) => {
    if (!s) return null;
    const [y, m, d] = String(s).slice(0, 10).split('-').map(Number);
    return new Date(y, m - 1, d);
};

export const date = (s, opts = { day: '2-digit', month: 'short', year: 'numeric' }) =>
    s ? parseDate(s).toLocaleDateString('es-MX', opts) : '—';

export const shortDate = (s) => date(s, { day: '2-digit', month: 'short' });

export const monthLabel = (ym, long = false) => {
    const [y, m] = ym.split('-').map(Number);
    return new Date(y, m - 1, 1).toLocaleDateString('es-MX', { month: long ? 'long' : 'short', year: long ? 'numeric' : '2-digit' });
};

export const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export const currentMonth = () => today().slice(0, 7);

export const daysUntil = (s) => {
    const t = parseDate(today());
    return Math.round((parseDate(s) - t) / 86400000);
};

/**
 * Semáforo de un pago según los días que faltan y con cuánta anticipación se quiere el aviso.
 * level: 0 al corriente · 1 por vencer · 2 vence hoy · 3 vencido.
 */
export const dueStatus = (s, remindDays = 5) => {
    const n = daysUntil(s);
    if (n < 0) return { n, level: 3, color: 'error', icon: 'mdi-alert-circle', label: `Vencido hace ${-n} ${-n === 1 ? 'día' : 'días'}` };
    if (n === 0) return { n, level: 2, color: 'error', icon: 'mdi-alert', label: 'Vence hoy' };
    if (n <= remindDays) return { n, level: 1, color: 'warning', icon: 'mdi-clock-alert-outline', label: n === 1 ? 'Vence mañana' : `Vence en ${n} días` };
    return { n, level: 0, color: 'success', icon: 'mdi-check-circle-outline', label: `En ${n} días` };
};

/** Duración aproximada en días de cada frecuencia de pago fijo (para la barra de avance del periodo). */
export const PERIOD_DAYS = { semanal: 7, quincenal: 15, mensual: 30, bimestral: 61, anual: 365 };

export const TYPE_INFO = {
    ingreso: { label: 'Ingreso', color: 'income', icon: 'mdi-arrow-down-bold-circle', sign: '+' },
    gasto: { label: 'Gasto', color: 'expense', icon: 'mdi-arrow-up-bold-circle', sign: '−' },
    transferencia: { label: 'Transferencia', color: 'info', icon: 'mdi-swap-horizontal-circle', sign: '' },
    pago_tarjeta: { label: 'Pago a tarjeta', color: 'secondary', icon: 'mdi-credit-card-check', sign: '' },
    // Se genera desde Préstamos; no aparece en el selector del diálogo de movimientos.
    prestamo: { label: 'Préstamo recibido', color: 'teal', icon: 'mdi-hand-coin', sign: '+', auto: true },
};

export const LOAN_FREQUENCIES = [
    { value: 'mensual', title: 'Mensual', per: 'mes', plural: 'meses', perYear: 12 },
    { value: 'quincenal', title: 'Quincenal', per: 'quincena', plural: 'quincenas', perYear: 24 },
    { value: 'catorcenal', title: 'Catorcenal', per: 'catorcena', plural: 'catorcenas', perYear: 26 },
    { value: 'semanal', title: 'Semanal', per: 'semana', plural: 'semanas', perYear: 52 },
];

export const LENDER_TYPES = [
    { value: 'banco', title: 'Banco', icon: 'mdi-bank' },
    { value: 'financiera', title: 'Financiera / app de préstamos', icon: 'mdi-cellphone-text' },
    { value: 'nomina', title: 'Préstamo de nómina / empresa', icon: 'mdi-briefcase' },
    { value: 'familiar', title: 'Familiar o amigo', icon: 'mdi-account-heart' },
    { value: 'otro', title: 'Otro', icon: 'mdi-dots-horizontal-circle' },
];

export const ACCOUNT_TYPES = [
    { value: 'efectivo', title: 'Efectivo', icon: 'mdi-cash' },
    { value: 'debito', title: 'Cuenta de débito / nómina', icon: 'mdi-bank' },
    { value: 'ahorro', title: 'Cuenta de ahorro', icon: 'mdi-piggy-bank' },
    { value: 'inversion', title: 'Inversión', icon: 'mdi-chart-areaspline' },
];

export const PALETTE = ['#1E4FD8', '#0F9D8A', '#16A34A', '#D97706', '#DC2626', '#7C3AED', '#DB2777', '#0891B2', '#65A30D', '#475569', '#B45309', '#4338CA'];

export const ICONS = [
    'mdi-cash', 'mdi-bank', 'mdi-piggy-bank', 'mdi-wallet', 'mdi-home', 'mdi-cart', 'mdi-flash', 'mdi-car', 'mdi-gas-station',
    'mdi-hospital-box', 'mdi-school', 'mdi-shield-check', 'mdi-silverware-fork-knife', 'mdi-movie-open', 'mdi-television-play',
    'mdi-tshirt-crew', 'mdi-airplane', 'mdi-gift', 'mdi-paw', 'mdi-dumbbell', 'mdi-cellphone', 'mdi-wifi', 'mdi-baby-carriage',
    'mdi-briefcase', 'mdi-chart-line', 'mdi-cash-multiple', 'mdi-credit-card-off', 'mdi-hammer-wrench', 'mdi-beach',
    'mdi-coffee', 'mdi-glass-cocktail', 'mdi-book-open-variant', 'mdi-pill', 'mdi-bus', 'mdi-dots-horizontal-circle', 'mdi-tag',
];
