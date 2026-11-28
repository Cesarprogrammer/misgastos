<template>
  <div>
    <div class="page-header">
      <h1>Movimientos</h1>
      <v-btn variant="outlined" prepend-icon="mdi-file-excel" :loading="exporting" @click="exportCsv">Exportar CSV</v-btn>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="ui.openTransaction()">Nuevo</v-btn>
    </div>

    <v-card class="pa-4 mb-4">
      <v-row dense>
        <v-col cols="12" sm="6" md="2">
          <v-text-field v-model="filters.search" label="Buscar" prepend-inner-icon="mdi-magnify" clearable hide-details density="compact" />
        </v-col>
        <v-col cols="6" sm="3" md="2">
          <v-select v-model="filters.type" :items="typeItems" label="Tipo" clearable hide-details density="compact" />
        </v-col>
        <v-col cols="6" sm="3" md="2">
          <v-autocomplete v-model="filters.category_id" :items="catalogs.categories" item-title="name" item-value="id" label="Categoría" clearable hide-details density="compact" />
        </v-col>
        <v-col cols="6" sm="4" md="2">
          <v-select v-model="filters.source" :items="sourceItems" item-title="title" item-value="value" label="Cuenta / tarjeta" clearable hide-details density="compact" />
        </v-col>
        <v-col cols="6" sm="4" md="2">
          <v-text-field v-model="filters.from" type="date" label="Desde" hide-details density="compact" />
        </v-col>
        <v-col cols="6" sm="4" md="2">
          <v-text-field v-model="filters.to" type="date" label="Hasta" hide-details density="compact" />
        </v-col>
      </v-row>
      <div class="d-flex flex-wrap mt-3" style="gap: 6px">
        <v-chip v-for="p in presets" :key="p.label" variant="outlined" @click="applyPreset(p)">{{ p.label }}</v-chip>
      </div>
    </v-card>

    <v-row class="mb-1">
      <v-col cols="4"><v-card class="pa-3"><div class="stat-label">Ingresos</div><div class="text-h6 money text-income">{{ money(totals.ingresos) }}</div></v-card></v-col>
      <v-col cols="4"><v-card class="pa-3"><div class="stat-label">Gastos</div><div class="text-h6 money text-expense">{{ money(totals.gastos) }}</div></v-card></v-col>
      <v-col cols="4"><v-card class="pa-3"><div class="stat-label">Balance</div><div class="text-h6 money">{{ money(totals.ingresos - totals.gastos) }}</div></v-card></v-col>
    </v-row>

    <v-card>
      <v-data-table-server v-model:items-per-page="perPage" v-model:page="page" :headers="headers" :items="items" :items-length="total"
        :loading="loading" item-value="id" no-data-text="Sin movimientos con estos filtros" items-per-page-text="Por página"
        :items-per-page-options="[10, 25, 50, 100]" @click:row="(_, { item }) => ui.openTransaction(item)" class="clickable">
        <template #item.date="{ item }"><span class="text-no-wrap">{{ date(item.date) }}</span></template>
        <template #item.description="{ item }">
          <div class="d-flex align-center py-2">
            <v-avatar :color="item.category?.color || TYPE_INFO[item.type].color" variant="tonal" size="32" class="mr-3">
              <v-icon :icon="item.category?.icon || TYPE_INFO[item.type].icon" size="16" />
            </v-avatar>
            <div>
              <div class="font-weight-medium">{{ item.description || item.category?.name || TYPE_INFO[item.type].label }}</div>
              <div class="text-caption text-medium-emphasis">{{ item.category?.name }}</div>
            </div>
          </div>
        </template>
        <template #item.type="{ item }">
          <v-chip :color="TYPE_INFO[item.type].color" variant="tonal">{{ TYPE_INFO[item.type].label }}</v-chip>
        </template>
        <template #item.source="{ item }">
          <span class="text-body-2">{{ source(item) }}</span>
        </template>
        <template #item.amount="{ item }">
          <span class="money font-weight-medium" :class="item.type === 'ingreso' ? 'text-income' : item.type === 'gasto' ? 'text-expense' : ''">
            {{ TYPE_INFO[item.type].sign }}{{ money(item.amount) }}
          </span>
        </template>
      </v-data-table-server>
    </v-card>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api, { errorMessage, getToken, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { TYPE_INFO, date, money, today } from '@/utils/format';

const ui = useUiStore();
const catalogs = useCatalogStore();
const route = useRoute();

const items = ref([]);
const total = ref(0);
const totals = ref({ ingresos: 0, gastos: 0 });
const loading = ref(false);
const exporting = ref(false);
const page = ref(1);
const perPage = ref(25);

const first = today().slice(0, 8) + '01';
const filters = reactive({ search: '', type: route.query.type || null, category_id: null, source: route.query.source || null, from: first, to: today() });

const headers = [
  { title: 'Fecha', key: 'date', sortable: false, width: 130 },
  { title: 'Descripción', key: 'description', sortable: false },
  { title: 'Tipo', key: 'type', sortable: false },
  { title: 'Cuenta / tarjeta', key: 'source', sortable: false },
  { title: 'Monto', key: 'amount', sortable: false, align: 'end' },
];
const typeItems = Object.entries(TYPE_INFO).map(([value, t]) => ({ value, title: t.label }));
const sourceItems = [
  ...catalogs.accounts.map((a) => ({ value: `a${a.id}`, title: a.name })),
  ...catalogs.cards.map((c) => ({ value: `c${c.id}`, title: `💳 ${c.name}` })),
];

const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const now = new Date();
const presets = [
  { label: 'Este mes', from: iso(new Date(now.getFullYear(), now.getMonth(), 1)), to: today() },
  { label: 'Mes pasado', from: iso(new Date(now.getFullYear(), now.getMonth() - 1, 1)), to: iso(new Date(now.getFullYear(), now.getMonth(), 0)) },
  { label: 'Últimos 3 meses', from: iso(new Date(now.getFullYear(), now.getMonth() - 2, 1)), to: today() },
  { label: 'Este año', from: `${now.getFullYear()}-01-01`, to: today() },
  { label: 'Todo', from: null, to: null },
];
function applyPreset(p) {
  filters.from = p.from;
  filters.to = p.to;
}

function params() {
  const p = { search: filters.search, type: filters.type, category_id: filters.category_id, from: filters.from, to: filters.to };
  if (filters.source?.startsWith('a')) p.account_id = filters.source.slice(1);
  if (filters.source?.startsWith('c')) p.credit_card_id = filters.source.slice(1);
  return Object.fromEntries(Object.entries(p).filter(([, v]) => v !== null && v !== '' && v !== undefined));
}

function source(t) {
  if (t.type === 'transferencia') return `${t.account?.name} → ${t.to_account?.name}`;
  if (t.type === 'pago_tarjeta') return `${t.account?.name} → 💳 ${t.credit_card?.name}`;
  if (t.type === 'prestamo') return `Préstamo → ${t.account?.name}`;
  return t.credit_card ? `💳 ${t.credit_card.name}` : t.account?.name;
}

let timer;
async function load() {
  loading.value = true;
  try {
    const { data } = await api.get('/transactions', { params: { ...params(), page: page.value, per_page: perPage.value } });
    items.value = data.data;
    total.value = data.total;
    totals.value = data.totals;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

async function exportCsv() {
  exporting.value = true;
  try {
    const res = await fetch('/api/transactions/export?' + new URLSearchParams(params()), {
      headers: { Authorization: `Bearer ${getToken()}`, Accept: 'text/csv' },
    });
    if (!res.ok) throw new Error('No se pudo exportar');
    const url = URL.createObjectURL(await res.blob());
    const a = Object.assign(document.createElement('a'), { href: url, download: `movimientos_${today()}.csv` });
    a.click();
    URL.revokeObjectURL(url);
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    exporting.value = false;
  }
}

watch(filters, () => {
  clearTimeout(timer);
  timer = setTimeout(() => { page.value = 1; load(); }, 300);
});
watch([page, perPage], load);
watch(() => ui.version, load);
onMounted(load);
</script>
