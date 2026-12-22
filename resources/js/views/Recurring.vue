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

    <v-alert v-if="attention.length" :type="attention.some((r) => r.st.level >= 2) ? 'error' : 'warning'" variant="tonal" class="mb-4"
      :title="attention.length === 1 ? 'Tienes 1 pago por atender' : `Tienes ${attention.length} pagos por atender`">
      <div v-for="r in attention" :key="r.id" class="d-flex align-center text-body-2" style="gap: 8px">
        <v-icon :icon="r.st.icon" :color="r.st.color" size="16" />
        <span class="font-weight-medium">{{ r.name }}</span> — {{ r.st.label.toLowerCase() }} ({{ date(r.next_date) }})
        <v-spacer /><span class="money">{{ money(r.amount) }}</span>
      </div>
      <v-divider class="my-2" />
      <div class="d-flex text-body-2 font-weight-medium">Total a cubrir<v-spacer /><span class="money">{{ money(attentionTotal) }}</span></div>
    </v-alert>

    <div class="d-flex flex-wrap text-caption text-medium-emphasis mb-2" style="gap: 16px">
      <span><v-icon icon="mdi-circle" color="success" size="10" /> Al corriente</span>
      <span><v-icon icon="mdi-circle" color="warning" size="10" /> Por vencer (dentro de los días de aviso)</span>
      <span><v-icon icon="mdi-circle" color="error" size="10" /> Vence hoy o vencido</span>
    </div>

    <v-card>
      <v-list lines="two" class="py-0">
        <template v-for="(r, i) in sorted" :key="r.id">
          <v-divider v-if="i" />
          <v-list-item :class="{ 'opacity-50': !r.is_active }" class="py-3" :style="rowStyle(r)">
            <template #prepend>
              <v-avatar :color="r.category?.color || 'primary'" variant="tonal"><v-icon :icon="r.category?.icon || 'mdi-calendar-sync'" /></v-avatar>
            </template>
            <v-list-item-title class="font-weight-medium d-flex align-center flex-wrap" style="gap: 8px">
              {{ r.name }}
              <v-chip v-if="r.is_active" :color="r.st.color" :prepend-icon="r.st.icon" size="x-small" variant="flat" label>{{ r.st.label }}</v-chip>
              <v-chip v-else size="x-small" variant="outlined" label>Inactivo</v-chip>
            </v-list-item-title>
            <v-list-item-subtitle>
              <span class="text-capitalize">{{ r.frequency }}</span> ·
              {{ r.credit_card ? '💳 ' + r.credit_card.name : r.account?.name || 'Sin método de pago' }} ·
              Próximo: <span :class="`text-${r.st.color} font-weight-medium`">{{ date(r.next_date) }}</span>
            </v-list-item-subtitle>
            <v-progress-linear v-if="r.is_active" :model-value="cycleProgress(r)" :color="r.st.color" height="4" rounded class="mt-2" style="max-width: 320px"
              :title="`Ha transcurrido ${Math.round(cycleProgress(r))}% del periodo`" />
            <template #append>
              <div class="d-flex align-center" style="gap: 4px">
                <span class="money font-weight-medium mr-2">{{ money(r.amount) }}</span>
                <v-btn v-if="r.is_active" size="small" :color="r.st.level ? r.st.color : 'primary'" :variant="r.st.level ? 'flat' : 'tonal'" @click="pay(r)">Pagar</v-btn>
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
          <v-row dense>
            <v-col cols="7"><v-text-field v-model="form.next_date" type="date" label="Próxima fecha de pago" :error-messages="errors.next_date" /></v-col>
            <v-col cols="5"><v-text-field v-model.number="form.remind_days" type="number" min="0" max="60" label="Avisarme" suffix="días antes"
              :error-messages="errors.remind_days" /></v-col>
          </v-row>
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

    <v-dialog v-model="payDialog" max-width="420">
      <v-card>
        <v-card-title class="pt-4 px-6">Pagar {{ payForm.name }}</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-4">
            Escribe lo que realmente pagaste. Se registrará como gasto y se programará el siguiente pago.
          </p>
          <v-text-field v-model.number="payForm.amount" type="number" label="Monto pagado" prefix="$" autofocus
            :hint="`Monto guardado: ${money(payForm.saved)}`" persistent-hint :error-messages="payErrors.amount" />
          <v-text-field v-model="payForm.date" type="date" label="Fecha del pago" class="mt-2" :error-messages="payErrors.date" />
          <v-checkbox v-if="payForm.amount && payForm.amount !== payForm.saved" v-model="payForm.update_amount" color="primary" hide-details
            label="Usar este monto como aproximado para el próximo pago" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer /><v-btn variant="text" @click="payDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="paying" @click="confirmPay">Registrar pago</v-btn>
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
import { date, dueStatus, money, PERIOD_DAYS, today } from '@/utils/format';

