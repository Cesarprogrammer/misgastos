<template>
  <div>
    <div class="page-header">
      <h1>Metas de ahorro</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="edit()">Nueva meta</v-btn>
    </div>

    <v-alert v-if="!goals.some((g) => g.is_emergency_fund)" type="info" variant="tonal" class="mb-5" icon="mdi-shield-alert-outline">
      <strong>¿Tienes fondo de emergencia?</strong> Es la base de unas finanzas sanas: 3 a 6 meses de tus gastos guardados para imprevistos
      (desempleo, salud, reparaciones). Crea una meta y márcala como fondo de emergencia.
      <template #append><v-btn variant="flat" color="info" size="small" @click="edit(null, true)">Crear fondo</v-btn></template>
    </v-alert>

    <v-row>
      <v-col v-for="g in goals" :key="g.id" cols="12" md="6" xl="4">
        <v-card class="pa-5 h-100">
          <div class="d-flex align-center mb-4">
            <v-avatar :color="g.color" size="44" rounded="lg" class="mr-3"><v-icon :icon="g.icon" color="white" /></v-avatar>
            <div class="flex-grow-1">
              <div class="font-weight-medium">{{ g.name }}</div>
              <div class="text-caption text-medium-emphasis">
                <v-chip v-if="g.is_emergency_fund" color="info" variant="tonal" size="x-small" class="mr-1">Fondo de emergencia</v-chip>
                <span v-if="g.target_date">Para el {{ date(g.target_date) }}</span>
              </div>
            </div>
            <v-menu>
              <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" size="small" /></template>
              <v-list density="compact">
                <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="edit(g)" />
                <v-list-item prepend-icon="mdi-history" title="Historial" @click="history = g" />
                <v-list-item prepend-icon="mdi-delete" title="Eliminar" base-color="error" @click="remove(g)" />
              </v-list>
            </v-menu>
          </div>
          <div class="d-flex align-center">
            <v-progress-circular :model-value="g.percent" :color="g.color" size="84" width="9" class="mr-4">
              <span class="font-weight-bold">{{ g.percent.toFixed(0) }}%</span>
            </v-progress-circular>
            <div>
              <div class="text-h6 money">{{ money(g.saved) }}</div>
              <div class="text-caption text-medium-emphasis">de {{ money(g.target_amount) }}</div>
              <div v-if="g.remaining > 0" class="text-caption mt-1">Faltan <strong class="money">{{ money(g.remaining) }}</strong></div>
              <div v-else class="text-success font-weight-medium mt-1">🎉 ¡Meta cumplida!</div>
            </div>
          </div>
          <v-alert v-if="g.monthly_needed" variant="tonal" density="compact" color="primary" class="mt-4 text-body-2" icon="mdi-calendar-month">
            Ahorra <strong class="money">{{ money(g.monthly_needed) }}</strong> al mes durante {{ g.months_left }} meses para lograrlo a tiempo.
          </v-alert>
          <div class="d-flex mt-4" style="gap: 8px">
            <v-btn size="small" variant="tonal" color="success" prepend-icon="mdi-plus" @click="contribute(g, 1)">Abonar</v-btn>
            <v-btn size="small" variant="tonal" prepend-icon="mdi-minus" :disabled="g.saved <= 0" @click="contribute(g, -1)">Retirar</v-btn>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Meta -->
    <v-dialog v-model="dialog" max-width="480">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ form.id ? 'Editar meta' : 'Nueva meta de ahorro' }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="form.name" label="Nombre" placeholder="Ej. Viaje, enganche de auto…" :error-messages="errors.name" />
          <v-text-field v-model.number="form.target_amount" type="number" label="Monto objetivo" prefix="$" :error-messages="errors.target_amount" />
          <v-text-field v-model="form.target_date" type="date" label="Fecha objetivo (opcional)" clearable />
          <v-switch v-model="form.is_emergency_fund" color="info" label="Es mi fondo de emergencia" hide-details class="mb-2" />
          <ColorIconPicker v-model:color="form.color" v-model:icon="form.icon" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer /><v-btn variant="text" @click="dialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Abono / retiro -->
    <v-dialog v-model="contribDialog" max-width="420">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ contrib.sign > 0 ? 'Abonar a' : 'Retirar de' }} {{ contrib.goal?.name }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model.number="contrib.amount" type="number" label="Monto" prefix="$" autofocus />
          <v-text-field v-model="contrib.date" type="date" label="Fecha" />
          <v-text-field v-model="contrib.note" label="Nota (opcional)" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer /><v-btn variant="text" @click="contribDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :disabled="!(contrib.amount > 0)" @click="saveContribution">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Historial -->
    <v-dialog :model-value="!!history" max-width="480" @update:model-value="history = null">
      <v-card v-if="history">
        <v-card-title class="pt-4 px-6">Historial · {{ history.name }}</v-card-title>
        <v-card-text class="px-6">
          <v-list density="compact">
            <v-list-item v-for="c in history.contributions" :key="c.id" class="px-0">
              <v-list-item-title class="money" :class="c.amount > 0 ? 'text-income' : 'text-expense'">{{ c.amount > 0 ? '+' : '' }}{{ money(c.amount) }}</v-list-item-title>
              <v-list-item-subtitle>{{ date(c.date) }} {{ c.note ? '· ' + c.note : '' }}</v-list-item-subtitle>
              <template #append><v-btn icon="mdi-delete-outline" size="small" variant="text" @click="deleteContribution(c)" /></template>
            </v-list-item>
          </v-list>
          <div v-if="!history.contributions.length" class="text-medium-emphasis">Sin movimientos</div>
        </v-card-text>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import ColorIconPicker from '@/components/ColorIconPicker.vue';
import { date, money, today } from '@/utils/format';

const ui = useUiStore();
const goals = ref([]);
const dialog = ref(false);
const saving = ref(false);
const errors = ref({});
const form = ref({});
const contribDialog = ref(false);
const contrib = ref({});
const history = ref(null);

function edit(g = null, emergency = false) {
  errors.value = {};
  form.value = g
    ? { ...g }
    : { name: emergency ? 'Fondo de emergencia' : '', target_amount: null, target_date: null, color: emergency ? '#0891B2' : '#16A34A', icon: emergency ? 'mdi-shield-check' : 'mdi-piggy-bank', is_emergency_fund: emergency };
  dialog.value = true;
}

async function load() {
  try {
    goals.value = (await api.get('/savings-goals')).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function save() {
  saving.value = true;
  try {
    const { contributions, ...data } = form.value;
    if (data.id) await api.put(`/savings-goals/${data.id}`, data);
    else await api.post('/savings-goals', data);
    dialog.value = false;
    toast('Meta guardada');
    load();
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove(g) {
  if (!(await ui.ask(`¿Eliminar la meta "${g.name}"?`))) return;
  await api.delete(`/savings-goals/${g.id}`);
  load();
}

function contribute(goal, sign) {
  contrib.value = { goal, sign, amount: sign > 0 ? goal.monthly_needed || null : null, date: today(), note: '' };
  contribDialog.value = true;
}

async function saveContribution() {
  const c = contrib.value;
  try {
    await api.post(`/savings-goals/${c.goal.id}/contributions`, { amount: c.amount * c.sign, date: c.date, note: c.note });
    contribDialog.value = false;
    toast(c.sign > 0 ? '¡Abono registrado!' : 'Retiro registrado');
    load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function deleteContribution(c) {
  const { data } = await api.delete(`/goal-contributions/${c.id}`);
  history.value = data;
  load();
}

onMounted(load);
</script>
