<template>
  <v-dialog v-model="open" max-width="540" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ item ? 'Editar mantenimiento' : 'Nuevo mantenimiento' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12">
              <v-text-field v-model="form.name" label="Concepto" placeholder="Ej. Limpieza de filtros" :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" />
            </v-col>
            <v-col cols="12">
              <v-select v-model="form.equipment_id" :items="equipmentItems" item-title="name" item-value="id" label="¿De qué equipo?" />
            </v-col>
            <v-col cols="6">
              <v-select v-model="form.area" :items="AREA_ITEMS" label="Área">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template>
              </v-select>
            </v-col>
            <v-col cols="6">
              <v-text-field v-model.number="form.interval_months" label="Cada" type="number" suffix="meses" min="1" :error-messages="errors.interval_months"
                :rules="[(v) => v >= 1 || 'Indica cada cuántos meses']" />
            </v-col>
            <v-col cols="12">
              <v-text-field v-model="form.base_date" label="¿Cuándo se hizo por última vez? (opcional)" type="date" clearable
                hint="Solo si fue antes de usar el sistema; al registrar un servicio se actualiza solo" persistent-hint />
            </v-col>
            <v-col cols="12"><v-switch v-model="form.is_active" color="primary" density="compact" inset hide-details label="Activo (desactívalo si no aplica en tu casa)" /></v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="1" auto-grow /></v-col>
          </v-row>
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
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { AREA_ITEMS } from '@/utils/home';

const open = defineModel({ type: Boolean });
const props = defineProps({ home: { type: Object, required: true }, item: { type: Object, default: null } });
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();
const ui = useUiStore();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});
const equipmentItems = computed(() => [{ id: null, name: 'La casa en general' }, ...props.home.equipment]);

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  const m = props.item;
  form.value = m
    ? { name: m.name, area: m.area, interval_months: m.interval_months, equipment_id: m.equipment_id, base_date: m.base_date, is_active: m.is_active, notes: m.notes }
    : { name: '', area: 'otro', interval_months: 12, equipment_id: null, base_date: null, is_active: true, notes: '' };
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const { data } = props.item
      ? await api.put(`/home-maintenance-items/${props.item.id}`, form.value)
      : await api.post(`/homes/${props.home.id}/maintenance-items`, form.value);
    toast(props.item ? 'Mantenimiento actualizado' : 'Mantenimiento agregado');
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
  if (!(await ui.ask(`¿Eliminar “${props.item.name}”?`, 'Los servicios ya registrados conservan el concepto como texto.'))) return;
  try {
    const { data } = await api.delete(`/home-maintenance-items/${props.item.id}`);
    toast('Mantenimiento eliminado');
    open.value = false;
    emit('saved', data);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
