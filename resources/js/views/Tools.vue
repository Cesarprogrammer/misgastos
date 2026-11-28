<template>
  <div>
    <div class="page-header"><h1>Herramientas financieras</h1></div>

    <v-tabs v-model="tab" color="primary" show-arrows class="mb-4">
      <v-tab value="debt" prepend-icon="mdi-credit-card-clock">Pagar mi tarjeta</v-tab>
      <v-tab value="strategy" prepend-icon="mdi-snowflake">Salir de deudas</v-tab>
      <v-tab value="loans" prepend-icon="mdi-scale-balance">Comparar préstamos</v-tab>
      <v-tab value="msi" prepend-icon="mdi-calendar-clock">¿Contado o meses?</v-tab>
      <v-tab value="invest" prepend-icon="mdi-chart-areaspline">Interés compuesto</v-tab>
      <v-tab value="budget" prepend-icon="mdi-scale-balance">Presupuesto 50/30/20</v-tab>
    </v-tabs>

    <v-window v-model="tab">
      <!-- ===== Pago de tarjeta: mínimo vs fijo ===== -->
      <v-window-item value="debt">
        <v-row>
          <v-col cols="12" md="4">
            <v-card class="pa-5">
              <p class="text-body-2 text-medium-emphasis mb-4">Descubre cuánto tardarás y cuánto pagarás de intereses según cuánto abones cada mes.</p>
              <v-select v-if="catalogs.cards.length" v-model="debt.cardId" :items="catalogs.cards" item-title="name" item-value="id" label="Cargar desde mi tarjeta" clearable
                @update:model-value="loadCard" />
              <v-text-field v-model.number="debt.balance" type="number" label="Saldo a pagar" prefix="$" />
              <v-text-field v-model.number="debt.rate" type="number" label="Tasa anual" suffix="%" />
              <v-text-field v-model.number="debt.limit" type="number" label="Límite de crédito" prefix="$" />
              <v-text-field v-model.number="debt.payment" type="number" label="Pago mensual que puedes hacer" prefix="$" />
            </v-card>
          </v-col>
          <v-col cols="12" md="8">
            <v-row>
              <v-col cols="12" sm="6">
                <v-card class="pa-5 h-100" color="error" variant="tonal">
                  <div class="stat-label">Solo pago mínimo</div>
                  <div class="text-h5 font-weight-bold mt-1">{{ fmtMonths(minSim.months) }}</div>
                  <div class="mt-2">Intereses: <strong class="money">{{ money(minSim.interest) }}</strong></div>
                  <div>Total pagado: <span class="money">{{ money(minSim.total) }}</span></div>
                </v-card>
              </v-col>
              <v-col cols="12" sm="6">
                <v-card class="pa-5 h-100" color="success" variant="tonal">
                  <div class="stat-label">Pagando {{ money(debt.payment) }} al mes</div>
                  <template v-if="fixedSim.never">
                    <div class="text-h6 font-weight-bold mt-1">Nunca terminarías</div>
                    <div class="mt-2">El pago no cubre ni los intereses ({{ money(debt.balance * monthlyRate(debt.rate)) }}/mes).</div>
                  </template>
                  <template v-else>
                    <div class="text-h5 font-weight-bold mt-1">{{ fmtMonths(fixedSim.months) }}</div>
                    <div class="mt-2">Intereses: <strong class="money">{{ money(fixedSim.interest) }}</strong></div>
                    <div>Ahorras vs mínimo: <strong class="money">{{ money(minSim.interest - fixedSim.interest) }}</strong></div>
                  </template>
                </v-card>
              </v-col>
            </v-row>
            <v-card class="pa-5 mt-4">
              <div class="stat-label mb-3">Saldo restante en el tiempo</div>
              <ChartView type="line" :data="debtChart" :height="240" />
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>

      <!-- ===== Bola de nieve vs avalancha ===== -->
      <v-window-item value="strategy">
        <v-card class="pa-5 mb-4">
          <p class="text-body-2 text-medium-emphasis mb-3">
            <strong>Avalancha:</strong> pagas primero la deuda con mayor tasa (ahorras más intereses).
            <strong>Bola de nieve:</strong> pagas primero la deuda más pequeña (ganas motivación al eliminar deudas rápido).
            En ambas pagas el mínimo en todas y el dinero extra va a la deuda prioritaria.
          </p>
          <v-table density="compact">
            <thead><tr><th>Deuda</th><th>Saldo</th><th>Tasa anual %</th><th>Pago mínimo</th><th></th></tr></thead>
            <tbody>
              <tr v-for="(d, i) in debts" :key="i">
                <td><v-text-field v-model="d.name" density="compact" hide-details variant="plain" /></td>
                <td><v-text-field v-model.number="d.balance" type="number" density="compact" hide-details variant="plain" prefix="$" /></td>
                <td><v-text-field v-model.number="d.rate" type="number" density="compact" hide-details variant="plain" /></td>
                <td><v-text-field v-model.number="d.minimum" type="number" density="compact" hide-details variant="plain" prefix="$" /></td>
                <td><v-btn icon="mdi-close" size="x-small" variant="text" @click="debts.splice(i, 1)" /></td>
              </tr>
            </tbody>
          </v-table>
          <div class="d-flex flex-wrap align-center mt-3" style="gap: 12px">
            <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="debts.push({ name: 'Deuda', balance: 0, rate: 30, minimum: 0 })">Agregar deuda</v-btn>
            <v-btn size="small" variant="text" prepend-icon="mdi-credit-card-sync" @click="loadDebtsFromCards">Cargar mis tarjetas y préstamos</v-btn>
            <v-spacer />
            <v-text-field v-model.number="extra" type="number" label="Dinero extra al mes" prefix="$" hide-details density="compact" style="max-width: 220px" />
          </div>
        </v-card>
        <v-row>
          <v-col v-for="s in strategies" :key="s.key" cols="12" md="6">
            <v-card class="pa-5 h-100" :color="s.best ? 'success' : undefined" :variant="s.best ? 'tonal' : 'elevated'">
              <div class="d-flex align-center">
                <div class="text-h6">{{ s.title }}</div><v-spacer />
                <v-chip v-if="s.best" color="success">Menos intereses</v-chip>
              </div>
              <div class="mt-2">Libre de deudas en <strong>{{ fmtMonths(s.result.months) }}</strong></div>
              <div>Intereses totales: <strong class="money">{{ money(s.result.interest) }}</strong></div>
              <div class="text-caption text-medium-emphasis mb-2">Pago mensual total: {{ money(s.result.budget) }}</div>
              <v-list density="compact" bg-color="transparent">
                <v-list-item v-for="(d, i) in [...s.result.debts].sort((a, b) => a.paidOffMonth - b.paidOffMonth)" :key="d.name" class="px-0">
                  <template #prepend><v-avatar size="24" color="primary" class="mr-2"><span class="text-caption">{{ i + 1 }}</span></v-avatar></template>
                  {{ d.name }}<template #append>mes {{ d.paidOffMonth ?? '—' }}</template>
                </v-list-item>
              </v-list>
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>

      <!-- ===== Contado vs meses ===== -->
      <!-- ===== Comparador de préstamos ===== -->
      <v-window-item value="loans"><LoanComparator /></v-window-item>

      <v-window-item value="msi">
        <v-row>
          <v-col cols="12" md="4">
            <v-card class="pa-5">
              <p class="text-body-2 text-medium-emphasis mb-4">Compara pagar de contado contra a meses. Si es sin intereses, el dinero que no gastas hoy puede generar rendimientos.</p>
              <v-text-field v-model.number="msi.price" type="number" label="Precio de contado" prefix="$" />
              <v-text-field v-model.number="msi.discount" type="number" label="Descuento por pagar de contado" suffix="%" />
              <v-text-field v-model.number="msi.months" type="number" label="Meses" />
              <v-text-field v-model.number="msi.rate" type="number" label="Tasa anual a meses (0 = MSI)" suffix="%" />
              <v-text-field v-model.number="msi.yield" type="number" label="Rendimiento anual de tu ahorro" suffix="%" hint="Ej. CETES ~10%" persistent-hint />
            </v-card>
          </v-col>
          <v-col cols="12" md="8">
            <v-row>
              <v-col cols="12" sm="6">
                <v-card class="pa-5 h-100" :color="msiResult.bestCash ? 'success' : undefined" variant="tonal">
                  <div class="stat-label">De contado</div>
                  <div class="text-h5 font-weight-bold money mt-1">{{ money(msiResult.cash) }}</div>
                  <div v-if="msi.discount" class="mt-1">Ahorras {{ money(msi.price - msiResult.cash) }} de descuento</div>
                </v-card>
              </v-col>
              <v-col cols="12" sm="6">
                <v-card class="pa-5 h-100" :color="!msiResult.bestCash ? 'success' : undefined" variant="tonal">
                  <div class="stat-label">A {{ msi.months }} meses</div>
                  <div class="text-h5 font-weight-bold money mt-1">{{ money(msiResult.plan.payment) }}/mes</div>
                  <div class="mt-1">Total: <span class="money">{{ money(msiResult.plan.total) }}</span> (intereses {{ money(msiResult.plan.interest) }})</div>
                  <div>Rendimiento de tu dinero mientras pagas: <span class="money">+{{ money(msiResult.earned) }}</span></div>
                  <div class="font-weight-medium mt-1">Costo real: <span class="money">{{ money(msiResult.realCost) }}</span></div>
                </v-card>
              </v-col>
            </v-row>
            <v-alert :type="msiResult.bestCash ? 'info' : 'success'" variant="tonal" class="mt-4">
              {{ msiResult.bestCash
                ? `Te conviene pagar de contado: ahorras ${money(msiResult.realCost - msiResult.cash)}.`
                : `Te conviene a meses: tu costo real es ${money(msiResult.cash - msiResult.realCost)} menor que pagar de contado.` }}
              <div class="text-caption mt-1">Recuerda: solo conviene a meses si tienes el dinero para cada mensualidad y no se te olvida pagar a tiempo.</div>
            </v-alert>
          </v-col>
        </v-row>
      </v-window-item>

      <!-- ===== Interés compuesto ===== -->
      <v-window-item value="invest">
        <v-row>
          <v-col cols="12" md="4">
            <v-card class="pa-5">
              <v-text-field v-model.number="inv.initial" type="number" label="Monto inicial" prefix="$" />
              <v-text-field v-model.number="inv.monthly" type="number" label="Aportación mensual" prefix="$" />
              <v-text-field v-model.number="inv.rate" type="number" label="Rendimiento anual" suffix="%" />
              <v-slider v-model="inv.years" :min="1" :max="40" :step="1" label="Años" thumb-label color="primary" class="mt-2" />
              <div class="text-caption text-medium-emphasis">{{ inv.years }} años</div>
              <v-divider class="my-4" />
              <div class="stat-label mb-2">¿Cuánto tardo en juntar…?</div>
              <v-text-field v-model.number="inv.target" type="number" label="Meta" prefix="$" />
              <div v-if="inv.target">Con estas aportaciones lo logras en <strong>{{ fmtMonths(goalMonths) }}</strong>.</div>
            </v-card>
          </v-col>
          <v-col cols="12" md="8">
            <v-row>
              <v-col cols="4"><v-card class="pa-4"><div class="stat-label">Valor final</div><div class="text-h6 money">{{ money(growth.balance) }}</div></v-card></v-col>
              <v-col cols="4"><v-card class="pa-4"><div class="stat-label">Aportado</div><div class="text-h6 money">{{ money(growth.contributed) }}</div></v-card></v-col>
              <v-col cols="4"><v-card class="pa-4"><div class="stat-label">Rendimientos</div><div class="text-h6 money text-income">{{ money(growth.earnings) }}</div></v-card></v-col>
            </v-row>
            <v-card class="pa-5 mt-4">
              <ChartView type="bar" :data="growthChart" :height="280" :options="{ scales: { x: { stacked: true }, y: { stacked: true } } }" />
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>

      <!-- ===== 50/30/20 ===== -->
      <v-window-item value="budget">
        <v-row>
          <v-col cols="12" md="4">
            <v-card class="pa-5">
              <p class="text-body-2 text-medium-emphasis mb-4">Una guía simple para repartir tu ingreso neto mensual.</p>
              <v-text-field v-model.number="income" type="number" label="Ingreso neto mensual" prefix="$" />
            </v-card>
          </v-col>
          <v-col cols="12" md="8">
            <v-row>
              <v-col v-for="b in rule" :key="b.title" cols="12" sm="4">
                <v-card class="pa-5 h-100" :color="b.color" variant="tonal">
                  <div class="text-h4 font-weight-bold">{{ b.pct }}%</div>
                  <div class="text-h6">{{ b.title }}</div>
                  <div class="text-h5 money font-weight-bold my-2">{{ money(income * b.pct / 100) }}</div>
                  <div class="text-body-2">{{ b.text }}</div>
                </v-card>
              </v-col>
            </v-row>
          </v-col>
        </v-row>
      </v-window-item>
    </v-window>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import api from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useRoute } from 'vue-router';
