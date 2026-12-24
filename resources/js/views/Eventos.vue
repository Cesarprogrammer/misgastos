<template>
  <div>
    <div class="page-header">
      <h1>Eventos del año</h1>
      <div class="d-flex" style="gap: 8px">
        <v-btn variant="tonal" color="primary" prepend-icon="mdi-lightbulb-on-outline" @click="openTemplates">Sugerencias</v-btn>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="edit()">Nuevo evento</v-btn>
      </div>
    </div>

    <div v-if="loading && !data" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <template v-if="data">
      <p class="text-body-2 text-medium-emphasis mb-4">
        Los gastos grandes que llegan cada año (Navidad, regreso a clases, vacaciones…) y los ingresos extra (aguinaldo, PTU).
        Te digo cuánto apartar cada quincena para que no salgan de la tarjeta; lo que toca apartar ya se descuenta en tu
        <router-link to="/quincena">Plan de la quincena</router-link>.
      </p>

      <!-- Sin eventos -->
      <v-card v-if="!data.events.length" class="pa-6 text-center mb-4" variant="tonal" color="primary">
        <v-icon icon="mdi-calendar-star" size="48" class="mb-2" />
        <div class="text-h6 mb-1">Arma tu año en 2 minutos</div>
        <p class="text-body-2 mb-4">Elige de la lista (aguinaldo, Reyes, regreso a clases, Navidad…) y pon cuánto gastas en cada uno.</p>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-format-list-checks" @click="openTemplates">Elegir de la lista</v-btn>
      </v-card>

      <template v-else>
        <v-row>
          <v-col v-for="k in kpis" :key="k.label" cols="6" lg="3">
            <v-card class="pa-4 h-100">
              <div class="stat-label mb-1">{{ k.label }}</div>
              <div class="text-h6 money" :class="k.cls">{{ money(k.value) }}</div>
              <div class="text-caption text-medium-emphasis">{{ k.hint }}</div>
            </v-card>
          </v-col>
        </v-row>

        <v-row class="mt-1">
          <!-- Gastos -->
          <v-col cols="12" lg="8">
            <div class="stat-label mb-2 mt-2">Gastos</div>
            <v-row dense>
              <v-col v-for="e in expenses" :key="e.id" cols="12" md="6">
                <v-card class="pa-4 h-100" :class="{ 'opacity-50': !e.is_active }">
                  <div class="d-flex align-center">
                    <v-avatar :color="e.color || 'primary'" variant="tonal" size="40" class="mr-3"><v-icon :icon="e.icon || 'mdi-calendar-star'" /></v-avatar>
                    <div class="flex-grow-1" style="min-width: 0">
                      <div class="font-weight-medium text-truncate">{{ e.name }}</div>
                      <div class="text-caption text-medium-emphasis">{{ date(e.next_date) }} · {{ whenText(e) }}</div>
                    </div>
                    <div class="text-right">
                      <div class="money font-weight-medium">{{ money(e.amount) }}</div>
                      <v-chip :color="statusInfo(e).color" size="x-small" label variant="flat">{{ statusInfo(e).label }}</v-chip>
                    </div>
                    <v-menu>
                      <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" size="small" class="ml-1" /></template>
                      <v-list density="compact">
                        <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="edit(e)" />
                        <v-list-item v-if="e.savings_now.length" prepend-icon="mdi-history" title="Lo que he apartado" @click="showSavings(e)" />
                        <v-list-item prepend-icon="mdi-delete" title="Eliminar" base-color="error" @click="remove(e)" />
                      </v-list>
                    </v-menu>
                  </div>

                  <template v-if="e.is_active">
                    <div class="d-flex text-caption mt-3 mb-1">
                      <span>Apartado {{ money(e.saved) }}</span><v-spacer /><span>{{ e.progress }}%</span>
                    </div>
                    <v-progress-linear :model-value="e.progress" :color="e.progress >= 100 ? 'success' : e.color || 'primary'" height="8" rounded />
                    <div class="text-body-2 mt-2">
                      <template v-if="e.status === 'listo'"><v-icon icon="mdi-check-circle" color="success" size="16" /> Ya lo tienes completo.</template>
                      <template v-else-if="e.fortnights_left > 0">
                        Aparta <strong class="money">{{ money(e.per_fortnight) }}</strong> por quincena
                        <span class="text-medium-emphasis">({{ e.fortnights_left }} {{ e.fortnights_left === 1 ? 'quincena' : 'quincenas' }})</span>
                        <span v-if="e.saved_now > 0 && e.pending_now <= 0" class="text-success"> · esta ya está ✓</span>
                      </template>
                      <template v-else>Es esta quincena: te faltan <strong class="money">{{ money(e.remaining) }}</strong>.</template>
                    </div>
                    <div v-if="e.last" class="text-caption text-medium-emphasis mt-1">
                      En {{ e.last.year }} gastaste {{ money(e.last.amount) }}<span v-if="e.last.amount > e.last.planned * 1.05" class="text-warning"> (más de lo planeado)</span>.
                    </div>
                    <div class="d-flex mt-3" style="gap: 6px">
                      <v-btn size="small" color="primary" variant="tonal" prepend-icon="mdi-piggy-bank-outline" :disabled="e.status === 'listo'" @click="openSave(e)">Apartar</v-btn>
                      <v-btn size="small" variant="text" prepend-icon="mdi-check" @click="openComplete(e)">Ya pasó</v-btn>
                    </div>
                  </template>
                </v-card>
              </v-col>
            </v-row>
            <div v-if="!expenses.length" class="text-medium-emphasis text-body-2 py-4">Sin gastos del año todavía.</div>
          </v-col>

          <!-- Ingresos extra y aguinaldo -->
          <v-col cols="12" lg="4">
            <div class="stat-label mb-2 mt-2">Ingresos extra</div>
            <v-card class="mb-4">
              <v-list class="py-0">
                <v-list-item v-for="e in incomes" :key="e.id" :class="{ 'opacity-50': !e.is_active }">
                  <template #prepend><v-avatar :color="e.color || 'success'" variant="tonal"><v-icon :icon="e.icon || 'mdi-cash-plus'" /></v-avatar></template>
                  <v-list-item-title class="font-weight-medium">{{ e.name }}</v-list-item-title>
                  <v-list-item-subtitle>{{ date(e.next_date) }} · {{ whenText(e) }}</v-list-item-subtitle>
                  <template #append>
                    <div class="d-flex flex-column align-end">
                      <span class="money text-success">{{ money(e.amount) }}</span>
                      <div class="d-flex">
                        <v-btn v-if="e.is_active" size="x-small" variant="text" color="success" @click="openComplete(e)">Ya me llegó</v-btn>
                        <v-btn size="x-small" variant="text" icon="mdi-pencil" @click="edit(e)" />
                      </div>
                    </div>
                  </template>
                </v-list-item>
              </v-list>
              <div v-if="!incomes.length" class="pa-4 text-body-2 text-medium-emphasis">
                Agrega tu aguinaldo y tu PTU para planear en qué usarlos.
              </div>
            </v-card>

            <v-card class="pa-5">
              <div class="d-flex align-center mb-1">
                <v-icon icon="mdi-gift-outline" color="success" class="mr-2" /><span class="stat-label">¿En qué uso mi aguinaldo?</span>
              </div>
              <p class="text-caption text-medium-emphasis mb-3">
                Escribe un dinero extra (aguinaldo, PTU, bono) y te digo en qué conviene usarlo según tus deudas, tu fondo de emergencia y lo que viene.
              </p>
              <div class="d-flex" style="gap: 8px">
                <v-text-field v-model.number="windfallAmount" type="number" prefix="$" density="compact" hide-details label="Monto" @keyup.enter="runWindfall" />
                <v-btn color="success" variant="flat" :loading="windfallLoading" @click="runWindfall">Ver plan</v-btn>
              </div>
              <template v-if="windfall">
                <v-list class="py-0 mt-3" density="compact" bg-color="transparent">
                  <v-list-item v-for="(s, i) in windfall.steps" :key="s.key" :to="s.link || undefined" class="px-0">
                    <template #prepend>
                      <v-avatar :color="s.color" variant="tonal" size="32" class="mr-1"><span class="text-caption font-weight-bold">{{ i + 1 }}</span></v-avatar>
                    </template>
                    <v-list-item-title class="text-body-2 font-weight-medium text-wrap">{{ s.title }}</v-list-item-title>
                    <v-list-item-subtitle class="text-wrap">{{ s.reason }}<span v-if="!s.complete"> Te faltarían {{ money(s.need - s.amount) }}.</span></v-list-item-subtitle>
                    <template #append><span class="money font-weight-medium ml-2">{{ money(s.amount) }}</span></template>
                  </v-list-item>
                </v-list>
                <div v-if="!windfall.steps.length" class="text-body-2 text-medium-emphasis mt-3">Sin deudas ni pendientes: ¡todo a ahorro o inversión!</div>
              </template>
            </v-card>
          </v-col>
        </v-row>

        <v-card class="pa-5 mt-4">
          <div class="stat-label mb-3">Tus próximos 12 meses</div>
          <ChartView type="bar" :data="monthsChart" :height="240" />
        </v-card>
      </template>
    </template>

    <!-- Sugerencias -->
    <v-dialog v-model="tplDialog" max-width="640" scrollable>
      <v-card>
        <v-card-title class="d-flex align-center pt-4 px-6">Elige tus eventos<v-spacer />
          <v-btn icon="mdi-close" variant="text" size="small" @click="tplDialog = false" /></v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-3">
            Marca los que aplican y pon cuánto gastas (o cuánto te llega). El predial, el seguro del auto y la verificación ya los llevan Mi casa y Mi auto.
          </p>
          <div v-for="t in tplRows" :key="t.key" class="d-flex align-center flex-wrap py-1" style="gap: 8px" :class="{ 'opacity-50': t.exists }">
            <v-checkbox v-model="t.on" :disabled="t.exists" hide-details density="compact" color="primary" style="flex: 0 0 auto" />
            <v-icon :icon="t.icon" :color="t.color" />
            <div style="flex: 1 1 180px; min-width: 150px">
              <div class="text-body-2 font-weight-medium">{{ t.name }}</div>
              <div class="text-caption text-medium-emphasis">{{ t.exists ? 'Ya lo tienes' : t.type === 'ingreso' ? 'Ingreso' : 'Gasto' }}</div>
            </div>
            <v-text-field v-model.number="t.amount" type="number" prefix="$" density="compact" hide-details :disabled="!t.on" placeholder="Monto" style="max-width: 130px" />
            <v-text-field v-model="t.next_date" type="date" density="compact" hide-details :disabled="!t.on" style="max-width: 160px" />
          </div>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <span class="text-caption text-medium-emphasis">{{ tplSelected.length }} seleccionados</span><v-spacer />
          <v-btn variant="text" @click="tplDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :disabled="!tplSelected.length" :loading="saving" @click="saveTemplates">Agregar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Evento -->
    <v-dialog v-model="dialog" max-width="520" scrollable>
      <v-card>
        <v-card-title class="pt-4 px-6">{{ form.id ? 'Editar evento' : 'Nuevo evento' }}</v-card-title>
        <v-card-text class="px-6">
          <v-btn-toggle v-model="form.type" mandatory divided color="primary" variant="outlined" class="mb-4 w-100 d-flex" density="comfortable">
            <v-btn value="gasto" class="flex-grow-1" prepend-icon="mdi-cash-minus">Gasto</v-btn>
            <v-btn value="ingreso" class="flex-grow-1" prepend-icon="mdi-cash-plus">Ingreso extra</v-btn>
          </v-btn-toggle>
          <v-text-field v-model="form.name" label="Nombre" :placeholder="form.type === 'gasto' ? 'Ej. Cumpleaños de Ana' : 'Ej. Bono anual'" :error-messages="errors.name" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="form.amount" type="number" prefix="$" :label="form.type === 'gasto' ? 'Cuánto gastas' : 'Cuánto te llega'" :error-messages="errors.amount" /></v-col>
            <v-col cols="6"><v-text-field v-model="form.next_date" type="date" label="Próxima fecha" :error-messages="errors.next_date" /></v-col>
          </v-row>
          <v-select v-model="form.repeats" :items="[{ value: 'anual', title: 'Cada año' }, { value: 'una_vez', title: 'Solo una vez' }]" label="Se repite" />
          <v-autocomplete v-model="form.category_id" :items="form.type === 'gasto' ? catalogs.expenseCategories : catalogs.incomeCategories" item-title="name" item-value="id"
            label="Categoría (para registrarlo en Movimientos)" clearable />
          <ColorIconPicker v-model:color="form.color" v-model:icon="form.icon" />
          <v-textarea v-model="form.notes" label="Notas (opcional)" rows="2" class="mt-3" />
          <v-switch v-if="form.id" v-model="form.is_active" label="Activo" color="primary" hide-details />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="dialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Apartar -->
    <v-dialog v-model="saveDialog" max-width="420">
      <v-card>
        <v-card-title class="pt-4 px-6">Apartar para {{ saveForm.name }}</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-3">
            Es una marca: el dinero sigue en tus cuentas, pero ya sabes que es para esto. Para sacar, escribe un número negativo.
          </p>
          <v-text-field v-model.number="saveForm.amount" type="number" prefix="$" label="Monto" autofocus :error-messages="saveErrors.amount" />
          <v-text-field v-model="saveForm.date" type="date" label="Fecha" />
          <v-text-field v-model="saveForm.note" label="Nota (opcional)" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="saveDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="confirmSave">Apartar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Lo apartado -->
    <v-dialog v-model="savingsDialog" max-width="440">
      <v-card>
        <v-card-title class="pt-4 px-6">Lo apartado para {{ savingsEvent?.name }}</v-card-title>
        <v-list class="py-0">
          <v-list-item v-for="s in savingsEvent?.savings_now || []" :key="s.id">
            <v-list-item-title class="money">{{ money(s.amount) }}</v-list-item-title>
            <v-list-item-subtitle>{{ date(s.date) }}{{ s.note ? ' · ' + s.note : '' }}</v-list-item-subtitle>
            <template #append><v-btn icon="mdi-delete" variant="text" size="small" color="error" @click="removeSaving(s)" /></template>
          </v-list-item>
        </v-list>
        <v-card-actions class="px-6 pb-4"><v-spacer /><v-btn variant="text" @click="savingsDialog = false">Cerrar</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Ya pasó / Ya me llegó -->
    <v-dialog v-model="doneDialog" max-width="460">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ doneForm.type === 'ingreso' ? 'Ya me llegó' : 'Ya pasó' }}: {{ doneForm.name }}</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-3">
            {{ doneForm.repeats === 'anual' ? 'Se guarda en el historial y queda programado para el próximo año.' : 'Se guarda en el historial y se desactiva.' }}
          </p>
          <v-text-field v-model.number="doneForm.amount" type="number" prefix="$" :label="doneForm.type === 'ingreso' ? 'Cuánto te llegó' : 'Cuánto gastaste en total'" autofocus
            :error-messages="doneErrors.amount" />
          <v-text-field v-model="doneForm.date" type="date" label="Fecha" :error-messages="doneErrors.date" />
          <template v-if="doneForm.type === 'gasto'">
            <v-select v-model="doneForm.method" :items="methodItems" item-title="title" item-value="value" label="Registrar en Movimientos" />
            <v-alert density="compact" variant="tonal" color="info" class="text-caption">
              Si ya registraste cada compra por separado, elige "No registrar" para no contarlo doble.
            </v-alert>
          </template>
          <v-select v-else v-model="doneForm.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id" label="Cuenta donde te llegó" :error-messages="doneErrors.account_id" />
          <v-checkbox v-if="doneForm.repeats === 'anual' && doneForm.amount && doneForm.amount !== doneForm.planned" v-model="doneForm.update_amount" color="primary" hide-details
            :label="`Usar ${money(doneForm.amount)} como estimado del próximo año`" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="doneDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="confirmDone">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import ChartView from '@/components/ChartView.vue';
