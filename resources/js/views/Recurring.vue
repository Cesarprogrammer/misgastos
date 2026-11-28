<template>
  <div>
    <div class="page-header">
      <h1>Pagos fijos y suscripciones</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="edit()">Nuevo pago fijo</v-btn>
    </div>

    <v-row class="mb-2">
      <v-col cols="6" md="4"><v-card class="pa-4"><div class="stat-label">Compromiso mensual</div><div class="text-h6 money">{{ money(monthlyTotal) }}</div></v-card></v-col>
      <v-col cols="6" md="4"><v-card class="pa-4"><div class="stat-label">Al año</div><div class="text-h6 money">{{ money(monthlyTotal * 12) }}</div></v-card></v-col>
      <v-col cols="12" md="4"><v-card class="pa-4"><div class="stat-label">Suscripciones (deseos)</div><div class="text-h6 money">{{ money(subsTotal) }}/mes</div></v-card></v-col>
    </v-row>
    <v-alert v-if="subsTotal > 0" type="info" variant="tonal" density="compact" class="mb-4" icon="mdi-lightbulb-on-outline">
      Revisa tus suscripciones cada pocos meses: cancelar las que no usas te ahorraría hasta {{ money(subsTotal * 12) }} al año.
    </v-alert>

    <v-card>
      <v-list lines="two" class="py-0">
        <template v-for="(r, i) in items" :key="r.id">
          <v-divider v-if="i" />
          <v-list-item :class="{ 'opacity-50': !r.is_active }" class="py-3">
            <template #prepend>
              <v-avatar :color="r.category?.color || 'primary'" variant="tonal"><v-icon :icon="r.category?.icon || 'mdi-calendar-sync'" /></v-avatar>
            </template>
            <v-list-item-title class="font-weight-medium">{{ r.name }}</v-list-item-title>
            <v-list-item-subtitle>
              <span class="text-capitalize">{{ r.frequency }}</span> ·
              {{ r.credit_card ? '💳 ' + r.credit_card.name : r.account?.name || 'Sin método de pago' }} ·
              Próximo: <span :class="dueClass(r)">{{ date(r.next_date) }}</span>
            </v-list-item-subtitle>
            <template #append>
              <div class="d-flex align-center" style="gap: 4px">
                <span class="money font-weight-medium mr-2">{{ money(r.amount) }}</span>
                <v-btn v-if="r.is_active" size="small" color="primary" variant="tonal" @click="pay(r)">Pagar</v-btn>
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" size="small" /></template>
                  <v-list density="compact">
                    <v-list-item prepend-icon="mdi-skip-next" title="Omitir este periodo" @click="skip(r)" />
                    <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="edit(r)" />
                    <v-list-item prepend-icon="mdi-delete" title="Eliminar" base-color="error" @click="remove(r)" />
                  </v-list>
                </v-menu>
              </div>
            </template>
          </v-list-item>
        </template>
      </v-list>
      <div v-if="!items.length" class="pa-8 text-center text-medium-emphasis">
        <v-icon icon="mdi-calendar-sync" size="48" class="mb-2" /><br>
        Registra renta, servicios, Netflix, gimnasio… y te recordaremos cuándo pagarlos.
      </div>
    </v-card>

    <v-dialog v-model="dialog" max-width="500">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ form.id ? 'Editar pago fijo' : 'Nuevo pago fijo' }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="form.name" label="Nombre" placeholder="Ej. Renta, Spotify, Gimnasio" :error-messages="errors.name" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="form.amount" type="number" label="Monto" prefix="$" :error-messages="errors.amount" /></v-col>
            <v-col cols="6"><v-select v-model="form.frequency" :items="frequencies" label="Frecuencia" /></v-col>
          </v-row>
          <v-text-field v-model="form.next_date" type="date" label="Próxima fecha de pago" :error-messages="errors.next_date" />
          <v-autocomplete v-model="form.category_id" :items="catalogs.expenseCategories" item-title="name" item-value="id" label="Categoría" clearable />
          <v-select v-model="form.method" :items="methods" item-title="title" item-value="value" label="Se paga con" clearable />
          <v-switch v-model="form.is_active" label="Activo" color="primary" hide-details />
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
import { date, daysUntil, money, today } from '@/utils/format';

const catalogs = useCatalogStore();
const ui = useUiStore();
const items = ref([]);
const dialog = ref(false);
const saving = ref(false);
const errors = ref({});
const form = ref({});

const frequencies = [
  { value: 'semanal', title: 'Semanal' }, { value: 'quincenal', title: 'Quincenal' }, { value: 'mensual', title: 'Mensual' },
  { value: 'bimestral', title: 'Bimestral' }, { value: 'anual', title: 'Anual' },
];
const methods = computed(() => [
  ...catalogs.activeAccounts.map((a) => ({ value: `a${a.id}`, title: a.name })),
  ...catalogs.activeCards.map((c) => ({ value: `c${c.id}`, title: `💳 ${c.name}` })),
]);
const active = computed(() => items.value.filter((r) => r.is_active));
const monthlyTotal = computed(() => active.value.reduce((s, r) => s + r.monthly_equivalent, 0));
const subsTotal = computed(() => active.value.filter((r) => r.category?.name === 'Suscripciones').reduce((s, r) => s + r.monthly_equivalent, 0));

function dueClass(r) {
  const n = daysUntil(r.next_date);
  return n < 0 ? 'text-error font-weight-bold' : n <= 3 ? 'text-warning font-weight-medium' : '';
}

function edit(r = null) {
  errors.value = {};
  form.value = r
    ? { ...r, method: r.account_id ? `a${r.account_id}` : r.credit_card_id ? `c${r.credit_card_id}` : null }
    : { name: '', amount: null, frequency: 'mensual', next_date: today(), category_id: null, method: null, is_active: true };
  dialog.value = true;
}

async function load() {
  try {
    items.value = (await api.get('/recurring-payments')).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function save() {
  saving.value = true;
  const f = form.value;
  const data = {
    name: f.name, amount: f.amount, frequency: f.frequency, next_date: f.next_date, category_id: f.category_id, is_active: f.is_active,
    account_id: f.method?.startsWith('a') ? Number(f.method.slice(1)) : null,
    credit_card_id: f.method?.startsWith('c') ? Number(f.method.slice(1)) : null,
  };
  try {
    if (f.id) await api.put(`/recurring-payments/${f.id}`, data);
    else await api.post('/recurring-payments', data);
    dialog.value = false;
    toast('Pago fijo guardado');
    load();
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function pay(r) {
  if (!r.account_id && !r.credit_card_id) {
    toast('Edita el pago y elige con qué cuenta o tarjeta se paga', 'warning');
    return edit(r);
  }
  if (!(await ui.ask(`¿Registrar pago de ${r.name}?`, `Se registrará un gasto de ${money(r.amount)} con fecha de hoy y se programará el siguiente.`, 'primary'))) return;
  try {
    await api.post(`/recurring-payments/${r.id}/pay`);
    toast('Pago registrado');
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function skip(r) {
  await api.post(`/recurring-payments/${r.id}/skip`);
  load();
}

async function remove(r) {
  if (!(await ui.ask(`¿Eliminar "${r.name}"?`))) return;
  await api.delete(`/recurring-payments/${r.id}`);
  load();
}

watch(() => ui.version, load);
onMounted(load);
</script>
