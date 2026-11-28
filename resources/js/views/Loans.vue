<template>
  <div>
    <div class="page-header">
      <h1>Préstamos</h1>
      <v-btn-toggle v-model="filter" density="compact" variant="outlined" divided color="primary">
        <v-btn value="active">Activos</v-btn><v-btn value="done">Liquidados</v-btn><v-btn value="all">Todos</v-btn>
      </v-btn-toggle>
      <v-btn variant="tonal" prepend-icon="mdi-scale-balance" to="/herramientas?tab=loans">Comparar ofertas</v-btn>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="dialog = true">Nuevo préstamo</v-btn>
    </div>

    <v-row class="mb-2">
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Deuda pendiente</div><div class="text-h6 money text-expense">{{ money(totals.debt) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Pagas al mes (aprox.)</div><div class="text-h6 money">{{ money(totals.monthly) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Intereses por pagar</div><div class="text-h6 money">{{ money(totals.interest) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Libre de préstamos</div><div class="text-h6">{{ totals.free }}</div></v-card></v-col>
    </v-row>

    <v-row>
      <v-col v-for="l in filtered" :key="l.id" cols="12" md="6" xl="4">
        <v-card class="pa-4 h-100" :to="`/prestamos/${l.id}`">
          <div class="d-flex align-start">
            <v-avatar :color="l.color" variant="tonal" size="40" class="mr-3"><v-icon :icon="lenderIcon(l)" size="20" /></v-avatar>
            <div class="flex-grow-1">
              <div class="font-weight-medium">{{ l.name }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ l.lender || lenderLabel(l) }} · {{ l.summary.total_count }} pagos {{ freqLabel(l).toLowerCase() }}es
                <v-chip :color="l.annual_rate > 0 ? 'warning' : 'success'" variant="tonal" size="x-small" class="ml-1">
                  {{ l.annual_rate > 0 ? `${l.annual_rate}% anual` : 'Sin intereses' }}
                </v-chip>
              </div>
            </div>
            <v-chip v-if="l.summary.overdue_count" color="error" size="small" variant="flat">Atrasado</v-chip>
            <v-chip v-else-if="l.summary.status === 'liquidado'" color="success" size="small" variant="tonal">Liquidado</v-chip>
          </div>

          <v-row dense class="mt-2">
            <v-col cols="4"><div class="stat-label">Pago</div><div class="font-weight-medium money">{{ money(l.payment) }}</div></v-col>
            <v-col cols="4"><div class="stat-label">Pagados</div><div class="font-weight-medium">{{ l.summary.paid_count }} / {{ l.summary.total_count }}</div></v-col>
            <v-col cols="4"><div class="stat-label">Debes</div><div class="font-weight-medium money">{{ money(l.summary.remaining_principal) }}</div></v-col>
          </v-row>
          <v-progress-linear :model-value="l.summary.progress" :color="l.summary.status === 'liquidado' ? 'success' : l.color" height="8" rounded class="my-2" />
          <div class="d-flex text-caption text-medium-emphasis">
            <span v-if="l.summary.next_payment" :class="{ 'text-error font-weight-medium': l.summary.next_payment.days < 0 }">
              Próximo: {{ date(l.summary.next_payment.due_date) }} · {{ money(l.summary.next_payment.amount) }}
            </span>
            <span v-else class="text-success">✔ Pagado por completo</span>
            <v-spacer />
            <span>{{ l.summary.progress }}% del capital</span>
          </div>
        </v-card>
      </v-col>

      <v-col v-if="!filtered.length" cols="12">
        <v-card class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-hand-coin" size="48" class="mb-2" /><br>
          {{ loans.length ? 'No hay préstamos en esta vista.' : 'No tienes préstamos registrados. ¡Bien!' }}
        </v-card>
      </v-col>
    </v-row>

    <v-card class="pa-5 mt-5">
      <div class="stat-label mb-3">Antes de pedir un préstamo</div>
      <v-row dense>
        <v-col v-for="t in advice" :key="t.title" cols="12" sm="6" lg="3">
          <div class="d-flex">
            <v-icon :icon="t.icon" color="primary" class="mr-2 mt-1" />
            <div><div class="font-weight-medium">{{ t.title }}</div><div class="text-body-2 text-medium-emphasis">{{ t.text }}</div></div>
          </div>
        </v-col>
      </v-row>
    </v-card>

    <LoanDialog v-model="dialog" @saved="(l) => router.push(`/prestamos/${l.id}`)" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import LoanDialog from '@/components/LoanDialog.vue';
import { LENDER_TYPES, LOAN_FREQUENCIES, date, money } from '@/utils/format';

const router = useRouter();
const ui = useUiStore();
const loans = ref([]);
const filter = ref('active');
const dialog = ref(false);

const active = computed(() => loans.value.filter((l) => l.summary.status === 'activo'));
const filtered = computed(() => (filter.value === 'all' ? loans.value
  : loans.value.filter((l) => (filter.value === 'active') === (l.summary.status === 'activo'))));

const totals = computed(() => {
  const a = active.value;
  const last = a.map((l) => l.summary.end_date).sort().at(-1);
  return {
    debt: a.reduce((s, l) => s + l.summary.remaining_principal, 0),
    monthly: a.reduce((s, l) => s + l.summary.monthly_equivalent, 0),
    interest: a.reduce((s, l) => s + l.summary.interest_pending, 0),
    free: last ? date(last, { month: 'short', year: 'numeric' }) : '¡Ya!',
  };
});

const lenderIcon = (l) => LENDER_TYPES.find((t) => t.value === l.lender_type)?.icon || 'mdi-hand-coin';
const lenderLabel = (l) => LENDER_TYPES.find((t) => t.value === l.lender_type)?.title;
const freqLabel = (l) => LOAN_FREQUENCIES.find((f) => f.value === l.frequency)?.title || '';

const advice = [
  { icon: 'mdi-scale-balance', title: 'Compara el CAT', text: 'No solo la tasa: el Costo Anual Total incluye comisiones y seguros. Compara al menos 3 opciones con el comparador.' },
  { icon: 'mdi-percent-circle', title: 'Cuida tu capacidad de pago', text: 'La suma de tus deudas no debería pasar del 30–36% de tu ingreso mensual.' },
  { icon: 'mdi-cash-fast', title: 'Abona a capital', text: 'Cada abono extra reduce los intereses futuros. Usa el simulador dentro de cada préstamo.' },
  { icon: 'mdi-alert-decagram', title: 'Evita préstamos “rápidos”', text: 'Las apps de préstamo inmediato suelen superar 100% de CAT. Revisa que estén registradas ante CONDUSEF.' },
];

async function load() {
  try {
    loans.value = (await api.get('/loans')).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>
