<template>
  <div>
    <!-- ===== GAS ESTACIONARIO / CILINDRO ===== -->
    <template v-if="isLoad">
      <v-row class="mb-2">
        <v-col cols="12" md="4">
          <v-card class="pa-5 h-100 d-flex align-center">
            <v-progress-circular :model-value="g.level_now ?? 0" :color="levelColor" size="110" width="12" class="mr-4">
              <div class="text-center">
                <div class="text-h6">{{ g.level_now !== null ? g.level_now + '%' : '—' }}</div>
                <div class="text-caption text-medium-emphasis">hoy (est.)</div>
              </div>
            </v-progress-circular>
            <div>
              <div class="stat-label">Pedir gas</div>
              <div class="text-h6">{{ g.next_date ? date(g.next_date) : '—' }}</div>
              <div class="text-caption" :class="g.days_to_next !== null && g.days_to_next <= 7 ? 'text-warning font-weight-medium' : 'text-medium-emphasis'">
                {{ g.days_to_next === null ? 'Registra al menos 2 cargas' : g.days_to_next <= 0 ? 'Ya toca' : `en ${g.days_to_next} días (al llegar a 20%)` }}
              </div>
            </div>
          </v-card>
        </v-col>
        <v-col cols="6" md="2"><v-card class="pa-4 h-100"><div class="stat-label">Tanque</div>
          <div class="text-h6">{{ g.capacity ? `${g.capacity} ${unit}` : '—' }}</div>
          <div class="text-caption text-medium-emphasis">{{ g.capacity_estimated ? 'calculado con tus cargas' : g.capacity ? 'capturado' : 'anota % antes y después' }}</div></v-card></v-col>
        <v-col cols="6" md="2"><v-card class="pa-4 h-100"><div class="stat-label">Consumo</div>
          <div class="text-h6">{{ g.monthly ? `${g.monthly} ${unit}` : '—' }}</div><div class="text-caption text-medium-emphasis">al mes · {{ g.per_day ?? '—' }} {{ unit }}/día</div></v-card></v-col>
        <v-col cols="6" md="2"><v-card class="pa-4 h-100"><div class="stat-label">Costo al mes</div>
          <div class="text-h6 money">{{ g.monthly_cost ? money(g.monthly_cost) : '—' }}</div><div class="text-caption text-medium-emphasis">{{ g.price ? money(g.price) + '/' + unit : '' }}</div></v-card></v-col>
        <v-col cols="6" md="2"><v-card class="pa-4 h-100"><div class="stat-label">En {{ year }}</div>
          <div class="text-h6 money">{{ money(g.year_amount) }}</div><div class="text-caption text-medium-emphasis">{{ g.year_consumption }} {{ unit }}</div></v-card></v-col>
      </v-row>
      <v-card v-if="g.history.length >= 2" class="pa-5 mb-4">
        <div class="stat-label mb-2">Consumo diario entre cargas ({{ unit }}/día)</div>
        <ChartView type="bar" :data="gasChart" :height="200" :money-axis="false" :options="{ plugins: { legend: { display: false } } }" />
      </v-card>
    </template>

    <!-- ===== RECIBOS (luz, agua, gas natural) ===== -->
    <template v-else>
      <v-row class="mb-2">
        <v-col v-if="utility === 'luz'" cols="12" md="5">
          <v-card class="pa-5 h-100">
            <div class="d-flex align-center mb-2">
              <div class="stat-label">Riesgo de tarifa DAC</div><v-spacer />
              <v-chip size="small" :color="dacColor" :variant="home.dac.status === 'dac' ? 'flat' : 'tonal'">{{ dacLabel }}</v-chip>
            </div>
            <v-progress-linear :model-value="Math.min(100, home.dac.pct || 0)" :color="dacColor" height="14" rounded>
              <small class="font-weight-bold">{{ home.dac.pct ?? 0 }}%</small>
            </v-progress-linear>
            <div class="text-body-2 mt-2">
              Promedio: <strong>{{ home.dac.monthly_avg ?? '—' }} kWh/mes</strong> · límite tarifa {{ home.dac.tariff }}: {{ home.dac.limit }} kWh/mes
            </div>
            <div class="text-caption text-medium-emphasis mt-1">
              CFE promedia tus últimos 12 meses. Si pasas el límite te cambia a DAC (varias veces más cara y sin subsidio).
              <span v-if="home.dac.months_covered < 11">Llevas {{ home.dac.months_covered }} meses de datos: captura recibos anteriores para un promedio exacto.</span>
            </div>
          </v-card>
        </v-col>
        <v-col cols="6" :md="utility === 'luz' ? 2 : 3"><v-card class="pa-4 h-100"><div class="stat-label">Promedio</div>
          <div class="text-h6">{{ s.monthly_avg ?? '—' }} <span class="text-body-2">{{ unit }}/mes</span></div>
          <div class="text-caption text-medium-emphasis">últimos 12 meses</div></v-card></v-col>
        <v-col cols="6" :md="utility === 'luz' ? 2 : 3"><v-card class="pa-4 h-100"><div class="stat-label">Último recibo</div>
          <div class="text-h6">{{ s.last ? `${s.last.monthly} ${unit}/mes` : '—' }}</div>
          <div class="text-caption">
            <span v-if="s.last?.vs_prev !== null && s.last?.vs_prev !== undefined" :class="changeClass(s.last.vs_prev)">{{ signed(s.last.vs_prev) }} vs anteriores</span>
            <span v-if="s.last?.vs_last_year !== null && s.last?.vs_last_year !== undefined" :class="changeClass(s.last.vs_last_year)"> · {{ signed(s.last.vs_last_year) }} vs año pasado</span>
          </div></v-card></v-col>
        <v-col cols="6" :md="utility === 'luz' ? 3 : 3"><v-card class="pa-4 h-100"><div class="stat-label">En {{ year }}</div>
          <div class="text-h6 money">{{ money(s.year_amount) }}</div>
          <div class="text-caption text-medium-emphasis">{{ s.year_consumption.toLocaleString('es-MX') }} {{ unit }} · {{ s.unit_cost ? money(s.unit_cost) + '/' + unit : '' }}</div></v-card></v-col>
        <v-col v-if="utility !== 'luz'" cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Consejo</div>
          <div class="text-body-2">{{ utility === 'agua' ? 'Si el consumo sube sin razón, cierra todas las llaves y revisa si el medidor sigue girando: es una fuga.' : 'Revisa que no haya olor a gas y que las llamas sean azules.' }}</div></v-card></v-col>
      </v-row>
      <v-card v-if="s.history.length >= 2" class="pa-5 mb-4">
        <div class="stat-label mb-2">Consumo mensual por recibo ({{ unit }}/mes)</div>
        <ChartView type="bar" :data="billChart" :height="220" :money-axis="false" :options="{ plugins: { legend: { display: utility === 'luz' } } }" />
      </v-card>
    </template>

    <!-- Tabla -->
    <v-card>
      <div class="d-flex align-center pa-4">
        <div class="font-weight-medium">{{ isLoad ? 'Cargas' : 'Recibos' }}</div><v-spacer />
        <v-btn color="primary" variant="flat" :prepend-icon="info.icon" @click="emit('add')">{{ isLoad ? 'Registrar carga' : 'Registrar recibo' }}</v-btn>
      </div>
      <v-table density="compact">
        <thead>
          <tr v-if="isLoad"><th>Fecha</th><th class="text-end">{{ unit === 'kg' ? 'Kilos' : 'Litros' }}</th><th class="text-end">Precio</th>
            <th v-if="home.gas_type === 'estacionario'" class="text-center">Medidor</th><th class="text-end">Total</th><th /></tr>
          <tr v-else><th>Periodo</th><th class="text-end">Consumo</th><th class="text-end d-none d-sm-table-cell">Por mes</th><th class="text-end">Total</th>
            <th class="text-end d-none d-sm-table-cell">Cambio</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="b in rows" :key="b.id">
            <template v-if="isLoad">
              <td>{{ date(b.date) }}</td>
              <td class="text-end">{{ b.consumption ?? '—' }}</td>
              <td class="text-end money">{{ b.price_per_unit ? money(b.price_per_unit) : '—' }}</td>
              <td v-if="home.gas_type === 'estacionario'" class="text-center">{{ b.level_before !== null ? `${b.level_before}% → ${b.level_after}%` : '—' }}</td>
              <td class="text-end money">{{ money(b.amount) }}</td>
            </template>
            <template v-else>
              <td>{{ b.period_start ? `${shortDate(b.period_start)} – ${shortDate(b.period_end)}` : date(b.date) }}</td>
              <td class="text-end">{{ b.consumption !== null ? `${b.consumption.toLocaleString('es-MX')} ${unit}` : '—' }}</td>
              <td class="text-end d-none d-sm-table-cell">{{ b.stats ? b.stats.monthly : '—' }}</td>
              <td class="text-end money">{{ money(b.amount) }}</td>
              <td class="text-end d-none d-sm-table-cell"><span v-if="b.stats?.vs_prev !== null && b.stats?.vs_prev !== undefined" :class="changeClass(b.stats.vs_prev)">{{ signed(b.stats.vs_prev) }}</span></td>
            </template>
            <td class="text-end" style="white-space: nowrap">
              <v-icon v-if="b.transaction_id" icon="mdi-link-variant" size="14" color="success" title="Registrado en Movimientos" />
              <v-btn icon="mdi-pencil" size="x-small" variant="text" @click="emit('edit', b)" />
              <v-btn icon="mdi-delete" size="x-small" variant="text" @click="emit('remove', b)" />
            </td>
          </tr>
          <tr v-if="!rows.length"><td colspan="6" class="text-center text-medium-emphasis py-6">{{ emptyText }}</td></tr>
        </tbody>
      </v-table>
    </v-card>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { date, money, shortDate } from '@/utils/format';
