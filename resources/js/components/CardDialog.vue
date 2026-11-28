<template>
  <v-dialog :model-value="modelValue" max-width="560" scrollable @update:model-value="$emit('update:modelValue', $event)">
    <v-card>
      <v-card-title class="pt-4 px-6">{{ form.id ? 'Editar tarjeta' : 'Nueva tarjeta de crédito' }}</v-card-title>
      <v-card-text class="px-6">
        <v-row dense>
          <v-col cols="12" sm="7"><v-text-field v-model="form.name" label="Nombre" placeholder="Ej. BBVA Azul" :error-messages="errors.name" /></v-col>
          <v-col cols="12" sm="5"><v-text-field v-model="form.last_four" label="Últimos 4 dígitos" maxlength="4" :error-messages="errors.last_four" /></v-col>
          <v-col cols="12"><v-text-field v-model="form.bank" label="Banco" :error-messages="errors.bank" /></v-col>
          <v-col cols="12" sm="6"><v-text-field v-model.number="form.credit_limit" type="number" label="Límite de crédito" prefix="$" :error-messages="errors.credit_limit" /></v-col>
          <v-col cols="12" sm="6">
            <v-text-field v-model.number="form.annual_rate" type="number" label="Tasa de interés anual" suffix="%" :error-messages="errors.annual_rate"
              hint="Viene en tu estado de cuenta (tasa ordinaria anual)" persistent-hint />
          </v-col>
          <v-col cols="6"><v-text-field v-model.number="form.cut_day" type="number" min="1" max="31" label="Día de corte" :error-messages="errors.cut_day" /></v-col>
          <v-col cols="6"><v-text-field v-model.number="form.payment_day" type="number" min="1" max="31" label="Día límite de pago" :error-messages="errors.payment_day" /></v-col>
          <v-col cols="12">
            <v-text-field v-model.number="form.initial_balance" type="number" label="Deuda actual (sin compras a meses)" prefix="$"
              hint="Saldo que debes hoy, sin incluir las compras a meses que registrarás aparte" persistent-hint :error-messages="errors.initial_balance" />
          </v-col>
          <v-col cols="12" class="mt-2"><ColorIconPicker v-model:color="form.color" :with-icon="false" /></v-col>
          <v-col cols="12"><v-switch v-model="form.is_active" label="Tarjeta activa" color="primary" hide-details /></v-col>
        </v-row>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-spacer /><v-btn variant="text" @click="$emit('update:modelValue', false)">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, watch } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import ColorIconPicker from '@/components/ColorIconPicker.vue';

const props = defineProps({ modelValue: Boolean, card: Object });
const emit = defineEmits(['update:modelValue', 'saved']);
const catalogs = useCatalogStore();
const form = ref({});
const errors = ref({});
const saving = ref(false);

watch(() => props.modelValue, (open) => {
  if (!open) return;
  errors.value = {};
  form.value = props.card
    ? { ...props.card }
    : { name: '', bank: '', last_four: '', credit_limit: null, cut_day: null, payment_day: null, annual_rate: 45, initial_balance: 0, color: '#4338CA', is_active: true };
});

async function save() {
  saving.value = true;
  try {
    const { summary, plans, recent_transactions, ...data } = form.value;
    const res = data.id ? await api.put(`/credit-cards/${data.id}`, data) : await api.post('/credit-cards', data);
    await catalogs.refresh();
    toast('Tarjeta guardada');
    emit('saved', res.data);
    emit('update:modelValue', false);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
