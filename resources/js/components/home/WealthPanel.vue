<template>
  <div>
    <!-- Resumen -->
    <v-row class="mb-2">
      <v-col cols="12" md="4">
        <v-card class="pa-4 h-100">
          <div class="stat-label">Lo que vale tu casa</div>
          <template v-if="w.value !== null">
            <div class="text-h5 money">{{ money(w.value) }}</div>
            <div class="text-caption text-medium-emphasis">{{ valuationInfo(latest.kind).title }} · {{ date(w.value_date) }}</div>
            <div v-if="w.appreciation" class="text-caption mt-1" :class="w.appreciation.pct >= 0 ? 'text-success' : 'text-error'">
              {{ w.appreciation.pct >= 0 ? '▲' : '▼' }} {{ Math.abs(w.appreciation.pct) }}% desde que la compraste
              <span v-if="w.appreciation.annual_pct !== null">({{ w.appreciation.annual_pct }}% al año)</span>
            </div>
          </template>
          <template v-else>
            <div class="text-body-2 text-medium-emphasis mb-2">Aún no pones cuánto vale.</div>
            <v-btn size="small" color="primary" variant="tonal" prepend-icon="mdi-plus" @click="openValuation()">Poner valor</v-btn>
          </template>
        </v-card>
      </v-col>
      <v-col cols="6" md="4">
        <v-card class="pa-4 h-100">
          <div class="stat-label">Plusvalía</div>
          <template v-if="w.appreciation">
            <div class="text-h5 money" :class="w.appreciation.pct >= 0 ? 'text-success' : 'text-error'">{{ money(w.value - w.appreciation.from) }}</div>
            <div class="text-caption text-medium-emphasis">Compra {{ money(w.appreciation.from) }} · {{ date(w.appreciation.from_date) }}</div>
          </template>
          <div v-else class="text-body-2 text-medium-emphasis">Pon lo que pagaste y un valor de hoy para calcularla.</div>
        </v-card>
      </v-col>
      <v-col cols="6" md="4">
        <v-card class="pa-4 h-100">
          <div class="stat-label">Invertido en mejoras</div>
          <div class="text-h5 money">{{ money(w.invested_improvements) }}</div>
          <div class="text-caption text-medium-emphasis">Proyectos terminados que suben el valor</div>
        </v-card>
      </v-col>
    </v-row>

    <v-alert v-if="w.update_value_hint" type="info" variant="tonal" density="compact" class="mb-4" icon="mdi-home-plus-outline">
      Terminaste una mejora después del último valor que pusiste. Si subió lo que vale tu casa, actualízalo.
      <template #append><v-btn size="small" variant="text" @click="openValuation()">Actualizar valor</v-btn></template>
    </v-alert>
    <v-alert v-else-if="w.value_age_months >= 12" type="info" variant="tonal" density="compact" class="mb-4" icon="mdi-calendar-refresh">
      Tu último valor es de hace {{ w.value_age_months }} meses. Revisa cuánto piden por casas parecidas en tu zona y actualízalo.
      <template #append><v-btn size="small" variant="text" @click="openValuation()">Actualizar</v-btn></template>
    </v-alert>

    <!-- Valor de la casa -->
    <div class="d-flex align-center mb-2 mt-2">
      <div class="text-subtitle-1 font-weight-medium">Valor de la casa</div>
      <v-spacer />
      <v-btn size="small" color="primary" variant="tonal" prepend-icon="mdi-plus" @click="openValuation()">Agregar valor</v-btn>
    </div>
    <v-card class="mb-4">
      <v-table density="compact">
        <tbody>
          <tr v-for="v in w.valuations" :key="v.id">
            <td><v-icon :icon="valuationInfo(v.kind).icon" size="16" class="mr-2" />{{ valuationInfo(v.kind).title }}</td>
            <td>{{ date(v.date) }}</td>
            <td class="money text-end font-weight-medium">{{ money(v.value) }}</td>
            <td class="text-caption text-medium-emphasis">{{ v.notes }}</td>
            <td class="text-end" style="width: 80px">
              <v-btn icon="mdi-pencil" size="x-small" variant="text" @click="openValuation(v)" />
              <v-btn icon="mdi-delete" size="x-small" variant="text" @click="removeValuation(v)" />
            </td>
          </tr>
          <tr v-if="!w.valuations.length">
            <td class="text-medium-emphasis text-body-2 pa-4">
              Pon lo que pagaste por la casa (viene en tus escrituras) y un valor de hoy: un avalúo o lo que piden por casas parecidas en tu zona
              (Inmuebles24, Vivanuncios, Lamudi). Con eso calculo tu plusvalía.
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>


    <!-- Crédito (aparte del valor: puede ser compartido y no es el único préstamo de la compra) -->
    <div class="d-flex align-center mb-2 mt-2">
      <div class="text-subtitle-1 font-weight-medium">Crédito de la casa</div>
      <span v-if="activeMortgages.length" class="text-caption text-medium-emphasis ml-2">debes {{ money(w.debt) }} hoy (aprox.)</span>
      <v-spacer />
      <v-btn size="small" color="primary" variant="tonal" prepend-icon="mdi-plus" @click="openMortgage()">Agregar crédito</v-btn>
    </div>
    <v-card v-if="!home.wealth.mortgages.length" class="pa-6 text-center text-medium-emphasis mb-4">
      <v-icon icon="mdi-bank-outline" size="40" class="mb-2" /><br>
      Agrega tu crédito Infonavit con los datos de tu estado de cuenta: verás cuánto debes hoy, cuándo lo terminas y cuánto ahorras si abonas extra.
    </v-card>

    <v-card v-for="m in home.wealth.mortgages" :key="m.id" class="pa-5 mb-4" :class="{ 'opacity-60': !m.is_active }">
      <div class="d-flex align-center flex-wrap ga-2 mb-3">
        <v-icon icon="mdi-bank-outline" color="primary" />
        <span class="text-h6">{{ m.lender_label }}</span>
        <span v-if="m.credit_number" class="text-caption text-medium-emphasis">#{{ m.credit_number }}</span>
        <v-chip size="x-small" variant="tonal" :prepend-icon="m.payment_method === 'nomina' ? 'mdi-briefcase-outline' : 'mdi-cash'">
          {{ m.payment_method === 'nomina' ? 'Descuento por nómina' : 'Pago directo' }}</v-chip>
        <v-chip v-if="!m.is_active" size="x-small" color="success" variant="tonal">Pagado</v-chip>
        <v-spacer />
        <v-btn size="small" variant="tonal" prepend-icon="mdi-file-document-edit-outline" @click="openStatement(m)">Anotar saldo</v-btn>
        <v-btn icon="mdi-pencil" size="small" variant="text" @click="openMortgage(m)" />
      </div>

      <template v-if="m.projection">
        <v-alert v-if="m.projection.grows" type="error" variant="tonal" density="compact" class="mb-3">
          Con lo que pagas al mes no alcanzas a cubrir ni los intereses: la deuda no baja. Revisa la tasa y el pago, o considera abonos extra.
        </v-alert>
        <v-row dense>
          <v-col cols="6" md="3"><div class="stat-label">Debes hoy (aprox.)</div><div class="text-h6 money">{{ money(m.projection.balance_today) }}</div>
            <div class="text-caption text-medium-emphasis">Último estado de cuenta: {{ money(m.projection.anchor.balance) }} · {{ date(m.projection.anchor.date) }}</div></v-col>
          <v-col cols="6" md="3"><div class="stat-label">Lo terminas</div>
            <div class="text-h6">{{ m.projection.payoff_date ? monthLabel(m.projection.payoff_date.slice(0, 7), true) : '—' }}</div>
            <div class="text-caption text-medium-emphasis">{{ m.projection.months_left !== null ? `en ${yearsText(m.projection.months_left)}` : '' }}</div></v-col>
          <v-col cols="6" md="3"><div class="stat-label">Intereses que faltan</div><div class="text-h6 money text-expense">{{ money(m.projection.interest_left) }}</div>
            <div class="text-caption text-medium-emphasis">si sigues pagando igual</div></v-col>
          <v-col cols="6" md="3"><div class="stat-label">De tu pago de este mes</div>
            <div class="text-body-1"><span class="money text-expense">{{ money(m.interest_now) }}</span> intereses</div>
            <div class="text-caption text-medium-emphasis">{{ money(Math.max(0, toCredit(m) - m.interest_now)) }} bajan tu deuda<span v-if="m.employer_contribution"> (con la aportación de tu patrón)</span></div></v-col>
        </v-row>
        <div v-if="m.paid_pct !== null" class="mt-3">
          <div class="d-flex text-caption text-medium-emphasis mb-1"><span>Pagado del crédito original ({{ money(m.original_amount) }})</span><v-spacer /><span>{{ m.paid_pct }}%</span></div>
          <v-progress-linear :model-value="m.paid_pct" color="primary" height="6" rounded />
        </div>
        <v-alert v-if="m.statement_age_months >= 6" type="warning" variant="tonal" density="compact" class="mt-3" icon="mdi-calendar-alert">
          Tu último saldo es de hace {{ m.statement_age_months }} meses: anota el de tu estado de cuenta más reciente para que el cálculo sea exacto.
        </v-alert>

        <!-- Simulador -->
        <v-card v-if="!m.projection.grows && m.is_active" variant="tonal" color="success" class="pa-4 mt-4">
          <div class="font-weight-medium mb-1"><v-icon icon="mdi-rocket-launch-outline" class="mr-1" />¿Y si abonas extra cada mes?</div>
          <div class="text-caption mb-2">
            {{ m.lender === 'infonavit' ? 'En Infonavit puedes hacer pagos anticipados sin penalización (en Mi Cuenta Infonavit o en el banco) y se van directo a reducir tu deuda.' : 'Pregunta si tu crédito acepta pagos anticipados a capital sin penalización.' }}
          </div>
          <div class="d-flex align-center flex-wrap ga-4">
            <v-slider v-model="extra[m.id]" :min="0" :max="5000" :step="250" color="success" hide-details thumb-label style="min-width: 220px; flex: 1">
              <template #thumb-label="{ modelValue }">{{ money(modelValue) }}</template>
            </v-slider>
            <span class="text-h6 money" style="min-width: 110px">{{ money(extra[m.id] || 0) }}/mes</span>
          </div>
          <div v-if="sim(m)" class="mt-2 text-body-2">
            Lo terminas <b>{{ yearsText(sim(m).saved) }} antes</b> y te ahorras <b class="money">{{ money(sim(m).interestSaved) }}</b> de intereses.
          </div>
          <div v-else class="mt-2 text-caption">Mueve la barra para ver cuánto tiempo y dinero te ahorras.</div>
        </v-card>

        <div class="stat-label mt-5 mb-1">Cómo baja tu deuda</div>
        <ChartView type="line" :data="chartFor(m)" :height="200" />

        <v-expansion-panels variant="accordion" class="mt-3">
          <v-expansion-panel title="Saldos de tus estados de cuenta">
            <v-expansion-panel-text>
              <v-table density="compact">
                <tbody>
                  <tr v-for="s in m.statements" :key="s.id">
                    <td>{{ date(s.date) }}</td><td class="money text-end">{{ money(s.balance) }}</td><td class="text-caption text-medium-emphasis">{{ s.notes }}</td>
                    <td class="text-end" style="width: 40px"><v-btn icon="mdi-delete" size="x-small" variant="text" @click="removeStatement(s)" /></td>
                  </tr>
                  <tr v-if="!m.statements.length"><td class="text-medium-emphasis">Sin saldos capturados.</td></tr>
                </tbody>
              </v-table>
            </v-expansion-panel-text>
          </v-expansion-panel>
        </v-expansion-panels>
      </template>
      <div v-else class="text-body-2 text-medium-emphasis">Anota el saldo de tu estado de cuenta para calcular la proyección.</div>
    </v-card>

    <!-- Diálogos -->
    <MortgageDialog v-model="mortgageDialog" :home="home" :mortgage="editingMortgage" @saved="(d) => emit('saved', d)" />

    <v-dialog v-model="valuationDialog" max-width="440">
      <v-card class="pa-2">
        <v-card-title>{{ valForm.id ? 'Editar valor' : 'Valor de la casa' }}</v-card-title>
        <v-card-text>
          <v-select v-model="valForm.kind" :items="VALUATION_KINDS" label="¿De dónde sale?" />
          <v-text-field v-model.number="valForm.value" label="Valor" type="number" prefix="$" min="0" autofocus />
          <v-text-field v-model="valForm.date" label="Fecha" type="date" />
          <v-text-field v-model="valForm.notes" label="Notas (opcional)" placeholder="Ej. avalúo del banco, 3 casas en venta en la colonia" />
        </v-card-text>
        <v-card-actions><v-spacer /><v-btn variant="text" @click="valuationDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" :disabled="!valForm.value" @click="saveValuation">Guardar</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="statementDialog" max-width="440">
      <v-card class="pa-2">
        <v-card-title>Saldo del estado de cuenta</v-card-title>
        <v-card-text>
          <div class="text-caption text-medium-emphasis mb-3">Anótalo cada que veas tu estado de cuenta (cada 2–3 meses es suficiente): así la proyección se corrige con el saldo real.</div>
          <v-text-field v-model.number="stForm.balance" label="Saldo que debes" type="number" prefix="$" min="0" autofocus />
          <v-text-field v-model="stForm.date" label="Fecha del estado de cuenta" type="date" />
          <v-text-field v-model="stForm.notes" label="Notas (opcional)" />
        </v-card-text>
        <v-card-actions><v-spacer /><v-btn variant="text" @click="statementDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" :disabled="!stForm.balance && stForm.balance !== 0" @click="saveStatement">Guardar</v-btn></v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import api, { errorMessage, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { date, monthLabel, money, today } from '@/utils/format';
import { VALUATION_KINDS, simulateMortgage, valuationInfo, yearsText } from '@/utils/home';
import ChartView from '@/components/ChartView.vue';
import MortgageDialog from '@/components/home/MortgageDialog.vue';

/** Pestaña Patrimonio de Mi casa: valor, crédito (con proyección y simulador de abonos) y lo que ya es tuyo. */
const props = defineProps({ home: { type: Object, required: true } });
const emit = defineEmits(['saved']);
const ui = useUiStore();

const w = computed(() => props.home.wealth);
const latest = computed(() => w.value.valuations[0]);
const activeMortgages = computed(() => w.value.mortgages.filter((m) => m.is_active));
const saving = ref(false);

const toCredit = (m) => Math.max(0, m.payment - (m.insurance || 0)) + (m.employer_contribution || 0);

// ---- Simulador ----
const extra = reactive({});
function sim(m) {
  const x = extra[m.id] || 0;
  if (!x) return null;
  const base = simulateMortgage(m, m.projection.balance_today, 0);
  const plus = simulateMortgage(m, m.projection.balance_today, x);
  if (base.grows || plus.grows) return null;
  return { saved: base.months - plus.months, interestSaved: base.interest - plus.interest };
}

function chartFor(m) {
  const s = m.projection.series || [];
  const withExtra = extra[m.id] ? seriesWith(m, extra[m.id]) : null;
  return {
    labels: s.map((p) => p.date.slice(0, 4)),
    datasets: [
      { label: 'Pagando igual', data: s.map((p) => p.balance), borderColor: '#1E4FD8', backgroundColor: 'rgba(30,79,216,.08)', fill: true, tension: 0.25, pointRadius: 0 },
      ...(withExtra ? [{ label: `Con ${money(extra[m.id])} extra`, data: s.map((p, k) => withExtra[k] ?? 0), borderColor: '#16A34A', borderDash: [5, 4], tension: 0.25, pointRadius: 0 }] : []),
    ],
  };
}
/** Saldo a cada enero con abono extra, alineado con las fechas de la proyección. */
function seriesWith(m, x) {
  const r = m.annual_rate / 100 / 12;
  const pay = toCredit(m) + x;
  let b = m.projection.anchor.balance;
  const d = new Date(`${m.projection.anchor.date}T00:00:00`);
  d.setDate(1);
  const out = [];
  const targets = m.projection.series.map((p) => p.date);
  let k = 0;
  while (k < targets.length) {
    d.setMonth(d.getMonth() + 1);
    b = Math.max(0, b - Math.min(b, pay - b * r));
    const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`;
    while (k < targets.length && targets[k] <= iso) {
      out.push(Math.round(b * 100) / 100);
      k++;
    }
    if (d.getFullYear() > 2200) break;
  }
  return out;
}

// ---- Crédito ----
const mortgageDialog = ref(false);
const editingMortgage = ref(null);
function openMortgage(m = null) {
  editingMortgage.value = m;
  mortgageDialog.value = true;
}

const statementDialog = ref(false);
const stForm = ref({});
function openStatement(m) {
  stForm.value = { mortgage: m, balance: null, date: today(), notes: '' };
  statementDialog.value = true;
}
async function saveStatement() {
  saving.value = true;
  try {
    const { mortgage, ...payload } = stForm.value;
    emit('saved', (await api.post(`/home-mortgages/${mortgage.id}/statements`, payload)).data);
    statementDialog.value = false;
    toast('Saldo anotado');
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeStatement(s) {
  if (!(await ui.ask('¿Borrar este saldo?', 'La proyección se recalcula con el saldo anterior.'))) return;
  try {
    emit('saved', (await api.delete(`/home-mortgage-statements/${s.id}`)).data);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Valor ----
const valuationDialog = ref(false);
const valForm = ref({});
function openValuation(v = null) {
  valForm.value = v ? { ...v } : { kind: w.value.valuations.length ? 'estimado' : 'compra', value: null, date: today(), notes: '' };
  valuationDialog.value = true;
}
async function saveValuation() {
  saving.value = true;
  try {
    const { id, ...payload } = valForm.value;
    const { data } = id ? await api.put(`/home-valuations/${id}`, payload) : await api.post(`/homes/${props.home.id}/valuations`, payload);
    emit('saved', data);
    valuationDialog.value = false;
    toast('Valor guardado');
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeValuation(v) {
  if (!(await ui.ask('¿Borrar este valor?', 'Esta acción no se puede deshacer.'))) return;
  try {
    emit('saved', (await api.delete(`/home-valuations/${v.id}`)).data);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
