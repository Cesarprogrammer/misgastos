<template>
  <v-dialog v-model="open" max-width="640" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ mortgage ? 'Editar crédito' : 'Agregar crédito de la casa' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-alert v-if="form.lender === 'infonavit'" type="info" variant="tonal" density="compact" class="mb-4" icon="mdi-information-outline">
          Todos estos datos vienen en tu <b>estado de cuenta</b> de <b>Mi Cuenta Infonavit</b> (micuenta.infonavit.org.mx → Mi crédito).
          Si no tienes alguno, déjalo vacío y lo completas después.
        </v-alert>
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="6"><v-select v-model="form.lender" :items="LENDERS" label="¿Con quién es el crédito?" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.credit_number" label="Número de crédito (opcional)" /></v-col>

            <template v-if="!mortgage">
              <v-col cols="12"><div class="stat-label mt-2">Saldo actual</div></v-col>
              <v-col cols="12" sm="6">
                <v-text-field v-model.number="form.balance" label="Saldo que debes" type="number" prefix="$" min="0" :rules="[(v) => v > 0 || 'Indica tu saldo']"
                  hint="El “saldo de tu crédito” en el estado de cuenta" persistent-hint />
              </v-col>
              <v-col cols="12" sm="6"><v-text-field v-model="form.balance_date" label="Fecha del estado de cuenta" type="date" /></v-col>
            </template>

            <v-col cols="12"><div class="stat-label mt-2">Pagos</div></v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model.number="form.payment" :label="form.payment_method === 'nomina' ? 'Descuento mensual' : 'Pago mensual'" type="number" prefix="$" min="0"
                :error-messages="errors.payment" :rules="[(v) => v > 0 || 'Requerido']"
                :hint="form.payment_method === 'nomina' ? 'Si te descuentan por quincena o bimestre, conviértelo a mes' : ''" persistent-hint />
            </v-col>
            <v-col cols="12" sm="6">
              <v-btn-toggle v-model="form.payment_method" density="comfortable" variant="outlined" divided color="primary" mandatory class="mt-1">
                <v-btn value="nomina" prepend-icon="mdi-briefcase-outline">Por nómina</v-btn>
                <v-btn value="directo" prepend-icon="mdi-cash">Pago directo</v-btn>
              </v-btn-toggle>
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model.number="form.annual_rate" label="Tasa de interés anual" type="number" suffix="%" min="0" step="0.01" :error-messages="errors.annual_rate"
                :rules="[(v) => v !== null && v !== '' || 'Requerido']" hint="En Infonavit en pesos va de 1.9% a 10.45% según tu salario" persistent-hint />
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model.number="form.insurance" label="Seguros y cuota de administración" type="number" prefix="$" min="0"
                hint="Parte del pago que no baja la deuda (opcional)" persistent-hint />
            </v-col>
            <v-col v-if="form.lender === 'infonavit' || form.lender === 'cofinavit'" cols="12">
              <v-text-field v-model.number="form.employer_contribution" label="Aportación de tu patrón al mes (opcional)" type="number" prefix="$" min="0"
                hint="Mientras tengas el crédito, el 5% de tu salario que aporta tu patrón se abona a tu deuda. Viene como “aportaciones patronales” en el estado de cuenta (si es bimestral, divídela entre 2)."
                persistent-hint />
            </v-col>

            <v-col cols="12"><div class="stat-label mt-2">Datos del crédito (opcional)</div></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model.number="form.original_amount" label="Monto que te prestaron" type="number" prefix="$" min="0" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.start_date" label="Inicio del crédito" type="date" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model.number="form.term_years" label="Plazo" type="number" suffix="años" min="1" max="50" step="1" /></v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="2" auto-grow /></v-col>
            <v-col v-if="mortgage" cols="12"><v-switch v-model="form.is_active" color="primary" inset hide-details label="Crédito vigente (apágalo cuando lo termines de pagar)" /></v-col>
          </v-row>
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="mortgage" variant="text" color="error" prepend-icon="mdi-delete-outline" @click="remove">Eliminar</v-btn>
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
import { useUiStore } from '@/stores/ui';
import { today } from '@/utils/format';
import { LENDERS } from '@/utils/home';

/** Alta/edición del crédito hipotecario. Al crearlo se captura el saldo del último estado de cuenta. */
const open = defineModel({ type: Boolean });
const props = defineProps({
  home: { type: Object, required: true },
  mortgage: { type: Object, default: null },
});
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();
const ui = useUiStore();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  form.value = props.mortgage
    ? { ...props.mortgage, term_years: props.mortgage.term_months ? Math.round((props.mortgage.term_months / 12) * 10) / 10 : null }
    : { lender: 'infonavit', currency: 'pesos', credit_number: '', balance: null, balance_date: today(), payment: null, payment_method: 'nomina',
      annual_rate: null, insurance: null, employer_contribution: null, original_amount: null, start_date: null, term_years: null, notes: '', is_active: true };
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    // El plazo se captura en años y se guarda en meses.
    const { term_years: years, ...rest } = form.value;
    const payload = { ...rest, term_months: years ? Math.round(years * 12) : null };
    const { data } = props.mortgage
      ? await api.put(`/home-mortgages/${props.mortgage.id}`, payload)
      : await api.post(`/homes/${props.home.id}/mortgages`, payload);
    toast(props.mortgage ? 'Crédito actualizado' : 'Crédito agregado');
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
  if (!(await ui.ask('¿Eliminar el crédito?', 'Se borran sus saldos capturados. No afecta tus movimientos.'))) return;
  try {
    const { data } = await api.delete(`/home-mortgages/${props.mortgage.id}`);
    open.value = false;
    emit('saved', data);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