const catalogs = useCatalogStore();
const ui = useUiStore();
const items = ref([]);
const dialog = ref(false);
const payDialog = ref(false);
const paying = ref(false);
const payForm = ref({});
const payErrors = ref({});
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

const withStatus = computed(() => items.value.map((r) => ({ ...r, st: dueStatus(r.next_date, r.remind_days ?? 5) })));
// Activos primero (por fecha) y los inactivos al final.
const sorted = computed(() => [...withStatus.value].sort((a, b) => (b.is_active - a.is_active) || (a.st.n - b.st.n)));
const attention = computed(() => sorted.value.filter((r) => r.is_active && r.st.level > 0));
const attentionTotal = computed(() => attention.value.reduce((s, r) => s + r.amount, 0));

/** % del periodo que ya transcurrió: se llena conforme se acerca la fecha de pago. */
function cycleProgress(r) {
  const total = PERIOD_DAYS[r.frequency] || 30;
  return Math.min(100, Math.max(0, ((total - r.st.n) / total) * 100));
}

function rowStyle(r) {
  if (!r.is_active) return {};
  const style = { borderLeft: `4px solid rgb(var(--v-theme-${r.st.color}))` };
  if (r.st.level > 0) style.background = `rgba(var(--v-theme-${r.st.color}), ${r.st.level >= 2 ? 0.1 : 0.06})`;
  return style;
}

function edit(r = null) {
  errors.value = {};
  form.value = r
    ? { ...r, method: r.account_id ? `a${r.account_id}` : r.credit_card_id ? `c${r.credit_card_id}` : null }
    : { name: '', amount: null, frequency: 'mensual', next_date: today(), category_id: null, method: null, is_active: true, remind_days: 5 };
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
    remind_days: Number.isInteger(f.remind_days) ? f.remind_days : 5,
    account_id: f.method?.startsWith('a') ? Number(f.method.slice(1)) : null,
    credit_card_id: f.method?.startsWith('c') ? Number(f.method.slice(1)) : null,
  };
  try {
    if (f.id) await api.put(`/recurring-payments/${f.id}`, data);
    else await api.post('/recurring-payments', data);
    dialog.value = false;
    toast('Pago fijo guardado');
    ui.changed();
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
  payErrors.value = {};
  payForm.value = { id: r.id, name: r.name, amount: r.amount, saved: r.amount, date: today(), update_amount: false };
  payDialog.value = true;
}

async function confirmPay() {
  const f = payForm.value;
  paying.value = true;
  try {
    await api.post(`/recurring-payments/${f.id}/pay`, {
      amount: f.amount, date: f.date, update_amount: f.update_amount && f.amount !== f.saved,
    });
    payDialog.value = false;
    toast('Pago registrado');
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    payErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    paying.value = false;
  }
}

async function skip(r) {
  await api.post(`/recurring-payments/${r.id}/skip`);
  ui.changed();
}

async function remove(r) {
  if (!(await ui.ask(`¿Eliminar "${r.name}"?`))) return;
  await api.delete(`/recurring-payments/${r.id}`);
  ui.changed();
}

watch(() => ui.version, load);
onMounted(load);
</script>
