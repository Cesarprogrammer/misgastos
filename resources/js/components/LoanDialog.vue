<template>
  <v-dialog :model-value="modelValue" max-width="760" :fullscreen="mobile" scrollable @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ editing ? 'Editar préstamo' : 'Nuevo préstamo' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="emit('update:modelValue', false)" />
      </v-card-title>

      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.name" label="Nombre" placeholder="Ej. Préstamo personal, Auto, Tío Juan" :error-messages="errors.name"
                :rules="[(v) => !!v || 'Requerido']" />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.lender" label="¿Quién te prestó? (opcional)" placeholder="Ej. BBVA, Didi, mi hermana" />
            </v-col>
            <v-col cols="12">
              <v-select v-model="form.lender_type" :items="LENDER_TYPES" label="Tipo de prestamista">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template>
              </v-select>
            </v-col>

            <v-col v-if="locked" cols="12">
              <v-alert type="info" variant="tonal" density="compact">
                Este préstamo ya tiene abonos a capital, así que el monto, la tasa y el plazo ya no se pueden cambiar. Puedes editar el nombre, el prestamista, el color y las notas.
              </v-alert>
            </v-col>
            <template v-else>
              <v-col cols="12"><v-divider class="mb-3" /><div class="stat-label mb-2">Condiciones del préstamo</div></v-col>
              <v-col v-if="editing" cols="12">
                <v-alert type="info" variant="tonal" density="compact" class="mb-2">
                  Si cambias las condiciones, la tabla de pagos se recalcula. Los pagos que ya registraste se conservan con sus movimientos.
                </v-alert>
              </v-col>
              <v-col cols="12" sm="4">
                <v-text-field v-model.number="form.principal" label="Monto prestado" type="number" prefix="$" min="0"
                  :error-messages="errors.principal" :rules="[(v) => v > 0 || 'Ingresa el monto']" />
              </v-col>
              <v-col cols="6" sm="4">
                <v-select v-model="form.frequency" :items="LOAN_FREQUENCIES" label="Pagos" />
              </v-col>
              <v-col cols="6" sm="4">
                <v-text-field v-model.number="form.term" :label="`Número de pagos (${freq.plural})`" type="number" min="1"
                  :error-messages="errors.term" :hint="termHint" persistent-hint :rules="[(v) => v >= 1 || 'Mínimo 1']" />
              </v-col>

              <v-col cols="12">
                <v-btn-toggle v-model="knows" mandatory density="compact" variant="outlined" divided color="primary" class="mb-3">
                  <v-btn value="rate" prepend-icon="mdi-percent">Conozco la tasa</v-btn>
                  <v-btn value="payment" prepend-icon="mdi-cash">Solo sé cuánto pago</v-btn>
                </v-btn-toggle>
              </v-col>
              <v-col v-if="knows === 'rate'" cols="12" sm="4">
                <v-text-field v-model.number="form.annual_rate" label="Tasa de interés anual" type="number" suffix="%" min="0"
                  hint="0 si no te cobran intereses" persistent-hint :error-messages="errors.annual_rate" />
              </v-col>
              <v-col v-else cols="12" sm="4">
                <v-text-field v-model.number="form.payment" :label="`Pago por ${freq.per}`" type="number" prefix="$" min="0"
                  :error-messages="errors.payment" hint="Calculamos la tasa real" persistent-hint />
              </v-col>
              <v-col cols="6" sm="4">
                <v-text-field v-model.number="form.opening_fee" label="Comisión por apertura" type="number" prefix="$" min="0"
                  hint="Se descuenta del depósito" persistent-hint />
              </v-col>
              <v-col cols="6" sm="4" class="d-flex align-center">
                <v-switch v-model="form.with_iva" label="Intereses + IVA" color="primary" hide-details density="compact"
                  title="Bancos y financieras en México cobran IVA (16%) sobre los intereses" />
              </v-col>

              <v-col cols="6" sm="4">
                <v-text-field v-model="form.start_date" label="Fecha en que lo recibiste" type="date" :error-messages="errors.start_date" />
              </v-col>
              <v-col cols="6" sm="4">
                <v-text-field v-model="form.first_payment_date" label="Primer pago" type="date" clearable
                  :hint="form.first_payment_date ? '' : `Por defecto: ${preview ? date(preview.first_payment_date) : 'un periodo después'}`" persistent-hint
                  :error-messages="errors.first_payment_date" />
              </v-col>
              <v-col v-if="pastPayments > 0 || editing" cols="12" sm="4">
                <v-text-field v-model.number="form.paid_payments" label="Pagos que ya hiciste" type="number" min="0" :max="form.term"
                  :hint="pastPayments > 0 ? `Según las fechas, deberías llevar ${pastPayments}` : ''" persistent-hint />
              </v-col>
              <v-col cols="12" sm="8">
                <v-select v-model="form.deposit_account_id" :items="accountItems" item-title="name" item-value="id"
                  label="¿En qué cuenta recibiste el dinero?" hint="Suma el dinero a esa cuenta (no cuenta como ingreso)" persistent-hint />
              </v-col>
            </template>

            <v-col cols="12" class="mt-2"><ColorIconPicker v-model:color="form.color" :with-icon="false" /></v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="2" auto-grow /></v-col>
          </v-row>
        </v-form>

        <v-card v-if="!locked && preview" variant="tonal" color="primary" class="pa-4 mt-2">
          <v-row dense>
            <v-col cols="6" sm="3"><div class="stat-label">Pago por {{ freq.per }}</div><div class="text-h6 money">{{ money(preview.payment) }}</div></v-col>
            <v-col cols="6" sm="3"><div class="stat-label">Tasa anual</div><div class="text-h6">{{ preview.annual_rate }}%</div></v-col>
            <v-col cols="6" sm="3"><div class="stat-label">Intereses totales</div><div class="text-h6 money">{{ money(preview.total_interest) }}</div></v-col>
            <v-col cols="6" sm="3"><div class="stat-label">Pagarás en total</div><div class="text-h6 money">{{ money(preview.total + (form.opening_fee || 0)) }}</div></v-col>
          </v-row>
          <div class="text-body-2 mt-2">
            Por cada $100 prestados pagas <strong>{{ money(costPer100) }}</strong>.
            <span v-if="preview.cat !== null"> Costo anual efectivo aprox.: <strong>{{ preview.cat }}%</strong>.</span>
            <span v-if="form.frequency !== 'mensual'"> Equivale a ~{{ money(preview.monthly_equivalent) }} al mes.</span>
            Terminas de pagar el {{ date(preview.rows.at(-1)?.due_date) }}.
          </div>
          <v-alert v-if="preview.cat > 60" type="warning" variant="tonal" density="compact" class="mt-3">
            Es un préstamo caro. Compara con otras opciones (crédito de nómina, banco, cooperativa) antes de firmar.
          </v-alert>
        </v-card>
        <v-alert v-else-if="!locked && previewError" type="error" variant="tonal" density="compact" class="mt-2">{{ previewError }}</v-alert>
      </v-card-text>

      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import ColorIconPicker from '@/components/ColorIconPicker.vue';
