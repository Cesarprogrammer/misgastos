<template>
  <v-dialog v-model="open" max-width="560" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ log ? 'Editar carga' : 'Cargar gasolina' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>

      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="6"><v-text-field v-model="form.date" label="Fecha" type="date" :error-messages="errors.date" /></v-col>
            <v-col cols="6">
              <v-text-field v-model.number="form.odometer" label="Kilometraje" type="number" suffix="km" min="0" autofocus
                :error-messages="errors.odometer" :rules="[(v) => v > 0 || 'Anota el km del tablero']"
                :hint="kmHint" persistent-hint />
            </v-col>
            <v-col cols="12" sm="4">
              <v-text-field v-model.number="form.total" label="Total pagado" type="number" prefix="$" min="0" step="0.01"
                :error-messages="errors.total" @update:model-value="edited('total')" />
            </v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model.number="form.price_per_liter" label="Precio por litro" type="number" prefix="$" min="0" step="0.01"
                :error-messages="errors.price_per_liter" @update:model-value="edited('price')" />
            </v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model.number="form.liters" label="Litros" type="number" suffix="L" min="0" step="0.01"
                :error-messages="errors.liters" @update:model-value="edited('liters')" />
            </v-col>
            <v-col cols="12" class="text-caption text-medium-emphasis mt-n2 mb-2">Llena dos de los tres; el tercero se calcula.</v-col>
            <v-col cols="12" sm="6">
              <v-switch v-model="form.full_tank" color="primary" density="compact" inset hide-details label="Llené el tanque" />
              <div class="text-caption text-medium-emphasis">El rendimiento (km/l) se mide entre dos cargas a tanque lleno.</div>
            </v-col>
            <v-col cols="12" sm="6"><v-select v-model="form.fuel_type" :items="FUEL_TYPES" label="Combustible" /></v-col>
            <v-col cols="12"><v-text-field v-model="form.station" label="Gasolinera (opcional)" placeholder="Ej. Pemex Av. Juárez" /></v-col>
            <v-col cols="12"><PaymentFields v-model="pay" :errors="errors" /></v-col>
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
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { today } from '@/utils/format';
import { FUEL_TYPES, km, paymentFromRecord, paymentPayload } from '@/utils/vehicle';
import PaymentFields from '@/components/PaymentFields.vue';

const open = defineModel({ type: Boolean });
const props = defineProps({ vehicle: { type: Object, required: true }, log: { type: Object, default: null } });
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});
const pay = ref({});
const order = ref([]); // últimos dos campos editados

const kmHint = computed(() => {
  const last = props.vehicle.summary.km;
  if (!form.value.odometer || !last || props.log) return `Último conocido: ${km(last)}`;
  const d = form.value.odometer - last;
  return d >= 0 ? `Recorriste ${d.toLocaleString('es-MX')} km desde el último registro` : `Es menor al último conocido (${km(last)})`;
});

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  order.value = [];
  const l = props.log;
  const lastPrice = props.vehicle.fuel_logs?.[0]?.price_per_liter ?? null;
  form.value = l
    ? { ...l }
    : { date: today(), odometer: null, total: null, price_per_liter: lastPrice, liters: null, full_tank: true,
        fuel_type: props.vehicle.fuel_type, station: props.vehicle.fuel_logs?.[0]?.station ?? '', notes: '' };
  pay.value = l ? paymentFromRecord(l) : { expense: true, method: null, category_id: null };
});

function edited(field) {
  order.value = [field, ...order.value.filter((f) => f !== field)].slice(0, 2);
  const f = form.value;
  const has = (k) => Number(f[k]) > 0;
  const keep = new Set(order.value);
  // Se recalcula el campo que no se tocó al último.
  if (!keep.has('liters') && has('total') && has('price_per_liter')) f.liters = +(f.total / f.price_per_liter).toFixed(2);
  else if (!keep.has('total') && has('liters') && has('price_per_liter')) f.total = +(f.liters * f.price_per_liter).toFixed(2);
  else if (!keep.has('price') && has('total') && has('liters')) f.price_per_liter = +(f.total / f.liters).toFixed(3);
}

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const payload = { ...form.value, ...paymentPayload(pay.value) };
    const { data } = props.log
      ? await api.put(`/fuel-logs/${props.log.id}`, payload)
      : await api.post(`/vehicles/${props.vehicle.id}/fuel-logs`, payload);
    toast(props.log ? 'Carga actualizada' : 'Carga registrada');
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
