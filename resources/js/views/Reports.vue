<template>
  <div>
    <div class="page-header">
      <h1>Reportes</h1>
      <v-text-field v-model="from" type="date" label="Desde" hide-details density="compact" style="max-width: 170px" />
      <v-text-field v-model="to" type="date" label="Hasta" hide-details density="compact" style="max-width: 170px" />
      <v-menu>
        <template #activator="{ props }"><v-btn v-bind="props" variant="outlined" append-icon="mdi-chevron-down">Periodo</v-btn></template>
        <v-list density="compact">
          <v-list-item v-for="p in presets" :key="p.label" :title="p.label" @click="(from = p.from), (to = p.to)" />
        </v-list>
      </v-menu>
    </div>

    <div v-if="!r" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>
    <template v-else>
      <v-row>
        <v-col v-for="k in kpis" :key="k.label" cols="6" md="">
          <v-card class="pa-4 h-100"><div class="stat-label">{{ k.label }}</div><div class="text-h6 money" :class="k.cls">{{ k.value }}</div></v-card>
        </v-col>
      </v-row>

      <v-row>
        <v-col cols="12">
          <v-card class="pa-5">
            <div class="stat-label mb-3">Evolución mensual</div>
            <ChartView type="bar" :data="monthlyChart" />
          </v-card>
        </v-col>
      </v-row>

      <v-row>
        <v-col cols="12" md="6">
          <v-card class="pa-5 h-100">
            <div class="stat-label mb-3">Gastos por categoría</div>
            <ChartView v-if="r.expenses_by_category.length" type="doughnut" :data="donut(r.expenses_by_category)" :height="260" />
            <v-table density="compact" class="mt-3">
              <tbody>
                <tr v-for="c in r.expenses_by_category" :key="c.name">
                  <td><v-icon icon="mdi-circle" :color="c.color" size="10" class="mr-2" />{{ c.name }}</td>
                  <td class="text-end text-medium-emphasis">{{ c.count }} mov.</td>
                  <td class="text-end">{{ (c.total / r.expenses * 100).toFixed(1) }}%</td>
                  <td class="text-end money">{{ money(c.total) }}</td>
                </tr>
              </tbody>
            </v-table>
          </v-card>
        </v-col>
        <v-col cols="12" md="6">
          <v-card class="pa-5 mb-4">
            <div class="stat-label mb-3">Ingresos por fuente</div>
            <div v-for="c in r.income_by_category" :key="c.name" class="mb-3">
              <div class="d-flex text-body-2 mb-1">{{ c.name }}<v-spacer /><span class="money">{{ money(c.total) }}</span></div>
              <v-progress-linear :model-value="c.total / r.income * 100" :color="c.color" height="6" rounded />
            </div>
            <div v-if="!r.income_by_category.length" class="text-medium-emphasis">Sin ingresos en el periodo</div>
          </v-card>
          <v-card class="pa-5 mb-4">
            <div class="stat-label mb-3">Gasto por día de la semana</div>
            <ChartView type="bar" :data="weekdayChart" :height="200" :options="{ plugins: { legend: { display: false } } }" />
          </v-card>
          <v-card class="pa-5">
            <div class="stat-label mb-3">Gasto por método de pago</div>
            <div v-for="m in r.by_method" :key="m.name + m.kind" class="d-flex text-body-2 py-1">
              <v-icon :icon="m.kind === 'tarjeta' ? 'mdi-credit-card' : 'mdi-bank'" size="18" class="mr-2" />{{ m.name }}<v-spacer /><span class="money">{{ money(m.total) }}</span>
            </div>
          </v-card>
        </v-col>
      </v-row>

      <v-card class="pa-5 mt-4">
        <div class="stat-label mb-2">Los 10 gastos más grandes</div>
        <TransactionList :items="r.top_expenses" />
      </v-card>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import ChartView from '@/components/ChartView.vue';
import TransactionList from '@/components/TransactionList.vue';
import { money, monthLabel, today } from '@/utils/format';

const ui = useUiStore();
const now = new Date();
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const presets = [
  { label: 'Este mes', from: iso(new Date(now.getFullYear(), now.getMonth(), 1)), to: today() },
  { label: 'Últimos 3 meses', from: iso(new Date(now.getFullYear(), now.getMonth() - 2, 1)), to: today() },
  { label: 'Últimos 6 meses', from: iso(new Date(now.getFullYear(), now.getMonth() - 5, 1)), to: today() },
  { label: 'Este año', from: `${now.getFullYear()}-01-01`, to: today() },
  { label: 'Año pasado', from: `${now.getFullYear() - 1}-01-01`, to: `${now.getFullYear() - 1}-12-31` },
];
const from = ref(presets[2].from);
const to = ref(today());
const r = ref(null);

const kpis = computed(() => [
  { label: 'Ingresos', value: money(r.value.income), cls: 'text-income' },
  { label: 'Gastos', value: money(r.value.expenses), cls: 'text-expense' },
  { label: 'Ahorro', value: money(r.value.balance), cls: r.value.balance < 0 ? 'text-expense' : '' },
  { label: 'Tasa de ahorro', value: `${r.value.savings_rate}%` },
  { label: 'Gasto diario promedio', value: money(r.value.daily_average) },
]);

const monthlyChart = computed(() => ({
  labels: r.value.monthly.map((m) => monthLabel(m.month)),
  datasets: [
    { type: 'line', label: 'Ahorro', data: r.value.monthly.map((m) => m.ahorro), borderColor: '#1E4FD8', backgroundColor: '#1E4FD8', tension: 0.3, order: 0 },
    { label: 'Ingresos', data: r.value.monthly.map((m) => m.ingresos), backgroundColor: '#16A34A', borderRadius: 6, maxBarThickness: 30, order: 1 },
    { label: 'Gastos', data: r.value.monthly.map((m) => m.gastos), backgroundColor: '#DC2626', borderRadius: 6, maxBarThickness: 30, order: 1 },
  ],
}));

const weekdayChart = computed(() => ({
  labels: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'],
  datasets: [{ label: 'Gasto', data: r.value.weekday, backgroundColor: '#D97706', borderRadius: 6 }],
}));

const donut = (list) => ({
  labels: list.map((c) => c.name),
  datasets: [{ data: list.map((c) => c.total), backgroundColor: list.map((c) => c.color), borderWidth: 0 }],
});

async function load() {
  if (!from.value || !to.value) return;
  try {
    r.value = (await api.get('/reports', { params: { from: from.value, to: to.value } })).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

watch([from, to, () => ui.version], load);
onMounted(load);
</script>
