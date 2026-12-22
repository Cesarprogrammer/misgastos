<template>
  <v-dialog v-model="open" max-width="720" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ vehicle ? 'Editar auto' : 'Nuevo auto' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>

      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.name" label="Nombre" placeholder="Ej. Mi Versa, El rojo" :error-messages="errors.name"
                :rules="[(v) => !!v || 'Requerido']" />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.plate" label="Placas (opcional)" :error-messages="errors.plate" />
            </v-col>
            <v-col cols="6" sm="3"><v-text-field v-model="form.brand" label="Marca" placeholder="Nissan" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model="form.model" label="Modelo" placeholder="Versa" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model="form.version" label="Versión" placeholder="Advance" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="form.year" label="Año" type="number" :error-messages="errors.year" /></v-col>

            <v-col cols="12"><v-divider class="my-2" /><div class="stat-label mb-2">Kilometraje y combustible</div></v-col>
            <v-col cols="12" sm="4">
              <v-text-field v-model.number="form.initial_odometer" :label="vehicle ? 'Km al registrarlo' : 'Kilometraje actual'" type="number" suffix="km" min="0"
                :error-messages="errors.initial_odometer" :hint="vehicle ? 'Para actualizar el km de hoy usa “Actualizar km”' : 'El que marca el tablero hoy'" persistent-hint />
            </v-col>
            <v-col cols="6" sm="4"><v-select v-model="form.fuel_type" :items="FUEL_TYPES" label="Combustible" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model.number="form.tank_liters" label="Tanque" type="number" suffix="L" min="0" /></v-col>

            <v-col cols="12"><v-divider class="my-2" /><div class="stat-label mb-2">Datos útiles para el taller</div></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.oil_type" label="Aceite" placeholder="5W-30 sintético, 4 L" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.tire_size" label="Medida de llantas" placeholder="205/55 R16" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.tire_pressure" label="Presión de llantas" placeholder="32 psi" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.vin" label="Número de serie (VIN)" :error-messages="errors.vin" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model="form.purchase_date" label="Fecha de compra" type="date" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="form.purchase_price" label="Precio de compra" type="number" prefix="$" min="0" /></v-col>

            <v-col cols="12" sm="6">
              <div class="stat-label mb-1">Color</div>
              <div class="d-flex flex-wrap ga-2">
                <v-avatar v-for="c in colors" :key="c" :color="c" size="28" class="cursor-pointer" :class="{ 'elevation-4': form.color === c }"
                  @click="form.color = c"><v-icon v-if="form.color === c" icon="mdi-check" size="16" color="white" /></v-avatar>
              </div>
            </v-col>
            <v-col cols="12" sm="6" class="d-flex flex-column justify-center">
              <v-switch v-if="!vehicle" v-model="form.seed_plan" color="primary" density="compact" hide-details inset
                label="Crear plan de mantenimiento sugerido (19 conceptos)" />
              <v-switch v-else v-model="form.is_active" color="primary" density="compact" hide-details inset label="Auto activo" />
            </v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="2" auto-grow /></v-col>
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
import { FUEL_TYPES } from '@/utils/vehicle';

const open = defineModel({ type: Boolean });
const props = defineProps({ vehicle: { type: Object, default: null } });
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();

const colors = ['#1E4FD8', '#0F9D8A', '#C62828', '#37474F', '#6D4C41', '#F9A825', '#5E35B1', '#9E9E9E'];
const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  const s = props.vehicle;
  form.value = s
    ? { ...s }
    : { name: '', plate: '', brand: '', model: '', version: '', year: null, initial_odometer: null, fuel_type: 'magna', tank_liters: null,
        oil_type: '', tire_size: '', tire_pressure: '', vin: '', purchase_date: null, purchase_price: null, color: colors[0], seed_plan: true, notes: '' };
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const f = form.value;
    const { data } = props.vehicle ? await api.put(`/vehicles/${props.vehicle.id}`, f) : await api.post('/vehicles', f);
    toast(props.vehicle ? 'Auto actualizado' : 'Auto registrado');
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
