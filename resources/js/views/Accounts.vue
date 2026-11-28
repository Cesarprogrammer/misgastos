<template>
  <div>
    <div class="page-header">
      <h1>Cuentas</h1>
      <v-btn variant="outlined" prepend-icon="mdi-swap-horizontal" @click="ui.openTransaction(null, { type: 'transferencia' })">Transferir</v-btn>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="edit()">Nueva cuenta</v-btn>
    </div>

    <v-card class="pa-5 mb-5">
      <div class="stat-label">Saldo total en cuentas activas</div>
      <div class="stat-value money">{{ money(totalBalance) }}</div>
    </v-card>

    <v-row>
      <v-col v-for="a in catalogs.accounts" :key="a.id" cols="12" sm="6" lg="4">
        <v-card class="pa-5" :class="{ 'opacity-60': !a.is_active }">
          <div class="d-flex align-center mb-4">
            <v-avatar :color="a.color" size="44" rounded="lg" class="mr-3"><v-icon :icon="a.icon" color="white" /></v-avatar>
            <div>
              <div class="font-weight-medium">{{ a.name }}</div>
              <div class="text-caption text-medium-emphasis">{{ typeLabel(a.type) }}<span v-if="!a.is_active"> · Inactiva</span></div>
            </div>
            <v-spacer />
            <v-menu>
              <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" size="small" /></template>
              <v-list density="compact">
                <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="edit(a)" />
                <v-list-item prepend-icon="mdi-scale-balance" title="Cuadrar saldo" @click="openReconcile(a)" />
                <v-list-item prepend-icon="mdi-format-list-bulleted" title="Ver movimientos" :to="`/movimientos`" />
                <v-list-item prepend-icon="mdi-delete" title="Eliminar" base-color="error" @click="remove(a)" />
              </v-list>
            </v-menu>
          </div>
          <div class="stat-label">Saldo actual</div>
          <div class="text-h5 font-weight-bold money" :class="a.balance < 0 ? 'text-expense' : ''">{{ money(a.balance) }}</div>

          <v-alert v-if="a.reconciliation" :type="recStatus(a.reconciliation.difference).type" :icon="recStatus(a.reconciliation.difference).icon"
            variant="tonal" density="compact" class="mt-3" style="cursor: pointer" @click="openReconcile(a)">
            <div class="font-weight-bold">{{ recStatus(a.reconciliation.difference).title }}</div>
            <div class="text-caption">
              Real al {{ date(a.reconciliation.date) }}: <span class="money">{{ money(a.reconciliation.real_balance) }}</span>
              · Sistema: <span class="money">{{ money(a.reconciliation.system_balance) }}</span>
            </div>
            <div class="text-caption text-medium-emphasis">Ver historial ({{ a.checks_count }} {{ a.checks_count === 1 ? 'cuadre' : 'cuadres' }})</div>
          </v-alert>

          <div class="d-flex flex-wrap mt-4" style="gap: 8px">
            <v-btn size="small" variant="tonal" color="income" prepend-icon="mdi-plus" @click="ui.openTransaction(null, { type: 'ingreso', account_id: a.id })">Ingreso</v-btn>
            <v-btn size="small" variant="tonal" color="expense" prepend-icon="mdi-minus" @click="ui.openTransaction(null, { type: 'gasto', account_id: a.id })">Gasto</v-btn>
            <v-btn size="small" variant="text" prepend-icon="mdi-scale-balance" @click="openReconcile(a)">Cuadrar</v-btn>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <v-dialog v-model="dialog" max-width="480">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ form.id ? 'Editar cuenta' : 'Nueva cuenta' }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="form.name" label="Nombre" placeholder="Ej. Nómina BBVA" :error-messages="errors.name" />
          <v-select v-model="form.type" :items="ACCOUNT_TYPES" label="Tipo" @update:model-value="(v) => (form.icon = ACCOUNT_TYPES.find((t) => t.value === v).icon)" />
          <v-text-field v-model.number="form.initial_balance" type="number" label="Saldo inicial" prefix="$"
            hint="Lo que tenías en la cuenta al empezar a usar la app" persistent-hint :error-messages="errors.initial_balance" class="mb-3" />
          <ColorIconPicker v-model:color="form.color" v-model:icon="form.icon" />
          <v-switch v-model="form.is_active" label="Cuenta activa" color="primary" hide-details class="mt-2" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer /><v-btn variant="text" @click="dialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="rec.show" max-width="560" scrollable>
      <v-card v-if="rec.account">
        <v-card-title class="pt-4 px-6">Cuadrar saldo · {{ rec.account.name }}</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-4">
            Anota el dinero que tienes en realidad (efectivo en mano o lo que dice tu banco). Cada cuadre queda en el historial;
            el más reciente es el que se muestra en la cuenta y en el panel. No se modifica ningún movimiento.
          </p>

          <div class="d-flex align-center mb-2">
            <span class="font-weight-medium">{{ rec.editingId ? `Editando cuadre del ${date(rec.date)}` : 'Nuevo cuadre' }}</span>
            <v-spacer />
            <span class="text-caption text-medium-emphasis">Sistema hoy: <span class="money font-weight-bold">{{ money(rec.account.balance) }}</span></span>
          </div>
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-text-field v-model.number="rec.real" type="number" label="Saldo real" prefix="$" autofocus :error-messages="rec.errors.real_balance" />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model="rec.date" type="date" label="Fecha" :max="today()" :error-messages="rec.errors.date" />
            </v-col>
          </v-row>
          <v-text-field v-model="rec.notes" label="Nota (opcional)" placeholder="Ej. Conté el efectivo de la cartera" :error-messages="rec.errors.notes" />
          <v-alert v-if="!rec.editingId && sameDayCheck" type="info" variant="tonal" density="compact" class="mb-3">
            Ya tienes un cuadre el {{ date(rec.date) }}; al guardar se actualizará.
          </v-alert>
          <v-alert v-if="hasReal && rec.date === today()" :type="recStatus(recDiff).type" :icon="recStatus(recDiff).icon" variant="tonal" class="mb-3">
            <div class="font-weight-bold">{{ recStatus(recDiff).title }}</div>
            <div class="text-body-2">{{ recStatus(recDiff).text }}</div>
          </v-alert>
          <div class="d-flex mb-2" style="gap: 8px">
            <v-spacer />
            <v-btn v-if="rec.editingId" variant="text" @click="resetRecForm">Cancelar edición</v-btn>
            <v-btn color="primary" variant="flat" :disabled="!hasReal" :loading="rec.saving" @click="saveReconcile">
              {{ rec.editingId ? 'Guardar cambios' : 'Guardar cuadre' }}
            </v-btn>
          </div>

          <v-divider class="my-3" />
          <div class="font-weight-medium mb-2">Historial</div>
          <div v-if="rec.loading" class="text-center py-4"><v-progress-circular indeterminate size="24" /></div>
          <div v-else-if="!rec.history.length" class="text-medium-emphasis text-body-2 py-2">Todavía no has cuadrado esta cuenta.</div>
          <v-list v-else density="compact" class="pa-0">
            <v-list-item v-for="c in rec.history" :key="c.id" class="px-0" :active="c.id === rec.editingId">
              <template #prepend>
                <v-icon :icon="recStatus(c.difference).icon" :color="recStatus(c.difference).type" class="mr-3" />
              </template>
              <v-list-item-title class="font-weight-medium">
                {{ date(c.date) }} · <span :class="`text-${recStatus(c.difference).type}`">{{ recStatus(c.difference).title }}</span>
              </v-list-item-title>
              <v-list-item-subtitle>
                Real <span class="money">{{ money(c.real_balance) }}</span> · Sistema <span class="money">{{ money(c.system_balance) }}</span>
                <span v-if="Math.abs(c.original_difference - c.difference) >= 0.01"> · al anotarlo: {{ recStatus(c.original_difference).title.toLowerCase() }}</span>
              </v-list-item-subtitle>
              <v-list-item-subtitle v-if="c.notes" class="font-italic">{{ c.notes }}</v-list-item-subtitle>
              <template #append>
                <v-btn icon="mdi-pencil" variant="text" size="small" @click="editCheck(c)" />
                <v-btn icon="mdi-delete" variant="text" size="small" color="error" @click="removeCheck(c)" />
              </template>
            </v-list-item>
          </v-list>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn variant="text" prepend-icon="mdi-format-list-bulleted" :to="{ path: '/movimientos', query: { source: `a${rec.account.id}` } }">
            Revisar movimientos
          </v-btn>
          <v-spacer /><v-btn variant="text" @click="rec.show = false">Cerrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import ColorIconPicker from '@/components/ColorIconPicker.vue';
