<template>
  <div>
    <div class="page-header">
      <h1>Mi retiro</h1>
      <div v-if="d?.profile" class="d-flex flex-wrap" style="gap: 8px">
        <v-btn variant="tonal" color="primary" prepend-icon="mdi-update" @click="openBalance">Actualizar saldo</v-btn>
        <v-btn variant="tonal" color="success" prepend-icon="mdi-plus" @click="editContribution()">Aportación voluntaria</v-btn>
        <v-btn variant="text" icon="mdi-cog-outline" @click="editProfile" />
      </div>
    </div>

    <div v-if="loading && !d" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <!-- Primer paso -->
    <v-card v-if="d && !d.profile" class="pa-6" max-width="720">
      <div class="d-flex align-center mb-2"><v-icon icon="mdi-account-clock" color="primary" size="32" class="mr-3" />
        <div class="text-h6">¿Cuánto vas a recibir de pensión?</div></div>
      <p class="text-body-2 text-medium-emphasis mb-4">
        Con tu saldo de la Afore y tu sueldo calculo cuánto juntarías a los 65, tu pensión estimada (en pesos de hoy)
        y cuánto tendrías que aportar de más para retirarte tranquilo. Necesitas:
      </p>
      <ul class="text-body-2 mb-4 pl-4">
        <li><strong>Saldo de tu Afore</strong>: en tu estado de cuenta (llega cada 4 meses) o en la app <em>AFORE Móvil</em>.</li>
        <li><strong>Tu salario base de cotización</strong> mensual: el que tienes registrado en el IMSS (bruto).</li>
        <li><strong>Semanas cotizadas</strong> (opcional): constancia en la app <em>IMSS Digital</em>.</li>
      </ul>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-arrow-right" @click="editProfile">Empezar</v-btn>
    </v-card>

    <template v-if="d?.profile && P">
      <v-row>
        <v-col cols="6" lg="3">
          <v-card class="pa-4 h-100">
            <div class="stat-label mb-1">Tu Afore hoy</div>
            <div class="text-h6 money">{{ money(P.balance_today) }}</div>
            <div class="text-caption text-medium-emphasis">{{ d.profile.afore || 'Afore' }} · estado de cuenta del {{ date(d.profile.balance_date) }}</div>
          </v-card>
        </v-col>
        <v-col cols="6" lg="3">
          <v-card class="pa-4 h-100">
            <div class="stat-label mb-1">Pensión estimada</div>
            <div class="text-h6 money" :class="`text-${replColor(P.replacement)}`">{{ money(P.pension + P.bienestar_monthly) }}<span class="text-body-2">/mes</span></div>
            <div class="text-caption text-medium-emphasis">{{ P.replacement }}% de tu sueldo · en pesos de hoy</div>
          </v-card>
        </v-col>
        <v-col cols="6" lg="3">
          <v-card class="pa-4 h-100">
            <div class="stat-label mb-1">Te retiras</div>
            <div class="text-h6">{{ d.profile.retire_age }} años · {{ P.retire_date.slice(0, 4) }}</div>
            <div class="text-caption text-medium-emphasis">Faltan {{ P.years_left }} años (tienes {{ P.age_now }})</div>
          </v-card>
        </v-col>
        <v-col cols="6" lg="3">
          <v-card class="pa-4 h-100">
            <div class="stat-label mb-1">Semanas cotizadas</div>
            <template v-if="P.weeks_now !== null">
              <div class="text-h6" :class="P.weeks_at_retirement < P.weeks_required ? 'text-error' : ''">{{ P.weeks_now.toLocaleString('es-MX') }}</div>
              <div class="text-caption text-medium-emphasis">Al retirarte ~{{ P.weeks_at_retirement.toLocaleString('es-MX') }} · se piden {{ P.weeks_required.toLocaleString('es-MX') }}</div>
            </template>
            <template v-else><div class="text-h6">—</div><div class="text-caption text-medium-emphasis">Agrégalas en la configuración</div></template>
          </v-card>
        </v-col>
      </v-row>

      <v-alert v-for="(t, i) in d.tips" :key="i" :type="t.type" :icon="t.icon" variant="tonal" density="compact" class="mt-3">{{ t.text }}</v-alert>

      <v-row class="mt-1">
        <v-col cols="12" lg="7">
          <!-- Simulador -->
          <v-card class="pa-5 mb-4">
            <div class="stat-label mb-3">¿Y si aportas de más?</div>
            <div class="d-flex align-center flex-wrap mb-2" style="gap: 12px">
              <v-progress-circular :model-value="Math.min(100, Pv.replacement_with_extra / d.profile.target_replacement * 100)" :color="replColor(Pv.replacement_with_extra)" size="92" width="9">
                <span class="text-h6 font-weight-bold">{{ Math.round(Pv.replacement_with_extra) }}%</span>
              </v-progress-circular>
              <div class="flex-grow-1">
                <div class="text-body-2 text-medium-emphasis">Tu pensión sería</div>
                <div class="text-h5 money font-weight-bold">{{ money(Pv.pension_with_extra + Pv.bienestar_monthly) }}<span class="text-body-1">/mes</span></div>
                <div class="text-caption text-medium-emphasis">
                  Afore {{ money(Pv.pension_with_extra) }}<span v-if="Pv.bienestar_monthly"> + Pensión del Bienestar {{ money(Pv.bienestar_monthly) }}</span>
                  · meta {{ d.profile.target_replacement }}% = {{ money(Pv.target_pension) }}
                </div>
              </div>
            </div>
            <div class="d-flex text-body-2 mt-4">
              <span>Aportación extra al mes</span><v-spacer /><strong class="money">{{ money(extra) }}</strong>
            </div>
            <v-slider v-model="extra" :min="0" :max="sliderMax" :step="100" color="success" hide-details />
            <div class="d-flex flex-wrap align-center text-caption text-medium-emphasis" style="gap: 8px">
              <span>Cada $100 al mes suman ~{{ money(Pv.pension_per_100) }} a tu pensión.</span>
              <v-spacer />
              <v-btn v-if="P.needed_extra > 0" size="small" variant="tonal" color="primary" @click="extra = Math.ceil(P.needed_extra / 100) * 100">
                Llegar al {{ d.profile.target_replacement }}%: {{ money(P.needed_extra) }}/mes
              </v-btn>
            </div>
            <div v-if="extra" class="text-body-2 mt-3">
              Aportarías {{ money(Pv.extra_total) }} en {{ P.years_left }} años y tu Afore llegaría a <strong class="money">{{ money(Pv.balance_with_extra) }}</strong>
              (en vez de {{ money(Pv.balance_at_retirement) }}).
            </div>
          </v-card>

          <v-card class="pa-5">
            <div class="stat-label mb-3">Cómo crecería tu Afore (pesos de hoy)</div>
            <ChartView type="line" :data="chart" :height="260" />
          </v-card>
        </v-col>

        <v-col cols="12" lg="5">
          <!-- Deducción -->
          <v-card class="pa-5 mb-4">
            <div class="d-flex align-center mb-2"><v-icon icon="mdi-file-percent-outline" color="success" class="mr-2" /><span class="stat-label">Deducible en {{ year }}</span></div>
            <div class="d-flex text-body-2"><span>Aportado este año</span><v-spacer /><span class="money">{{ money(d.contributed_year) }}</span></div>
            <div class="d-flex text-body-2"><span>Deducible (largo plazo)</span><v-spacer /><span class="money">{{ money(d.deduction.used) }} de {{ money(d.deduction.limit) }}</span></div>
            <v-progress-linear :model-value="d.deduction.limit ? Math.min(100, d.deduction.used / d.deduction.limit * 100) : 0" color="success" height="8" rounded class="my-2" />
            <div class="text-caption text-medium-emphasis">
              Hasta 10% de tu ingreso anual (máx. 5 UMA). Con tu tasa de ~{{ d.deduction.rate }}%, cada $1,000 que aportes y deduzcas te regresa ~{{ money(10 * d.deduction.rate) }}.
              Pide a tu Afore la constancia de aportaciones.
            </div>
          </v-card>

          <!-- Aportaciones -->
          <v-card class="mb-4">
            <div class="px-5 pt-4 pb-1 d-flex align-center"><span class="stat-label">Aportaciones voluntarias</span><v-spacer />
              <v-btn size="small" variant="text" color="primary" prepend-icon="mdi-plus" @click="editContribution()">Agregar</v-btn></div>
            <v-list class="py-0" density="compact">
              <v-list-item v-for="c in d.contributions.slice(0, 8)" :key="c.id" @click="editContribution(c)">
                <v-list-item-title class="text-body-2">{{ kindLabel(c.kind) }}</v-list-item-title>
                <v-list-item-subtitle>{{ date(c.date) }}{{ c.note ? ' · ' + c.note : '' }}</v-list-item-subtitle>
                <template #append>
                  <v-chip v-if="c.deductible" size="x-small" color="success" variant="tonal" label class="mr-2">Deducible</v-chip>
                  <span class="money">{{ money(c.amount) }}</span>
                </template>
              </v-list-item>
            </v-list>
            <div v-if="!d.contributions.length" class="px-5 pb-4 text-body-2 text-medium-emphasis">
              Puedes aportar desde $50 en la app AFORE Móvil, en OXXO o 7-Eleven, o domiciliado desde tu nómina.
            </div>
          </v-card>

          <!-- Historial de saldo -->
          <v-card v-if="d.snapshots.length > 1" class="mb-4">
            <div class="px-5 pt-4 pb-1 stat-label">Tus estados de cuenta</div>
            <v-list class="py-0" density="compact">
              <v-list-item v-for="(sn, i) in [...d.snapshots].reverse()" :key="sn.id">
                <v-list-item-title class="text-body-2">{{ date(sn.date) }}</v-list-item-title>
                <template #append>
                  <span class="money mr-2">{{ money(sn.balance_rcv + sn.balance_voluntary) }}</span>
                  <span v-if="i < d.snapshots.length - 1" class="text-caption" :class="snapDiff(i) >= 0 ? 'text-success' : 'text-error'">
                    {{ snapDiff(i) >= 0 ? '+' : '−' }}{{ money(Math.abs(snapDiff(i))) }}</span>
                </template>
              </v-list-item>
            </v-list>
          </v-card>

          <v-card class="pa-5" variant="tonal">
            <div class="stat-label mb-2">Con qué supuestos</div>
            <ul class="text-caption pl-4">
              <li>Ley 97 (empezaste a cotizar después de julio de 1997). Pensión a los {{ d.profile.retire_age }}, repartida en {{ d.profile.years_in_retirement }} años.</li>
              <li>Rendimiento real (sobre la inflación) de {{ d.profile.real_return }}% al año; tu sueldo sube {{ d.profile.salary_growth }}% al año sobre la inflación.</li>
              <li>Aportación obligatoria: {{ P.contribution_pct_now }}% de tu salario en {{ year }}, sube cada año hasta 15% en 2030 (reforma 2020)<span v-if="d.profile.monthly_contribution">; usando tu aportación real de {{ money(d.profile.monthly_contribution) }}</span>.</li>
              <li v-if="d.profile.include_bienestar">Incluye la Pensión para el Bienestar de adultos mayores ({{ money(d.profile.bienestar_bimonthly) }} bimestrales, pesos de hoy).</li>
              <li>Subcuenta de vivienda al retiro: ~{{ money(P.housing_at_retirement) }} (se entrega aparte si no la usas).</li>
            </ul>
            <div class="text-caption text-medium-emphasis mt-2">Es una estimación para planear, no un cálculo oficial. Tu Afore puede darte una proyección personalizada.</div>
          </v-card>
        </v-col>
      </v-row>
    </template>

    <!-- Perfil -->
    <v-dialog v-model="profDialog" max-width="620" scrollable>
      <v-card>
        <v-card-title class="pt-4 px-6">Tus datos para el retiro</v-card-title>
        <v-card-text class="px-6">
          <v-row dense>
            <v-col cols="6"><v-text-field v-model="prof.birth_date" type="date" label="Fecha de nacimiento" :error-messages="profErrors.birth_date" /></v-col>
            <v-col cols="6"><v-select v-model="prof.retire_age" :items="[60, 62, 65, 68, 70]" label="Edad de retiro" hint="65 es la edad para pensión por vejez" persistent-hint /></v-col>
            <v-col cols="6"><v-text-field v-model.number="prof.monthly_salary" type="number" prefix="$" label="Salario mensual (bruto)" hint="El registrado en el IMSS" persistent-hint :error-messages="profErrors.monthly_salary" /></v-col>
            <v-col cols="6"><v-text-field v-model="prof.afore" label="Tu Afore" placeholder="Ej. Profuturo, XXI Banorte" /></v-col>
          </v-row>
          <div class="stat-label mt-4 mb-1">Saldo (de tu estado de cuenta)</div>
          <v-row dense>
            <v-col cols="6" sm="4"><v-text-field v-model.number="prof.balance_rcv" type="number" prefix="$" label="Retiro, cesantía y vejez" :error-messages="profErrors.balance_rcv" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model.number="prof.balance_voluntary" type="number" prefix="$" label="Voluntarias" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model.number="prof.balance_housing" type="number" prefix="$" label="Vivienda" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="prof.balance_date" type="date" label="Fecha del saldo" :error-messages="profErrors.balance_date" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model.number="prof.weeks" type="number" label="Semanas cotizadas" hint="Opcional" persistent-hint /></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model.number="prof.monthly_contribution" type="number" prefix="$" label="Aportación obligatoria al mes" hint="Opcional, si la conoces" persistent-hint /></v-col>
          </v-row>
          <v-expansion-panels class="mt-4" variant="accordion">
            <v-expansion-panel title="Supuestos (avanzado)">
              <v-expansion-panel-text>
                <v-row dense>
                  <v-col cols="6"><v-text-field v-model.number="prof.real_return" type="number" suffix="%" label="Rendimiento real al año" hint="Las Afores han dado ~4% sobre la inflación" persistent-hint /></v-col>
                  <v-col cols="6"><v-text-field v-model.number="prof.salary_growth" type="number" suffix="%" label="Aumento real del sueldo" /></v-col>
                  <v-col cols="6"><v-text-field v-model.number="prof.years_in_retirement" type="number" label="Años que cubre la pensión" /></v-col>
                  <v-col cols="6"><v-text-field v-model.number="prof.target_replacement" type="number" suffix="%" label="Meta (% de tu sueldo)" /></v-col>
                  <v-col cols="12" sm="6"><v-switch v-model="prof.include_bienestar" color="primary" hide-details label="Incluir Pensión para el Bienestar" /></v-col>
                  <v-col cols="12" sm="6"><v-text-field v-model.number="prof.bienestar_bimonthly" type="number" prefix="$" label="Monto bimestral" :disabled="!prof.include_bienestar" /></v-col>
                </v-row>
              </v-expansion-panel-text>
            </v-expansion-panel>
          </v-expansion-panels>
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="profDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveProfile">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Saldo -->
    <v-dialog v-model="balDialog" max-width="460">
      <v-card>
        <v-card-title class="pt-4 px-6">Nuevo estado de cuenta</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="bal.balance_date" type="date" label="Fecha" :error-messages="balErrors.balance_date" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="bal.balance_rcv" type="number" prefix="$" label="Retiro, cesantía y vejez" :error-messages="balErrors.balance_rcv" /></v-col>
            <v-col cols="6"><v-text-field v-model.number="bal.balance_voluntary" type="number" prefix="$" label="Voluntarias" /></v-col>
            <v-col cols="6"><v-text-field v-model.number="bal.balance_housing" type="number" prefix="$" label="Vivienda" /></v-col>
            <v-col cols="6"><v-text-field v-model.number="bal.weeks" type="number" label="Semanas (opcional)" /></v-col>
          </v-row>
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="balDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveBalance">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Aportación -->
    <v-dialog v-model="conDialog" max-width="500">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ con.id ? 'Editar aportación' : 'Aportación voluntaria' }}</v-card-title>
        <v-card-text class="px-6">
          <v-select v-model="con.kind" :items="d?.kinds || []" label="Tipo" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="con.amount" type="number" prefix="$" label="Monto" :error-messages="conErrors.amount" /></v-col>
            <v-col cols="6"><v-text-field v-model="con.date" type="date" label="Fecha" :error-messages="conErrors.date" /></v-col>
          </v-row>
          <v-checkbox v-if="con.kind !== 'corto_plazo'" v-model="con.deductible" color="success" hide-details label="La voy a deducir en mi declaración" />
          <v-alert v-else density="compact" variant="tonal" color="info" class="text-caption mb-2">Las de corto plazo puedes retirarlas cuando quieras, pero no son deducibles.</v-alert>
          <v-text-field v-model="con.note" label="Nota (opcional)" class="mt-2" />
          <PaymentFields v-model="pay" default-category="Ahorro / Inversión" :errors="conErrors" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn v-if="con.id" color="error" variant="text" prepend-icon="mdi-delete" @click="removeContribution">Eliminar</v-btn>
          <v-spacer /><v-btn variant="text" @click="conDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveContribution">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import ChartView from '@/components/ChartView.vue';
