<template>
  <div>
    <div class="page-header">
      <h1>Presupuestos</h1>
      <v-text-field v-model="month" type="month" label="Mes" hide-details density="compact" style="max-width: 190px" />
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="edit()">Nuevo presupuesto</v-btn>
    </div>

    <v-row class="mb-2">
      <v-col cols="12" sm="4"><v-card class="pa-4"><div class="stat-label">Presupuestado</div><div class="text-h6 money">{{ money(totals.amount) }}</div></v-card></v-col>
      <v-col cols="6" sm="4"><v-card class="pa-4"><div class="stat-label">Gastado</div><div class="text-h6 money text-expense">{{ money(totals.spent) }}</div></v-card></v-col>
      <v-col cols="6" sm="4"><v-card class="pa-4"><div class="stat-label">Disponible</div>
        <div class="text-h6 money" :class="totals.amount - totals.spent < 0 ? 'text-expense' : 'text-income'">{{ money(totals.amount - totals.spent) }}</div></v-card></v-col>
    </v-row>

    <v-row>
      <v-col v-for="b in budgets" :key="b.id" cols="12" md="6" xl="4">
        <v-card class="pa-5">
          <div class="d-flex align-center mb-3">
            <v-avatar :color="b.category.color" variant="tonal" size="40" class="mr-3"><v-icon :icon="b.category.icon" size="20" /></v-avatar>
            <div class="flex-grow-1">
              <div class="font-weight-medium">{{ b.category.name }}</div>
              <div class="text-caption text-medium-emphasis">Límite mensual {{ money(b.amount) }}</div>
            </div>
            <v-btn icon="mdi-pencil" size="small" variant="text" @click="edit(b)" />
            <v-btn icon="mdi-delete-outline" size="small" variant="text" @click="remove(b)" />
          </div>
          <div class="d-flex align-end mb-1">
            <span class="text-h6 money">{{ money(b.spent) }}</span>
            <v-spacer /><span class="font-weight-medium" :class="`text-${color(b)}`">{{ b.percent.toFixed(0) }}%</span>
          </div>
          <v-progress-linear :model-value="Math.min(100, b.percent)" :color="color(b)" height="10" rounded />
          <div class="d-flex text-caption text-medium-emphasis mt-2">
            <span v-if="b.remaining >= 0">Te quedan {{ money(b.remaining) }}</span>
            <span v-else class="text-error">Excedido por {{ money(-b.remaining) }}</span>
            <v-spacer />
            <span v-if="isCurrent && b.projected > 0" :class="b.projected > b.amount ? 'text-warning' : ''">Proyección: {{ money(b.projected) }}</span>
          </div>
          <div v-if="isCurrent && b.remaining > 0" class="text-caption text-medium-emphasis">
            Puedes gastar ~{{ money(b.remaining / daysLeft) }} por día el resto del mes.
          </div>
        </v-card>
      </v-col>
      <v-col v-if="!budgets.length" cols="12">
        <v-card class="pa-8 text-center">
          <v-icon icon="mdi-chart-donut" size="48" color="primary" class="mb-2" />
          <div class="text-h6 mb-1">Crea tu primer presupuesto</div>
          <p class="text-medium-emphasis mb-4">Define cuánto quieres gastar al mes en cada categoría y te avisaremos cuando te acerques al límite.</p>
          <v-btn color="primary" variant="flat" @click="edit()">Crear presupuesto</v-btn>
        </v-card>
      </v-col>
    </v-row>

    <v-dialog v-model="dialog" max-width="440">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ form.id ? 'Editar presupuesto' : 'Nuevo presupuesto' }}</v-card-title>
        <v-card-text class="px-6">
          <v-autocomplete v-model="form.category_id" :items="availableCategories" item-title="name" item-value="id" label="Categoría"
            :disabled="!!form.id" :error-messages="errors.category_id" />
          <v-text-field v-model.number="form.amount" type="number" label="Límite mensual" prefix="$" :error-messages="errors.amount" />
          <div v-if="suggestion" class="text-caption text-medium-emphasis">
            Promedio gastado en los últimos 3 meses: <strong>{{ money(suggestion) }}</strong>
            <v-btn size="x-small" variant="text" color="primary" @click="form.amount = Math.round(suggestion * 0.9)">Usar −10%</v-btn>
          </div>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer /><v-btn variant="text" @click="dialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { currentMonth, money } from '@/utils/format';

const catalogs = useCatalogStore();
const ui = useUiStore();
const budgets = ref([]);
const month = ref(currentMonth());
const dialog = ref(false);
const saving = ref(false);
const errors = ref({});
const form = ref({});
const suggestion = ref(null);

const isCurrent = computed(() => month.value === currentMonth());
const daysLeft = computed(() => {
  const t = new Date();
  return new Date(t.getFullYear(), t.getMonth() + 1, 0).getDate() - t.getDate() + 1;
});
const totals = computed(() => budgets.value.reduce((s, b) => ({ amount: s.amount + b.amount, spent: s.spent + b.spent }), { amount: 0, spent: 0 }));
const availableCategories = computed(() => catalogs.expenseCategories.filter((c) => form.value.id || !budgets.value.some((b) => b.category_id === c.id)));
const color = (b) => (b.percent > 100 ? 'error' : b.percent >= 80 ? 'warning' : 'success');

watch(() => form.value.category_id, async (id) => {
  suggestion.value = null;
  if (!id || !dialog.value) return;
  const d = new Date();
  const from = new Date(d.getFullYear(), d.getMonth() - 3, 1);
  const to = new Date(d.getFullYear(), d.getMonth(), 0);
  const iso = (x) => x.toISOString().slice(0, 10);
  const { data } = await api.get('/transactions', { params: { category_id: id, type: 'gasto', from: iso(from), to: iso(to), per_page: 1 } });
  suggestion.value = data.totals.gastos / 3 || null;
});

function edit(b = null) {
  errors.value = {};
  form.value = b ? { id: b.id, category_id: b.category_id, amount: b.amount } : { category_id: null, amount: null };
  dialog.value = true;
}

async function load() {
  try {
    budgets.value = (await api.get('/budgets', { params: { month: month.value } })).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function save() {
  saving.value = true;
  try {
    if (form.value.id) await api.put(`/budgets/${form.value.id}`, form.value);
    else await api.post('/budgets', form.value);
    dialog.value = false;
    toast('Presupuesto guardado');
    load();
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove(b) {
  if (!(await ui.ask(`¿Eliminar el presupuesto de ${b.category.name}?`))) return;
  await api.delete(`/budgets/${b.id}`);
  load();
}

watch(month, load);
watch(() => ui.version, load);
onMounted(load);
</script>
