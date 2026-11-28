<template>
  <div>
    <div v-if="!card" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>
    <template v-else>
      <div class="page-header">
        <v-btn icon="mdi-arrow-left" variant="text" to="/tarjetas" />
        <h1>{{ card.name }} <span v-if="card.last_four" class="text-medium-emphasis text-h6">•••• {{ card.last_four }}</span></h1>
        <v-btn variant="outlined" prepend-icon="mdi-pencil" @click="cardDialog = true">Editar</v-btn>
        <v-btn color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
      </div>

      <v-row>
        <v-col v-for="k in kpis" :key="k.label" cols="6" md="3">
          <v-card class="pa-4 h-100">
            <div class="stat-label">{{ k.label }}</div>
            <div class="text-h6 money" :class="k.cls">{{ k.value }}</div>
            <div class="text-caption text-medium-emphasis">{{ k.hint }}</div>
          </v-card>
        </v-col>
      </v-row>

      <v-row>
        <v-col cols="12" md="5">
          <v-card class="pa-5">
            <div class="stat-label mb-3">Estado de cuenta estimado</div>
            <v-table density="compact">
              <tbody>
                <tr><td>Corte del estado de cuenta</td><td class="text-end">{{ date(s.statement_cut) }}</td></tr>
                <tr><td>Fecha límite de pago</td><td class="text-end font-weight-medium">{{ date(s.next_payment) }}</td></tr>
                <tr><td>Mensualidades que vencen</td><td class="text-end money">{{ money(s.installments_due_next_payment) }}</td></tr>
                <tr><td class="font-weight-bold">Pago para no generar intereses</td><td class="text-end money font-weight-bold">{{ money(s.no_interest_payment) }}</td></tr>
                <tr><td>Compras después del corte</td><td class="text-end money">{{ money(s.period_charges) }}</td></tr>
                <tr><td>Mensualidades pendientes (futuras)</td><td class="text-end money">{{ money(s.installments_pending - s.installments_due_next_payment) }}</td></tr>
                <tr><td>Próximo corte</td><td class="text-end">{{ date(s.next_cut) }}</td></tr>
              </tbody>
            </v-table>
            <v-alert v-if="s.monthly_interest_estimate > 0" type="warning" variant="tonal" density="compact" class="mt-3">
              Si solo haces el pago mínimo, tu saldo revolvente ({{ money(s.revolving_balance) }}) genera aprox.
              <strong>{{ money(s.monthly_interest_estimate) }}</strong> de intereses + IVA al mes.
            </v-alert>
            <div class="d-flex mt-4" style="gap: 8px">
              <v-btn color="primary" variant="flat" prepend-icon="mdi-cash-check" @click="ui.openTransaction(null, { type: 'pago_tarjeta', credit_card_id: card.id, amount: s.no_interest_payment || null })">Registrar pago</v-btn>
              <v-btn variant="outlined" prepend-icon="mdi-cart" @click="ui.openTransaction(null, { type: 'gasto', credit_card_id: card.id })">Registrar compra</v-btn>
            </div>
          </v-card>
        </v-col>

        <v-col cols="12" md="7">
          <v-card class="pa-5">
            <div class="d-flex align-center mb-2">
              <span class="stat-label">Movimientos recientes</span><v-spacer />
            </div>
            <TransactionList :items="card.recent_transactions" />
          </v-card>
        </v-col>
      </v-row>

      <div class="d-flex align-center mt-6 mb-3">
        <h2 class="text-h6">Compras a meses</h2><v-spacer />
        <v-btn color="primary" variant="tonal" prepend-icon="mdi-plus" @click="planDialog = true">Nueva compra a meses</v-btn>
      </div>
      <v-row>
        <v-col v-for="p in card.plans" :key="p.id" cols="12" md="6" xl="4"><PlanCard :plan="p" @changed="load" /></v-col>
        <v-col v-if="!card.plans.length" cols="12"><v-card class="pa-6 text-center text-medium-emphasis">Sin compras a meses en esta tarjeta.</v-card></v-col>
      </v-row>

      <CardDialog v-model="cardDialog" :card="card" @saved="load" />
      <InstallmentPlanDialog v-model="planDialog" :card-id="card.id" @saved="load" />
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import CardDialog from '@/components/CardDialog.vue';
import InstallmentPlanDialog from '@/components/InstallmentPlanDialog.vue';
import PlanCard from '@/components/PlanCard.vue';
import TransactionList from '@/components/TransactionList.vue';
import { date, money } from '@/utils/format';

const route = useRoute();
const router = useRouter();
const ui = useUiStore();
const catalogs = useCatalogStore();
const card = ref(null);
const cardDialog = ref(false);
const planDialog = ref(false);

const s = computed(() => card.value.summary);
const kpis = computed(() => [
  { label: 'Deuda total', value: money(s.value.debt), hint: `${s.value.utilization}% de ${money(card.value.credit_limit)}`, cls: 'text-expense' },
  { label: 'Disponible', value: money(s.value.available), hint: 'Crédito que aún puedes usar' },
  { label: 'Pago sin intereses', value: money(s.value.no_interest_payment), hint: `Antes del ${date(s.value.next_payment)}` },
  { label: 'Mensualidades activas', value: money(s.value.monthly_installments), hint: `${s.value.active_plans} compras a meses` },
]);

async function load() {
  try {
    card.value = (await api.get(`/credit-cards/${route.params.id}`)).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
    router.push('/tarjetas');
  }
}

async function remove() {
  if (!(await ui.ask(`¿Eliminar la tarjeta ${card.value.name}?`, 'Se eliminarán también sus compras a meses. Si tiene movimientos, mejor desactívala.'))) return;
  try {
    await api.delete(`/credit-cards/${card.value.id}`);
    await catalogs.refresh();
    toast('Tarjeta eliminada');
    router.push('/tarjetas');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>
