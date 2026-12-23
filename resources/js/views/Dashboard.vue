<template>
  <div>
    <div class="page-header">
      <h1>Hola, {{ firstName }} 👋</h1>
      <v-text-field v-model="month" type="month" label="Mes" hide-details density="compact" style="max-width: 190px" />
    </div>

    <div v-if="loading && !d" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <template v-if="d">
      <!-- KPIs -->
      <v-row>
        <v-col v-for="k in kpis" :key="k.label" cols="12" sm="6" lg="3">
          <v-card class="pa-4 h-100" :to="k.to">
            <div class="d-flex align-center mb-2">
              <span class="stat-label">{{ k.label }}</span>
              <v-spacer />
              <v-avatar :color="k.color" variant="tonal" size="34" rounded="lg"><v-icon :icon="k.icon" size="18" /></v-avatar>
            </div>
            <div class="stat-value money" :class="k.valueClass">{{ money(k.value) }}</div>
            <div class="text-caption text-medium-emphasis mt-1">
              <template v-if="k.delta !== undefined">
                <v-icon :icon="k.delta >= 0 ? 'mdi-arrow-up' : 'mdi-arrow-down'" size="14"
                  :color="(k.delta >= 0) === k.upIsGood ? 'success' : 'error'" />
                {{ Math.abs(k.delta).toFixed(0) }}% vs mes anterior
              </template>
              <template v-else>{{ k.hint }}</template>
            </div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Plan de la quincena -->
      <v-card v-if="fortnight" class="pa-4 mt-1 mb-2" to="/quincena">
        <div v-if="!fortnight.has_income" class="d-flex align-center flex-wrap" style="gap: 12px">
          <v-avatar color="primary" variant="tonal"><v-icon icon="mdi-calendar-range" /></v-avatar>
          <div><div class="font-weight-medium">¿Cuánto te queda libre esta quincena?</div>
            <div class="text-caption text-medium-emphasis">Agrega tu sueldo en el Plan de la quincena y te lo calculo con tus pagos, el súper y tus metas.</div></div>
          <v-spacer /><v-btn color="primary" variant="tonal" size="small">Configurar</v-btn>
        </div>
        <div v-else class="d-flex align-center flex-wrap" style="gap: 16px">
          <v-avatar :color="fnColor(fnNow)" variant="tonal"><v-icon icon="mdi-calendar-range" /></v-avatar>
          <div>
            <div class="stat-label">Esta quincena · {{ fnRange(fnNow) }}</div>
            <div class="text-h6 money" :class="`text-${fnColor(fnNow)}`">{{ money(fnNow.free_after_usual) }} <span class="text-body-2 text-medium-emphasis">te quedan</span></div>
          </div>
          <div class="text-body-2 text-medium-emphasis">
            Por pagar: <span class="money">{{ money(fnNow.committed) }}</span><br>
            Súper: <span class="money">{{ money(fnNow.super.pending) }}</span>
          </div>
          <v-spacer />
          <div v-if="fnNext" class="text-right">
            <div class="stat-label">Siguiente · {{ fnRange(fnNext) }}</div>
            <div class="money font-weight-medium" :class="`text-${fnColor(fnNext)}`">{{ money(fnNext.free_after_usual) }}
              <v-icon v-if="fnNext.heavy" icon="mdi-weight" size="16" color="warning" /></div>
          </div>
          <v-icon icon="mdi-chevron-right" />
        </div>
      </v-card>

      <v-row>
        <!-- Salud financiera -->
        <v-col cols="12" md="4">
          <v-card class="pa-5 h-100">
            <div class="stat-label mb-4">Salud financiera</div>
            <div class="d-flex align-center mb-4">
              <v-progress-circular :model-value="d.health_score.score" :color="scoreColor" size="96" width="10" class="mr-5">
                <span class="text-h5 font-weight-bold">{{ d.health_score.score }}</span>
              </v-progress-circular>
              <div>
                <div class="text-h6" :class="`text-${scoreColor}`">{{ d.health_score.label }}</div>
                <div class="text-caption text-medium-emphasis">Puntaje de 0 a 100 basado en ahorro, uso de crédito, fondo de emergencia y presupuestos.</div>
              </div>
            </div>
            <div v-for="(v, k) in d.health_score.parts" :key="k" class="mb-2">
              <div class="d-flex text-caption"><span>{{ partLabels[k] }}</span><v-spacer />{{ v }}/25</div>
              <v-progress-linear :model-value="v * 4" :color="v >= 18 ? 'success' : v >= 10 ? 'warning' : 'error'" rounded height="6" />
            </div>
          </v-card>
        </v-col>

        <!-- Consejos -->
        <v-col cols="12" md="8">
          <v-card class="pa-5 h-100">
            <div class="stat-label mb-3">Consejos y alertas</div>
            <v-alert v-for="(t, i) in d.tips" :key="i" :type="t.type" :icon="t.icon" variant="tonal" density="compact" class="mb-2">{{ t.text }}</v-alert>
            <div v-if="!d.tips.length" class="text-medium-emphasis py-4">
              <v-icon icon="mdi-check-decagram" color="success" class="mr-2" />Todo en orden por ahora. ¡Sigue así!
            </div>
          </v-card>
        </v-col>
      </v-row>

      <v-row>
        <v-col cols="12" lg="8">
          <v-card class="pa-5">
            <div class="d-flex align-center mb-3">
              <span class="stat-label">Ingresos vs gastos (6 meses)</span>
            </div>
            <ChartView type="bar" :data="trendChart" />
          </v-card>
        </v-col>
        <v-col cols="12" lg="4">
          <v-card class="pa-5 h-100">
            <div class="stat-label mb-3">Gastos por categoría</div>
            <ChartView v-if="d.by_category.length" type="doughnut" :data="categoryChart" :height="240"
              :options="{ plugins: { legend: { position: 'bottom' } } }" />
            <div v-else class="text-medium-emphasis text-center py-12">Sin gastos este mes</div>
          </v-card>
        </v-col>
      </v-row>

      <v-row>
        <!-- Próximos pagos -->
        <v-col cols="12" md="6" lg="4">
          <v-card class="pa-5 h-100">
            <div class="stat-label mb-2">Próximos pagos (30 días)</div>
            <v-list class="py-0" bg-color="transparent">
              <v-list-item v-for="u in d.upcoming" :key="u.type + u.id + u.date" class="px-0"
                :to="u.type === 'tarjeta' ? `/tarjetas/${u.id}` : u.type === 'prestamo' ? `/prestamos/${u.id}` : u.type === 'vehiculo' ? `/autos/${u.id}` : u.type === 'casa' ? `/casa/${u.id}` : '/pagos-fijos'">
                <template #prepend>
                  <v-avatar :color="u.color" variant="tonal" size="38"><v-icon :icon="u.icon" size="18" /></v-avatar>
                </template>
                <v-list-item-title>{{ u.name }}</v-list-item-title>
                <v-list-item-subtitle>{{ date(u.date) }} · <span :class="dueClass(u.date, u.remind_days ?? 7)">{{ dueText(u.date) }}</span></v-list-item-subtitle>
                <template #append><span v-if="u.amount" class="money font-weight-medium">{{ money(u.amount) }}</span></template>
              </v-list-item>
            </v-list>
            <div v-if="!d.upcoming.length" class="text-medium-emphasis py-6 text-center">Sin pagos próximos</div>
            <v-divider v-if="d.installments_this_month" class="my-2" />
            <div v-if="d.installments_this_month" class="d-flex text-body-2">
              Mensualidades a meses este mes <v-spacer /><span class="money font-weight-medium">{{ money(d.installments_this_month) }}</span>
            </div>
          </v-card>
        </v-col>

        <!-- Regla 50/30/20 -->
        <v-col cols="12" md="6" lg="4">
          <v-card class="pa-5 h-100">
            <div class="d-flex align-center mb-1">
              <span class="stat-label">Regla 50 / 30 / 20</span>
              <v-spacer />
              <v-tooltip text="Destina 50% de tus ingresos a necesidades, 30% a deseos y 20% a ahorro o pago de deudas." max-width="260">
                <template #activator="{ props }"><v-icon v-bind="props" icon="mdi-help-circle-outline" size="18" /></template>
              </v-tooltip>
            </div>
            <div v-if="!d.income" class="text-medium-emphasis py-6">Registra tus ingresos del mes para calcularla.</div>
            <template v-else>
              <div v-for="r in rule" :key="r.key" class="mt-4">
                <div class="d-flex text-body-2 mb-1">
                  <span>{{ r.label }}</span><v-spacer />
                  <span class="money">{{ money(r.value) }}</span>
                  <span class="text-medium-emphasis ml-2">({{ r.pct.toFixed(0) }}% / meta {{ r.target }}%)</span>
                </div>
                <v-progress-linear :model-value="Math.min(100, r.pct / r.target * 100)" :color="r.ok ? 'success' : 'warning'" height="8" rounded />
              </div>
              <div class="text-caption text-medium-emphasis mt-4">El ahorro incluye la categoría "Ahorro / Inversión" y "Pago de deudas".</div>
            </template>
          </v-card>
        </v-col>

        <!-- Presupuestos -->
        <v-col cols="12" lg="4">
          <v-card class="pa-5 h-100">
            <div class="d-flex align-center mb-2">
              <span class="stat-label">Presupuestos</span><v-spacer />
              <v-btn size="small" variant="text" color="primary" to="/presupuestos">Ver todos</v-btn>
            </div>
            <div v-for="b in d.budgets.slice(0, 5)" :key="b.id" class="mb-3">
              <div class="d-flex text-body-2 mb-1">
                <v-icon :icon="b.category.icon" :color="b.category.color" size="16" class="mr-2" />{{ b.category.name }}<v-spacer />
                <span class="money">{{ money(b.spent) }} / {{ money(b.amount) }}</span>
              </div>
              <v-progress-linear :model-value="Math.min(100, b.percent)" :color="b.percent > 100 ? 'error' : b.percent >= 80 ? 'warning' : 'success'" height="6" rounded />
            </div>
            <div v-if="!d.budgets.length" class="text-medium-emphasis py-4">
              Aún no tienes presupuestos. <router-link to="/presupuestos" class="text-primary">Crea uno</router-link> para controlar tus gastos.
            </div>
          </v-card>
        </v-col>
      </v-row>

      <v-row>
        <!-- Tarjetas -->
        <v-col cols="12" md="6">
          <v-card class="pa-5 h-100">
            <div class="d-flex align-center mb-2">
              <span class="stat-label">Tarjetas de crédito</span><v-spacer />
              <v-btn size="small" variant="text" color="primary" to="/tarjetas">Administrar</v-btn>
            </div>
            <div v-for="c in d.cards" :key="c.id" class="py-3 clickable" @click="$router.push(`/tarjetas/${c.id}`)">
              <div class="d-flex align-center mb-1">
                <v-icon icon="mdi-credit-card" :color="c.color" class="mr-2" />
                <span class="font-weight-medium">{{ c.name }}</span>
                <span v-if="c.last_four" class="text-medium-emphasis ml-1">•••• {{ c.last_four }}</span>
                <v-spacer /><span class="money">{{ money(c.debt) }}</span>
              </div>
              <v-progress-linear :model-value="c.utilization" :color="c.utilization > 70 ? 'error' : c.utilization > 30 ? 'warning' : 'success'" height="6" rounded />
              <div class="d-flex text-caption text-medium-emphasis mt-1">
                <span>{{ c.utilization }}% usado · Disponible {{ money(c.available) }}</span><v-spacer />
                <span>Pago: {{ shortDate(c.next_payment) }}</span>
              </div>
            </div>
            <div v-if="!d.cards.length" class="text-medium-emphasis py-4">
              No has registrado tarjetas. <router-link to="/tarjetas" class="text-primary">Agrega una</router-link>.
            </div>
          </v-card>
        </v-col>

        <!-- Movimientos recientes -->
        <v-col cols="12" md="6">
          <v-card class="pa-5 h-100">
            <div class="d-flex align-center mb-1">
              <span class="stat-label">Movimientos recientes</span><v-spacer />
              <v-btn size="small" variant="text" color="primary" to="/movimientos">Ver todos</v-btn>
            </div>
            <TransactionList :items="d.recent" />
          </v-card>
        </v-col>
      </v-row>

      <v-row>
        <!-- Cuentas -->
        <v-col cols="12" md="6">
          <v-card class="pa-5 h-100">
            <div class="d-flex align-center mb-2"><span class="stat-label">Cuentas</span><v-spacer />
              <v-btn size="small" variant="text" color="primary" to="/cuentas">Administrar</v-btn></div>
            <div v-for="a in d.accounts" :key="a.id" class="d-flex align-center py-2">
              <v-avatar :color="a.color" variant="tonal" size="34" class="mr-3"><v-icon :icon="a.icon" size="18" /></v-avatar>
              {{ a.name }}<v-spacer /><span class="money font-weight-medium" :class="a.balance < 0 ? 'text-expense' : ''">{{ money(a.balance) }}</span>
            </div>
          </v-card>
        </v-col>
        <!-- Metas / fondo de emergencia -->
        <v-col cols="12" md="6">
          <v-card class="pa-5 h-100">
            <div class="d-flex align-center mb-2"><span class="stat-label">Fondo de emergencia y metas</span><v-spacer />
              <v-btn size="small" variant="text" color="primary" to="/metas">Ver metas</v-btn></div>
            <div class="d-flex align-center mb-4">
              <v-icon icon="mdi-shield-half-full" :color="d.emergency.months >= 3 ? 'success' : 'warning'" size="32" class="mr-3" />
              <div>
                <div class="font-weight-medium">Cubres {{ d.emergency.months }} meses de gastos</div>
                <div class="text-caption text-medium-emphasis">Gasto mensual promedio: {{ money(d.emergency.avg_monthly_expense) }} · Recomendado: 3–6 meses ({{ money(d.emergency.avg_monthly_expense * 3) }} – {{ money(d.emergency.avg_monthly_expense * 6) }})</div>
              </div>
            </div>
            <div v-for="g in d.goals.slice(0, 4)" :key="g.id" class="mb-3">
              <div class="d-flex text-body-2 mb-1"><v-icon :icon="g.icon" :color="g.color" size="16" class="mr-2" />{{ g.name }}<v-spacer />
                <span class="money">{{ money(g.saved) }} / {{ money(g.target_amount) }}</span></div>
              <v-progress-linear :model-value="g.percent" :color="g.color" height="6" rounded />
            </div>
          </v-card>
        </v-col>
      </v-row>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';
