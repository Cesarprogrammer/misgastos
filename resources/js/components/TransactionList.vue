<template>
  <v-list lines="two" class="py-0" bg-color="transparent">
    <template v-for="(t, i) in items" :key="t.id">
      <v-divider v-if="i > 0" />
      <v-list-item class="px-0 clickable" @click="ui.openTransaction(t)">
        <template #prepend>
          <v-avatar :color="t.category?.color || TYPE_INFO[t.type].color" variant="tonal" size="40" class="mr-1">
            <v-icon :icon="t.category?.icon || TYPE_INFO[t.type].icon" size="20" />
          </v-avatar>
        </template>
        <v-list-item-title class="font-weight-medium">{{ t.description || t.category?.name || TYPE_INFO[t.type].label }}</v-list-item-title>
        <v-list-item-subtitle>
          {{ shortDate(t.date) }} · {{ subtitle(t) }}
        </v-list-item-subtitle>
        <template #append>
          <span class="money font-weight-medium" :class="amountClass(t)">{{ TYPE_INFO[t.type].sign }}{{ money(t.amount) }}</span>
        </template>
      </v-list-item>
    </template>
    <div v-if="!items.length" class="text-center text-medium-emphasis py-6">
      <v-icon icon="mdi-receipt-text-outline" size="40" class="mb-2" /><br>Aún no hay movimientos
    </div>
  </v-list>
</template>

<script setup>
import { useUiStore } from '@/stores/ui';
import { TYPE_INFO, money, shortDate } from '@/utils/format';

defineProps({ items: { type: Array, default: () => [] } });
const ui = useUiStore();

function subtitle(t) {
  if (t.type === 'transferencia') return `${t.account?.name} → ${t.to_account?.name}`;
  if (t.type === 'pago_tarjeta') return `${t.account?.name} → ${t.credit_card?.name}`;
  if (t.type === 'prestamo') return `Préstamo → ${t.account?.name}`;
  const via = t.credit_card ? `💳 ${t.credit_card.name}` : t.account?.name;
  return [t.category?.name, via].filter(Boolean).join(' · ');
}

function amountClass(t) {
  return ['ingreso', 'prestamo'].includes(t.type) ? 'text-income' : t.type === 'gasto' ? 'text-expense' : 'text-medium-emphasis';
}
</script>
