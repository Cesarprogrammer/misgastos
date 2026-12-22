<template>
  <v-dialog v-model="open" max-width="620" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ tire ? 'Editar llanta' : 'Nueva llanta' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>

      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="6"><v-select v-model="form.position" :items="TIRE_POSITIONS" label="Posición" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.size" label="Medida" placeholder="205/55 R16" /></v-col>
            <v-col cols="6"><v-text-field v-model="form.brand" label="Marca" :error-messages="errors.brand" :rules="[(v) => !!v || 'Requerido']" /></v-col>
            <v-col cols="6"><v-text-field v-model="form.model" label="Modelo (opcional)" placeholder="Primacy 4" /></v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model="form.dot" label="DOT" placeholder="2324" maxlength="4" :error-messages="errors.dot"
                hint="Últimos 4 dígitos del costado: semana y año" persistent-hint />
            </v-col>
            <v-col cols="6" sm="4"><v-text-field v-model.number="form.expected_km" label="Vida útil" type="number" suffix="km" placeholder="60000"
              hint="Garantía del fabricante" persistent-hint /></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model.number="form.cost" label="Costo (opcional)" type="number" prefix="$" min="0" /></v-col>

            <v-col cols="12"><v-divider class="my-2" /><div class="stat-label mb-2">Instalación</div></v-col>
            <v-col cols="6"><v-text-field v-model="form.installed_date" label="Fecha" type="date" :error-messages="errors.installed_date" /></v-col>
            <v-col cols="6"><v-text-field v-model.number="form.installed_km" label="Km del auto" type="number" suffix="km" min="0" /></v-col>

            <v-col cols="12"><v-divider class="my-2" /><div class="stat-label mb-2">Última medición del dibujo</div></v-col>
            <v-col cols="6">
              <v-text-field v-model.number="form.tread_mm" label="Profundidad" type="number" suffix="mm" min="0" step="0.1"
                hint="Nueva ≈ 8 mm · cambiar en 1.6 mm" persistent-hint />
            </v-col>
            <v-col cols="6"><v-text-field v-model="form.tread_date" label="Fecha de medición" type="date" /></v-col>

            <v-col cols="12">
              <v-switch v-model="removed" color="primary" density="compact" inset hide-details label="Ya la retiré (cambio de llanta)" />
            </v-col>
            <template v-if="removed">
              <v-col cols="6"><v-text-field v-model="form.removed_date" label="Fecha de retiro" type="date" :error-messages="errors.removed_date" /></v-col>
              <v-col cols="6"><v-text-field v-model.number="form.removed_km" label="Km al retirarla" type="number" suffix="km" min="0" /></v-col>
            </template>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="1" auto-grow /></v-col>
          </v-row>
        </v-form>
      </v-card-text>

      <v-card-actions class="px-6 pb-4">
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
import { today } from '@/utils/format';
import { TIRE_POSITIONS } from '@/utils/vehicle';

const open = defineModel({ type: Boolean });
const props = defineProps({
  vehicle: { type: Object, required: true },
  tire: { type: Object, default: null },
  position: { type: String, default: null },
});
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});
const removed = ref(false);

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  const t = props.tire;
  // Para una llanta nueva se copian marca/medida de las otras llantas montadas (normalmente son iguales).
  const sibling = props.vehicle.tires.find((x) => !x.removed_date);
  form.value = t
    ? { ...t }
    : { position: props.position || 'del_izq', brand: sibling?.brand || '', model: sibling?.model || '', size: sibling?.size || props.vehicle.tire_size || '',
        dot: '', expected_km: sibling?.expected_km ?? null, cost: null, installed_date: today(), installed_km: props.vehicle.summary.km || null,
        tread_mm: null, tread_date: null, removed_date: null, removed_km: null, notes: '' };
  removed.value = !!form.value.removed_date;
});

watch(removed, (r) => {
  if (r && !form.value.removed_date) {
    form.value.removed_date = today();
    form.value.removed_km = props.vehicle.summary.km || null;
  }
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const payload = { ...form.value };
    if (!removed.value) Object.assign(payload, { removed_date: null, removed_km: null });
    if (payload.tread_mm && !payload.tread_date) payload.tread_date = today();
    const { data } = props.tire
      ? await api.put(`/vehicle-tires/${props.tire.id}`, payload)
      : await api.post(`/vehicles/${props.vehicle.id}/tires`, payload);
    toast(props.tire ? 'Llanta actualizada' : 'Llanta registrada');
    open.value = false;
    emit('saved', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