import ChartView from '@/components/ChartView.vue';
import LoanComparator from '@/components/LoanComparator.vue';
import { compoundGrowth, debtStrategy, minimumPayoff, monthlyRate, monthsToGoal, payoff, amortization } from '@/utils/finance';
import { money } from '@/utils/format';

const catalogs = useCatalogStore();
const tab = ref(useRoute().query.tab || 'debt');

const fmtMonths = (m) => {
  if (!isFinite(m)) return 'Nunca';
  const y = Math.floor(m / 12);
  const r = m % 12;
  return [y ? `${y} año${y > 1 ? 's' : ''}` : '', r ? `${r} mes${r > 1 ? 'es' : ''}` : ''].filter(Boolean).join(' y ') || '0 meses';
};

// ---- Pagar tarjeta ----
const debt = ref({ cardId: null, balance: 20000, rate: 45, limit: 40000, payment: 2000 });
function loadCard(id) {
  const c = catalogs.cards.find((x) => x.id === id);
  if (!c) return;
  Object.assign(debt.value, { balance: c.summary.revolving_balance || c.summary.debt, rate: c.annual_rate, limit: c.credit_limit });
}
const minSim = computed(() => minimumPayoff(debt.value.balance || 0, debt.value.rate, debt.value.limit));
const fixedSim = computed(() => payoff(debt.value.balance || 0, debt.value.rate, debt.value.payment || 0));
const debtChart = computed(() => {
  const len = Math.min(Math.max(minSim.value.series.length, fixedSim.value.series.length), 240);
  const step = len > 60 ? 3 : 1;
  const idx = Array.from({ length: Math.ceil(len / step) }, (_, i) => i * step);
  return {
    labels: idx.map((i) => `M${i}`),
    datasets: [
      { label: 'Pago mínimo', data: idx.map((i) => minSim.value.series[i] ?? 0), borderColor: '#DC2626', backgroundColor: 'rgba(220,38,38,.1)', fill: true, tension: 0.2, pointRadius: 0 },
      { label: 'Pago fijo', data: idx.map((i) => fixedSim.value.series[i] ?? 0), borderColor: '#16A34A', backgroundColor: 'rgba(22,163,74,.1)', fill: true, tension: 0.2, pointRadius: 0 },
    ],
  };
});

