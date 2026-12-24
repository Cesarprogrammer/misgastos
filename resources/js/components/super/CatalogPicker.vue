<template>
  <v-card>
    <div class="pa-3 pb-0">
      <div class="d-flex flex-wrap align-center ga-2">
        <v-text-field v-model="search" prepend-inner-icon="mdi-magnify" placeholder="Buscar producto o marca (ej. Ariel)" density="compact" hide-details clearable style="min-width: 200px" />
        <v-switch v-model="healthyFirst" color="success" density="compact" hide-details inset label="Lo saludable primero" />
      </div>
      <v-chip-group v-model="area" selected-class="text-primary" class="mt-1">
        <v-chip value="todas" size="small" filter>Todas</v-chip>
        <v-chip v-for="a in areasWithProducts" :key="a.value" :value="a.value" size="small" filter :prepend-icon="a.icon">{{ a.title }}</v-chip>
      </v-chip-group>
    </div>
    <div class="px-4 pb-1 text-caption text-medium-emphasis">
      <v-icon icon="mdi-plus-circle-outline" size="14" /> agrega con tu marca y tamaño de siempre ·
      toca el nombre para elegir otra marca o tamaño
    </div>
    <div class="picker-scroll">
      <v-list v-if="customName" density="compact" class="py-0">
        <v-list-item class="py-2" base-color="primary" prepend-icon="mdi-plus-box-outline" @click="addCustom">
          <v-list-item-title>Agregar “{{ customName }}” a mi lista</v-list-item-title>
          <v-list-item-subtitle>{{ groups.length ? 'Si no es ninguno de abajo' : 'No está en tu catálogo' }}: se agrega como producto nuevo</v-list-item-subtitle>
        </v-list-item>
      </v-list>
      <template v-for="g in groups" :key="g.area">
        <div class="d-flex align-center px-4 pt-3 pb-1 text-caption font-weight-medium text-medium-emphasis">
          <v-icon :icon="g.icon" :color="g.color" size="16" class="mr-2" />{{ g.title.toUpperCase() }}
        </div>
        <v-list density="compact" class="py-0">
          <v-list-item v-for="p in g.items" :key="p.id" class="py-1" @click="emit('open', p, inList(p))">
            <template #prepend>
              <v-tooltip :text="HEALTH[p.health]?.label || 'Sin semáforo de salud'" location="top">
                <template #activator="{ props }">
                  <v-icon v-bind="props" :icon="HEALTH[p.health]?.icon || 'mdi-circle-small'" :color="HEALTH[p.health]?.color || 'grey'" size="18" class="mr-n2" />
                </template>
              </v-tooltip>
            </template>
            <v-list-item-title class="text-wrap">
              {{ p.name }} <span class="text-medium-emphasis text-caption">{{ presOf(p) }}</span>
              <v-icon v-if="p.is_basic" icon="mdi-star" color="amber" size="14" class="ml-1" />
            </v-list-item-title>
            <v-list-item-subtitle class="text-wrap">
              <span :class="brandOf(p) ? '' : 'text-primary'"><v-icon icon="mdi-tag-outline" size="12" /> {{ brandOf(p) || (brandHint(p) ? `Elige: ${brandHint(p)}` : 'Elegir marca y tamaño') }}</span>
              <span v-if="priceOf(p) !== null"> · {{ approxOf(p) ? '≈ ' : '' }}{{ money(priceOf(p)) }}{{ p.unit !== 'pza' ? `/${p.unit}` : '' }}</span>
            </v-list-item-subtitle>
            <template #append>
              <div v-if="inList(p)" class="d-flex align-center ga-1" @click.stop>
                <v-btn icon="mdi-minus" size="x-small" variant="tonal" @click="step(p, -1)" />
                <span class="text-body-2 text-center font-weight-medium" style="min-width: 44px">{{ qtyText(inList(p).qty, p.unit) }}</span>
                <v-btn icon="mdi-plus" size="x-small" variant="tonal" color="primary" @click="step(p, 1)" />
              </div>
              <v-btn v-else icon="mdi-plus" size="small" variant="tonal" color="primary" @click.stop="emit('add', p)" />
            </template>
          </v-list-item>
        </v-list>
      </template>
      <div v-if="!groups.length" class="pa-6 text-center text-medium-emphasis text-body-2">
        No hay productos en tu catálogo. Escribe arriba lo que necesitas para agregarlo.
      </div>
    </div>
  </v-card>
</template>

<script setup>
import { computed, ref } from 'vue';
import { money } from '@/utils/format';
import { AREAS, AREA_ITEMS, HEALTH, brandHint, estimatePrice, healthRank, normalize, qtyText, searchText } from '@/utils/super';

/** Catálogo para ir eligiendo: + agrega rápido (tu marca y tamaño de siempre); tocar el producto abre la ventana para elegir. */
const props = defineProps({
  products: { type: Array, default: () => [] },
  items: { type: Array, default: () => [] },
});
const emit = defineEmits(['add', 'qty', 'remove', 'open', 'custom']);

const search = ref('');
const area = ref('todas');
const healthyFirst = ref(true);

const active = computed(() => props.products.filter((p) => p.is_active));
const areasWithProducts = computed(() => AREA_ITEMS.filter((a) => active.value.some((p) => p.area === a.value)));
const inList = (p) => props.items.find((i) => i.product_id === p.id && !i.checked) || null;
const brandOf = (p) => (inList(p) ? inList(p).brand : p.brand);
const presOf = (p) => (inList(p) ? inList(p).presentation : p.presentation) || '';
/** Precio que se ve: el estimado del renglón si ya está en la lista; si no, el de su marca y tamaño preferidos. */
const priceOf = (p) => inList(p)?.estimated_price
  ?? estimatePrice(p.price.records, { presentation: p.presentation, brand: p.brand, storeId: p.price.last?.store_id ?? null });
const approxOf = (p) => !p.price.records?.some((r) => !r.approx);

const groups = computed(() => {
  const q = normalize(search.value);
  // Al buscar se busca en todos los pasillos.
  const list = active.value.filter((p) => (q || area.value === 'todas' || !area.value || p.area === area.value) && (!q || searchText(p).includes(q)));
  const sort = (a, b) => (healthyFirst.value ? healthRank(a.health) - healthRank(b.health) : 0)
    || Number(b.is_basic) - Number(a.is_basic) || a.name.localeCompare(b.name, 'es');
  return Object.entries(AREAS)
    .map(([key, a]) => ({ area: key, ...a, items: list.filter((p) => p.area === key).sort(sort) }))
    .filter((g) => g.items.length);
});

/** Lo que escribiste, si no es exactamente un producto del catálogo. */
const customName = computed(() => {
  const q = (search.value || '').trim();
  if (q.length < 2) return '';
  return active.value.some((p) => normalize(p.name) === normalize(q)) ? '' : q.charAt(0).toUpperCase() + q.slice(1);
});
function addCustom() {
  emit('custom', customName.value);
  search.value = '';
}

function step(p, dir) {
  const item = inList(p);
  const inc = p.unit === 'pza' ? 1 : 0.5;
  const qty = Math.round((item.qty + dir * inc) * 100) / 100;
  if (qty <= 0) emit('remove', item);
  else emit('qty', item, qty);
}
</script>

<style scoped>
.picker-scroll {
  max-height: calc(100vh - 290px);
  min-height: 300px;
  overflow-y: auto;
}
</style>
