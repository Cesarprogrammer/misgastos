<template>
  <v-dialog v-model="open" max-width="640" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        Cerrar compra
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-alert variant="tonal" color="primary" density="compact" class="mb-4 text-body-2" icon="mdi-information-outline">
            <div class="font-weight-medium mb-1">Al cerrar la compra:</div>
            <div>• Se registra <strong>un gasto por cada tienda</strong> en Movimientos, con la cuenta o tarjeta que elijas.</div>
            <div>• Tus productos guardan <strong>el precio que pagaste</strong>, para que tu próxima lista salga más exacta.</div>
            <div>• Si te equivocas, puedes reabrirla desde el menú ⋮ de la lista.</div>
          </v-alert>
          <v-text-field v-model="form.date" type="date" label="Fecha de la compra" :max="today()" :error-messages="errors.date" style="max-width: 240px" />
          <v-alert v-if="unchecked" type="info" variant="tonal" density="compact" class="mb-4">
            {{ unchecked }} producto(s) no están palomeados: quedan como “no se compró” y no cambian su precio.
          </v-alert>
          <div class="text-body-2 text-medium-emphasis mb-3">
            Escribe el total que dice el ticket de cada tienda. Viene sugerido con la suma de tu lista; corrígelo si hubo descuentos o compraste algo más.
          </div>
          <v-card v-for="(t, i) in tickets" :key="t.key" variant="outlined" class="pa-4 mb-3">
            <div class="d-flex align-center mb-2">
              <v-icon icon="mdi-storefront-outline" class="mr-2" :color="t.color" />
              <span class="font-weight-medium">{{ t.name }}</span>
              <span class="text-caption text-medium-emphasis ml-2">{{ t.count }} producto(s) · lista {{ money(t.sum) }}</span>
            </div>
            <v-text-field v-model.number="t.total" type="number" min="0" step="0.01" label="Total que dice tu ticket" prefix="$"
              :error-messages="errors[`tickets.${i}.total`]" style="max-width: 220px" />
            <PaymentFields v-model="t.pay" default-category="Supermercado"
              :errors="{ account_id: errors[`tickets.${i}.account_id`], category_id: errors[`tickets.${i}.category_id`] }" />
          </v-card>
          <div class="d-flex text-body-1 mt-2">
            <span>Total de la compra</span><v-spacer /><span class="money font-weight-bold">{{ money(total) }}</span>
          </div>
          <div class="d-flex text-body-2 text-medium-emphasis">
            <span>Estimado de la lista</span><v-spacer /><span class="money">{{ money(list.totals.estimated) }}</span>
          </div>
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" @click="open = false">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" prepend-icon="mdi-cart-check" :loading="saving" :disabled="!tickets.length" @click="save">Cerrar compra</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { money, today } from '@/utils/format';
import { paymentPayload } from '@/utils/vehicle';
import PaymentFields from '@/components/PaymentFields.vue';

const open = defineModel({ type: Boolean });
const props = defineProps({ list: { type: Object, required: true }, stores: { type: Array, default: () => [] } });
const emit = defineEmits(['closed']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});
const tickets = ref([]);

const unchecked = computed(() => props.list.items.filter((i) => !i.checked).length);
const total = computed(() => tickets.value.reduce((a, t) => a + Number(t.total || 0), 0));
const unit = (i) => i.real_price ?? i.estimated_price ?? 0;

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  form.value = { date: props.list.date <= today() ? props.list.date : today() };
  const groups = {};
  for (const i of props.list.items.filter((x) => x.checked)) {
    const k = i.store_id ?? 0;
    groups[k] ??= { key: k, store_id: i.store_id, sum: 0, count: 0 };
    groups[k].sum += i.qty * unit(i);
    groups[k].count++;
  }
  tickets.value = Object.values(groups).map((g) => {
    const s = props.stores.find((x) => x.id === g.store_id);
    return { ...g, name: s?.name || 'Sin tienda', color: s?.color, sum: Math.round(g.sum * 100) / 100, total: Math.round(g.sum * 100) / 100,
      pay: { expense: true, method: null, category_id: null } };
  });
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const payload = { date: form.value.date, tickets: tickets.value.map((t) => ({ store_id: t.store_id, total: Number(t.total || 0), ...paymentPayload(t.pay) })) };
    const { data } = await api.post(`/shopping-lists/${props.list.id}/close`, payload);
    toast('Compra cerrada: precios actualizados');
    open.value = false;
    emit('closed', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
