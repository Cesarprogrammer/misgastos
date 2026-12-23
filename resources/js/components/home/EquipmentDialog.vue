<template>
  <v-dialog v-model="open" max-width="640" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ equipment ? 'Editar equipo' : 'Agregar equipo' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-select v-model="form.type" :items="EQUIPMENT_TYPES" label="Tipo" @update:model-value="suggestName">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template>
              </v-select>
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.name" label="Nombre" placeholder="Ej. Minisplit recámara" :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" />
            </v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.brand" label="Marca" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.model" label="Modelo" /></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.capacity" label="Capacidad" :placeholder="capacityHint" /></v-col>
            <v-col cols="6"><v-text-field v-model="form.location" label="Ubicación" placeholder="Ej. Recámara principal" /></v-col>
            <v-col cols="6"><v-text-field v-model="form.serial" label="Número de serie" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.purchase_date" label="Fecha de compra" type="date" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model.number="form.purchase_price" label="Precio" type="number" prefix="$" min="0" /></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.warranty_until" label="Garantía hasta" type="date" clearable /></v-col>
            <v-col cols="12">
              <v-switch v-if="!equipment" v-model="form.seed_plan" color="primary" density="compact" hide-details inset
                :label="planLabel" :disabled="form.type === 'otro'" />
              <v-switch v-else v-model="form.is_active" color="primary" density="compact" hide-details inset label="Activo (desactívalo si ya no lo tienes)" />
            </v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="1" auto-grow /></v-col>
          </v-row>
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="equipment" color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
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
import { EQUIPMENT_TYPES } from '@/utils/home';

const open = defineModel({ type: Boolean });
const props = defineProps({ home: { type: Object, required: true }, equipment: { type: Object, default: null } });
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();
const ui = useUiStore();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});

const PLAN_PREVIEW = {
  minisplit: 'limpieza de filtros cada mes, preventivo cada 6 meses, revisión de gas cada año',
  boiler: 'purga cada año, ánodo cada 3 años',
  tanque_gas: 'revisión de válvulas y regulador cada año',
  refrigerador: 'limpieza de serpentín cada 6 meses',
  lavadora: 'limpieza de tina y filtro cada 3 meses',
  secadora: 'limpieza del ducto cada año',
  estufa: 'limpieza de quemadores cada 6 meses',
  filtro_agua: 'cambio de cartucho cada 6 meses',
  bomba: 'revisión cada año',
  porton: 'lubricación cada 6 meses',
  paneles: 'limpieza cada 6 meses, inversor cada año',
  calentador_solar: 'limpieza cada año',
};
const planLabel = computed(() => (PLAN_PREVIEW[form.value.type] ? `Crear su mantenimiento: ${PLAN_PREVIEW[form.value.type]}` : 'Sin plan sugerido para este tipo'));
const capacityHint = computed(() => ({ minisplit: '12,000 BTU (1 ton)', boiler: '40 L', tanque_gas: '300 L', refrigerador: '14 pies', lavadora: '20 kg' }[form.value.type] || ''));

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  form.value = props.equipment
    ? { ...props.equipment }
    : { type: 'minisplit', name: 'Minisplit', brand: '', model: '', capacity: '', location: '', serial: '', purchase_date: null,
        purchase_price: null, warranty_until: null, seed_plan: true, notes: '' };
});

function suggestName(type) {
  const known = EQUIPMENT_TYPES.map((t) => t.title.split(' / ')[0]);
  if (!form.value.name || known.includes(form.value.name)) form.value.name = EQUIPMENT_TYPES.find((t) => t.value === type)?.title.split(' / ')[0] || '';
}

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const { data } = props.equipment
      ? await api.put(`/home-equipment/${props.equipment.id}`, form.value)
      : await api.post(`/homes/${props.home.id}/equipment`, form.value);
    toast(props.equipment ? 'Equipo actualizado' : 'Equipo agregado');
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
  if (!(await ui.ask(`¿Eliminar “${props.equipment.name}”?`, 'También se quita su plan de mantenimiento. El historial de servicios se conserva.'))) return;
  try {
    const { data } = await api.delete(`/home-equipment/${props.equipment.id}`);
    toast('Equipo eliminado');
    open.value = false;
    emit('saved', data);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