// ---- Estrategias ----
const debts = ref([
  { name: 'Tarjeta A', balance: 15000, rate: 55, minimum: 600 },
  { name: 'Tarjeta B', balance: 5000, rate: 35, minimum: 250 },
  { name: 'Préstamo', balance: 30000, rate: 25, minimum: 1500 },
]);
const extra = ref(1500);
async function loadDebtsFromCards() {
  const cards = catalogs.activeCards.filter((c) => c.summary.debt > 0).map((c) => ({
    name: c.name, balance: c.summary.debt, rate: c.annual_rate,
    minimum: Math.round(Math.max(c.summary.debt * 0.015 + c.summary.debt * monthlyRate(c.annual_rate), c.credit_limit * 0.0125)),
  }));
  let loans = [];
  try {
    loans = (await api.get('/loans')).data.filter((l) => l.summary.status === 'activo').map((l) => ({
      name: l.name, balance: l.summary.remaining_principal, rate: Math.round(l.annual_rate * (l.with_iva ? 1.16 : 1) * 100) / 100,
      minimum: Math.round(l.summary.monthly_equivalent),
    }));
  } catch { /* sin préstamos */ }
  const list = [...cards, ...loans];
  if (list.length) debts.value = list;
}
const strategies = computed(() => {
  const av = debtStrategy(debts.value, extra.value, 'avalancha');
  const sn = debtStrategy(debts.value, extra.value, 'bola');
  return [
    { key: 'av', title: '🏔️ Avalancha', result: av, best: av.interest < sn.interest - 0.5 },
    { key: 'sn', title: '⛄ Bola de nieve', result: sn, best: sn.interest < av.interest - 0.5 },
  ];
});

