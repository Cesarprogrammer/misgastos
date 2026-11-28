<template>
  <v-dialog :model-value="modelValue" max-width="760" scrollable :fullscreen="mobile" @update:model-value="$emit('update:modelValue', $event)">
    <v-card>
      <v-card-title class="pt-4 px-6 d-flex align-center">
        Nueva compra a meses
        <v-spacer /><v-btn icon="mdi-close" variant="text" size="small" @click="$emit('update:modelValue', false)" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-row dense>
          <v-col cols="12" sm="7"><v-text-field v-model="form.description" label="¿Qué compraste?" placeholder="Ej. Refrigerador" :error-messages="errors.description" /></v-col>
          <v-col cols="12" sm="5">
            <v-select v-model="form.credit_card_id" :items="catalogs.activeCards" item-title="name" item-value="id" label="Tarjeta" :error-messages="errors.credit_card_id" />
          </v-col>
          <v-col cols="12" sm="4"><v-text-field v-model.number="form.total_amount" type="number" label="Precio de contado" prefix="$" :error-messages="errors.total_amount" /></v-col>
          <v-col cols="6" sm="4">
            <v-combobox v-model.number="form.months" :items="[3, 6, 9, 12, 18, 24, 36, 48]" label="Meses" type="number" :error-messages="errors.months" />
          </v-col>
          <v-col cols="6" sm="4">
            <v-text-field v-model.number="form.annual_rate" type="number" label="Tasa anual" suffix="%" :error-messages="errors.annual_rate"
              :hint="Number(form.annual_rate) === 0 ? 'Meses sin intereses' : 'Meses con intereses (+IVA)'" persistent-hint />
          </v-col>
          <v-col cols="12" sm="4"><v-text-field v-model="form.purchase_date" type="date" label="Fecha de compra" :error-messages="errors.purchase_date" /></v-col>
          <v-col cols="12" sm="4">
            <v-text-field v-model="form.first_payment_date" type="date" label="Primer pago (opcional)" clearable
              hint="Si lo dejas vacío se calcula con tu fecha de corte" persistent-hint :error-messages="errors.first_payment_date" />
          </v-col>
          <v-col cols="12" sm="4">
            <v-text-field v-model.number="form.paid_installments" type="number" min="0" label="Mensualidades ya pagadas"
              hint="Si la compra es anterior a hoy" persistent-hint :error-messages="errors.paid_installments" />
          </v-col>
          <v-col cols="12">
            <v-autocomplete v-model="form.category_id" :items="catalogs.expenseCategories" item-title="name" item-value="id" label="Categoría (opcional)" clearable />
          </v-col>
        </v-row>

        <v-card v-if="preview" variant="tonal" color="primary" class="pa-4 mt-2" :border="false">
          <v-row dense>
            <v-col cols="6" sm="3"><div class="stat-label">Mensualidad</div><div class="text-h6 money">{{ money(preview.monthly_payment) }}</div></v-col>
            <v-col cols="6" sm="3"><div class="stat-label">Total a pagar</div><div class="text-h6 money">{{ money(preview.total) }}</div></v-col>
            <v-col cols="6" sm="3"><div class="stat-label">Intereses + IVA</div><div class="text-h6 money">{{ money(preview.total_interest) }}</div></v-col>
            <v-col cols="6" sm="3"><div class="stat-label">Sobreprecio</div><div class="text-h6">{{ overprice }}%</div></v-col>
          </v-row>
        </v-card>
        <v-alert v-if="preview && preview.total_interest > 0" type="warning" variant="tonal" density="compact" class="mt-3">
          Pagarás {{ money(preview.total_interest) }} extra por financiar esta compra. Si puedes, busca meses sin intereses o paga de contado.
        </v-alert>
        <v-alert v-if="preview && selectedCard && preview.total > selectedCard.summary.available" type="error" variant="tonal" density="compact" class="mt-3">
          El monto excede el crédito disponible de la tarjeta ({{ money(selectedCard.summary.available) }}).
        </v-alert>

        <v-expansion-panels v-if="preview" class="mt-3" variant="accordion">
          <v-expansion-panel title="Ver tabla de pagos">
            <v-expansion-panel-text>
              <v-table density="compact">
                <thead><tr><th>#</th><th>Fecha</th><th class="text-end">Pago</th><th class="text-end">Capital</th><th class="text-end">Interés</th><th class="text-end">Saldo</th></tr></thead>
                <tbody>
                  <tr v-for="r in preview.rows" :key="r.number">
                    <td>{{ r.number }}</td><td>{{ date(r.due_date) }}</td>
                    <td class="text-end money">{{ money(r.amount) }}</td><td class="text-end money">{{ money(r.principal) }}</td>
                    <td class="text-end money">{{ money(r.interest) }}</td><td class="text-end money">{{ money(r.balance) }}</td>
                  </tr>
                </tbody>
              </v-table>
            </v-expansion-panel-text>
          </v-expansion-panel>
        </v-expansion-panels>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-spacer /><v-btn variant="text" @click="$emit('update:modelValue', false)">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" :disabled="!preview" @click="save">Registrar compra</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { date, money, today } from '@/utils/format';

const props = defineProps({ modelValue: Boolean, cardId: Number });
const emit = defineEmits(['update:modelValue', 'saved']);
const catalogs = useCatalogStore();
const { mobile } = useDisplay();

const form = ref({});
const errors = ref({});
const preview = ref(null);
const saving = ref(false);

const selectedCard = computed(() => catalogs.cards.find((c) => c.id === form.value.credit_card_id));
const overprice = computed(() => (preview.value && form.value.total_amount ? ((preview.value.total / form.value.total_amount - 1) * 100).toFixed(1) : 0));

watch(() => props.modelValue, (open) => {
  if (!open) return;
  errors.value = {};
  preview.value = null;
  form.value = {
    description: '', credit_card_id: props.cardId ?? catalogs.activeCards[0]?.id, total_amount: null, months: 12, annual_rate: 0,
    purchase_date: today(), first_payment_date: null, paid_installments: 0, category_id: null,
  };
});

let timer;
watch(form, () => {
  clearTimeout(timer);
  timer = setTimeout(loadPreview, 350);
}, { deep: true });

async function loadPreview() {
  const f = form.value;
  if (!f.credit_card_id || !(f.total_amount > 0) || !(f.months > 0) || !f.purchase_date) {
    preview.value = null;
    return;
  }
  try {
    preview.value = (await api.post('/installment-plans/preview', { ...f, description: f.description || 'preview' })).data;
    errors.value = {};
  } catch (e) {
    preview.value = null;
    errors.value = fieldErrors(e);
  }
}

async function save() {
  saving.value = true;
  try {
    await api.post('/installment-plans', form.value);
    await catalogs.refresh();
    toast('Compra a meses registrada');
    emit('saved');
    emit('update:modelValue', false);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