import PaymentFields from '@/components/PaymentFields.vue';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { date, money, today } from '@/utils/format';
import { paymentFromRecord, paymentPayload } from '@/utils/vehicle';

const catalogs = useCatalogStore();
const ui = useUiStore();
const year = new Date().getFullYear();

const d = ref(null); // datos con extra = 0
const sim = ref(null); // proyección con la aportación extra del simulador
const loading = ref(false);
const saving = ref(false);
const extra = ref(0);

const P = computed(() => d.value?.projection);
const Pv = computed(() => (extra.value && sim.value ? sim.value : P.value));
const sliderMax = computed(() => Math.max(5000, Math.ceil(((P.value?.needed_extra || 0) * 1.5) / 1000) * 1000));
const replColor = (r) => (r >= (d.value?.profile.target_replacement || 70) ? 'success' : r >= 40 ? 'warning' : 'error');
const kindLabel = (k) => d.value?.kinds.find((x) => x.value === k)?.title || k;
const snapDiff = (i) => {
  const arr = [...d.value.snapshots].reverse();
  return arr[i].balance_rcv + arr[i].balance_voluntary - (arr[i + 1].balance_rcv + arr[i + 1].balance_voluntary);
};

const chart = computed(() => {
  const s = Pv.value?.series || [];
  const sets = [{ label: 'Solo lo obligatorio', data: s.map((x) => x.base), borderColor: '#1E4FD8', backgroundColor: 'rgba(30,79,216,.1)', fill: true, tension: 0.3, pointRadius: 0 }];
  if (extra.value) sets.push({ label: `Con ${money(extra.value)} extra al mes`, data: s.map((x) => x.with), borderColor: '#16A34A', tension: 0.3, pointRadius: 0 });
  return { labels: s.map((x) => `${x.age} años`), datasets: sets };
});

