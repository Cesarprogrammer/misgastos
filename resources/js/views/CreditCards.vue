<template>
  <div>
    <div class="page-header">
      <h1>Tarjetas de crédito</h1>
      <v-btn variant="outlined" prepend-icon="mdi-calendar-clock" :disabled="!catalogs.activeCards.length" @click="planDialog = true">Compra a meses</v-btn>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCard()">Nueva tarjeta</v-btn>
    </div>

    <v-row v-if="catalogs.cards.length" class="mb-2">
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Deuda total</div><div class="text-h6 money text-expense">{{ money(totals.debt) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Crédito disponible</div><div class="text-h6 money">{{ money(totals.available) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Uso de crédito</div>
        <div class="text-h6" :class="totals.util > 30 ? 'text-warning' : 'text-success'">{{ totals.util.toFixed(1) }}%</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Mensualidades MSI</div><div class="text-h6 money">{{ money(totals.monthly) }}</div></v-card></v-col>
    </v-row>

    <v-row>
      <v-col v-for="c in catalogs.cards" :key="c.id" cols="12" md="6" xl="4">
        <v-card class="h-100" :class="{ 'opacity-60': !c.is_active }">
          <!-- Plástico -->
          <div class="pa-5 text-white clickable" :style="{ background: `linear-gradient(135deg, ${c.color}, ${shade(c.color)})` }" @click="$router.push(`/tarjetas/${c.id}`)">
            <div class="d-flex align-center">
              <div>
                <div class="text-caption" style="opacity: .8">{{ c.bank || 'Tarjeta de crédito' }}</div>
                <div class="text-h6 font-weight-bold">{{ c.name }}</div>
              </div>
              <v-spacer /><v-icon icon="mdi-integrated-circuit-chip" size="34" style="opacity: .8" />
            </div>
            <div class="mt-5 text-body-1" style="letter-spacing: 3px">•••• •••• •••• {{ c.last_four || '••••' }}</div>
            <div class="d-flex mt-4 text-caption" style="opacity: .9">
              <span>Corte: día {{ c.cut_day }}</span><v-spacer /><span>Pago: día {{ c.payment_day }}</span><v-spacer /><span>{{ c.annual_rate }}% anual</span>
            </div>
          </div>

          <div class="pa-5">
            <div class="d-flex mb-1 text-body-2"><span>Deuda</span><v-spacer /><span class="money font-weight-bold">{{ money(c.summary.debt) }}</span></div>
            <v-progress-linear :model-value="c.summary.utilization" :color="utilColor(c.summary.utilization)" height="8" rounded />
            <div class="d-flex text-caption text-medium-emphasis mt-1">
              <span>{{ c.summary.utilization }}% de {{ money(c.credit_limit) }}</span><v-spacer /><span>Disponible {{ money(c.summary.available) }}</span>
            </div>

            <v-row dense class="mt-3">
              <v-col cols="6">
                <div class="stat-label">Pago sin intereses</div>
                <div class="font-weight-medium money">{{ money(c.summary.no_interest_payment) }}</div>
              </v-col>
              <v-col cols="6">
                <div class="stat-label">Fecha límite</div>
                <div class="font-weight-medium" :class="c.summary.days_to_payment <= 5 && c.summary.no_interest_payment > 0 ? 'text-error' : ''">
                  {{ date(c.summary.next_payment) }} <span class="text-caption">({{ c.summary.days_to_payment }} días)</span>
                </div>
              </v-col>
              <v-col cols="6">
                <div class="stat-label">Próximo corte</div>
                <div class="font-weight-medium">{{ date(c.summary.next_cut) }}</div>
              </v-col>
              <v-col cols="6">
                <div class="stat-label">Compras a meses</div>
                <div class="font-weight-medium">{{ c.summary.active_plans }} activas · {{ money(c.summary.monthly_installments) }}/mes</div>
              </v-col>
            </v-row>
            <v-alert type="info" variant="tonal" density="compact" class="mt-3 text-caption" icon="mdi-lightbulb-on-outline">
              Mejor día para comprar: <strong>{{ date(c.summary.best_purchase_day) }}</strong> (justo después del corte, tendrás más días para pagar).
            </v-alert>
          </div>
          <v-divider />
          <v-card-actions>
            <v-btn size="small" variant="text" color="primary" :to="`/tarjetas/${c.id}`">Detalle</v-btn>
            <v-btn size="small" variant="text" prepend-icon="mdi-cart" @click="ui.openTransaction(null, { type: 'gasto', credit_card_id: c.id })">Compra</v-btn>
            <v-btn size="small" variant="text" prepend-icon="mdi-cash-check" @click="ui.openTransaction(null, { type: 'pago_tarjeta', credit_card_id: c.id, amount: c.summary.no_interest_payment || null })">Pagar</v-btn>
            <v-spacer />
            <v-btn icon="mdi-pencil" size="small" variant="text" @click="openCard(c)" />
          </v-card-actions>
        </v-card>
      </v-col>
    </v-row>

    <v-card v-if="!catalogs.cards.length" class="pa-10 text-center">
      <v-icon icon="mdi-credit-card-plus-outline" size="56" color="primary" class="mb-3" />
      <div class="text-h6 mb-2">Registra tus tarjetas de crédito</div>
      <p class="text-medium-emphasis mb-4">Lleva el control de tus fechas de corte y pago, compras a meses y cuánto debes en cada una.</p>
      <v-btn color="primary" variant="flat" @click="openCard()">Agregar tarjeta</v-btn>
    </v-card>

    <CardDialog v-model="cardDialog" :card="editing" />
    <InstallmentPlanDialog v-model="planDialog" />
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import CardDialog from '@/components/CardDialog.vue';
import InstallmentPlanDialog from '@/components/InstallmentPlanDialog.vue';
import { date, money } from '@/utils/format';

const catalogs = useCatalogStore();
const ui = useUiStore();
const cardDialog = ref(false);
const planDialog = ref(false);
const editing = ref(null);

const totals = computed(() => {
  const active = catalogs.activeCards;
  const debt = active.reduce((s, c) => s + c.summary.debt, 0);
  const limit = active.reduce((s, c) => s + c.credit_limit, 0);
  return {
    debt,
    available: active.reduce((s, c) => s + c.summary.available, 0),
    util: limit ? (debt / limit) * 100 : 0,
    monthly: active.reduce((s, c) => s + c.summary.monthly_installments, 0),
  };
});

const utilColor = (u) => (u > 70 ? 'error' : u > 30 ? 'warning' : 'success');

function openCard(c = null) {
  editing.value = c;
  cardDialog.value = true;
}

/** Oscurece un color hex para el degradado de la tarjeta. */
function shade(hex, f = -0.35) {
  const n = parseInt(hex.slice(1), 16);
  const ch = (s) => Math.max(0, Math.min(255, Math.round(((n >> s) & 255) * (1 + f))));
  return `rgb(${ch(16)}, ${ch(8)}, ${ch(0)})`;
}

watch(() => ui.version, () => catalogs.refresh());
</script>
