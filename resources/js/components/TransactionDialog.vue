<template>
  <v-dialog v-model="ui.txDialog" max-width="560" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ form.id ? 'Editar movimiento' : 'Nuevo movimiento' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="ui.txDialog = false" />
      </v-card-title>

      <v-card-text class="px-6">
        <v-alert v-if="fromLoan" density="compact" variant="tonal" color="info" icon="mdi-hand-coin" class="mb-4">
          Este movimiento pertenece a un préstamo. Aquí solo puedes cambiar fecha, descripción, categoría y notas;
          el tipo, monto y cuenta se cambian desde <strong>Préstamos</strong>.
        </v-alert>

        <v-btn-toggle v-model="form.type" mandatory divided color="primary" variant="outlined" class="mb-5 w-100 d-flex" density="comfortable" :disabled="fromLoan">
          <v-btn v-for="(t, key) in manualTypes" :key="key" :value="key" class="flex-grow-1" :prepend-icon="mobile ? undefined : t.icon">
            {{ t.label }}
          </v-btn>
        </v-btn-toggle>

        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="7">
              <v-text-field v-model.number="form.amount" label="Monto" type="number" min="0" step="0.01" prefix="$"
                :error-messages="errors.amount" :autofocus="!fromLoan" :disabled="fromLoan" :rules="[(v) => v > 0 || 'Ingresa un monto']" />
            </v-col>
            <v-col cols="5">
              <v-text-field v-model="form.date" label="Fecha" type="date" :error-messages="errors.date" />
            </v-col>
            <v-col cols="12">
              <v-text-field v-model="form.description" :label="form.type === 'pago_tarjeta' ? 'Descripción (opcional)' : 'Descripción'"
                :placeholder="placeholder" :error-messages="errors.description" />
            </v-col>

            <v-col v-if="form.type === 'ingreso' || form.type === 'gasto'" cols="12">
              <v-autocomplete v-model="form.category_id" :items="categoryItems" item-title="name" item-value="id" label="Categoría"
                :error-messages="errors.category_id" clearable>
                <template #item="{ props, item }">
                  <v-list-item v-bind="props" :prepend-icon="item.raw.icon" :base-color="item.raw.color" />
                </template>
                <template #selection="{ item }">
                  <v-icon :icon="item.raw.icon" :color="item.raw.color" size="small" class="mr-2" />{{ item.raw.name }}
                </template>
              </v-autocomplete>
            </v-col>

            <!-- Gasto: ¿con qué pagaste? -->
            <v-col v-if="form.type === 'gasto'" cols="12">
              <v-btn-toggle v-model="payWith" mandatory density="compact" color="primary" variant="tonal" class="mb-3" :disabled="fromLoan">
                <v-btn value="account" prepend-icon="mdi-bank">Cuenta / efectivo</v-btn>
                <v-btn value="card" prepend-icon="mdi-credit-card" :disabled="!catalogs.activeCards.length">Tarjeta de crédito</v-btn>
              </v-btn-toggle>
              <v-select :disabled="fromLoan" v-if="payWith === 'account'" v-model="form.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id"
                label="Cuenta" :error-messages="errors.account_id" />
              <v-select :disabled="fromLoan" v-else v-model="form.credit_card_id" :items="cardItems" item-title="label" item-value="id"
                label="Tarjeta de crédito" :error-messages="errors.account_id || errors.credit_card_id"
                hint="¿Compra a meses? Regístrala en Compras a meses para generar las mensualidades." persistent-hint />
            </v-col>

            <!-- Deducible de impuestos -->
            <v-col v-if="form.type === 'gasto'" cols="12" class="pt-0">
              <v-alert v-if="suggestedType && !isDeductible && form.deductible_type !== 'ninguno'" density="compact" variant="tonal" color="info" icon="mdi-file-percent-outline" class="mb-2">
                Este gasto podría ser deducible en tu declaración anual.
                <v-btn size="x-small" variant="text" color="primary" @click="form.deductible_type = suggestedType">Marcar como deducible</v-btn>
              </v-alert>
              <v-switch :model-value="isDeductible" color="primary" density="compact" hide-details label="Deducible de impuestos"
                @update:model-value="(v) => (form.deductible_type = v ? suggestedType || 'medicos' : null)" />
              <v-expand-transition>
                <div v-if="isDeductible">
                  <v-select v-model="form.deductible_type" :items="DEDUCTIBLE_TYPES" label="Tipo de deducción" density="compact" class="mt-2" />
                  <v-checkbox v-model="form.has_invoice" color="primary" density="compact" hide-details label="Tengo factura a mi RFC (CFDI)" />
                  <v-alert v-if="paidCash && !CASH_OK.includes(form.deductible_type)" density="compact" variant="tonal" color="warning" icon="mdi-cash-remove" class="mt-1">
                    Pagado en efectivo no es deducible. Paga con tarjeta o transferencia.
                  </v-alert>
                </div>
              </v-expand-transition>
            </v-col>

            <v-col v-if="form.type === 'ingreso'" cols="12">
              <v-select :disabled="fromLoan" v-model="form.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id"
                label="Cuenta donde entra" :error-messages="errors.account_id" />
            </v-col>

            <template v-if="form.type === 'transferencia'">
              <v-col cols="12" sm="6">
                <v-select :disabled="fromLoan" v-model="form.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id" label="Desde" :error-messages="errors.account_id" />
              </v-col>
              <v-col cols="12" sm="6">
                <v-select :disabled="fromLoan" v-model="form.to_account_id" :items="catalogs.activeAccounts.filter((a) => a.id !== form.account_id)" item-title="name" item-value="id"
                  label="Hacia" :error-messages="errors.to_account_id" />
              </v-col>
            </template>

            <template v-if="form.type === 'pago_tarjeta'">
              <v-col cols="12" sm="6">
                <v-select :disabled="fromLoan" v-model="form.credit_card_id" :items="cardItems" item-title="label" item-value="id" label="Tarjeta" :error-messages="errors.credit_card_id" />
              </v-col>
              <v-col cols="12" sm="6">
                <v-select :disabled="fromLoan" v-model="form.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id" label="Pagas desde" :error-messages="errors.account_id" />
              </v-col>
              <v-col v-if="selectedCard" cols="12">
                <v-alert density="compact" variant="tonal" color="info" icon="mdi-information">
                  Pago para no generar intereses: <strong class="money">{{ money(selectedCard.summary.no_interest_payment) }}</strong>
                  <v-btn size="x-small" variant="text" color="primary" @click="form.amount = selectedCard.summary.no_interest_payment">Usar</v-btn>
                  <br>Deuda total: <span class="money">{{ money(selectedCard.summary.debt) }}</span>
                  <v-btn size="x-small" variant="text" color="primary" @click="form.amount = selectedCard.summary.debt">Usar</v-btn>
                </v-alert>
              </v-col>
            </template>

            <v-col cols="12">
              <v-textarea v-model="form.notes" label="Notas (opcional)" :error-messages="errors.notes" />
            </v-col>
          </v-row>
        </v-form>
      </v-card-text>

      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="form.id" color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="ui.txDialog = false">Cancelar</v-btn>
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
import { useUiStore } from '@/stores/ui';
import { TYPE_INFO, money, today } from '@/utils/format';
import { CASH_OK, DEDUCTIBLE_TYPES, SUGGEST_BY_CATEGORY } from '@/utils/tax';