import ChartView from '@/components/ChartView.vue';
import TransactionList from '@/components/TransactionList.vue';
import { currentMonth, date, daysUntil, dueStatus, money, monthLabel, shortDate } from '@/utils/format';

const auth = useAuthStore();
const ui = useUiStore();
const d = ref(null);
const loading = ref(false);
const month = ref(currentMonth());

const firstName = computed(() => (auth.user?.name || '').split(' ')[0]);
const partLabels = { ahorro: 'Tasa de ahorro', credito: 'Uso de crédito', emergencia: 'Fondo de emergencia', presupuesto: 'Presupuestos' };
const scoreColor = computed(() => (d.value.health_score.score >= 80 ? 'success' : d.value.health_score.score >= 60 ? 'info' : d.value.health_score.score >= 40 ? 'warning' : 'error'));

const delta = (a, b) => (b > 0 ? (a / b - 1) * 100 : undefined);

const kpis = computed(() => [
  { label: 'Patrimonio neto', value: d.value.net_worth, icon: 'mdi-scale-balance', color: 'primary', hint: d.value.goals_saved > 0 ? `Cuentas − tarjetas − préstamos · ${money(d.value.goals_saved)} apartados en metas` : 'Cuentas − tarjetas − préstamos', valueClass: d.value.net_worth < 0 ? 'text-expense' : '' },
  { label: 'Ingresos del mes', value: d.value.income, icon: 'mdi-arrow-down-bold', color: 'income', delta: delta(d.value.income, d.value.prev_income), upIsGood: true, to: '/movimientos?type=ingreso' },
  { label: 'Gastos del mes', value: d.value.expenses, icon: 'mdi-arrow-up-bold', color: 'expense', delta: delta(d.value.expenses, d.value.prev_expenses), upIsGood: false, to: '/movimientos?type=gasto' },
  d.value.loan_debt > 0
    ? { label: 'Deudas', value: d.value.card_debt + d.value.loan_debt, icon: 'mdi-credit-card', color: 'warning', hint: `Tarjetas ${money(d.value.card_debt)} · Préstamos ${money(d.value.loan_debt)}`, to: '/prestamos' }
    : { label: 'Deuda en tarjetas', value: d.value.card_debt, icon: 'mdi-credit-card', color: 'warning', hint: `${d.value.utilization}% de tu línea de crédito`, to: '/tarjetas' },
]);

