<template>
  <div v-if="loan">
    <div class="page-header">
      <v-btn icon="mdi-arrow-left" variant="text" to="/prestamos" />
      <v-avatar :color="loan.color" variant="tonal" size="40"><v-icon icon="mdi-hand-coin" /></v-avatar>
      <div>
        <h1 class="mb-0">{{ loan.name }}</h1>
        <div class="text-caption text-medium-emphasis">
          {{ loan.lender || lenderLabel }} · {{ money(loan.principal) }} a {{ s.total_count }} pagos {{ freq.title.toLowerCase() }}es ·
          {{ loan.annual_rate > 0 ? `${loan.annual_rate}% anual${loan.with_iva ? ' + IVA' : ''}` : 'sin intereses' }}
        </div>
      </div>
      <v-spacer />
      <v-menu>
        <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" /></template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-pencil" title="Editar préstamo" @click="editDialog = true" />
          <v-list-item prepend-icon="mdi-delete" title="Eliminar préstamo" base-color="error" @click="remove" />
        </v-list>
      </v-menu>
    </div>

    <v-alert v-if="s.overdue_count" type="error" variant="tonal" class="mb-4">
      Tienes {{ s.overdue_count }} pago(s) atrasado(s) por {{ money(s.overdue_amount) }}. Si ya los pagaste, regístralos abajo.
    </v-alert>

    <v-row class="mb-2">
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Debes (capital)</div><div class="text-h6 money text-expense">{{ money(s.remaining_principal) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Pago por {{ freq.per }}</div><div class="text-h6 money">{{ money(loan.payment) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Intereses por pagar</div><div class="text-h6 money">{{ money(s.interest_pending) }}</div>
        <div class="text-caption text-medium-emphasis">Ya pagaste {{ money(s.interest_paid) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Terminas</div><div class="text-h6">{{ s.end_date ? date(s.end_date) : '—' }}</div>
        <div class="text-caption text-medium-emphasis">Costo total: {{ money(s.total_cost) }}</div></v-card></v-col>
    </v-row>

    <v-row>
      <v-col cols="12" lg="5">
        <v-card class="pa-5 mb-4">
          <div class="stat-label mb-2">Avance</div>
          <v-progress-linear :model-value="s.progress" :color="loan.color" height="14" rounded class="mb-2">
            <small class="font-weight-bold">{{ s.progress }}%</small>
          </v-progress-linear>
          <div class="text-body-2 text-medium-emphasis">
            Has pagado {{ money(s.principal_paid) }} de capital ({{ s.paid_count }} de {{ s.total_count }} pagos<span v-if="s.extra_paid">, más {{ money(s.extra_paid) }} en abonos</span>).
          </div>

          <template v-if="s.next_payment">
            <v-divider class="my-4" />
            <div class="d-flex align-center">
              <div>
                <div class="stat-label">Próximo pago #{{ s.next_payment.number }}</div>
                <div class="text-h6 money">{{ money(s.next_payment.amount) }}</div>
                <div class="text-caption" :class="s.next_payment.days < 0 ? 'text-error' : 'text-medium-emphasis'">
                  {{ date(s.next_payment.due_date) }} · {{ dueText(s.next_payment.days) }}
                </div>
              </div>
              <v-spacer />
              <v-btn color="primary" variant="flat" prepend-icon="mdi-check" @click="openPay(nextRow)">Registrar pago</v-btn>
            </div>
          </template>
          <v-alert v-else type="success" variant="tonal" class="mt-4">¡Préstamo liquidado! 🎉</v-alert>
        </v-card>

        <v-card v-if="s.status === 'activo'" class="pa-5 mb-4">
          <div class="d-flex align-center mb-1">
            <div class="stat-label">Abono a capital / liquidar</div>
            <v-spacer />
            <v-btn size="small" variant="text" @click="prepay.amount = s.remaining_principal">Liquidar todo</v-btn>
          </div>
          <div class="text-body-2 text-medium-emphasis mb-3">Un pago extra va directo a reducir lo que debes y ahorra intereses. Verifica con tu prestamista que no cobre penalización.</div>
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="prepay.amount" label="Monto extra" type="number" prefix="$" min="0" :max="s.remaining_principal" /></v-col>
            <v-col cols="6"><v-text-field v-model="prepay.date" label="Fecha" type="date" /></v-col>
            <v-col cols="12">
              <v-btn-toggle v-model="prepay.mode" mandatory density="compact" variant="outlined" divided color="primary" class="w-100 d-flex">
                <v-btn value="plazo" class="flex-grow-1">Terminar antes</v-btn>
                <v-btn value="pago" class="flex-grow-1">Pagar menos</v-btn>
              </v-btn-toggle>
            </v-col>
            <v-col cols="12" class="mt-2">
              <v-select v-model="prepay.account_id" :items="accountItems" item-title="name" item-value="id" label="¿De qué cuenta sale?" />
            </v-col>
          </v-row>
          <v-card v-if="sim" variant="tonal" color="success" class="pa-3 mb-3">
            <div class="text-body-2">
              Ahorras <strong>{{ money(sim.interest_saved) }}</strong> en intereses.
              <template v-if="sim.after.payments_left === 0">Quedas libre de este préstamo.</template>
              <template v-else-if="prepay.mode === 'plazo'">
                Terminas {{ sim.before.payments_left - sim.after.payments_left }} pago(s) antes ({{ date(sim.after.end_date) }}).
              </template>
              <template v-else>Tu pago baja de {{ money(sim.before.payment) }} a <strong>{{ money(sim.after.payment) }}</strong>.</template>
            </div>
          </v-card>
          <v-alert v-else-if="simError" type="error" variant="tonal" density="compact" class="mb-3">{{ simError }}</v-alert>
          <v-btn block color="success" variant="flat" :disabled="!sim" :loading="prepaying" @click="applyPrepay">
            {{ prepay.amount >= s.remaining_principal ? 'Liquidar préstamo' : 'Aplicar abono' }}
          </v-btn>
        </v-card>

        <v-card class="pa-5">
          <div class="stat-label mb-2">Saldo pendiente en el tiempo</div>
          <ChartView type="line" :data="balanceChart" :height="200" :options="{ plugins: { legend: { display: false } } }" />
        </v-card>
      </v-col>

      <v-col cols="12" lg="7">
        <v-card>
          <v-card-title class="text-body-1 font-weight-medium pa-4">Tabla de pagos</v-card-title>
          <v-table density="compact" fixed-header height="640">
            <thead>
              <tr><th>#</th><th>Fecha</th><th class="text-end">Pago</th><th class="text-end d-none d-sm-table-cell">Capital</th>
                <th class="text-end d-none d-sm-table-cell">Interés</th><th class="text-end">Saldo</th><th class="text-center">Estado</th></tr>
            </thead>
            <tbody>
              <tr v-for="p in loan.payments" :key="p.id" :class="{ 'bg-success-lighten': p.kind === 'abono' }">
                <td>{{ p.kind === 'abono' ? '★' : p.number }}</td>
                <td>{{ date(p.due_date) }}</td>
                <td class="text-end money">{{ money(p.amount) }}</td>
                <td class="text-end money d-none d-sm-table-cell">{{ money(p.principal) }}</td>
                <td class="text-end money d-none d-sm-table-cell">{{ money(p.interest) }}</td>
                <td class="text-end money">{{ money(p.balance) }}</td>
                <td class="text-center">
                  <v-chip v-if="p.kind === 'abono'" size="x-small" color="success" variant="tonal">Abono</v-chip>
                  <v-btn v-else-if="p.paid_at" size="x-small" variant="text" color="success" prepend-icon="mdi-check-circle"
                    :title="'Pagado el ' + date(p.paid_at) + ' — clic para deshacer'" @click="undo(p)">Pagado</v-btn>
                  <v-btn v-else size="x-small" :variant="isOverdue(p) ? 'flat' : 'tonal'" :color="isOverdue(p) ? 'error' : 'primary'"
                    :disabled="p.id !== nextRow?.id" @click="openPay(p)">{{ isOverdue(p) ? 'Atrasado · Pagar' : 'Pagar' }}</v-btn>
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-card>
        <v-card v-if="loan.notes" class="pa-4 mt-4"><div class="stat-label mb-1">Notas</div><div class="text-body-2" style="white-space: pre-line">{{ loan.notes }}</div></v-card>
      </v-col>
    </v-row>

    <!-- Registrar pago -->
    <v-dialog v-model="payDialog" max-width="440">
      <v-card v-if="paying">
        <v-card-title class="pt-4 px-6">Registrar pago #{{ paying.number }}</v-card-title>
        <v-card-text class="px-6">
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="payForm.amount" label="Monto pagado" type="number" prefix="$"
              hint="Cámbialo si pagaste recargos" persistent-hint /></v-col>
            <v-col cols="6"><v-text-field v-model="payForm.date" label="Fecha" type="date" /></v-col>
            <v-col cols="12" class="mt-2">
              <v-select v-model="payForm.account_id" :items="accountItems" item-title="name" item-value="id" label="¿De qué cuenta salió?"
                hint="Se registra como gasto en “Pago de deudas”" persistent-hint />
            </v-col>
          </v-row>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer />
          <v-btn variant="text" @click="payDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="savingPay" @click="pay">Registrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <LoanDialog v-model="editDialog" :loan="loan" @saved="load" />
  </div>
  <div v-else class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import ChartView from '@/components/ChartView.vue';
import LoanDialog from '@/components/LoanDialog.vue';
import { LENDER_TYPES, LOAN_FREQUENCIES, date, daysUntil, money, shortDate, today } from '@/utils/format';

const route = useRoute();
const router = useRouter();
const catalogs = useCatalogStore();
const ui = useUiStore();

const loan = ref(null);
const editDialog = ref(false);
const s = computed(() => loan.value.summary);
const freq = computed(() => LOAN_FREQUENCIES.find((f) => f.value === loan.value.frequency));
const lenderLabel = computed(() => LENDER_TYPES.find((t) => t.value === loan.value.lender_type)?.title);
const nextRow = computed(() => loan.value.payments.find((p) => !p.paid_at));
const accountItems = computed(() => [{ id: null, name: 'Solo marcar (no registrar movimiento)' }, ...catalogs.activeAccounts]);
const defaultAccount = () => catalogs.activeAccounts[0]?.id ?? null;

const isOverdue = (p) => !p.paid_at && daysUntil(p.due_date) < 0;
const dueText = (d) => (d < 0 ? `atrasado ${-d} día(s)` : d === 0 ? 'vence hoy' : `en ${d} día(s)`);

const balanceChart = computed(() => {
  const rows = loan.value.payments;
  return {
    labels: [shortDate(loan.value.start_date), ...rows.map((p) => shortDate(p.due_date))],
    datasets: [{
      label: 'Saldo', data: [loan.value.principal, ...rows.map((p) => p.balance)], borderColor: loan.value.color,
      backgroundColor: loan.value.color + '22', fill: true, tension: 0.2, pointRadius: 0,
    }],
  };
});

// ---- Pagos
const payDialog = ref(false);
const paying = ref(null);
const savingPay = ref(false);
const payForm = reactive({ amount: 0, date: today(), account_id: null });

function openPay(p) {
  paying.value = p;
  Object.assign(payForm, { amount: p.amount, date: today(), account_id: defaultAccount() });
  payDialog.value = true;
}

async function pay() {
  savingPay.value = true;
  try {
    loan.value = (await api.post(`/loan-payments/${paying.value.id}/pay`, payForm)).data;
    toast('Pago registrado');
    payDialog.value = false;
    catalogs.refresh();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    savingPay.value = false;
  }
}

async function undo(p) {
  if (!(await ui.ask(`¿Deshacer el pago #${p.number}?`, 'Se elimina el gasto que se registró y el pago vuelve a quedar pendiente.', 'warning'))) return;
  try {
    loan.value = (await api.post(`/loan-payments/${p.id}/undo`)).data;
    toast('Pago deshecho');
    catalogs.refresh();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Abono a capital
const prepay = reactive({ amount: null, mode: 'plazo', date: today(), account_id: null });
const sim = ref(null);
const simError = ref('');
const prepaying = ref(false);
let timer;
watch(() => [prepay.amount, prepay.mode, prepay.date], () => {
  clearTimeout(timer);
  sim.value = null;
  simError.value = '';
  if (!(prepay.amount > 0)) return;
  timer = setTimeout(async () => {
    try {
      sim.value = (await api.post(`/loans/${loan.value.id}/prepay`, { ...prepay, preview: true })).data;
    } catch (e) {
      simError.value = errorMessage(e);
    }
  }, 350);
});

async function applyPrepay() {
  const full = prepay.amount >= s.value.remaining_principal;
  if (!(await ui.ask(full ? '¿Liquidar el préstamo?' : `¿Aplicar abono de ${money(prepay.amount)}?`,
    'La tabla de pagos se recalcula y no se puede deshacer.', 'primary'))) return;
  prepaying.value = true;
  try {
    loan.value = (await api.post(`/loans/${loan.value.id}/prepay`, prepay)).data;
    toast(full ? '¡Préstamo liquidado!' : `Abono aplicado. Ahorras ${money(sim.value?.interest_saved)} en intereses`);
    prepay.amount = null;
    catalogs.refresh();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    prepaying.value = false;
  }
}

async function remove() {
  if (!(await ui.ask('¿Eliminar este préstamo?', 'Se borra la tabla de pagos y el depósito inicial (si lo registraste).'))) return;
  try {
    await api.delete(`/loans/${loan.value.id}`);
    toast('Préstamo eliminado');
    catalogs.refresh();
    router.push('/prestamos');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function load() {
  try {
    loan.value = (await api.get(`/loans/${route.params.id}`)).data;
    prepay.account_id ??= defaultAccount();
    document.title = `${loan.value.name} · Mis Finanzas`;
  } catch (e) {
    toast(errorMessage(e), 'error');
    router.push('/prestamos');
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>

<style scoped>
.bg-success-lighten { background: rgba(var(--v-theme-success), 0.08); }
</style>
