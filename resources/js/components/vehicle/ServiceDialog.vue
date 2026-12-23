<template>
  <v-dialog v-model="open" max-width="760" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ service ? 'Editar servicio' : 'Registrar servicio' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>

      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12">
              <v-btn-toggle v-model="form.kind" mandatory divided color="primary" variant="outlined" density="comfortable" class="mb-3 w-100 d-flex flex-wrap">
                <v-btn v-for="k in SERVICE_KINDS" :key="k.value" :value="k.value" class="flex-grow-1" :prepend-icon="mobile ? undefined : k.icon">
                  {{ k.title.split(' ')[0] }}
                </v-btn>
              </v-btn-toggle>
            </v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.date" label="Fecha" type="date" :error-messages="errors.date" /></v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model.number="form.odometer" label="Kilometraje" type="number" suffix="km" min="0" :error-messages="errors.odometer"
                :hint="`Último conocido: ${km(vehicle.summary.km)}`" persistent-hint />
            </v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.workshop" label="Taller / agencia" placeholder="Ej. Agencia Nissan" /></v-col>
            <v-col cols="12"><v-text-field v-model="form.description" label="Descripción (opcional)" placeholder="Ej. Servicio de 50,000 km" /></v-col>

            <!-- Conceptos -->
            <v-col cols="12">
              <v-divider class="my-2" />
              <div class="d-flex align-center mb-2">
                <div class="stat-label">¿Qué se le hizo?</div>
                <v-spacer />
                <v-chip v-if="dueSuggestions.length" size="small" color="warning" variant="tonal" prepend-icon="mdi-lightbulb-on-outline" @click="addDue">
                  Agregar los {{ dueSuggestions.length }} que tocan
                </v-chip>
              </div>
              <v-autocomplete v-model="picker" :items="planItems" item-title="name" item-value="id" label="Agregar concepto del plan"
                prepend-inner-icon="mdi-playlist-plus" density="compact" clearable hide-details class="mb-3" @update:model-value="addPlanItem">
                <template #item="{ props, item }">
                  <v-list-item v-bind="props" :prepend-icon="SYSTEMS[item.raw.system]?.icon" :subtitle="statusLabel(item.raw)" />
                </template>
              </v-autocomplete>

              <div v-for="(it, i) in form.items" :key="i" class="item-box mb-2">
                <div class="d-flex align-center ga-2">
                  <v-icon :icon="it.maintenance_item_id ? 'mdi-calendar-check' : 'mdi-wrench'" size="18"
                    :color="it.maintenance_item_id ? 'primary' : undefined" :title="it.maintenance_item_id ? 'Del plan: reinicia su contador' : 'Concepto libre'" />
                  <v-text-field v-model="it.description" density="compact" hide-details placeholder="Concepto" class="flex-grow-1" />
                  <v-text-field v-model.number="it.cost" density="compact" hide-details type="number" prefix="$" min="0" style="max-width: 140px" />
                  <v-btn icon="mdi-close" size="small" variant="text" @click="form.items.splice(i, 1)" />
                </div>
                <!-- Cuándo es el próximo -->
                <div v-if="it.maintenance_item_id || it.remind" class="d-flex align-center flex-wrap ga-1 mt-2 ml-7">
                  <span class="text-caption text-medium-emphasis mr-1"><v-icon icon="mdi-bell-ring-outline" size="14" /> Próximo en:</span>
                  <v-chip v-for="o in NEXT_OPTIONS" :key="o.months" size="small" :variant="it.next_months === o.months ? 'flat' : 'outlined'"
                    :color="it.next_months === o.months ? 'primary' : undefined" @click="it.next_months = it.next_months === o.months ? null : o.months">{{ o.title }}</v-chip>
                  <v-text-field v-model.number="it.next_months" type="number" min="1" max="240" suffix="meses" density="compact" hide-details
                    class="mini-field" placeholder="otro" />
                  <span class="text-caption text-medium-emphasis mx-1">o cada</span>
                  <v-text-field v-model.number="it.next_km" type="number" min="100" step="1000" suffix="km" density="compact" hide-details class="mini-field" placeholder="—" />
                  <span v-if="nextText(it)" class="text-caption text-primary ml-2">→ {{ nextText(it) }}</span>
                </div>
                <div v-else class="ml-7 mt-1">
                  <a href="#" class="text-caption text-primary" @click.prevent="it.remind = true"><v-icon icon="mdi-bell-plus-outline" size="14" /> Avisarme del próximo</a>
                </div>
              </div>
              <v-btn size="small" variant="text" prepend-icon="mdi-plus" @click="form.items.push({ maintenance_item_id: null, description: '', cost: null, next_months: null, next_km: null, remind: false })">
                Concepto libre (reparación, pieza...)
              </v-btn>
            </v-col>

            <v-col cols="12"><v-divider class="my-2" /></v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model.number="form.total" label="Total pagado" type="number" prefix="$" min="0" :error-messages="errors.total"
                :hint="itemsTotal ? `Suma de conceptos: ${money(itemsTotal)}` : ''" persistent-hint />
            </v-col>
            <v-col cols="6" sm="4">
              <v-text-field v-model="form.warranty_until" label="Garantía hasta (opcional)" type="date" />
            </v-col>
            <v-col cols="12"><PaymentFields v-model="pay" :errors="errors" /></v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="2" auto-grow
              placeholder="Ej. Recomendaron cambiar balatas traseras en el próximo servicio" /></v-col>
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
import { money, today } from '@/utils/format';
import { PLAN_STATUS, SERVICE_KINDS, SYSTEMS, km, paymentFromRecord, paymentPayload, planDueText } from '@/utils/vehicle';
import PaymentFields from '@/components/PaymentFields.vue';

