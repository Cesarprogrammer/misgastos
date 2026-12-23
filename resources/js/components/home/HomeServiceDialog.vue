<template>
  <v-dialog v-model="open" max-width="760" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ service ? 'Editar servicio' : 'Registrar servicio o trabajo' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="4"><v-text-field v-model="form.date" label="Fecha" type="date" :error-messages="errors.date" /></v-col>
            <v-col cols="12" sm="8">
              <div class="d-flex ga-2">
                <v-autocomplete v-model="form.provider_id" :items="providerItems" item-title="label" item-value="id" label="¿Quién lo hizo?" clearable class="flex-grow-1">
                  <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="tradeInfo(item.raw.trade).icon" :subtitle="item.raw.phone" /></template>
                </v-autocomplete>
                <v-btn icon="mdi-account-plus" variant="tonal" title="Nuevo proveedor" @click="providerDialog = true" />
              </div>
            </v-col>
            <v-col cols="12"><v-text-field v-model="form.description" label="Descripción (opcional)" placeholder="Ej. Mantenimiento de minisplits" /></v-col>

            <v-col cols="12">
              <v-divider class="my-2" />
              <div class="d-flex align-center mb-2">
                <div class="stat-label">¿Qué se hizo?</div><v-spacer />
                <v-chip v-if="dueSuggestions.length" size="small" color="warning" variant="tonal" prepend-icon="mdi-lightbulb-on-outline" @click="addDue">
                  Agregar los {{ dueSuggestions.length }} que tocan
                </v-chip>
              </div>
              <v-autocomplete v-model="picker" :items="planItems" item-title="label" item-value="id" label="Agregar del plan de mantenimiento"
                prepend-inner-icon="mdi-playlist-plus" density="compact" clearable hide-details class="mb-3" @update:model-value="addPlanItem">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="AREAS[item.raw.area]?.icon" :subtitle="statusText(item.raw)" /></template>
              </v-autocomplete>
              <div v-for="(it, i) in form.items" :key="i" class="d-flex align-center ga-2 mb-2">
                <v-icon :icon="it.maintenance_item_id ? 'mdi-calendar-check' : 'mdi-wrench'" size="18" :color="it.maintenance_item_id ? 'primary' : undefined" />
                <v-text-field v-model="it.description" density="compact" hide-details placeholder="Concepto" class="flex-grow-1" />
                <v-text-field v-model.number="it.cost" density="compact" hide-details type="number" prefix="$" min="0" style="max-width: 140px" />
                <v-btn icon="mdi-close" size="small" variant="text" @click="form.items.splice(i, 1)" />
              </div>
              <v-btn size="small" variant="text" prepend-icon="mdi-plus" @click="form.items.push({ maintenance_item_id: null, description: '', cost: null })">
                Concepto libre (reparación, pieza, material...)
              </v-btn>
            </v-col>

            <v-col cols="12"><v-divider class="my-2" /></v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model.number="form.total" label="Total pagado" type="number" prefix="$" min="0" :error-messages="errors.total"
                :hint="itemsTotal ? `Suma de conceptos: ${money(itemsTotal)}` : ''" persistent-hint />
            </v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.warranty_until" label="Garantía hasta (opcional)" type="date" clearable /></v-col>
            <v-col cols="12"><PaymentFields v-model="pay" :errors="errors" default-category="Vivienda / Renta" /></v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="2" auto-grow placeholder="Ej. Recomendó cambiar el capacitor el próximo año" /></v-col>
          </v-row>
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" @click="open = false">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
      </v-card-actions>
    </v-card>

    <ProviderDialog v-model="providerDialog" @saved="onProvider" />
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { money, today } from '@/utils/format';
import { AREAS, homeDueText, tradeInfo } from '@/utils/home';
import { paymentFromRecord, paymentPayload } from '@/utils/vehicle';
import PaymentFields from '@/components/PaymentFields.vue';
import ProviderDialog from './ProviderDialog.vue';

const open = defineModel({ type: Boolean });
const props = defineProps({
  home: { type: Object, required: true },
  service: { type: Object, default: null },
  preselect: { type: Array, default: () => [] },
  providers: { type: Array, default: () => [] },
});
const emit = defineEmits(['saved', 'provider-added']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({ items: [] });
const pay = ref({});
const picker = ref(null);
const providerDialog = ref(false);
let totalTouched = false;

const providerItems = computed(() => props.providers.map((p) => ({ ...p, label: `${p.name} · ${tradeInfo(p.trade).title}` })));
const label = (m) => (m.equipment_name ? `${m.name} (${m.equipment_name})` : m.name);
const planItems = computed(() => props.home.plan
  .filter((m) => m.status !== 'inactivo' && !form.value.items.some((i) => i.maintenance_item_id === m.id))
  .map((m) => ({ ...m, label: label(m) })));
const dueSuggestions = computed(() => planItems.value.filter((m) => m.status === 'vencido' || m.status === 'proximo'));
const itemsTotal = computed(() => form.value.items.reduce((s, i) => s + (Number(i.cost) || 0), 0));
const statusText = (m) => (m.status === 'sin_registro' ? 'Sin registro' : homeDueText(m));

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  const s = props.service;
  totalTouched = !!s;
  form.value = s
    ? { ...s, items: s.items.map((i) => ({ maintenance_item_id: i.maintenance_item_id, description: i.description, cost: i.cost })) }
    : { date: today(), provider_id: null, description: '', total: null, warranty_until: null, notes: '', items: [] };
  if (!s) props.preselect.forEach((id) => addPlanItem(id));
  pay.value = s ? paymentFromRecord(s) : { expense: true, method: null, category_id: null };
});

watch(itemsTotal, (t) => { if (!totalTouched || !form.value.total) form.value.total = t || null; });
watch(() => form.value.total, (t) => { if (t !== itemsTotal.value && t) totalTouched = true; });

function addPlanItem(id) {
  const m = props.home.plan.find((p) => p.id === id);
  if (m && !form.value.items.some((i) => i.maintenance_item_id === id)) {
    form.value.items.push({ maintenance_item_id: m.id, description: label(m), cost: null });
  }
  picker.value = null;
}
function addDue() {
  dueSuggestions.value.forEach((m) => addPlanItem(m.id));
}
function onProvider(p) {
  emit('provider-added', p);
  form.value.provider_id = p.id;
}

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const payload = { ...form.value, items: form.value.items.filter((i) => i.description?.trim()), total: form.value.total || 0, ...paymentPayload(pay.value) };
    const { data } = props.service
      ? await api.put(`/home-services/${props.service.id}`, payload)
      : await api.post(`/homes/${props.home.id}/services`, payload);
    toast(props.service ? 'Servicio actualizado' : 'Servicio registrado');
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