async function load() {
  loading.value = true;
  try {
    d.value = (await api.get('/retirement')).data;
    if (extra.value) await simulate();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

let timer = null;
async function simulate() {
  if (!d.value?.profile || !extra.value) return;
  sim.value = (await api.get('/retirement', { params: { extra: extra.value } })).data.projection;
}
watch(extra, () => {
  clearTimeout(timer);
  timer = setTimeout(() => simulate().catch((e) => toast(errorMessage(e), 'error')), 250);
});

// ---- Perfil ----
const profDialog = ref(false);
const prof = ref({});
const profErrors = ref({});
function editProfile() {
  profErrors.value = {};
  prof.value = d.value?.profile ? { ...d.value.profile }
    : { birth_date: null, retire_age: 65, afore: '', monthly_salary: null, balance_rcv: null, balance_voluntary: 0, balance_housing: 0, balance_date: today(),
        weeks: null, monthly_contribution: null, real_return: 4, salary_growth: 1, years_in_retirement: 20, target_replacement: 70, include_bienestar: true, bienestar_bimonthly: 6200 };
  profDialog.value = true;
}
async function saveProfile() {
  saving.value = true;
  profErrors.value = {};
  try {
    await api.put('/retirement/profile', prof.value);
    profDialog.value = false;
    await load();
  } catch (e) {
    profErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

// ---- Saldo ----
const balDialog = ref(false);
const bal = ref({});
const balErrors = ref({});
function openBalance() {
  const p = d.value.profile;
  balErrors.value = {};
  bal.value = { balance_date: today(), balance_rcv: p.balance_rcv, balance_voluntary: p.balance_voluntary, balance_housing: p.balance_housing, weeks: null };
  balDialog.value = true;
}
async function saveBalance() {
  saving.value = true;
  balErrors.value = {};
  try {
    await api.put('/retirement/balance', bal.value);
    toast('Saldo actualizado');
    balDialog.value = false;
    await load();
  } catch (e) {
    balErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

// ---- Aportaciones ----
const conDialog = ref(false);
const con = ref({});
const conErrors = ref({});
const pay = ref({ expense: true, method: null, category_id: null });
function editContribution(c = null) {
  conErrors.value = {};
  con.value = c ? { ...c } : { kind: 'largo_plazo', amount: null, date: today(), deductible: true, note: '' };
  pay.value = c ? paymentFromRecord(c) : { expense: true, method: null, category_id: null };
  conDialog.value = true;
}
async function saveContribution() {
  saving.value = true;
  conErrors.value = {};
  try {
    const body = { ...con.value, ...paymentPayload(pay.value) };
    if (body.id) await api.put(`/retirement/contributions/${body.id}`, body);
    else await api.post('/retirement/contributions', body);
    toast('Aportación guardada');
    conDialog.value = false;
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    conErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeContribution() {
  if (!(await ui.ask('¿Eliminar esta aportación?', 'También se borra de Movimientos, si estaba registrada.'))) return;
  await api.delete(`/retirement/contributions/${con.value.id}`).catch((e) => toast(errorMessage(e), 'error'));
  conDialog.value = false;
  ui.changed();
}

watch(() => ui.version, load);
onMounted(async () => {
  await catalogs.load();
  await load();
});
</script>
