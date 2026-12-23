<template>
  <div>
    <v-switch v-model="model.expense" color="primary" density="compact" hide-details inset
      label="Registrar también como gasto en Movimientos" />
    <v-expand-transition>
      <v-row v-if="model.expense" dense class="mt-1">
        <v-col cols="12" sm="6">
          <v-select v-model="model.method" :items="methods" label="¿Con qué pagaste?" :error-messages="errors.account_id || errors.credit_card_id"
            :rules="[(v) => !model.expense || !!v || 'Elige cuenta o tarjeta']" />
        </v-col>
        <v-col cols="12" sm="6">
          <v-autocomplete v-model="model.category_id" :items="catalogs.expenseCategories" item-title="name" item-value="id" label="Categoría"
            :error-messages="errors.category_id">
            <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" :base-color="item.raw.color" /></template>
          </v-autocomplete>
        </v-col>
      </v-row>
    </v-expand-transition>
  </div>
</template>

<script setup>
import { computed, onMounted, watch } from 'vue';
import { useCatalogStore } from '@/stores/catalogs';

/** v-model: { expense, method: 'a<id>' | 'c<id>', category_id } */
const model = defineModel({ type: Object, required: true });
const props = defineProps({
  defaultCategory: { type: String, default: 'Transporte / Gasolina' },
  errors: { type: Object, default: () => ({}) },
});

const catalogs = useCatalogStore();
const methods = computed(() => [
  ...catalogs.activeAccounts.map((a) => ({ value: `a${a.id}`, title: a.name })),
  ...catalogs.activeCards.map((c) => ({ value: `c${c.id}`, title: `💳 ${c.name}${c.last_four ? ` •••• ${c.last_four}` : ''}` })),
]);

function fillDefaults() {
  if (!model.value.expense) return;
  if (!model.value.method) model.value.method = methods.value[0]?.value ?? null;
  if (!model.value.category_id) {
    model.value.category_id = catalogs.expenseCategories.find((c) => c.name === props.defaultCategory)?.id ?? null;
  }
}

watch(() => model.value.expense, fillDefaults);
watch(() => props.defaultCategory, (name, old) => {
  // Si la categoría seguía en el valor sugerido anterior, se cambia a la nueva sugerencia (ej. seguro → "Seguros").
  const prev = catalogs.expenseCategories.find((c) => c.name === old)?.id;
  if (model.value.category_id === prev) {
    model.value.category_id = catalogs.expenseCategories.find((c) => c.name === name)?.id ?? model.value.category_id;
  }
});
onMounted(async () => {
  await catalogs.load();
  fillDefaults();
});
</script>