import { ACCOUNT_TYPES, date, money } from '@/utils/format';

const catalogs = useCatalogStore();
const ui = useUiStore();
const dialog = ref(false);
const saving = ref(false);
const errors = ref({});
const form = ref({});

const totalBalance = computed(() => catalogs.activeAccounts.reduce((s, a) => s + a.balance, 0));
// Cuadrar saldo: historial de saldos reales anotados vs. registros; no modifica movimientos.
const today = () => new Date().toLocaleDateString('en-CA');
const rec = ref({ show: false, account: null, history: [], loading: false, editingId: null, real: null, date: today(), notes: '', saving: false, errors: {} });
const sameDayCheck = computed(() => rec.value.history.some((c) => c.date === rec.value.date));
const hasReal = computed(() => rec.value.real !== null && rec.value.real !== '' && !Number.isNaN(Number(rec.value.real)));
// Vista previa contra el saldo de hoy; para otras fechas el servidor lo calcula al guardar.
const recDiff = computed(() => Math.round((Number(rec.value.real) - rec.value.account.balance) * 100) / 100);

function recStatus(diff) {
  if (Math.abs(diff) < 0.01) {
    return { type: 'success', icon: 'mdi-check-circle', title: 'Todo cuadra', text: 'Tus registros coinciden con tu dinero real.' };
  }
  if (diff < 0) {
    return {
      type: 'error', icon: 'mdi-alert', title: `Déficit de ${money(-diff)}`,
      text: 'Tienes menos dinero del que dicen tus registros. Probablemente hay gastos que no anotaste: revisa compras pequeñas, comisiones bancarias o pagos en efectivo.',
    };
  }
  return {
    type: 'warning', icon: 'mdi-help-circle', title: `Sobrante de ${money(diff)}`,
    text: 'Tienes más dinero del que dicen tus registros. Puede que falte anotar un ingreso o que un gasto esté registrado dos veces.',
  };
}

