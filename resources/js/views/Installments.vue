<template>
  <div>
    <div class="page-header">
      <h1>Compras a meses</h1>
      <v-btn-toggle v-model="filter" density="compact" variant="outlined" divided color="primary">
        <v-btn value="active">Activas</v-btn><v-btn value="done">Liquidadas</v-btn><v-btn value="all">Todas</v-btn>
      </v-btn-toggle>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" :disabled="!catalogs.activeCards.length" @click="dialog = true">Nueva compra</v-btn>
    </div>

    <v-row class="mb-2">
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Compras activas</div><div class="text-h6">{{ active.length }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Pagas al mes</div><div class="text-h6 money">{{ money(monthly) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Saldo pendiente</div><div class="text-h6 money text-expense">{{ money(pendingTotal) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Libre de mensualidades</div><div class="text-h6">{{ freeDate }}</div></v-card></v-col>
    </v-row>

    <v-card v-if="active.length" class="pa-5 mb-5">
      <div class="stat-label mb-3">Proyección de mensualidades (próximos 12 meses)</div>
      <ChartView type="bar" :data="projection" :height="220" :options="{ scales: { x: { stacked: true }, y: { stacked: true } } }" />
      <div class="text-caption text-medium-emphasis mt-2">Ve cuándo se libera tu flujo de efectivo. Evita sumar nuevas compras a meses si tus mensualidades superan el 20% de tu ingreso.</div>
    </v-card>

    <v-row>
      <v-col v-for="p in filtered" :key="p.id" cols="12" md="6" xl="4"><PlanCard :plan="p" show-card @changed="load" /></v-col>
      <v-col v-if="!filtered.length" cols="12">
        <v-card class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-calendar-check" size="48" class="mb-2" /><br>
          {{ catalogs.activeCards.length ? 'No hay compras a meses en esta vista.' : 'Primero registra una tarjeta de crédito.' }}
        </v-card>
      </v-col>
    </v-row>

    <InstallmentPlanDialog v-model="dialog" @saved="load" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import ChartView from '@/components/ChartView.vue';
import InstallmentPlanDialog from '@/components/InstallmentPlanDialog.vue';
import PlanCard from '@/components/PlanCard.vue';
import { date, money, monthLabel } from '@/utils/format';

const catalogs = useCatalogStore();
const ui = useUiStore();
const plans = ref([]);
const filter = ref('active');
const dialog = ref(false);

const isActive = (p) => p.installments.some((i) => !i.paid_at);
const active = computed(() => plans.value.filter(isActive));
const filtered = computed(() => (filter.value === 'all' ? plans.value : filter.value === 'active' ? active.value : plans.value.filter((p) => !isActive(p))));
const pendingAll = computed(() => active.value.flatMap((p) => p.installments.filter((i) => !i.paid_at).map((i) => ({ ...i, plan: p }))));
const monthly = computed(() => active.value.reduce((s, p) => s + p.monthly_payment, 0));
const pendingTotal = computed(() => pendingAll.value.reduce((s, i) => s + i.amount, 0));
const freeDate = computed(() => {
  if (!pendingAll.value.length) return '¡Ya!';
  const last = pendingAll.value.map((i) => i.due_date).sort().at(-1);
  return date(last, { month: 'short', year: 'numeric' });
});

const projection = computed(() => {
  const now = new Date();
  const months = Array.from({ length: 12 }, (_, k) => {
    const d = new Date(now.getFullYear(), now.getMonth() + k, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
  });
  const colors = catalogs.cards.reduce((m, c) => ({ ...m, [c.id]: c.color }), {});
  const byCard = {};
  pendingAll.value.forEach((i) => {
    const key = i.plan.credit_card_id;
    byCard[key] ??= months.map(() => 0);
    const idx = months.indexOf(i.due_date.slice(0, 7));
    if (idx >= 0) byCard[key][idx] += i.amount;
  });
  return {
    labels: months.map((m) => monthLabel(m)),
    datasets: Object.entries(byCard).map(([id, data]) => ({
      label: catalogs.cards.find((c) => c.id === Number(id))?.name, data, backgroundColor: colors[id], borderRadius: 4, maxBarThickness: 30,
    })),
  };
});

async function load() {
  try {
    plans.value = (await api.get('/installment-plans')).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>
