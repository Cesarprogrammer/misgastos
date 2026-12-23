<template>
  <v-card class="pa-4">
    <div class="d-flex align-start">
      <v-avatar :color="plan.category?.color || 'primary'" variant="tonal" size="40" class="mr-3">
        <v-icon :icon="plan.category?.icon || 'mdi-shopping'" size="20" />
      </v-avatar>
      <div class="flex-grow-1">
        <div class="font-weight-medium">{{ plan.description }}</div>
        <div class="text-caption text-medium-emphasis">
          <span v-if="showCard && plan.credit_card">💳 {{ plan.credit_card.name }} · </span>
          {{ date(plan.purchase_date) }} · {{ plan.months }} meses
          <v-chip :color="plan.annual_rate > 0 ? 'warning' : 'success'" variant="tonal" size="x-small" class="ml-1">
            {{ plan.annual_rate > 0 ? `${plan.annual_rate}% anual` : 'Sin intereses' }}
          </v-chip>
        </div>
      </div>
      <v-menu>
        <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" size="small" /></template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-check-all" title="Liquidar (marcar todo pagado)" :disabled="!pending.length" @click="payOff" />
          <v-list-item prepend-icon="mdi-delete" title="Eliminar compra" base-color="error" @click="remove" />
        </v-list>
      </v-menu>
    </div>

    <v-row dense class="mt-2">
      <v-col cols="4"><div class="stat-label">Mensualidad</div><div class="font-weight-medium money">{{ money(plan.monthly_payment) }}</div></v-col>
      <v-col cols="4"><div class="stat-label">Pagado</div><div class="font-weight-medium">{{ paid.length }} / {{ plan.months }}</div></v-col>
      <v-col cols="4"><div class="stat-label">Resta</div><div class="font-weight-medium money">{{ money(remaining) }}</div></v-col>
    </v-row>
    <v-progress-linear :model-value="paid.length / plan.months * 100" :color="pending.length ? 'primary' : 'success'" height="8" rounded class="my-2" />
    <div class="d-flex text-caption text-medium-emphasis">
      <span v-if="pending.length">Próxima: {{ date(pending[0].due_date) }}</span><span v-else class="text-success">✔ Liquidada</span>
      <v-spacer />
      <span v-if="plan.total_with_interest > plan.total_amount">Intereses: {{ money(plan.total_with_interest - plan.total_amount) }}</span>
    </div>

    <v-expansion-panels class="mt-2" variant="accordion" flat>
      <v-expansion-panel>
        <v-expansion-panel-title class="px-0 text-body-2">Mensualidades</v-expansion-panel-title>
        <v-expansion-panel-text>
          <v-table density="compact">
            <thead><tr><th>#</th><th>Vence</th><th class="text-end">Monto</th><th class="text-center">Pagada</th></tr></thead>
            <tbody>
              <tr v-for="i in plan.installments" :key="i.id">
                <td>{{ i.number }}</td><td>{{ date(i.due_date) }}</td><td class="text-end money">{{ money(i.amount) }}</td>
                <td class="text-center">
                  <v-checkbox-btn :model-value="!!i.paid_at" density="compact" color="success" class="d-inline-flex"
                    :disabled="daysUntil(i.due_date) < 0" @update:model-value="toggle(i)" />
                </td>
              </tr>
            </tbody>
          </v-table>
          <div class="text-caption text-medium-emphasis mt-2">Las mensualidades se marcan solas al pasar su fecha de pago y cuentan como gasto de ese mes. Márcala antes solo si la adelantaste. El dinero sale de tu cuenta cuando registras el pago a la tarjeta en Movimientos → "Pago a tarjeta".</div>
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>
  </v-card>
</template>

<script setup>
import { computed } from 'vue';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { date, daysUntil, money } from '@/utils/format';

const props = defineProps({ plan: { type: Object, required: true }, showCard: Boolean });
const emit = defineEmits(['changed']);
const ui = useUiStore();
const catalogs = useCatalogStore();

const paid = computed(() => props.plan.installments.filter((i) => i.paid_at));
const pending = computed(() => props.plan.installments.filter((i) => !i.paid_at));
const remaining = computed(() => pending.value.reduce((s, i) => s + i.amount, 0));

async function toggle(i) {
  try {
    const { data } = await api.patch(`/installments/${i.id}/toggle`);
    i.paid_at = data.paid_at;
    catalogs.refresh();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function payOff() {
  if (!(await ui.ask('¿Marcar todas las mensualidades como pagadas?', 'Recuerda registrar el pago a la tarjeta por el monto liquidado.', 'primary'))) return;
  await api.post(`/installment-plans/${props.plan.id}/pay-off`);
  await catalogs.refresh();
  emit('changed');
}

async function remove() {
  if (!(await ui.ask(`¿Eliminar "${props.plan.description}"?`, 'Se eliminarán todas sus mensualidades y dejará de contar en la deuda de la tarjeta.'))) return;
  await api.delete(`/installment-plans/${props.plan.id}`);
  await catalogs.refresh();
  toast('Compra eliminada');
  emit('changed');
}
</script>
