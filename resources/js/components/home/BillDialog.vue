<template>
  <v-dialog v-model="open" max-width="600" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        <v-icon :icon="info.icon" :color="info.color" class="mr-2" />{{ title }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <!-- Carga de gas (estacionario o cilindro) -->
          <v-row v-if="isLoad" dense>
            <v-col cols="12" sm="6"><v-text-field v-model="form.date" label="Fecha de la carga" type="date" :error-messages="errors.date" /></v-col>
            <v-col cols="12" sm="6" />
            <v-col cols="12" sm="4">
              <v-text-field v-model.number="form.amount" label="Total pagado" type="number" prefix="$" min="0" step="0.01" :error-messages="errors.amount"
                @update:model-value="edited('amount')" :rules="[(v) => v > 0 || 'Requerido']" />
            </v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model.number="form.price_per_unit" :label="`Precio por ${unit === 'kg' ? 'kg' : 'litro'}`" type="number" prefix="$" min="0" step="0.01"
                @update:model-value="edited('price')" />
            </v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model.number="form.consumption" :label="unit === 'kg' ? 'Kilos' : 'Litros'" type="number" :suffix="unit" min="0" step="0.1"
                :error-messages="errors.consumption" @update:model-value="edited('consumption')" />
            </v-col>
            <v-col cols="12" class="text-caption text-medium-emphasis mt-n2 mb-1">Llena dos de los tres; el tercero se calcula (viene en tu nota del gasero).</v-col>
            <template v-if="home.gas_type === 'estacionario'">
              <v-col cols="12"><div class="stat-label">Medidor del tanque (el reloj de la azotea)</div></v-col>
              <v-col cols="6">
                <v-text-field v-model.number="form.level_before" label="Antes de cargar" type="number" suffix="%" min="0" max="100" :error-messages="errors.level_before" />
              </v-col>
              <v-col cols="6">
                <v-text-field v-model.number="form.level_after" label="Después de cargar" type="number" suffix="%" min="0" max="100" :error-messages="errors.level_after" />
              </v-col>
              <v-col cols="12">
                <v-alert v-if="capacityPreview" type="info" variant="tonal" density="compact" icon="mdi-gas-cylinder">
                  Con esta carga, tu tanque sería de unos <strong>{{ capacityPreview }} L</strong>.
                </v-alert>
                <div v-else class="text-caption text-medium-emphasis">Anotar el % antes y después nos permite calcular la capacidad de tu tanque y avisarte cuándo pedir gas.</div>
              </v-col>
            </template>
          </v-row>

          <!-- Recibo con periodo (luz, agua, gas natural) -->
          <v-row v-else dense>
            <v-col cols="6"><v-text-field v-model="form.period_start" label="Periodo: del" type="date" :error-messages="errors.period_start" /></v-col>
            <v-col cols="6"><v-text-field v-model="form.period_end" label="al" type="date" :error-messages="errors.period_end" /></v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model.number="form.consumption" :label="`Consumo (${unit})`" type="number" :suffix="unit" min="0" :error-messages="errors.consumption"
                :hint="utility === 'luz' ? 'En el recibo: “Energía (kWh)” o “Consumo”' : utility === 'agua' ? 'En el recibo: “Consumo m³”' : ''" persistent-hint />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model.number="form.amount" label="Total a pagar" type="number" prefix="$" min="0" step="0.01" :error-messages="errors.amount"
                :rules="[(v) => v > 0 || 'Requerido']" />
            </v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.date" label="Fecha de pago" type="date" :error-messages="errors.date" /></v-col>
            <v-col v-if="!bill && recurringItems.length" cols="12" sm="6">
              <v-select v-model="form.recurring_payment_id" :items="recurringItems" item-title="title" item-value="value" label="¿Es tu pago fijo…?" clearable
                hint="Lo marca como pagado y programa el siguiente" persistent-hint />
            </v-col>
          </v-row>

          <v-row dense class="mt-2">
            <v-col cols="12"><PaymentFields v-model="pay" :errors="errors" default-category="Servicios (luz, agua, gas, internet)" /></v-col>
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
import { UTILITIES, gasUnit } from '@/utils/home';
import { paymentFromRecord, paymentPayload } from '@/utils/vehicle';
import PaymentFields from '@/components/PaymentFields.vue';

const open = defineModel({ type: Boolean });
const props = defineProps({
  home: { type: Object, required: true },
  utility: { type: String, default: 'luz' },
  bill: { type: Object, default: null },
});
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});
const pay = ref({});
const order = ref([]);
const recurring = ref([]);

