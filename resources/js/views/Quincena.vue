<template>
  <div>
    <div class="page-header">
      <h1>Plan de la quincena</h1>
      <v-btn variant="tonal" color="primary" prepend-icon="mdi-cash-plus" @click="sourcesDialog = true">Mis ingresos</v-btn>
    </div>

    <div v-if="loading && !plan" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <template v-if="plan">
      <!-- Sin ingresos: primer paso -->
      <v-card v-if="!plan.has_income" class="pa-6 mb-4 text-center" variant="tonal" color="primary">
        <v-icon icon="mdi-cash-clock" size="48" class="mb-2" />
        <div class="text-h6 mb-1">¿Cuánto y cada cuándo te pagan?</div>
        <p class="text-body-2 mb-4" style="max-width: 520px; margin: 0 auto">
          Con tu sueldo (y otros ingresos fijos) calculo cuánto te queda libre cada quincena después de tus pagos, el súper y tus metas,
          y te aviso cuando venga una quincena pesada.
        </p>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="editSource()">Agregar mi sueldo</v-btn>
      </v-card>

      <v-alert v-for="(a, i) in plan.alerts" :key="i" :type="a.type" :icon="a.icon" variant="tonal" density="compact" class="mb-2">{{ a.text }}</v-alert>

      <!-- Quincenas -->
      <v-slide-group v-model="sel" mandatory show-arrows class="my-3">
        <v-slide-group-item v-for="p in plan.periods" :key="p.index" v-slot="{ isSelected, toggle }" :value="p.index">
          <v-card :variant="isSelected ? 'flat' : 'outlined'" :color="isSelected ? 'primary' : undefined" class="pa-3 mr-2 period-chip" @click="toggle">
            <div class="text-caption" :class="isSelected ? '' : 'text-medium-emphasis'">
              {{ p.current ? 'Esta quincena' : rangeLabel(p) }}
              <v-icon v-if="p.heavy" icon="mdi-weight" size="14" :color="isSelected ? undefined : 'warning'" />
            </div>
            <div class="text-caption" v-if="p.current" :class="isSelected ? '' : 'text-medium-emphasis'">{{ rangeLabel(p) }}</div>
            <div class="font-weight-bold money" :class="isSelected ? '' : `text-${statusInfo(p).color}`">{{ money(p.free_after_usual) }}</div>
          </v-card>
        </v-slide-group-item>
      </v-slide-group>

      <v-row v-if="p">
        <!-- Libre -->
        <v-col cols="12" md="5">
          <v-card class="pa-5 mb-4">
            <div class="d-flex align-center">
              <span class="stat-label">{{ p.current ? 'Te queda para esta quincena' : 'Te quedaría' }}</span>
              <v-spacer />
              <v-chip :color="statusInfo(p).color" size="small" variant="flat" label :prepend-icon="statusInfo(p).icon">{{ statusInfo(p).label }}</v-chip>
            </div>
            <div class="text-h4 font-weight-bold money my-2" :class="`text-${statusInfo(p).color}`">{{ money(p.free_after_usual) }}</div>
            <div class="text-caption text-medium-emphasis mb-4">
              {{ rangeLabel(p, true) }} · después de pagos, súper, metas y tu gasto normal del día a día.
            </div>

            <div class="flow">
              <div class="flow-row"><span><v-icon icon="mdi-cash-plus" size="16" color="success" class="mr-1" />Ingresos</span>
                <span class="money text-success">+ {{ money(p.income.total) }}</span></div>
              <div v-if="p.current && p.spent" class="flow-row"><span><v-icon icon="mdi-cash-minus" size="16" class="mr-1" />Ya salió de tus cuentas</span>
                <span class="money">− {{ money(p.spent) }}</span></div>
              <div class="flow-row"><span><v-icon icon="mdi-calendar-check" size="16" class="mr-1" />Pagos {{ p.current ? 'pendientes' : '' }}</span>
                <span class="money">− {{ money(p.committed) }}</span></div>
              <div class="flow-row"><span><v-icon icon="mdi-cart-outline" size="16" class="mr-1" />Súper
                <span class="text-caption text-medium-emphasis">({{ superSource(p) }})</span></span>
                <span class="money">− {{ money(p.super.pending) }}</span></div>
              <div v-if="p.goals.pending" class="flow-row"><span><v-icon icon="mdi-piggy-bank-outline" size="16" class="mr-1" />Apartar para metas</span>
                <span class="money">− {{ money(p.goals.pending) }}</span></div>
              <v-divider class="my-1" />
              <div class="flow-row font-weight-medium"><span>Libre</span><span class="money" :class="p.free < 0 ? 'text-error' : ''">{{ money(p.free) }}</span></div>
              <div class="flow-row"><span><v-icon icon="mdi-coffee-outline" size="16" class="mr-1" />Gasto del día a día
                <span class="text-caption text-medium-emphasis">({{ p.current ? 'lo que falta' : 'tu promedio' }})</span></span>
                <span class="money">− {{ money(p.usual.left) }}</span></div>
              <v-divider class="my-1" />
              <div class="flow-row font-weight-bold"><span>Te sobraría</span>
                <span class="money" :class="`text-${statusInfo(p).color}`">{{ money(p.free_after_usual) }}</span></div>
            </div>

            <v-alert v-if="!plan.usual_per_day" density="compact" variant="tonal" color="info" icon="mdi-information-outline" class="mt-4 text-caption">
              Tu gasto normal del día a día (comida fuera, gasolina, antojos…) se calcula con al menos 2 semanas de movimientos. Mientras, no se descuenta.
            </v-alert>
          </v-card>

          <!-- Esta quincena: dinero de hoy y día a día -->
          <v-card v-if="p.current" class="pa-5 mb-4">
            <div class="stat-label mb-3">Hoy</div>
            <div class="d-flex text-body-2 mb-1"><span>En efectivo y débito</span><v-spacer /><span class="money font-weight-medium">{{ money(plan.available_now) }}</span></div>
            <div v-if="expectedTotal(p)" class="d-flex text-body-2 mb-1"><span>Te falta cobrar</span><v-spacer /><span class="money">{{ money(expectedTotal(p)) }}</span></div>
            <div class="d-flex text-body-2 mb-3"><span>Por pagar antes de tu próximo pago</span><v-spacer /><span class="money">{{ money(p.committed + p.super.pending) }}</span></div>
            <template v-if="p.usual.total">
              <div class="d-flex text-caption mb-1">
                <span>Día a día: llevas {{ money(p.usual.spent) }} de ~{{ money(p.usual.total) }}</span><v-spacer />
                <span :class="p.usual.spent > p.usual.total ? 'text-error' : 'text-medium-emphasis'">{{ Math.round(p.usual.spent / p.usual.total * 100) }}%</span>
              </div>
              <v-progress-linear :model-value="Math.min(100, p.usual.spent / p.usual.total * 100)" :color="p.usual.spent > p.usual.total ? 'error' : p.usual.spent > p.usual.total * 0.8 ? 'warning' : 'success'" height="8" rounded />
              <div class="text-caption text-medium-emphasis mt-2">
                Para no pasarte: unos <strong class="money">{{ money(dailyLeft(p)) }}</strong> al día hasta el {{ shortDate(p.to) }}.
              </div>
            </template>
          </v-card>

          <!-- Metas -->
          <v-card v-if="p.goals.rows.length" class="pa-5">
            <div class="d-flex align-center mb-2"><span class="stat-label">Metas</span><v-spacer /><v-btn size="small" variant="text" color="primary" to="/metas">Ver metas</v-btn></div>
            <div v-for="g in p.goals.rows" :key="g.id" class="mb-3">
              <div class="d-flex text-body-2 align-center">
                <v-icon :icon="g.icon || 'mdi-piggy-bank'" :color="g.color" size="16" class="mr-2" />{{ g.name }}<v-spacer />
                <span class="money">{{ money(g.done) }} / {{ money(g.target) }}</span>
              </div>
              <v-progress-linear :model-value="g.target ? Math.min(100, g.done / g.target * 100) : 0" :color="g.color || 'primary'" height="6" rounded class="mt-1" />
            </div>
            <div class="text-caption text-medium-emphasis">Lo que toca apartar por quincena para llegar a tiempo.</div>
          </v-card>
        </v-col>

        <v-col cols="12" md="7">
          <!-- Ingresos -->
          <v-card class="mb-4">
            <div class="d-flex align-center px-5 pt-4 pb-2">
              <span class="stat-label">Ingresos</span><v-spacer />
              <span class="money font-weight-medium text-success">{{ money(p.income.total) }}</span>
            </div>
            <v-list class="py-0" density="comfortable">
              <v-list-item v-for="r in p.income.received_items" :key="'r' + r.id" prepend-icon="mdi-check-circle" base-color="success">
                <v-list-item-title class="text-body-2">{{ r.description }}</v-list-item-title>
                <v-list-item-subtitle>Recibido el {{ shortDate(r.date) }}</v-list-item-subtitle>
                <template #append><span class="money">{{ money(r.amount) }}</span></template>
              </v-list-item>
              <v-list-item v-for="e in p.income.expected" :key="'e' + e.source_id + e.date" prepend-icon="mdi-clock-outline">
                <v-list-item-title class="text-body-2">{{ e.name }}</v-list-item-title>
                <v-list-item-subtitle>
                  <span :class="e.late ? 'text-warning font-weight-medium' : ''">{{ e.late ? 'Debió llegar el' : 'Llega el' }} {{ shortDate(e.date) }}</span>
                  <span v-if="e.account"> · {{ e.account }}</span>
                </v-list-item-subtitle>
                <template #append>
                  <span class="money mr-2">{{ money(e.amount) }}</span>
                  <v-btn v-if="p.current || isFirstExpected(e)" size="small" color="success" variant="tonal" @click="openReceived(e)">Ya me pagaron</v-btn>
                </template>
              </v-list-item>
            </v-list>
            <div v-if="!p.income.received_items.length && !p.income.expected.length" class="px-5 pb-4 text-body-2 text-medium-emphasis">
              Sin ingresos en esta quincena. <a href="#" @click.prevent="editSource()">Agrega tu sueldo</a>.
            </div>
          </v-card>

          <!-- Pagos -->
          <v-card class="mb-4">
            <div class="d-flex align-center px-5 pt-4 pb-2">
              <span class="stat-label">Pagos {{ p.current ? 'pendientes' : '' }}</span><v-spacer />
              <span class="money font-weight-medium">{{ money(p.committed) }}</span>
            </div>
            <v-list class="py-0" lines="two">
              <v-list-item v-for="(it, i) in p.items" :key="i" :to="it.link" :class="{ 'opacity-60': it.via_card }">
                <template #prepend>
                  <v-avatar :color="it.color || 'primary'" variant="tonal" size="36"><v-icon :icon="it.icon" size="18" /></v-avatar>
                </template>
                <v-list-item-title class="text-body-2 font-weight-medium">{{ it.name }}</v-list-item-title>
                <v-list-item-subtitle>
                  <span :class="it.overdue ? 'text-error font-weight-medium' : ''">{{ it.overdue ? 'Venció el' : '' }} {{ shortDate(it.date) }}</span>
                  <span v-if="it.note"> · {{ it.note }}</span>
                </v-list-item-subtitle>
                <template #append>
                  <div class="d-flex flex-column align-end">
                    <span v-if="it.amount !== null" class="money" :class="{ 'text-decoration-line-through': it.via_card }">{{ money(it.amount) }}</span>
                    <span v-else class="text-caption text-medium-emphasis">Sin monto</span>
                    <div class="d-flex" style="gap: 4px">
                      <v-chip v-if="it.overdue" size="x-small" color="error" label>Atrasado</v-chip>
                      <v-chip v-if="it.estimated" size="x-small" variant="tonal" label>Estimado</v-chip>
                      <v-chip v-if="it.via_card" size="x-small" variant="tonal" label prepend-icon="mdi-credit-card">Con tarjeta</v-chip>
                    </div>
                  </div>
                </template>
              </v-list-item>
            </v-list>
            <div v-if="!p.items.length" class="px-5 pb-4 text-body-2 text-medium-emphasis">
              <v-icon icon="mdi-check-decagram" color="success" class="mr-1" />Sin pagos en esta quincena.
            </div>
            <div v-if="p.via_card" class="px-5 pb-4 text-caption text-medium-emphasis">
              Lo tachado se carga a tu tarjeta: lo pagas después, en el pago de la tarjeta.
            </div>
          </v-card>

          <!-- Súper -->
          <v-card class="pa-5">
            <div class="d-flex align-center mb-1">
              <v-icon icon="mdi-cart-outline" class="mr-2" /><span class="stat-label">Súper</span><v-spacer />
              <span class="money font-weight-medium">{{ money(p.super.pending) }}</span>
            </div>
            <div class="text-body-2 text-medium-emphasis">
              <template v-if="p.super.source === 'lista'">
                Según tu lista abierta ({{ money(p.super.expected) }}).
                <router-link v-if="p.super.list_id" :to="`/super/lista/${p.super.list_id}`">Ver lista</router-link>
              </template>
              <template v-else-if="p.super.source === 'promedio'">Según lo que sueles gastar en el súper ({{ money(p.super.expected) }} por quincena).</template>
              <template v-else>Aún no hay datos. Arma tu lista en <router-link to="/super">Súper</router-link> para estimarlo.</template>
              <span v-if="p.super.spent"> Ya llevas {{ money(p.super.spent) }}.</span>
            </div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Siguientes quincenas -->
      <v-card class="pa-5 mt-2">
        <div class="stat-label mb-3">Tus próximas quincenas</div>
        <ChartView type="bar" :data="chart" :height="260" />
      </v-card>
    </template>

    <!-- Mis ingresos -->
    <v-dialog v-model="sourcesDialog" max-width="560" scrollable>
      <v-card>
        <v-card-title class="d-flex align-center pt-4 px-6">Mis ingresos fijos<v-spacer />
          <v-btn icon="mdi-close" variant="text" size="small" @click="sourcesDialog = false" /></v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-3">Tu sueldo y lo que cobras cada cierto tiempo. Si te pagan por quincena, el plan usa tus días de pago.</p>
          <v-list class="py-0">
            <v-list-item v-for="s in sources" :key="s.id" :class="{ 'opacity-50': !s.is_active }" class="px-0">
              <template #prepend><v-avatar color="success" variant="tonal"><v-icon icon="mdi-cash" /></v-avatar></template>
              <v-list-item-title class="font-weight-medium">{{ s.name }}</v-list-item-title>
              <v-list-item-subtitle>{{ freqLabel(s.frequency) }} · próximo {{ date(s.next_date) }}{{ s.account ? ' · ' + s.account.name : '' }}</v-list-item-subtitle>
              <template #append>
                <span class="money mr-2">{{ money(s.amount) }}</span>
                <v-btn icon="mdi-pencil" variant="text" size="small" @click="editSource(s)" />
                <v-btn icon="mdi-delete" variant="text" size="small" color="error" @click="removeSource(s)" />
              </template>
            </v-list-item>
          </v-list>
          <div v-if="!sources.length" class="text-center text-medium-emphasis py-4">Aún no tienes ingresos fijos.</div>
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="editSource()">Agregar ingreso</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="sourceDialog" max-width="480">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ sourceForm.id ? 'Editar ingreso' : 'Nuevo ingreso fijo' }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="sourceForm.name" label="Nombre" placeholder="Ej. Sueldo, Renta del local" :error-messages="sourceErrors.name" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="sourceForm.amount" type="number" label="Cuánto te llega" prefix="$"
              hint="Lo que te depositan (neto)" persistent-hint :error-messages="sourceErrors.amount" /></v-col>
            <v-col cols="6"><v-select v-model="sourceForm.frequency" :items="INCOME_FREQUENCIES" label="Cada cuándo" /></v-col>
          </v-row>
          <v-text-field v-model="sourceForm.next_date" type="date" label="Próximo pago" class="mt-2" :error-messages="sourceErrors.next_date"
            :hint="sourceForm.frequency === 'quincenal' ? 'Ej. el 15 o el 30: así se arman tus quincenas' : ''" persistent-hint />
          <v-select v-model="sourceForm.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id" label="Cuenta donde te depositan" clearable class="mt-2" />
          <v-autocomplete v-model="sourceForm.category_id" :items="catalogs.incomeCategories" item-title="name" item-value="id" label="Categoría" clearable />
          <v-switch v-if="sourceForm.id" v-model="sourceForm.is_active" label="Activo" color="primary" hide-details />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="sourceDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveSource">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Ya me pagaron -->
    <v-dialog v-model="receivedDialog" max-width="420">
      <v-card>
        <v-card-title class="pt-4 px-6">Ya me pagaron: {{ recForm.name }}</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-4">Se registra como ingreso y se programa el siguiente pago.</p>
          <v-text-field v-model.number="recForm.amount" type="number" label="Cuánto te llegó" prefix="$" autofocus
            :hint="`Monto guardado: ${money(recForm.saved)}`" persistent-hint :error-messages="recErrors.amount" />
          <v-text-field v-model="recForm.date" type="date" label="Fecha" class="mt-2" :error-messages="recErrors.date" />
          <v-select v-model="recForm.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id" label="Cuenta" :error-messages="recErrors.account_id" />
          <v-checkbox v-if="recForm.amount && recForm.amount !== recForm.saved" v-model="recForm.update_amount" color="primary" hide-details
            label="Mi sueldo cambió: usar este monto de aquí en adelante" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn variant="text" color="warning" @click="skipReceived">No llegó / omitir</v-btn>
          <v-spacer /><v-btn variant="text" @click="receivedDialog = false">Cancelar</v-btn>
          <v-btn color="success" variant="flat" :loading="saving" @click="confirmReceived">Registrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import ChartView from '@/components/ChartView.vue';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { date, daysUntil, money, parseDate, shortDate, today } from '@/utils/format';