import ColorIconPicker from '@/components/ColorIconPicker.vue';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { date, daysUntil, money, monthLabel, today } from '@/utils/format';

const catalogs = useCatalogStore();
const ui = useUiStore();

const data = ref(null);
const loading = ref(false);
const saving = ref(false);

const expenses = computed(() => (data.value?.events || []).filter((e) => e.type === 'gasto'));
const incomes = computed(() => (data.value?.events || []).filter((e) => e.type === 'ingreso'));

async function load() {
  loading.value = true;
  try {
    data.value = (await api.get('/events')).data;
    if (!windfallAmount.value) {
      windfallAmount.value = incomes.value.find((e) => e.is_active)?.amount ?? null;
    }
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

const kpis = computed(() => {
  const t = data.value.totals;
  const pendingNow = expenses.value.filter((e) => e.is_active).reduce((s, e) => s + e.pending_now, 0);
  return [
    { label: 'Gastos del año', value: t.year_expenses, hint: 'Lo que suman tus eventos' },
    { label: 'Ya apartado', value: t.saved, hint: t.year_expenses ? `${Math.round(t.saved / t.year_expenses * 100)}% del total` : '', cls: 'text-success' },
    { label: 'Aparta esta quincena', value: pendingNow, hint: pendingNow > 0 ? 'Ya se descuenta en tu plan' : 'Vas al corriente', cls: pendingNow > 0 ? 'text-primary' : 'text-success' },
    { label: 'Ingresos extra', value: t.year_income, hint: 'Aguinaldo, PTU, bonos' },
  ];
});

function whenText(e) {
  const n = daysUntil(e.next_date);
  if (n < 0) return `hace ${-n} días`;
  if (n === 0) return 'hoy';
  if (n < 45) return `en ${n} días`;
  return `en ${Math.round(n / 30.4)} meses`;
}
function statusInfo(e) {
  return {
    listo: { color: 'success', label: 'Completo' },
    ahora: { color: 'warning', label: 'Esta quincena' },
    juntando: { color: 'primary', label: 'Juntando' },
    inactivo: { color: 'grey', label: 'Inactivo' },
  }[e.status] || { color: 'grey', label: e.status };
}

const monthsChart = computed(() => ({
  labels: (data.value?.months || []).map((m) => monthLabel(m.month)),
  datasets: [
    { label: 'Gastos', data: data.value.months.map((m) => m.gastos), backgroundColor: '#DC2626' },
    { label: 'Ingresos extra', data: data.value.months.map((m) => m.ingresos), backgroundColor: '#16A34A' },
  ],
}));

// ---- Sugerencias ----
const tplDialog = ref(false);
const tplRows = ref([]);
const tplSelected = computed(() => tplRows.value.filter((t) => t.on && !t.exists));
function openTemplates() {
  tplRows.value = data.value.templates.map((t) => ({ ...t, on: false, amount: null, next_date: t.next_date }));
  tplDialog.value = true;
}
async function saveTemplates() {
  const items = tplSelected.value;
  const bad = items.find((t) => !(t.amount > 0) || !t.next_date);
  if (bad) return toast(`Pon monto y fecha a "${bad.name}"`, 'error');
  saving.value = true;
  try {
    await api.post('/events/templates', { items: items.map((t) => ({ key: t.key, amount: t.amount, next_date: t.next_date })) });
    toast(`${items.length} evento(s) agregados`);
    tplDialog.value = false;
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

// ---- Evento ----
const dialog = ref(false);
const form = ref({});
const errors = ref({});
function edit(e = null) {
  errors.value = {};
  form.value = e ? { ...e } : { name: '', type: 'gasto', amount: null, next_date: null, repeats: 'anual', category_id: null, icon: 'mdi-calendar-star', color: '#7C3AED', notes: '', is_active: true };
  dialog.value = true;
}
async function save() {
  saving.value = true;
  errors.value = {};
  try {
    const f = form.value;
    if (f.id) await api.put(`/events/${f.id}`, f);
    else await api.post('/events', f);
    toast('Evento guardado');
    dialog.value = false;
    await load();
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function remove(e) {
  if (!(await ui.ask(`¿Eliminar "${e.name}"?`, 'Se borra también lo apartado y su historial. Los movimientos registrados se conservan.'))) return;
  try {
    await api.delete(`/events/${e.id}`);
    await load();
  } catch (err) {
    toast(errorMessage(err), 'error');
  }
}

// ---- Apartar ----
const saveDialog = ref(false);
const saveForm = ref({});
const saveErrors = ref({});
function openSave(e) {
  saveErrors.value = {};
  saveForm.value = { id: e.id, name: e.name, amount: e.pending_now > 0 ? e.pending_now : e.per_fortnight || e.remaining, date: today(), note: '' };
  saveDialog.value = true;
}
async function confirmSave() {
  saving.value = true;
  saveErrors.value = {};
  try {
    await api.post(`/events/${saveForm.value.id}/savings`, saveForm.value);
    toast('Apartado');
    saveDialog.value = false;
    ui.changed();
  } catch (e) {
    saveErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
const savingsDialog = ref(false);
const savingsEvent = ref(null);
function showSavings(e) {
  savingsEvent.value = e;
  savingsDialog.value = true;
}
async function removeSaving(s) {
  try {
    await api.delete(`/event-savings/${s.id}`);
    savingsDialog.value = false;
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Ya pasó ----
const doneDialog = ref(false);
const doneForm = ref({});
const doneErrors = ref({});
const methodItems = computed(() => [
  { value: 'none', title: 'No registrar (ya lo anoté por separado)' },
  ...catalogs.activeAccounts.map((a) => ({ value: `a${a.id}`, title: a.name })),
  ...catalogs.activeCards.map((c) => ({ value: `c${c.id}`, title: `💳 ${c.name}` })),
]);
function openComplete(e) {
  doneErrors.value = {};
  doneForm.value = { id: e.id, name: e.name, type: e.type, repeats: e.repeats, planned: e.amount, amount: e.amount,
    date: e.next_date > today() ? today() : e.next_date, method: 'none', account_id: catalogs.activeAccounts.find((a) => a.type === 'debito')?.id ?? catalogs.activeAccounts[0]?.id, update_amount: false };
  doneDialog.value = true;
}
async function confirmDone() {
  saving.value = true;
  doneErrors.value = {};
  const f = doneForm.value;
  const body = { amount: f.amount, date: f.date, update_amount: f.update_amount };
  if (f.type === 'ingreso') body.account_id = f.account_id;
  else if (f.method?.startsWith('a')) body.account_id = Number(f.method.slice(1));
  else if (f.method?.startsWith('c')) body.credit_card_id = Number(f.method.slice(1));
  try {
    const r = (await api.post(`/events/${f.id}/complete`, body)).data;
    if (f.type === 'gasto' && r.saved > 0 && Math.abs(r.left_over) >= 1) {
      toast(r.left_over > 0 ? `Te sobraron ${money(r.left_over)} de lo apartado 🎉` : `Gastaste ${money(-r.left_over)} más de lo que apartaste`, r.left_over > 0 ? 'success' : 'warning');
    } else {
      toast('Guardado');
    }
    doneDialog.value = false;
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    doneErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

// ---- Aguinaldo ----
const windfallAmount = ref(null);
const windfall = ref(null);
const windfallLoading = ref(false);
async function runWindfall() {
  if (!(windfallAmount.value > 0)) return;
  windfallLoading.value = true;
  try {
    windfall.value = (await api.get('/events/windfall', { params: { amount: windfallAmount.value } })).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    windfallLoading.value = false;
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>