const info = computed(() => UTILITIES[props.utility]);
const isLoad = computed(() => props.utility === 'gas' && props.home.gas_type !== 'natural');
const unit = computed(() => (props.utility === 'gas' ? gasUnit(props.home) : info.value.unit));
const title = computed(() => {
  if (isLoad.value) return props.bill ? 'Editar carga de gas' : 'Registrar carga de gas';
  return `${props.bill ? 'Editar' : 'Registrar'} recibo de ${info.value.title.toLowerCase()}`;
});
const capacityPreview = computed(() => {
  const f = form.value;
  const diff = (f.level_after ?? 0) - (f.level_before ?? 0);
  return f.consumption > 0 && f.level_before !== null && f.level_after !== null && diff >= 10 ? Math.round(f.consumption / (diff / 100) / 10) * 10 : null;
});
const recurringItems = computed(() => recurring.value.filter((r) => r.is_active).map((r) => ({ value: r.id, title: `${r.name} · vence ${r.next_date}` })));

watch(open, async (v) => {
  if (!v) return;
  errors.value = {};
  order.value = [];
  const b = props.bill;
  const lastLoad = props.home.bills.find((x) => x.utility === 'gas');
  const lastBill = props.home.bills.find((x) => x.utility === props.utility);
  form.value = b
    ? { ...b }
    : {
        utility: props.utility, date: today(), amount: null, consumption: null, notes: '', recurring_payment_id: null,
        // El nuevo periodo empieza donde terminó el recibo anterior.
        period_start: lastBill?.period_end ?? null, period_end: null,
        price_per_unit: isLoad.value ? lastLoad?.price_per_unit ?? null : null, level_before: null, level_after: null,
      };
  pay.value = b ? paymentFromRecord(b) : { expense: true, method: null, category_id: null };
  if (!b && !isLoad.value) {
    try {
      recurring.value = (await api.get('/recurring-payments')).data;
      const words = props.utility === 'luz' ? ['luz', 'cfe'] : props.utility === 'agua' ? ['agua'] : ['gas'];
      const match = recurring.value.find((r) => r.is_active && words.some((w) => r.name.toLowerCase().includes(w)));
      if (match) form.value.recurring_payment_id = match.id;
    } catch { recurring.value = []; }
  }
});

function edited(field) {
  order.value = [field, ...order.value.filter((f) => f !== field)].slice(0, 2);
  const f = form.value;
  const has = (k) => Number(f[k]) > 0;
  const keep = new Set(order.value);
  if (!keep.has('consumption') && has('amount') && has('price_per_unit')) f.consumption = +(f.amount / f.price_per_unit).toFixed(1);
  else if (!keep.has('amount') && has('consumption') && has('price_per_unit')) f.amount = +(f.consumption * f.price_per_unit).toFixed(2);
  else if (!keep.has('price') && has('amount') && has('consumption')) f.price_per_unit = +(f.amount / f.consumption).toFixed(2);
}

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const payload = { ...form.value, utility: props.utility, ...paymentPayload(pay.value) };
    const { data } = props.bill
      ? await api.put(`/home-bills/${props.bill.id}`, payload)
      : await api.post(`/homes/${props.home.id}/bills`, payload);
    toast(props.bill ? 'Registro actualizado' : 'Registro guardado');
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