function resetRecForm() {
  Object.assign(rec.value, { editingId: null, real: null, date: today(), notes: '', errors: {} });
}

async function loadHistory() {
  rec.value.loading = true;
  try {
    rec.value.history = (await api.get(`/accounts/${rec.value.account.id}/checks`)).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    rec.value.loading = false;
  }
}

function openReconcile(a) {
  rec.value = { ...rec.value, show: true, account: a, history: [] };
  resetRecForm();
  loadHistory();
}

function editCheck(c) {
  Object.assign(rec.value, { editingId: c.id, real: c.real_balance, date: c.date, notes: c.notes || '', errors: {} });
}

/** Tras guardar o borrar: recarga historial, tarjetas y panel (la cuenta del diálogo se actualiza con el nuevo saldo). */
async function afterCheckChange() {
  await Promise.all([loadHistory(), catalogs.refresh()]);
  rec.value.account = catalogs.accounts.find((x) => x.id === rec.value.account.id) || rec.value.account;
  ui.changed();
}

async function saveReconcile() {
  rec.value.saving = true;
  rec.value.errors = {};
  const body = { real_balance: rec.value.real, date: rec.value.date, notes: rec.value.notes || null };
  try {
    const { data } = rec.value.editingId
      ? await api.put(`/account-checks/${rec.value.editingId}`, body)
      : await api.post(`/accounts/${rec.value.account.id}/checks`, body);
    const s = recStatus(data.difference);
    toast(`Cuadre guardado · ${s.title}`, s.type);
    resetRecForm();
    await afterCheckChange();
  } catch (e) {
    rec.value.errors = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    rec.value.saving = false;
  }
}

async function removeCheck(c) {
  if (!(await ui.ask(`¿Eliminar el cuadre del ${date(c.date)}?`))) return;
  try {
    await api.delete(`/account-checks/${c.id}`);
    if (rec.value.editingId === c.id) resetRecForm();
    toast('Cuadre eliminado');
    await afterCheckChange();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

const typeLabel = (t) => ACCOUNT_TYPES.find((x) => x.value === t)?.title;

function edit(a = null) {
  errors.value = {};
  form.value = a ? { ...a } : { name: '', type: 'debito', initial_balance: 0, color: '#1E4FD8', icon: 'mdi-bank', is_active: true };
  dialog.value = true;
}

async function save() {
  saving.value = true;
  try {
    if (form.value.id) await api.put(`/accounts/${form.value.id}`, form.value);
    else await api.post('/accounts', form.value);
    await catalogs.refresh();
    dialog.value = false;
    toast('Cuenta guardada');
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove(a) {
  if (!(await ui.ask(`¿Eliminar la cuenta "${a.name}"?`))) return;
  try {
    await api.delete(`/accounts/${a.id}`);
    await catalogs.refresh();
    toast('Cuenta eliminada');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