// ---- Contado vs meses ----
const msi = ref({ price: 15000, discount: 0, months: 12, rate: 0, yield: 10 });
const msiResult = computed(() => {
  const m = msi.value;
  const cash = (m.price || 0) * (1 - (m.discount || 0) / 100);
  const plan = amortization(m.price || 0, m.months || 1, m.rate || 0);
  // Dinero invertido que se va retirando para pagar cada mensualidad.
  const r = (m.yield || 0) / 100 / 12;
  let invested = cash;
  let earned = 0;
  for (let i = 0; i < plan.rows.length; i++) {
    const g = invested * r;
    earned += g;
    invested = invested + g - plan.rows[i].payment;
  }
  const realCost = plan.total - earned;
  return { cash, plan, earned, realCost, bestCash: cash <= realCost };
});

// ---- Interés compuesto ----
const inv = ref({ initial: 10000, monthly: 2000, rate: 10, years: 10, target: 500000 });
const growth = computed(() => compoundGrowth(inv.value.initial, inv.value.monthly, inv.value.rate, inv.value.years));
const goalMonths = computed(() => monthsToGoal(inv.value.target, inv.value.initial, inv.value.monthly, inv.value.rate));
const growthChart = computed(() => ({
  labels: growth.value.series.map((s) => `Año ${s.year}`),
  datasets: [
    { label: 'Aportado', data: growth.value.series.map((s) => s.contributed), backgroundColor: '#1E4FD8', borderRadius: 4 },
    { label: 'Rendimientos', data: growth.value.series.map((s) => s.balance - s.contributed), backgroundColor: '#16A34A', borderRadius: 4 },
  ],
}));

// ---- 50/30/20 ----
const income = ref(20000);
const rule = [
  { pct: 50, title: 'Necesidades', color: 'info', text: 'Renta o hipoteca, comida, servicios, transporte, salud, seguros y pagos mínimos.' },
  { pct: 30, title: 'Deseos', color: 'warning', text: 'Restaurantes, entretenimiento, suscripciones, ropa no esencial, viajes.' },
  { pct: 20, title: 'Ahorro y deudas', color: 'success', text: 'Fondo de emergencia, inversión, retiro y pagos extra a deudas.' },
];
</script>