import { LENDER_TYPES, LOAN_FREQUENCIES, date, money, parseDate, today } from '@/utils/format';

const props = defineProps({ modelValue: Boolean, loan: Object });
const emit = defineEmits(['update:modelValue', 'saved']);
const { mobile } = useDisplay();
const catalogs = useCatalogStore();

const formRef = ref();
const form = ref(blank());
const knows = ref('rate');
const errors = ref({});
const saving = ref(false);
const preview = ref(null);
const previewError = ref('');
const editing = computed(() => !!props.loan?.id);
// Con abonos a capital la tabla ya se recalculó: solo se editan datos descriptivos.
const locked = computed(() => editing.value && (props.loan?.summary?.extra_paid ?? 0) > 0);

function blank() {
  return {
    name: '', lender: '', lender_type: 'banco', principal: null, frequency: 'mensual', term: 12, annual_rate: null, payment: null,
    with_iva: true, opening_fee: 0, start_date: today(), first_payment_date: null, paid_payments: 0, deposit_account_id: null,
    color: '#0F9D8A', notes: '',
  };
}

watch(() => props.modelValue, (open) => {
  if (!open) return;
  errors.value = {};
  preview.value = null;
  previewError.value = '';
  knows.value = 'rate';
  form.value = props.loan
    ? { ...blank(), ...props.loan, paid_payments: props.loan.summary?.paid_count ?? 0, deposit_account_id: props.loan.deposit_account_id ?? null }
    : blank();
});

