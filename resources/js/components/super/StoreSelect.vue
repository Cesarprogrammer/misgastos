<template>
  <v-autocomplete v-model="model" v-model:search="search" :items="items" item-title="name" item-value="id" label="Tienda" clearable
    :loading="creating" v-bind="$attrs" no-filter-on-select>
    <template #item="{ props, item }">
      <v-list-item v-bind="props">
        <template #prepend><v-icon icon="mdi-storefront-outline" :color="item.raw.color" /></template>
      </v-list-item>
    </template>
    <template #no-data>
      <v-list-item v-if="search?.trim()" prepend-icon="mdi-plus" :title="`Agregar «${search.trim()}»`" @click="create(search.trim())" />
      <v-list-item v-else title="Escribe el nombre de la tienda" />
    </template>
    <template v-if="search?.trim() && !exact" #append-item>
      <v-divider />
      <v-list-item prepend-icon="mdi-plus" :title="`Agregar «${search.trim()}»`" @click="create(search.trim())" />
    </template>
  </v-autocomplete>
</template>

<script setup>
import { computed, ref } from 'vue';
import api, { errorMessage, toast } from '@/api';

defineOptions({ inheritAttrs: false });

/** Selector de tienda: si no existe, se da de alta escribiendo su nombre. v-model = id de la tienda. */
const model = defineModel({ type: Number, default: null });
const props = defineProps({ stores: { type: Array, default: () => [] } });
const emit = defineEmits(['created']);

const search = ref('');
const creating = ref(false);
const items = computed(() => props.stores.filter((s) => s.is_active || s.id === model.value));
const exact = computed(() => props.stores.some((s) => s.name.toLowerCase() === search.value?.trim().toLowerCase()));

async function create(name) {
  creating.value = true;
  try {
    const { data } = await api.post('/stores', { name });
    emit('created', data);
    model.value = data.id;
    search.value = '';
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    creating.value = false;
  }
}
</script>