import { UTILITIES, gasUnit } from '@/utils/home';
import ChartView from '@/components/ChartView.vue';

const props = defineProps({ home: { type: Object, required: true }, utility: { type: String, required: true } });
const emit = defineEmits(['add', 'edit', 'remove']);
const year = new Date().getFullYear();

const info = computed(() => UTILITIES[props.utility]);
const isLoad = computed(() => props.utility === 'gas' && props.home.gas_type !== 'natural');
const unit = computed(() => (props.utility === 'gas' ? gasUnit(props.home) : info.value.unit));
const g = computed(() => props.home.gas);
const s = computed(() => (props.utility === 'gas' ? props.home.gas.natural : props.home[props.utility]) || { history: [], year_consumption: 0, year_amount: 0 });
const rows = computed(() => props.home.bills.filter((b) => b.utility === props.utility));

const levelColor = computed(() => (g.value.level_now === null ? 'grey' : g.value.level_now <= 20 ? 'error' : g.value.level_now <= 35 ? 'warning' : 'success'));
const dacColor = computed(() => ({ dac: 'error', riesgo: 'warning', ok: 'success' }[props.home.dac.status] || 'grey'));
const dacLabel = computed(() => ({ dac: 'Arriba del límite', riesgo: 'Cerca del límite', ok: 'Tranquilo', sin_datos: 'Sin datos' }[props.home.dac.status]));
const emptyText = computed(() => (isLoad.value
  ? 'Registra cada carga con el % del medidor antes y después para calcular tu consumo y avisarte cuándo pedir.'
  : `Captura tus recibos de ${info.value.title.toLowerCase()} (también los anteriores) para ver tu consumo y detectar aumentos.`));

const signed = (n) => `${n > 0 ? '+' : ''}${n}%`;
const changeClass = (n) => (n >= 30 ? 'text-error' : n >= 10 ? 'text-warning' : n <= -10 ? 'text-success' : 'text-medium-emphasis');

const billChart = computed(() => {
  const h = s.value.history;
  const ds = [{ label: `${unit.value}/mes`, data: h.map((x) => x.monthly), backgroundColor: info.value.color, borderRadius: 4 }];
  if (props.utility === 'luz') {
    ds.push({ type: 'line', label: 'Límite DAC', data: h.map(() => props.home.dac.limit), borderColor: '#DC2626', borderDash: [6, 4], pointRadius: 0, fill: false });
  }
  return { labels: h.map((x) => date(x.date, { month: 'short', year: '2-digit' })), datasets: ds };
});
const gasChart = computed(() => ({
  labels: g.value.history.map((x) => date(x.date, { day: '2-digit', month: 'short' })),
  datasets: [{ label: `${unit.value}/día`, data: g.value.history.map((x) => x.per_day), backgroundColor: info.value.color, borderRadius: 4 }],
}));
</script>
