<template>
  <v-dialog v-model="open" max-width="680" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ home ? 'Editar casa' : 'Registrar mi casa' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.name" label="Nombre" placeholder="Ej. Mi casa, Casa de Mérida" :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" />
            </v-col>
            <v-col cols="12" sm="6"><v-select v-model="form.ownership" :items="OWNERSHIP" label="La casa es" /></v-col>
            <v-col cols="12"><v-text-field v-model="form.address" label="Dirección (opcional)" /></v-col>

            <v-col cols="12"><v-divider class="my-2" /><div class="stat-label mb-2">Luz (CFE)</div></v-col>
            <v-col cols="12" sm="7">
              <v-select v-model="form.cfe_tariff" :items="CFE_TARIFFS" label="Tarifa" hint="Viene en tu recibo de luz, junto a “Tarifa”" persistent-hint />
            </v-col>
            <v-col cols="12" sm="5"><v-text-field v-model="form.cfe_service_number" label="No. de servicio (opcional)" /></v-col>

            <v-col cols="12"><v-divider class="my-2" /><div class="stat-label mb-2">Agua y gas</div></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.water_account" label="No. de cuenta de agua (opcional)" /></v-col>
            <v-col cols="12" sm="6"><v-select v-model="form.gas_type" :items="GAS_TYPES" label="Gas" /></v-col>
            <v-col v-if="form.gas_type === 'estacionario'" cols="12">
              <v-text-field v-model.number="form.gas_tank_liters" label="Capacidad del tanque (opcional)" type="number" suffix="L" min="0" clearable
                hint="¿No la sabes? Déjala vacía: al registrar cargas con el % antes y después, la calculamos." persistent-hint />
            </v-col>

            <v-col cols="12" sm="6" class="mt-2">
              <div class="stat-label mb-1">Color</div>
              <div class="d-flex flex-wrap ga-2">
                <v-avatar v-for="c in colors" :key="c" :color="c" size="28" class="cursor-pointer" @click="form.color = c">
                  <v-icon v-if="form.color === c" icon="mdi-check" size="16" color="white" />
                </v-avatar>
              </div>
            </v-col>
            <v-col cols="12" sm="6" class="d-flex align-center mt-2">
              <v-switch v-if="!home" v-model="form.seed_plan" color="primary" density="compact" hide-details inset
                label="Crear plan de mantenimiento sugerido" />
              <v-switch v-else v-model="form.is_active" color="primary" density="compact" hide-details inset label="Activa" />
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
import { CFE_TARIFFS, GAS_TYPES, OWNERSHIP } from '@/utils/home';

const open = defineModel({ type: Boolean });
const props = defineProps({ home: { type: Object, default: null } });
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();

const colors = ['#0F9D8A', '#1E4FD8', '#C62828', '#6D4C41', '#F9A825', '#5E35B1', '#37474F', '#EC407A'];
const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  form.value = props.home
    ? { ...props.home }
    : { name: 'Mi casa', ownership: 'propia', address: '', cfe_tariff: '1', cfe_service_number: '', water_account: '',
        gas_type: 'estacionario', gas_tank_liters: null, color: colors[0], seed_plan: true, notes: '' };
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const { data } = props.home ? await api.put(`/homes/${props.home.id}`, form.value) : await api.post('/homes', form.value);
    toast(props.home ? 'Casa actualizada' : 'Casa registrada');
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
