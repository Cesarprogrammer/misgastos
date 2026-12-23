<template>
  <v-card>
    <div class="d-flex align-center px-4 pt-4 pb-2">
      <v-icon icon="mdi-cart-outline" class="mr-2" />
      <span class="font-weight-medium">Mi lista</span>
      <span class="text-caption text-medium-emphasis ml-2">{{ list.items.length }} producto(s)</span>
      <v-spacer />
      <span class="text-h6 money">{{ money(list.totals.estimated) }}</span>
    </div>
    <div v-if="healthy !== null" class="px-4 pb-2">
      <div class="d-flex text-caption text-medium-emphasis mb-1">
        <span>Saludable</span><v-spacer /><span>{{ healthy }}% de lo que llevas</span>
      </div>
      <v-progress-linear :model-value="healthy" :color="healthy >= 60 ? 'success' : healthy >= 40 ? 'warning' : 'error'" height="6" rounded />
    </div>
    <v-divider />
    <div class="summary-scroll">
      <div v-if="!list.items.length" class="pa-6 text-center text-medium-emphasis text-body-2">
        Toca <v-icon icon="mdi-plus" size="14" /> en los productos para agregarlos.
      </div>
      <template v-for="g in groups" :key="g.area">
        <div class="d-flex align-center px-4 pt-3 pb-1 text-caption font-weight-medium text-medium-emphasis">
          <v-icon :icon="g.icon" :color="g.color" size="14" class="mr-2" />{{ g.title.toUpperCase() }}
          <v-spacer /><span class="money">{{ money(g.total) }}</span>
        </div>
        <v-list density="compact" class="py-0">
          <v-list-item v-for="i in g.items" :key="i.id" class="py-1" @click="emit('open', i)">
            <v-list-item-title class="text-wrap text-body-2">
              <v-icon v-if="HEALTH[i.health]" :icon="HEALTH[i.health].icon" :color="HEALTH[i.health].color" size="12" class="mr-1" />{{ i.name }}
            </v-list-item-title>
            <v-list-item-subtitle class="text-wrap">
              {{ qtyText(i.qty, i.unit) }}
              · <span :class="i.brand ? '' : 'text-primary'">{{ i.brand || 'elegir marca' }}</span>
            </v-list-item-subtitle>
            <template #append>
              <span class="money text-body-2 mr-1">{{ i.estimated_price !== null ? money(i.qty * i.estimated_price) : '—' }}</span>
              <v-btn icon="mdi-close" size="x-small" variant="text" @click.stop="emit('remove', i)" />
            </template>
          </v-list-item>
        </v-list>
      </template>
    </div>
    <v-divider />
    <div class="pa-3">
      <v-btn block color="primary" variant="flat" prepend-icon="mdi-cart-check" :disabled="!list.items.length" @click="emit('go')">Listo, ir a comprar</v-btn>
      <v-btn block color="success" variant="tonal" prepend-icon="mdi-share-variant" class="mt-2" :disabled="!list.items.length" @click="emit('share')">
        Compartir o imprimir lista
      </v-btn>
    </div>
  </v-card>
</template>

<script setup>
import { computed } from 'vue';
import { money } from '@/utils/format';
import { AREAS, HEALTH, qtyText } from '@/utils/super';

/** Resumen de la lista mientras eliges productos: lo que llevas, cuánto va y qué tan saludable es. */
const props = defineProps({ list: { type: Object, required: true } });
const emit = defineEmits(['open', 'remove', 'go', 'share']);

const subtotal = (i) => i.qty * (i.estimated_price ?? 0);
const groups = computed(() => Object.entries(AREAS)
  .map(([area, a]) => {
    const items = props.list.items.filter((i) => (i.area || 'otros') === area);
    return { area, ...a, items, total: items.reduce((s, i) => s + subtotal(i), 0) };
  })
  .filter((g) => g.items.length));

/** % del gasto de alimentos que va a opciones "recomendado" (limpieza e higiene no cuentan). */
const healthy = computed(() => {
  const food = props.list.items.filter((i) => i.health);
  const total = food.reduce((s, i) => s + subtotal(i), 0);
  if (!total) return null;
  return Math.round((food.filter((i) => i.health === 'recomendado').reduce((s, i) => s + subtotal(i), 0) / total) * 100);
});
</script>

<style scoped>
.summary-scroll {
  max-height: calc(100vh - 330px);
  min-height: 160px;
  overflow-y: auto;
}
</style>
