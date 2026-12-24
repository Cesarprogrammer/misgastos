<template>
  <div>
    <div class="page-header">
      <h1>Deducibles</h1>
      <div class="d-flex align-center" style="gap: 8px">
        <v-select v-model="year" :items="years" label="Año" hide-details density="compact" style="max-width: 110px" />
        <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="editManual()">Agregar deducción</v-btn>
      </div>
    </div>

    <div v-if="loading && !d" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <template v-if="d">
      <p class="text-body-2 text-medium-emphasis mb-4">
        Gastos que te pueden regresar dinero en tu declaración anual de <strong>{{ d.declare_in }}</strong>.
        Marca un gasto como deducible al registrarlo o desde aquí. Solo cuentan los que tienen factura a tu RFC
        y, en la mayoría, los pagados con tarjeta o transferencia.
      </p>

      <v-row>
        <v-col cols="12" sm="6" lg="3">
          <v-card class="pa-4 h-100">
            <div class="stat-label mb-2">Tu ingreso bruto anual</div>
            <v-text-field v-model.number="income" type="number" prefix="$" density="compact" hide-details placeholder="Ej. 420000"
              @keyup.enter="saveIncome" @blur="saveIncome" />
            <div class="text-caption text-medium-emphasis mt-2">Antes de impuestos; viene en tu constancia de sueldos. Sirve para tus topes.</div>
          </v-card>
        </v-col>
        <v-col cols="12" sm="6" lg="3">
          <v-card class="pa-4 h-100">
            <div class="stat-label mb-2">Deducible que sí cuenta</div>
            <div class="stat-value money">{{ money(d.applicable) }}</div>
            <div class="text-caption text-medium-emphasis mt-1">De {{ money(totalAll) }} marcados como deducibles</div>
          </v-card>
        </v-col>
        <v-col cols="12" sm="6" lg="3">
          <v-card class="pa-4 h-100" :color="d.refund_estimate ? 'success' : undefined" :variant="d.refund_estimate ? 'tonal' : 'elevated'">
            <div class="stat-label mb-2">Te podría regresar el SAT</div>
            <div class="stat-value money">{{ d.refund_estimate !== null ? '~' + money(d.refund_estimate) : '—' }}</div>
            <div class="text-caption mt-1">
              <template v-if="d.marginal_rate !== null">Aprox. {{ d.marginal_rate }}% (tu tasa de ISR) de lo deducible.</template>
              <template v-else>Escribe tu ingreso bruto para estimarlo.</template>
            </div>
          </v-card>
        </v-col>
        <v-col cols="12" sm="6" lg="3">
          <v-card class="pa-4 h-100">
            <div class="d-flex align-center mb-2"><span class="stat-label">Tope general</span><v-spacer />
              <v-tooltip max-width="300" text="Médicos, hospital, lentes, seguro, intereses de vivienda, funerarios y transporte escolar suman juntos hasta lo menor entre 5 UMA anuales o el 15% de tu ingreso. Colegiaturas, donativos y retiro tienen tope propio.">
                <template #activator="{ props }"><v-icon v-bind="props" icon="mdi-help-circle-outline" size="18" /></template>
              </v-tooltip>
            </div>
            <div class="text-body-1 money">{{ money(d.general_sum) }} <span class="text-medium-emphasis text-body-2">de {{ money(d.general_limit) }}</span></div>
            <v-progress-linear :model-value="d.general_limit ? Math.min(100, d.general_sum / d.general_limit * 100) : 0"
              :color="d.general_sum > d.general_limit ? 'warning' : 'primary'" height="8" rounded class="mt-2" />
          </v-card>
        </v-col>
      </v-row>

      <v-alert v-for="(t, i) in d.tips" :key="i" :type="t.type" :icon="t.icon" variant="tonal" density="compact" class="mt-3">{{ t.text }}</v-alert>

      <!-- Sugerencias -->
      <v-card v-if="d.suggestions.length" class="mt-4">
        <div class="px-5 pt-4 pb-1 d-flex align-center">
          <v-icon icon="mdi-lightbulb-on-outline" color="warning" class="mr-2" />
          <span class="stat-label">¿Estos gastos son deducibles?</span>
        </div>
        <div class="px-5 text-caption text-medium-emphasis">Gastos de Salud, Educación y Seguros que aún no revisas.</div>
        <v-list class="py-0">
          <v-list-item v-for="s in d.suggestions" :key="s.id">
            <template #prepend><v-avatar :color="s.category?.color" variant="tonal" size="36"><v-icon :icon="s.category?.icon" size="18" /></v-avatar></template>
            <v-list-item-title class="text-body-2 font-weight-medium">{{ s.description }}</v-list-item-title>
            <v-list-item-subtitle>{{ date(s.date) }} · <span class="money">{{ money(s.amount) }}</span>
              <span v-if="s.cash" class="text-warning"> · pagado en efectivo</span></v-list-item-subtitle>
            <template #append>
              <div class="d-flex align-center flex-wrap justify-end" style="gap: 6px">
                <v-select v-model="s.pick" :items="DEDUCTIBLE_TYPES" density="compact" hide-details variant="outlined" style="width: 220px"
                  :placeholder="deductibleType(s.suggested_type)?.title" />
                <v-btn size="small" color="success" variant="tonal" @click="mark(s, s.pick || s.suggested_type, true)">Sí, con factura</v-btn>
                <v-btn size="small" variant="tonal" @click="mark(s, s.pick || s.suggested_type, false)">Sí, sin factura aún</v-btn>
                <v-btn size="small" variant="text" @click="mark(s, 'ninguno', false)">No</v-btn>
              </div>
            </template>
          </v-list-item>
        </v-list>
      </v-card>

      <!-- Por tipo -->
      <v-card class="mt-4">
        <div class="px-5 pt-4 pb-2 stat-label">Por tipo</div>
        <v-list class="py-0" lines="three">
          <template v-for="(t, i) in d.types" :key="t.key">
            <v-divider v-if="i" />
            <v-list-item :class="{ 'opacity-60': !t.count }">
              <template #prepend><v-avatar color="primary" variant="tonal" size="38"><v-icon :icon="t.icon" size="20" /></v-avatar></template>
              <v-list-item-title class="font-weight-medium d-flex align-center flex-wrap" style="gap: 6px">
                {{ t.label }}
                <v-chip v-if="!t.general" size="x-small" variant="outlined" label>Tope propio</v-chip>
                <v-chip v-if="t.missing_invoice" size="x-small" color="warning" label prepend-icon="mdi-file-alert">{{ t.missing_invoice }} sin factura</v-chip>
                <v-chip v-if="t.cash" size="x-small" color="error" label prepend-icon="mdi-cash-remove">{{ t.cash }} en efectivo</v-chip>
              </v-list-item-title>
              <v-list-item-subtitle class="text-wrap">{{ t.hint }}</v-list-item-subtitle>
              <template #append>
                <div class="text-right">
                  <div class="money font-weight-medium">{{ money(t.applied) }}</div>
                  <div v-if="t.total !== t.applied" class="text-caption text-medium-emphasis money">de {{ money(t.total) }}</div>
                  <div v-if="t.cap !== null" class="text-caption text-medium-emphasis">tope {{ money(t.cap) }}</div>
                </div>
              </template>
            </v-list-item>
          </template>
        </v-list>
      </v-card>

      <!-- Detalle -->
      <v-card class="mt-4">
        <div class="px-5 pt-4 pb-2 d-flex align-center">
          <span class="stat-label">Gastos deducibles de {{ d.year }}</span><v-spacer />
          <v-btn-toggle v-model="filter" density="compact" variant="outlined" divided mandatory>
            <v-btn value="all" size="small">Todos</v-btn>
            <v-btn value="problems" size="small">Con pendientes</v-btn>
          </v-btn-toggle>
        </div>
        <v-list class="py-0">
          <v-list-item v-for="e in entries" :key="e.source + e.id">
            <template #prepend><v-icon :icon="deductibleType(e.type)?.icon || 'mdi-file-percent'" class="mr-1" /></template>
            <v-list-item-title class="text-body-2 font-weight-medium">{{ e.description }}</v-list-item-title>
            <v-list-item-subtitle>
              {{ e.date ? date(e.date) : 'Sin fecha' }} · {{ deductibleType(e.type)?.title }}
              <span v-if="e.paid_with"> · {{ e.paid_with }}</span>
              <span v-if="e.source === 'manual'"> · captura manual</span><span v-if="e.source === 'afore'"> · Mi retiro</span>
            </v-list-item-subtitle>
            <template #append>
              <div class="d-flex align-center" style="gap: 6px">
                <v-chip v-if="e.problems.includes('sin_factura')" size="x-small" color="warning" label>Sin factura</v-chip>
                <v-chip v-if="e.problems.includes('efectivo')" size="x-small" color="error" label>Efectivo</v-chip>
                <v-chip v-if="!e.problems.length" size="x-small" color="success" variant="tonal" label prepend-icon="mdi-check">Cuenta</v-chip>
                <span class="money ml-1" style="min-width: 90px; text-align: right">{{ money(e.amount) }}</span>
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" size="small" /></template>
                  <v-list density="compact">
                    <v-list-item v-if="e.source !== 'afore' && e.problems.includes('sin_factura')" prepend-icon="mdi-file-check" title="Ya tengo la factura" @click="setInvoice(e, true)" />
                    <v-list-item v-else-if="e.source !== 'afore' && e.has_invoice" prepend-icon="mdi-file-remove" title="Marcar sin factura" @click="setInvoice(e, false)" />
                    <v-list-item v-if="e.source === 'manual'" prepend-icon="mdi-pencil" title="Editar" @click="editManual(e)" />
                    <v-list-item v-if="e.source === 'manual'" prepend-icon="mdi-delete" title="Eliminar" base-color="error" @click="removeManual(e)" />
                    <v-list-item v-else-if="e.source === 'movimiento'" prepend-icon="mdi-close" title="No es deducible" @click="markEntry(e, 'ninguno', false)" />
                    <v-list-item v-else prepend-icon="mdi-account-clock" title="Ver en Mi retiro" to="/retiro" />
                  </v-list>
                </v-menu>
              </div>
            </template>
          </v-list-item>
        </v-list>
        <div v-if="!entries.length" class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-file-percent-outline" size="44" class="mb-2" /><br>
          {{ filter === 'problems' ? 'Nada pendiente. 🎉' : 'Aún no tienes gastos deducibles este año. Al registrar un gasto de salud, escuela o seguro, márcalo como deducible.' }}
        </div>
      </v-card>

      <v-card class="mt-4 pa-5" variant="tonal">
        <div class="stat-label mb-2">Para que te los acepten</div>
        <ul class="text-body-2 pl-4">
          <li>Pide <strong>factura a tu RFC</strong> con el uso de CFDI de deducción personal (D01 médicos, D07 seguro, D10 colegiaturas…).</li>
          <li>Paga con <strong>tarjeta o transferencia</strong>: en efectivo no son deducibles (salvo intereses de vivienda y retiro).</li>
          <li>Valen los gastos tuyos, de tu pareja, hijos, padres y abuelos, si ellos no ganan más de 1 UMA anual.</li>
          <li>Topes de colegiatura por alumno: <span v-for="(v, k, i) in d.school_limits" :key="k">{{ i ? ' · ' : '' }}{{ k }} {{ money(v) }}</span>.</li>
        </ul>
        <div class="text-caption text-medium-emphasis mt-2">
          Cálculo aproximado con la UMA de {{ d.year }} ({{ money(d.uma_annual) }} anual) y la tarifa anual de ISR. Para tu declaración, revisa con el SAT o un contador.
        </div>
      </v-card>
    </template>

    <!-- Deducción manual -->
    <v-dialog v-model="manualDialog" max-width="480">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ manual.id ? 'Editar deducción' : 'Agregar deducción' }}</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-3">
            Para lo que no es un gasto que registres: los intereses reales de tu constancia de Infonavit,
            aportaciones al retiro por nómina, etc. Los gastos normales márcalos al registrarlos.
          </p>
          <v-select v-model="manual.type" :items="DEDUCTIBLE_TYPES" label="Tipo" :error-messages="manualErrors.type" />
          <v-text-field v-model="manual.description" label="Descripción" :placeholder="manual.type === 'intereses_hipotecarios' ? 'Constancia de intereses Infonavit' : ''"
            :error-messages="manualErrors.description" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="manual.amount" type="number" label="Monto" prefix="$" :error-messages="manualErrors.amount"
              :hint="manual.type === 'intereses_hipotecarios' ? 'Los intereses reales, no los nominales' : ''" persistent-hint /></v-col>
            <v-col cols="6"><v-text-field v-model="manual.date" type="date" label="Fecha (opcional)" :error-messages="manualErrors.date" /></v-col>
          </v-row>
          <v-checkbox v-model="manual.has_invoice" color="primary" hide-details
            :label="manual.type === 'intereses_hipotecarios' ? 'Tengo la constancia' : 'Tengo factura o comprobante'" />
          <v-textarea v-model="manual.notes" label="Notas (opcional)" rows="2" class="mt-2" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="manualDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveManual">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { date, money } from '@/utils/format';
