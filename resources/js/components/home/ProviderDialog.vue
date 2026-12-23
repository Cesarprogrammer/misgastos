<template>
  <v-dialog v-model="open" max-width="480" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ provider ? 'Editar proveedor' : 'Nuevo proveedor' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-text-field v-model="form.name" label="Nombre" placeholder="Ej. Don Juan, Climas del Norte" :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" />
          <v-select v-model="form.trade" :items="TRADES" label="Oficio">
            <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template>
          </v-select>
          <v-text-field v-model="form.phone" label="Teléfono / WhatsApp" type="tel" />
          <div class="stat-label mb-1">Calificación</div>
          <v-rating v-model="form.rating" color="amber" density="comfortable" hover clearable class="mb-3" />
          <v-textarea v-model="form.notes" label="Notas" rows="2" auto-grow placeholder="Ej. Cobra $350 la visita, es puntual" />
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="provider" color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { TRADES } from '@/utils/home';

const open = defineModel({ type: Boolean });
const props = defineProps({ provider: { type: Object, default: null }, trade: { type: String, default: null } });
const emit = defineEmits(['saved', 'deleted']);
const { mobile } = useDisplay();
const ui = useUiStore();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  form.value = props.provider ? { ...props.provider } : { name: '', trade: props.trade || 'plomero', phone: '', rating: null, notes: '' };
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const payload = { ...form.value, rating: form.value.rating || null };
    const { data } = props.provider ? await api.put(`/home-providers/${props.provider.id}`, payload) : await api.post('/home-providers', payload);
    toast(props.provider ? 'Proveedor actualizado' : 'Proveedor agregado');
    open.value = false;
    emit('saved', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove() {
  if (!(await ui.ask(`¿Eliminar a “${props.provider.name}”?`, 'Los servicios que hizo se conservan, sin proveedor.'))) return;
  try {
    await api.delete(`/home-providers/${props.provider.id}`);
    toast('Proveedor eliminado');
    open.value = false;
    emit('deleted', props.provider.id);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