const open = defineModel({ type: Boolean });
const props = defineProps({
  vehicle: { type: Object, required: true },
  service: { type: Object, default: null },
  preselect: { type: Array, default: () => [] }, // ids del plan a precargar (ej. "Registrar" desde un concepto)
});
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({ items: [] });
const pay = ref({});
const picker = ref(null);
let totalTouched = false;

const planItems = computed(() => props.vehicle.plan.filter((m) => m.is_active && !form.value.items.some((i) => i.maintenance_item_id === m.id)));
const dueSuggestions = computed(() => planItems.value.filter((m) => m.status === 'vencido' || m.status === 'proximo'));
const itemsTotal = computed(() => form.value.items.reduce((s, i) => s + (Number(i.cost) || 0), 0));
const statusLabel = (m) => `${PLAN_STATUS[m.status]?.label}${planDueText(m) ? ' · ' + planDueText(m) : ''}`;

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  const s = props.service;
  totalTouched = !!s;
  form.value = s
    ? { ...s, items: s.items.map((i) => ({ maintenance_item_id: i.maintenance_item_id, description: i.description, cost: i.cost, ...nextFromPlan(i.maintenance_item_id) })) }
    : { date: today(), odometer: props.vehicle.summary.km || null, kind: 'mantenimiento', workshop: '', description: '', total: null,
        warranty_until: null, notes: '', items: [] };
  if (!s) props.preselect.forEach((id) => addPlanItem(id));
  pay.value = s ? paymentFromRecord(s) : { expense: true, method: null, category_id: null };
});

// El total sigue a la suma de conceptos mientras no lo edites a mano.
watch(itemsTotal, (t) => { if (!totalTouched || !form.value.total) form.value.total = t || null; });
watch(() => form.value.total, (t) => { if (t !== itemsTotal.value && t) totalTouched = true; });

/** Opciones rápidas de "próximo en". */
const NEXT_OPTIONS = [{ months: 3, title: '3 meses' }, { months: 6, title: '6 meses' }, { months: 12, title: '1 año' }, { months: 24, title: '2 años' }];

/** Intervalo actual del concepto en el plan (de ahí parte "próximo en"). */
function nextFromPlan(id) {
  const m = id ? props.vehicle.plan.find((p) => p.id === id) : null;
  return { next_months: m?.interval_months ?? null, next_km: m?.interval_km ?? null, remind: !!m };
}

/** "jun 2027 o 70,500 km": cuándo tocará, contando desde la fecha y el km de este servicio. */
function nextText(it) {
  const parts = [];
  if (it.next_months && form.value.date) {
    const d = new Date(`${form.value.date}T00:00:00`);
    d.setMonth(d.getMonth() + Number(it.next_months));
    parts.push(d.toLocaleDateString('es-MX', { month: 'short', year: 'numeric' }));
  }
  if (it.next_km && form.value.odometer) parts.push(km(Number(form.value.odometer) + Number(it.next_km)));
  return parts.join(' o ');
}

function addPlanItem(id) {
  const m = props.vehicle.plan.find((p) => p.id === id);
  if (m && !form.value.items.some((i) => i.maintenance_item_id === id)) {
    form.value.items.push({ maintenance_item_id: m.id, description: m.name, cost: null, ...nextFromPlan(m.id) });
  }
  picker.value = null;
}
function addDue() {
  dueSuggestions.value.forEach((m) => addPlanItem(m.id));
}

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const items = form.value.items.filter((i) => i.description?.trim()).map(({ remind, next_months: nm, next_km: nk, ...i }) => ({
      ...i,
      // Solo se manda "próximo" si es del plan o si pediste que te avise.
      ...(i.maintenance_item_id || remind ? { next_months: nm || null, next_km: nk || null } : {}),
    }));
    const payload = { ...form.value, items, total: form.value.total || 0, ...paymentPayload(pay.value) };
    const { data } = props.service
      ? await api.put(`/vehicle-services/${props.service.id}`, payload)
      : await api.post(`/vehicles/${props.vehicle.id}/services`, payload);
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

<style scoped>
.item-box {
  padding: 8px 10px;
  border-radius: 8px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.mini-field {
  max-width: 110px;
  flex: 0 0 110px;
}
</style>