import { DEDUCTIBLE_TYPES, deductibleType } from '@/utils/tax';

const ui = useUiStore();
const now = new Date();
// En enero–abril lo útil suele ser el año que se va a declarar.
const year = ref(now.getMonth() <= 3 ? now.getFullYear() - 1 : now.getFullYear());
const years = computed(() => [now.getFullYear(), now.getFullYear() - 1, now.getFullYear() - 2]);
const d = ref(null);
const loading = ref(false);
const income = ref(null);
const filter = ref('all');
const saving = ref(false);

const totalAll = computed(() => (d.value?.types || []).reduce((s, t) => s + t.total, 0));
const entries = computed(() => (d.value?.entries || []).filter((e) => filter.value === 'all' || e.problems.length));

async function load() {
  loading.value = true;
  try {
    d.value = (await api.get('/deductions', { params: { year: year.value } })).data;
    d.value.suggestions.forEach((s) => { s.pick = s.suggested_type; });
    income.value = d.value.annual_gross_income;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

async function saveIncome() {
  const v = income.value === '' ? null : income.value;
  if ((v ?? null) === (d.value?.annual_gross_income ?? null)) return;
  try {
    await api.put('/deductions/income', { annual_gross_income: v });
    toast('Ingreso anual guardado');
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function mark(s, type, hasInvoice) {
  try {
    await api.patch(`/transactions/${s.id}/deductible`, { deductible_type: type, has_invoice: hasInvoice });
    toast(type === 'ninguno' ? 'Listo, no se volverá a sugerir' : 'Marcado como deducible');
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
const markEntry = (e, type, hasInvoice) => mark(e, type, hasInvoice);

async function setInvoice(e, value) {
  try {
    if (e.source === 'manual') {
      await api.put(`/deductions/${e.id}`, { ...manualPayload(e), has_invoice: value });
    } else {
      await api.patch(`/transactions/${e.id}/deductible`, { deductible_type: e.type, has_invoice: value });
    }
    await load();
  } catch (err) {
    toast(errorMessage(err), 'error');
  }
}

// ---- Deducción manual ----
const manualDialog = ref(false);
const manual = ref({});
const manualErrors = ref({});
const manualPayload = (e) => ({ year: year.value, type: e.type, amount: e.amount, date: e.date, description: e.description, has_invoice: e.has_invoice, notes: e.notes });

function editManual(e = null) {
  manualErrors.value = {};
  manual.value = e ? { id: e.id, ...manualPayload(e) }
    : { year: year.value, type: 'intereses_hipotecarios', amount: null, date: null, description: 'Constancia de intereses Infonavit', has_invoice: true, notes: '' };
  manualDialog.value = true;
}
async function saveManual() {
  saving.value = true;
  manualErrors.value = {};
  try {
    const f = { ...manual.value, year: year.value };
    if (f.id) await api.put(`/deductions/${f.id}`, f);
    else await api.post('/deductions', f);
    toast('Deducción guardada');
    manualDialog.value = false;
    await load();
  } catch (e) {
    manualErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeManual(e) {
  if (!(await ui.ask(`¿Eliminar "${e.description}"?`))) return;
  try {
    await api.delete(`/deductions/${e.id}`);
    await load();
  } catch (err) {
    toast(errorMessage(err), 'error');
  }
}

watch(year, load);
watch(() => ui.version, load);
onMounted(load);
</script>
