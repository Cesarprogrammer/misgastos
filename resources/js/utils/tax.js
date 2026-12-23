// Deducciones personales (declaración anual). Las reglas y topes viven en el servidor (App\Support\TaxRules).
export const DEDUCTIBLE_TYPES = [
  { value: 'medicos', title: 'Médicos, dentistas, psicólogos y nutriólogos', icon: 'mdi-stethoscope' },
  { value: 'hospital', title: 'Hospital, análisis y estudios', icon: 'mdi-hospital-building' },
  { value: 'lentes', title: 'Lentes ópticos graduados', icon: 'mdi-glasses' },
  { value: 'seguro_gmm', title: 'Seguro de gastos médicos', icon: 'mdi-shield-plus' },
  { value: 'intereses_hipotecarios', title: 'Intereses reales del crédito de tu casa', icon: 'mdi-home-percent' },
  { value: 'funerarios', title: 'Gastos funerarios', icon: 'mdi-flower' },
  { value: 'transporte_escolar', title: 'Transporte escolar obligatorio', icon: 'mdi-bus-school' },
  { value: 'donativos', title: 'Donativos', icon: 'mdi-hand-heart' },
  { value: 'retiro', title: 'Aportaciones voluntarias para el retiro', icon: 'mdi-account-clock' },
  { value: 'colegiaturas', title: 'Colegiaturas', icon: 'mdi-school' },
];

export const deductibleType = (v) => DEDUCTIBLE_TYPES.find((t) => t.value === v);

/** Categorías cuyos gastos podrían ser deducibles y el tipo sugerido. */
export const SUGGEST_BY_CATEGORY = { Salud: 'medicos', 'Educación': 'colegiaturas', Seguros: 'seguro_gmm' };

/** Tipos que se pueden pagar en efectivo (los demás deben ser con tarjeta, transferencia o cheque). */
export const CASH_OK = ['intereses_hipotecarios', 'retiro'];

export const INCOME_FREQUENCIES = [
  { value: 'quincenal', title: 'Cada quincena' },
  { value: 'semanal', title: 'Cada semana' },
  { value: 'mensual', title: 'Cada mes' },
];
