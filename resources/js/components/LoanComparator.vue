<template>
  <div>
    <v-card class="pa-5 mb-4">
      <div class="d-flex flex-wrap align-center" style="gap: 12px">
        <div class="flex-grow-1" style="min-width: 260px">
          <div class="text-subtitle-1 font-weight-medium">Compara antes de firmar</div>
          <div class="text-body-2 text-medium-emphasis">
            Captura hasta 4 ofertas (banco, financiera, nómina, tienda…). Si solo te dijeron cuánto pagarías, elige “Solo sé el pago” y calculamos la tasa real.
          </div>
        </div>
        <v-text-field v-model.number="income" label="Ingreso mensual (opcional)" type="number" prefix="$" min="0" hide-details
          density="compact" style="max-width: 260px" title="Para saber qué % de tu ingreso se iría en el pago" />
        <v-btn variant="tonal" prepend-icon="mdi-plus" :disabled="offers.length >= 4" @click="addOffer()">Agregar oferta</v-btn>
      </div>
    </v-card>

    <v-row>
      <v-col v-for="(o, i) in offers" :key="o.key" cols="12" sm="6" :lg="offers.length > 3 ? 3 : 12 / offers.length">
        <v-card class="pa-4 h-100" :style="{ borderTop: `4px solid ${COLORS[i]}` }">
          <div class="d-flex align-center mb-3">
            <v-avatar :color="COLORS[i]" size="28" class="mr-2 text-white font-weight-bold">{{ LETTERS[i] }}</v-avatar>
            <v-text-field v-model="o.name" variant="plain" density="compact" hide-details class="font-weight-medium" placeholder="Nombre de la oferta" />
            <v-btn icon="mdi-content-copy" size="small" variant="text" title="Duplicar" :disabled="offers.length >= 4" @click="addOffer(o)" />
            <v-btn icon="mdi-close" size="small" variant="text" title="Quitar" :disabled="offers.length <= 2" @click="offers.splice(i, 1)" />
          </div>
          <v-row dense>
            <v-col cols="12"><v-text-field v-model.number="o.principal" label="Monto" type="number" prefix="$" min="0" density="compact" /></v-col>
            <v-col cols="6"><v-select v-model="o.frequency" :items="LOAN_FREQUENCIES" label="Pagos" density="compact" /></v-col>
            <v-col cols="6"><v-text-field v-model.number="o.term" :label="`Nº de ${freqOf(o).plural}`" type="number" min="1" density="compact" /></v-col>
            <v-col cols="12">
              <v-btn-toggle v-model="o.mode" mandatory density="compact" variant="outlined" divided color="primary" class="w-100 d-flex mb-2">
                <v-btn value="rate" class="flex-grow-1" size="small">Sé la tasa</v-btn>
                <v-btn value="payment" class="flex-grow-1" size="small">Solo sé el pago</v-btn>
              </v-btn-toggle>
            </v-col>
            <v-col v-if="o.mode === 'rate'" cols="6">
              <v-text-field v-model.number="o.annual_rate" label="Tasa anual" type="number" suffix="%" min="0" density="compact" />
            </v-col>
            <v-col v-else cols="6">
              <v-text-field v-model.number="o.payment" :label="`Pago por ${freqOf(o).per}`" type="number" prefix="$" min="0" density="compact" />
            </v-col>
            <v-col cols="6" class="d-flex align-center">
              <v-switch v-model="o.with_iva" label="+ IVA" color="primary" hide-details density="compact" />
            </v-col>
            <v-col cols="6"><v-text-field v-model.number="o.opening_fee" label="Comisión apertura" type="number" prefix="$" min="0" density="compact" /></v-col>
            <v-col cols="6">
              <v-text-field v-model.number="o.period_fee" :label="`Seguro / cargo por ${freqOf(o).per}`" type="number" prefix="$" min="0" density="compact" />
            </v-col>
          </v-row>
          <v-alert v-if="o.error" type="error" variant="tonal" density="compact" class="mt-1">{{ o.error }}</v-alert>
          <div v-else-if="o.result" class="text-center mt-1">
            <div class="stat-label">Pagarías por {{ freqOf(o).per }}</div>
            <div class="text-h5 money" :style="{ color: COLORS[i] }">{{ money(o.result.payment_with_fees) }}</div>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <template v-if="ready.length >= 2">
      <v-alert type="success" variant="tonal" class="mt-5" prominent icon="mdi-trophy">
        <div class="text-subtitle-1 font-weight-bold">La opción más barata es {{ label(best) }}</div>
        <div v-for="t in insights" :key="t" class="text-body-2 mt-1">{{ t }}</div>
      </v-alert>

      <v-row class="mt-1">
        <v-col cols="12" lg="8">
          <v-card>
            <v-table density="comfortable">
              <thead>
                <tr>
                  <th></th>
                  <th v-for="o in ready" :key="o.key" class="text-end">
                    <v-avatar :color="o.color" size="20" class="mr-1 text-white text-caption font-weight-bold">{{ o.letter }}</v-avatar>{{ o.name }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="m in metrics" :key="m.label">
                  <td class="text-medium-emphasis">{{ m.label }}<div v-if="m.hint" class="text-caption">{{ m.hint }}</div></td>
                  <td v-for="o in ready" :key="o.key" class="text-end money"
                    :class="{ 'text-success font-weight-bold': m.best && m.best === o.key, 'text-error': m.warn?.(o) }">
                    {{ m.fmt(o) }}
                    <v-icon v-if="m.best && m.best === o.key" icon="mdi-check-circle" size="14" color="success" />
                  </td>
                </tr>
                <tr>
                  <td></td>
                  <td v-for="o in ready" :key="o.key" class="text-end py-2">
                    <v-btn size="small" variant="tonal" :color="o.key === best.key ? 'success' : undefined" @click="register(o)">Registrar</v-btn>
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-card>
        </v-col>
        <v-col cols="12" lg="4">
          <v-card class="pa-5 h-100">
            <div class="stat-label mb-2">¿En qué se va tu dinero?</div>
            <ChartView type="bar" :data="chart" :height="280" :options="{ scales: { x: { stacked: true }, y: { stacked: true } } }" />
            <div class="text-caption text-medium-emphasis mt-2">Todo lo que no es capital es lo que te cuesta el préstamo.</div>
          </v-card>
        </v-col>
      </v-row>

      <div class="text-caption text-medium-emphasis mt-3">
        Cálculo con pagos fijos (sistema francés). El costo anual efectivo es aproximado e incluye comisión, seguros e IVA; el CAT oficial de cada institución
        puede variar un poco. Pide siempre la tabla de amortización por escrito antes de firmar.
      </div>
    </template>
    <v-card v-else class="pa-8 mt-5 text-center text-medium-emphasis">
      <v-icon icon="mdi-scale-balance" size="40" class="mb-2" /><br>
      Completa al menos dos ofertas para ver la comparación.
    </v-card>

    <LoanDialog v-model="dialog" :loan="prefill" @saved="(l) => router.push(`/prestamos/${l.id}`)" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api, { errorMessage } from '@/api';
import ChartView from '@/components/ChartView.vue';
import LoanDialog from '@/components/LoanDialog.vue';
import { LOAN_FREQUENCIES, money, today } from '@/utils/format';

const router = useRouter();
const COLORS = ['#1E4FD8', '#D97706', '#7C3AED', '#0F9D8A'];
const LETTERS = ['A', 'B', 'C', 'D'];
const STORE_KEY = 'loanComparator';

let seq = 0;
const blank = (over = {}) => ({
  name: 'Oferta', principal: 50000, frequency: 'mensual', term: 24, mode: 'rate', annual_rate: 30, payment: null,
  with_iva: true, opening_fee: 0, period_fee: 0, ...over, key: ++seq, result: null, error: '',
});

function initial() {
  try {
    const saved = JSON.parse(localStorage.getItem(STORE_KEY) || 'null');
    if (saved?.offers?.length >= 2) return { offers: saved.offers.map((o) => blank(o)), income: saved.income ?? null };
  } catch { /* sin almacenamiento */ }
  return {
    offers: [
      blank({ name: 'Banco', annual_rate: 28, opening_fee: 1000 }),
      blank({ name: 'Financiera', mode: 'payment', payment: 3200, with_iva: true }),
    ],
    income: null,
  };
}
const init = initial();
const offers = ref(init.offers);
const income = ref(init.income);

const freqOf = (o) => LOAN_FREQUENCIES.find((f) => f.value === o.frequency) || LOAN_FREQUENCIES[0];

function addOffer(from = null) {
  if (offers.value.length >= 4) return;
  const base = from ? { ...from, name: `${from.name} (copia)` } : { name: `Oferta ${LETTERS[offers.value.length]}` };
  delete base.key; delete base.result; delete base.error;
  offers.value.push(blank(base));
}

// ---- Cálculo de cada oferta con el mismo motor que los préstamos registrados
const terms = (o) => ({
  principal: o.principal, term: o.term, frequency: o.frequency, with_iva: o.with_iva,
  opening_fee: o.opening_fee || 0, period_fee: o.period_fee || 0, start_date: today(),
  annual_rate: o.mode === 'rate' ? (o.annual_rate ?? 0) : null,
  payment: o.mode === 'payment' ? o.payment : null,
});
const timers = {};
function recalc(o) {
  clearTimeout(timers[o.key]);
  const t = terms(o);
  if (!(t.principal > 0) || !(t.term >= 1) || (o.mode === 'payment' && !(t.payment > 0))) {
    o.result = null;
    o.error = '';
    return;
  }
  timers[o.key] = setTimeout(async () => {
    try {
      const { rows, ...r } = (await api.post('/loans/preview', t)).data;
      o.result = { ...r, end_date: rows.at(-1)?.due_date };
      o.error = '';
    } catch (e) {
      o.result = null;
      o.error = errorMessage(e);
    }
  }, 350);
}
watch(() => offers.value.map((o) => JSON.stringify(terms(o))), (now, before = []) => {
  offers.value.forEach((o, i) => { if (now[i] !== before[i] || !o.result) recalc(o); });
}, { immediate: true });

watch([offers, income], () => {
  try {
    localStorage.setItem(STORE_KEY, JSON.stringify({
      income: income.value,
      offers: offers.value.map(({ key, result, error, ...o }) => o),
    }));
  } catch { /* sin almacenamiento */ }
}, { deep: true });

onMounted(async () => {
  if (income.value) return;
  try {
    const d = (await api.get('/dashboard')).data;
    income.value = Math.round(d.income || d.prev_income) || null;
  } catch { /* opcional */ }
});

// ---- Comparación
const ready = computed(() => offers.value
  .map((o, i) => ({ ...o, color: COLORS[i], letter: LETTERS[i] }))
  .filter((o) => o.result)
  .map((o) => ({ ...o, per100: o.result.total_cost / o.principal * 100, incomePct: income.value > 0 ? o.result.monthly_equivalent / income.value * 100 : null })));

const minBy = (fn) => ready.value.reduce((b, o) => (fn(o) < fn(b) ? o : b), ready.value[0]);
const best = computed(() => minBy((o) => o.per100));
const label = (o) => `${o.letter} · ${o.name}`;
const sameAmount = computed(() => new Set(ready.value.map((o) => o.principal)).size === 1);

const insights = computed(() => {
  const list = [];
  const b = best.value;
  const worst = ready.value.reduce((w, o) => (o.per100 > w.per100 ? o : w), b);
  if (worst.key !== b.key) {
    list.push(sameAmount.value
      ? `Te ahorras ${money(worst.result.total_cost - b.result.total_cost)} frente a ${label(worst)}.`
      : `Por cada $100 prestados pagas ${money(b.per100)} de costo, contra ${money(worst.per100)} en ${label(worst)}.`);
  }
  const cheapPay = minBy((o) => o.result.monthly_equivalent);
  if (cheapPay.key !== b.key) {
    const why = cheapPay.result.months > b.result.months
      ? `porque pagas durante ${cheapPay.result.months} meses en lugar de ${b.result.months}`
      : 'por su tasa y comisiones';
    list.push(`Ojo: ${label(cheapPay)} tiene el pago más bajo (${money(cheapPay.result.monthly_equivalent)}/mes), pero cuesta ${money(cheapPay.per100 - b.per100)} más por cada $100, ${why}.`);
  }
  const cheapRate = minBy((o) => o.result.cat ?? Infinity);
  if (cheapRate.key !== b.key && cheapRate.key !== cheapPay.key) {
    list.push(`${label(cheapRate)} tiene el costo anual más bajo (${cheapRate.result.cat}%), pero al durar ${cheapRate.result.months} meses terminas pagando más intereses en total.`);
  } else if (cheapRate.key !== b.key && cheapRate.result.months > b.result.months) {
    list.push(`En ${label(cheapRate)}, aunque el costo anual es menor (${cheapRate.result.cat}% vs ${b.result.cat}%), un plazo más largo acumula más intereses. Si puedes con el pago, el plazo corto sale más barato.`);
  }
  if (b.incomePct !== null && b.incomePct > 30) {
    list.push(`Aun la mejor opción usaría el ${b.incomePct.toFixed(0)}% de tu ingreso mensual. Lo sano es que todas tus deudas juntas no pasen del 30–36%.`);
  }
  ready.value.filter((o) => o.result.cat > 80).forEach((o) => list.push(`${label(o)} tiene un costo anual efectivo de ${o.result.cat}%: es muy caro.`));
  return list;
});

const pct = (v) => (v === null || v === undefined ? '—' : `${Number(v).toFixed(1)}%`);
const metrics = computed(() => [
  { label: 'Pago por periodo', hint: 'incluye seguros/cargos', fmt: (o) => `${money(o.result.payment_with_fees)} / ${freqOf(o).per}` },
  { label: 'Equivale al mes', fmt: (o) => money(o.result.monthly_equivalent), best: minBy((o) => o.result.monthly_equivalent).key },
  ...(income.value > 0 ? [{ label: '% de tu ingreso', fmt: (o) => pct(o.incomePct), warn: (o) => o.incomePct > 30 }] : []),
  { label: 'Plazo', fmt: (o) => `${o.result.months} meses`, best: minBy((o) => o.result.months).key },
  { label: 'Tasa anual', hint: 'sin IVA', fmt: (o) => pct(o.result.annual_rate) },
  { label: 'Costo anual efectivo', hint: 'aprox., con todo', fmt: (o) => pct(o.result.cat), best: minBy((o) => o.result.cat ?? Infinity).key, warn: (o) => o.result.cat > 60 },
  { label: 'Intereses (con IVA)', fmt: (o) => money(o.result.total_interest) },
  { label: 'Comisiones y seguros', fmt: (o) => money(o.result.total_fees) },
  { label: 'Costo total del crédito', fmt: (o) => money(o.result.total_cost), best: sameAmount.value ? best.value.key : null },
  { label: 'Pagas en total', fmt: (o) => money(o.result.total_paid) },
  { label: 'Costo por cada $100', fmt: (o) => money(o.per100), best: best.value.key },
  { label: 'Recibes en mano', hint: 'monto − comisión', fmt: (o) => money(o.result.net_received) },
]);

const chart = computed(() => ({
  labels: ready.value.map((o) => o.letter),
  datasets: [
    { label: 'Capital', data: ready.value.map((o) => o.principal), backgroundColor: '#94A3B8', borderRadius: 4, maxBarThickness: 48 },
    { label: 'Intereses', data: ready.value.map((o) => o.result.total_interest), backgroundColor: '#DC2626', borderRadius: 4, maxBarThickness: 48 },
    { label: 'Comisiones y seguros', data: ready.value.map((o) => o.result.total_fees), backgroundColor: '#D97706', borderRadius: 4, maxBarThickness: 48 },
  ],
}));

// ---- Registrar la oferta elegida como préstamo
const dialog = ref(false);
const prefill = ref(null);
function register(o) {
  prefill.value = {
    name: o.name, lender: o.name, lender_type: 'banco', principal: o.principal, term: o.term, frequency: o.frequency,
    annual_rate: o.result.annual_rate, with_iva: o.with_iva, opening_fee: o.opening_fee || 0,
    notes: o.period_fee ? `Seguro / cargo adicional: ${money(o.period_fee)} por ${freqOf(o).per}.` : '',
  };
  dialog.value = true;
}
</script>