const freq = computed(() => LOAN_FREQUENCIES.find((f) => f.value === form.value.frequency));
const termHint = computed(() => {
  const months = (form.value.term || 0) * 12 / freq.value.perYear;
  return months >= 12 ? `≈ ${(months / 12).toFixed(1).replace('.0', '')} año(s)` : `≈ ${Math.round(months)} mes(es)`;
});
const accountItems = computed(() => [{ id: null, name: 'No registrar el depósito' }, ...catalogs.activeAccounts]);
const costPer100 = computed(() => (preview.value ? 100 + (preview.value.total_cost / form.value.principal) * 100 : 0));

/** Pagos cuya fecha ya pasó (para préstamos que registras a medio camino). */
const pastPayments = computed(() => {
  if (!preview.value) return 0;
  const t = parseDate(today());
  return preview.value.rows.filter((r) => parseDate(r.due_date) < t).length;
});
watch(pastPayments, (n) => { if (!editing.value) form.value.paid_payments = n; });
// Familiares y amigos no cobran IVA sobre intereses.
watch(() => form.value.lender_type, (t, old) => { if (!editing.value && old && t !== old) form.value.with_iva = !['familiar', 'otro'].includes(t); });

function terms() {
  const f = form.value;
  return {
    principal: f.principal, term: f.term, frequency: f.frequency, with_iva: f.with_iva, opening_fee: f.opening_fee || 0,
    start_date: f.start_date, first_payment_date: f.first_payment_date || null,
    annual_rate: knows.value === 'rate' ? (f.annual_rate ?? 0) : null,
    payment: knows.value === 'payment' ? f.payment : null,
  };
}

let timer;
watch(() => [editing.value, knows.value, JSON.stringify(terms())], () => {
  if (locked.value || !props.modelValue) return;
  clearTimeout(timer);
  const t = terms();
  if (!(t.principal > 0) || !(t.term >= 1) || (knows.value === 'payment' && !(t.payment > 0))) {
    preview.value = null;
    return;
  }
  timer = setTimeout(async () => {
    try {
      preview.value = (await api.post('/loans/preview', t)).data;
      previewError.value = '';
    } catch (e) {
      preview.value = null;
      previewError.value = errorMessage(e);
    }
  }, 350);
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const f = form.value;
    let data;
    const meta = { name: f.name, lender: f.lender, lender_type: f.lender_type, color: f.color, notes: f.notes };
    if (locked.value) {
      data = (await api.put(`/loans/${f.id}`, meta)).data;
    } else if (editing.value) {
      data = (await api.put(`/loans/${f.id}`, { ...terms(), ...meta, paid_payments: f.paid_payments || 0, deposit_account_id: f.deposit_account_id })).data;
      await catalogs.refresh();
    } else {
      data = (await api.post('/loans', { ...terms(), name: f.name, lender: f.lender, lender_type: f.lender_type, color: f.color, notes: f.notes,
        paid_payments: f.paid_payments || 0, deposit_account_id: f.deposit_account_id })).data;
      await catalogs.refresh();
    }
    toast(editing.value ? 'Préstamo actualizado' : 'Préstamo registrado');
    emit('update:modelValue', false);
    emit('saved', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