const rule = computed(() => {
  const inc = d.value.income || 1;
  const r = d.value.rule_50_30_20;
  return [
    { key: 'necesidad', label: 'Necesidades', value: r.necesidad, pct: r.necesidad / inc * 100, target: 50, ok: r.necesidad / inc <= 0.5 },
    { key: 'deseo', label: 'Deseos', value: r.deseo, pct: r.deseo / inc * 100, target: 30, ok: r.deseo / inc <= 0.3 },
    { key: 'ahorro', label: 'Ahorro y deudas', value: r.ahorro + Math.max(0, d.value.income - d.value.expenses), pct: (r.ahorro + Math.max(0, d.value.income - d.value.expenses)) / inc * 100, target: 20, ok: (r.ahorro + Math.max(0, d.value.income - d.value.expenses)) / inc >= 0.2 },
  ];
});

const trendChart = computed(() => ({
  labels: d.value.trend.map((t) => monthLabel(t.month)),
  datasets: [
    { label: 'Ingresos', data: d.value.trend.map((t) => t.ingresos), backgroundColor: '#16A34A', borderRadius: 6, maxBarThickness: 28 },
    { label: 'Gastos', data: d.value.trend.map((t) => t.gastos), backgroundColor: '#DC2626', borderRadius: 6, maxBarThickness: 28 },
  ],
}));