const ui = useUiStore();
const catalogs = useCatalogStore();
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const payWith = ref('account');
const form = ref(blank());

function blank() {
  return {
    id: null, type: 'gasto', amount: null, date: today(), description: '', notes: '',
    category_id: null, account_id: catalogs.activeAccounts[0]?.id ?? null, to_account_id: null, credit_card_id: null,
    deductible_type: null, has_invoice: false,
  };
}

watch(() => ui.txDialog, (open) => {
  if (!open) return;
  errors.value = {};
  const src = ui.txItem;
  form.value = src
    ? { ...blank(), ...src, category_id: src.category_id, account_id: src.account_id, credit_card_id: src.credit_card_id }
    : { ...blank(), ...ui.txDefaults };
  payWith.value = form.value.type === 'gasto' && form.value.credit_card_id ? 'card' : 'account';
});

const fromLoan = computed(() => !!form.value.loan_id);
const manualTypes = computed(() => Object.fromEntries(Object.entries(TYPE_INFO).filter(([k, t]) => !t.auto || form.value.type === k)));
const categoryItems = computed(() => (form.value.type === 'ingreso' ? catalogs.incomeCategories : catalogs.expenseCategories));
const cardItems = computed(() => catalogs.activeCards.map((c) => ({ ...c, label: c.last_four ? `${c.name} •••• ${c.last_four}` : c.name })));
const selectedCard = computed(() => catalogs.cards.find((c) => c.id === form.value.credit_card_id));
const isDeductible = computed(() => !!form.value.deductible_type && form.value.deductible_type !== 'ninguno');
const suggestedType = computed(() => SUGGEST_BY_CATEGORY[catalogs.categories.find((c) => c.id === form.value.category_id)?.name] || null);
const paidCash = computed(() => payWith.value === 'account' && catalogs.accounts.find((a) => a.id === form.value.account_id)?.type === 'efectivo');
const placeholder = computed(() => ({ ingreso: 'Ej. Quincena', gasto: 'Ej. Despensa semanal', transferencia: 'Ej. Ahorro del mes' }[form.value.type] || ''));

watch(() => form.value.type, (t, old) => {
  if (old && t !== old && !categoryItems.value.some((c) => c.id === form.value.category_id)) form.value.category_id = null;
});

function payload() {
  const f = { ...form.value };
  if (f.type === 'gasto') {
    if (payWith.value === 'card') f.account_id = null;
    else f.credit_card_id = null;
  }
  if (f.type === 'ingreso') f.credit_card_id = null;
  return f;
}

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const data = payload();
    if (data.id) await api.put(`/transactions/${data.id}`, data);
    else await api.post('/transactions', data);
    toast(data.id ? 'Movimiento actualizado' : 'Movimiento registrado');
    ui.txDialog = false;
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove() {
  if (!(await ui.ask('¿Eliminar este movimiento?'))) return;
  try {
    await api.delete(`/transactions/${form.value.id}`);
    toast('Movimiento eliminado');
    ui.txDialog = false;
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
