<template>
  <v-dialog v-model="open" max-width="560" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ item ? 'Editar concepto' : 'Nuevo concepto de mantenimiento' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>

      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12">
              <v-text-field v-model="form.name" label="Concepto" placeholder="Ej. Cambio de aceite" :error-messages="errors.name"
                :rules="[(v) => !!v || 'Requerido']" />
            </v-col>
            <v-col cols="12">
              <v-select v-model="form.system" :items="SYSTEM_ITEMS" label="Sistema">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template>
              </v-select>
            </v-col>
            <v-col cols="12" class="stat-label">Se hace cada… (lo que llegue primero)</v-col>
            <v-col cols="6"><v-text-field v-model.number="form.interval_km" label="Kilómetros" type="number" suffix="km" min="0" clearable /></v-col>
            <v-col cols="6"><v-text-field v-model.number="form.interval_months" label="Meses" type="number" suffix="meses" min="0" clearable /></v-col>

            <v-col cols="12"><v-divider class="my-2" /><div class="stat-label">¿Cuándo se hizo por última vez?</div>
              <div class="text-caption text-medium-emphasis mb-2">Solo si fue antes de usar el sistema. Al registrar un servicio con este concepto se actualiza solo.</div>
            </v-col>
            <v-col cols="6"><v-text-field v-model="form.base_date" label="Fecha" type="date" clearable /></v-col>
            <v-col cols="6"><v-text-field v-model.number="form.base_km" label="Kilometraje" type="number" suffix="km" min="0" clearable /></v-col>
            <v-col cols="12"><v-switch v-model="form.is_active" color="primary" density="compact" inset hide-details label="Activo (desactívalo si no aplica a tu auto)" /></v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="1" auto-grow placeholder="Ej. Usar aceite 5W-30 sintético" /></v-col>
          </v-row>
          <v-alert v-if="generalError" type="error" variant="tonal" density="compact" class="mt-2">{{ generalError }}</v-alert>
        </v-form>
      </v-card-text>

      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="item" color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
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
import { SYSTEM_ITEMS } from '@/utils/vehicle';

const open = defineModel({ type: Boolean });
const props = defineProps({ vehicle: { type: Object, required: true }, item: { type: Object, default: null } });
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();
const ui = useUiStore();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const generalError = ref('');
const form = ref({});

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  generalError.value = '';
  const m = props.item;
  form.value = m
    ? { name: m.name, system: m.system, interval_km: m.interval_km, interval_months: m.interval_months, base_km: m.base_km, base_date: m.base_date, is_active: m.is_active, notes: m.notes }
    : { name: '', system: 'motor', interval_km: null, interval_months: null, base_km: null, base_date: null, is_active: true, notes: '' };
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  if (!form.value.interval_km && !form.value.interval_months) {
    generalError.value = 'Indica cada cuántos km o cada cuántos meses se hace.';
    return;
  }
  saving.value = true;
  errors.value = {};
  generalError.value = '';
  try {
    const { data } = props.item
      ? await api.put(`/maintenance-items/${props.item.id}`, form.value)
      : await api.post(`/vehicles/${props.vehicle.id}/maintenance-items`, form.value);
    toast(props.item ? 'Concepto actualizado' : 'Concepto agregado');
    open.value = false;
    emit('saved', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    generalError.value = errorMessage(e);
  } finally {
    saving.value = false;
  }
}

async function remove() {
  if (!(await ui.ask(`¿Eliminar “${props.item.name}” del plan?`, 'Los servicios ya registrados conservan el concepto como texto.'))) return;
  try {
    const { data } = await api.delete(`/maintenance-items/${props.item.id}`);
    toast('Concepto eliminado');
    open.value = false;
    emit('saved', data);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