const categoryChart = computed(() => ({
  labels: d.value.by_category.map((c) => c.name),
  datasets: [{ data: d.value.by_category.map((c) => c.total), backgroundColor: d.value.by_category.map((c) => c.color), borderWidth: 0 }],
}));

function dueText(s) {
  const n = daysUntil(s);
  return n < 0 ? `vencido hace ${-n} días` : n === 0 ? 'vence hoy' : `en ${n} días`;
}
function dueClass(s, remindDays = 7) {
  const st = dueStatus(s, remindDays);
  return st.level >= 2 ? 'text-error font-weight-bold' : st.level === 1 ? 'text-warning font-weight-medium' : '';
}

const fortnight = ref(null);
const fnNow = computed(() => fortnight.value?.periods[0]);
const fnNext = computed(() => fortnight.value?.periods[1]);
const fnColor = (p) => (p.status === 'deficit' ? 'error' : p.status === 'justa' || p.heavy ? 'warning' : 'success');
const fnRange = (p) => `${shortDate(p.from)} – ${shortDate(p.to)}`;

async function load() {
  loading.value = true;
  try {
    const [a, b] = await Promise.all([
      api.get('/dashboard', { params: { month: month.value } }),
      api.get('/fortnight', { params: { count: 2 } }).catch(() => null),
    ]);
    d.value = a.data;
    fortnight.value = b?.data ?? null;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

watch(month, load);
watch(() => ui.version, load);
onMounted(load);
</script>