import { INCOME_FREQUENCIES } from '@/utils/tax';

const catalogs = useCatalogStore();
const ui = useUiStore();

const plan = ref(null);
const loading = ref(false);
const sel = ref(0);
const sources = ref([]);
const saving = ref(false);

const p = computed(() => plan.value?.periods[sel.value]);

async function load() {
  loading.value = true;
  try {
    const [a, b] = await Promise.all([api.get('/fortnight'), api.get('/income-sources')]);
    plan.value = a.data;
    sources.value = b.data;
    if (sel.value >= plan.value.periods.length) sel.value = 0;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

// ---- Presentación ----
const fmtDay = (s, opts) => parseDate(s).toLocaleDateString('es-MX', opts);
function rangeLabel(per, long = false) {
  const a = parseDate(per.from);
  const b = parseDate(per.to);
  if (a.getMonth() === b.getMonth()) return `${a.getDate()}–${b.getDate()} ${fmtDay(per.to, { month: long ? 'long' : 'short' })}`;
  return `${fmtDay(per.from, { day: 'numeric', month: 'short' })} – ${fmtDay(per.to, { day: 'numeric', month: 'short' })}`;
}
function statusInfo(per) {
  if (per.status === 'deficit') return { color: 'error', icon: 'mdi-alert-octagon', label: 'No alcanza' };
  if (per.status === 'justa') return { color: 'warning', icon: 'mdi-scale-unbalanced', label: 'Justa' };
  if (per.heavy) return { color: 'warning', icon: 'mdi-weight', label: 'Pesada' };
  return { color: 'success', icon: 'mdi-check-circle', label: 'Bien' };
}
const superSource = (per) => ({ lista: 'tu lista', promedio: 'tu promedio', sin_datos: 'sin datos' }[per.super.source]);
const expectedTotal = (per) => per.income.expected.reduce((s, e) => s + e.amount, 0);
const freqLabel = (f) => INCOME_FREQUENCIES.find((x) => x.value === f)?.title || f;
function dailyLeft(per) {
  const days = Math.max(1, daysUntil(per.to) + 1);
  return Math.max(0, per.usual.total - per.usual.spent) / days;
}
// En quincenas futuras solo se puede confirmar el primer pago pendiente de cada ingreso.
function isFirstExpected(e) {
  const src = sources.value.find((s) => s.id === e.source_id);
  return src && src.next_date === e.date;
}

const chart = computed(() => {
  const ps = plan.value?.periods || [];
  return {
    labels: ps.map((x) => (x.current ? 'Esta' : rangeLabel(x))),
    datasets: [
      { label: 'Ingresos', data: ps.map((x) => x.income.total), backgroundColor: '#16A34A' },
      { label: 'Pagos', data: ps.map((x) => x.committed), backgroundColor: ps.map((x) => (x.heavy ? '#D97706' : '#DC2626')) },
      { label: 'Súper y metas', data: ps.map((x) => x.super.pending + x.goals.pending), backgroundColor: '#F59E0B' },
      { label: 'Te sobraría', data: ps.map((x) => x.free_after_usual), backgroundColor: '#1E4FD8' },
    ],
  };
});

// ---- Ingresos fijos ----
const sourcesDialog = ref(false);
const sourceDialog = ref(false);
const sourceForm = ref({});
const sourceErrors = ref({});

function editSource(s = null) {
  sourceErrors.value = {};
  sourceForm.value = s
    ? { ...s }
    : { name: 'Sueldo', amount: null, frequency: 'quincenal', next_date: nextPayday(), account_id: catalogs.activeAccounts.find((a) => a.type === 'debito')?.id ?? null,
        category_id: catalogs.incomeCategories.find((c) => c.name === 'Salario')?.id ?? null, is_active: true };
  sourceDialog.value = true;
}
function nextPayday() {
  const d = parseDate(today());
  const last = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
  const day = d.getDate() <= 15 ? 15 : Math.min(30, last);
  const t = new Date(d.getFullYear(), d.getMonth(), day);
  return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-${String(t.getDate()).padStart(2, '0')}`;
}
async function saveSource() {
  saving.value = true;
  sourceErrors.value = {};
  try {
    const f = sourceForm.value;
    if (f.id) await api.put(`/income-sources/${f.id}`, f);
    else await api.post('/income-sources', f);
    toast('Ingreso guardado');
    sourceDialog.value = false;
    await load();
  } catch (e) {
    sourceErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeSource(s) {
  if (!(await ui.ask(`¿Eliminar "${s.name}"?`, 'Los ingresos que ya registraste se conservan.'))) return;
  try {
    await api.delete(`/income-sources/${s.id}`);
    toast('Ingreso eliminado');
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Ya me pagaron ----
const receivedDialog = ref(false);
const recForm = ref({});
const recErrors = ref({});
function openReceived(e) {
  const src = sources.value.find((s) => s.id === e.source_id);
  recErrors.value = {};
  recForm.value = { id: e.source_id, name: e.name, amount: e.amount, saved: e.amount, date: e.date > today() ? today() : e.date,
    account_id: src?.account_id ?? catalogs.activeAccounts[0]?.id, update_amount: false };
  receivedDialog.value = true;
}
async function confirmReceived() {
  saving.value = true;
  recErrors.value = {};
  try {
    await api.post(`/income-sources/${recForm.value.id}/received`, recForm.value);
    toast('Ingreso registrado');
    receivedDialog.value = false;
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    recErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function skipReceived() {
  if (!(await ui.ask('¿Omitir este pago?', 'No se registra ningún ingreso; solo se pasa al siguiente.', 'warning'))) return;
  try {
    await api.post(`/income-sources/${recForm.value.id}/skip`);
    receivedDialog.value = false;
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>

<style scoped>
.period-chip { min-width: 128px; cursor: pointer; }
.flow-row { display: flex; justify-content: space-between; align-items: center; padding: 4px 0; font-size: 0.9rem; }
</style>
