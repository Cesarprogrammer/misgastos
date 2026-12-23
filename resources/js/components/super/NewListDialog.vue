<template>
  <v-dialog v-model="open" max-width="480" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        Nueva lista de compra
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-text-field v-model="form.name" label="Nombre" :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" />
          <v-text-field v-model="form.date" type="date" label="Fecha" :error-messages="errors.date" />
          <v-switch v-model="form.include_basics" color="primary" inset density="compact" hide-details
            :label="`Agregar mis básicos (${basics} producto${basics === 1 ? '' : 's'})`" :disabled="!basics" />
          <v-select v-model="form.copy_from_id" :items="copyOptions" label="Copiar los productos de otra compra" clearable class="mt-3"
            hint="Útil si cada quincena compras casi lo mismo" persistent-hint />
          <v-alert v-if="!basics && !copyOptions.length" type="info" variant="tonal" density="compact" class="mt-4">
            Puedes empezar con la lista vacía e ir agregando productos; los que escribas se suman a tu catálogo al cerrar la compra.
          </v-alert>
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" @click="open = false">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" @click="save">Crear lista</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { date, today } from '@/utils/format';

const open = defineModel({ type: Boolean });
const props = defineProps({
  suggestedName: { type: String, default: '' },
  basics: { type: Number, default: 0 },
  lists: { type: Array, default: () => [] },
});
const emit = defineEmits(['created']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});

const copyOptions = computed(() => props.lists.filter((l) => l.totals.items > 0).slice(0, 12)
  .map((l) => ({ value: l.id, title: `${l.name} · ${date(l.date)} (${l.totals.items} productos)` })));

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  form.value = { name: props.suggestedName, date: today(), include_basics: props.basics > 0, copy_from_id: null };
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const { data } = await api.post('/shopping-lists', form.value);
    open.value = false;
    emit('created', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
