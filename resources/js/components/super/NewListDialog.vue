<template>
  <v-dialog v-model="open" max-width="620" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        Nueva lista de compra
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="7"><v-text-field v-model="form.name" label="Nombre" :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" /></v-col>
            <v-col cols="12" sm="5"><v-text-field v-model="form.date" type="date" label="Fecha" :error-messages="errors.date" /></v-col>
          </v-row>

          <div class="stat-label mb-2">¿Cómo quieres empezar?</div>
          <v-radio-group v-model="mode" hide-details class="mb-2">
            <v-radio value="auto" :disabled="!products">
              <template #label>
                <div class="py-1">
                  <div class="font-weight-medium">Armarla sola <v-chip size="x-small" color="primary" variant="tonal" class="ml-1">recomendado</v-chip></div>
                  <div class="text-caption text-medium-emphasis">Mete tus básicos ★ y lo que ya te toca comprar según cada cuánto lo compras.</div>
                </div>
              </template>
            </v-radio>
            <v-radio v-if="copyOptions.length" value="copy">
              <template #label>
                <div class="py-1">
                  <div class="font-weight-medium">Copiar otra compra</div>
                  <div class="text-caption text-medium-emphasis">Los mismos productos y cantidades de una compra anterior.</div>
                </div>
              </template>
            </v-radio>
            <v-radio value="empty">
              <template #label>
                <div class="py-1">
                  <div class="font-weight-medium">Empezar vacía</div>
                  <div class="text-caption text-medium-emphasis">Tú eliges producto por producto.</div>
                </div>
              </template>
            </v-radio>
          </v-radio-group>

          <!-- Personas en casa (solo la primera vez) -->
          <v-alert v-if="mode === 'auto' && preview && !preview.household_size" type="info" variant="tonal" density="compact" class="mb-3">
            <div class="mb-2">¿Cuántas personas viven en tu casa? Así ajusto las cantidades de comida (lo de limpieza no cambia).</div>
            <div class="d-flex flex-wrap ga-2">
              <v-btn v-for="n in 6" :key="n" size="small" variant="outlined" :loading="savingSize === n" @click="setHousehold(n)">{{ n }}{{ n === 6 ? '+' : '' }}</v-btn>
            </div>
          </v-alert>

          <!-- Vista previa automática -->
          <template v-if="mode === 'auto'">
            <div v-if="loadingPreview" class="text-center py-6"><v-progress-circular indeterminate color="primary" /></div>
            <template v-else-if="preview">
              <div class="d-flex align-center mb-2">
                <span class="font-weight-medium">Entran {{ preview.due.length }} producto{{ preview.due.length === 1 ? '' : 's' }}</span>
                <v-chip v-if="preview.household_size" size="x-small" variant="tonal" class="ml-2" prepend-icon="mdi-account-group">
                  {{ preview.household_size }} persona{{ preview.household_size === 1 ? '' : 's' }}
                </v-chip>
                <v-spacer />
                <span class="money font-weight-medium">~ {{ money(preview.total) }}</span>
              </div>
              <div v-if="!preview.due.length" class="text-body-2 text-medium-emphasis mb-2">
                Por ahora no te toca nada. Marca tus básicos con ★ en "Mis productos" o elige "Empezar vacía".
              </div>
              <v-list density="compact" class="preview-list border rounded mb-2">
                <v-list-item v-for="p in preview.due" :key="p.product_id" :prepend-icon="areaInfo(p.area).icon" :base-color="areaInfo(p.area).color">
                  <v-list-item-title>
                    {{ p.label || p.name }} <span class="text-medium-emphasis">· {{ qtyText(p.qty, p.unit) }}</span>
                  </v-list-item-title>
                  <v-list-item-subtitle>{{ p.reason }}</v-list-item-subtitle>
                  <template #append>
                    <span class="money text-caption">{{ p.estimated_price ? '~ ' + money(p.estimated_price * p.qty) : 'sin precio' }}</span>
                  </template>
                </v-list-item>
              </v-list>
              <div v-if="preview.no_price" class="text-caption text-medium-emphasis mb-2">
                {{ preview.no_price }} sin precio todavía: el total sube cuando les pongas precio.
              </div>
              <v-expansion-panels v-if="preview.later.length" variant="accordion" class="mb-2">
                <v-expansion-panel>
                  <v-expansion-panel-title class="text-body-2">Aún no te toca ({{ preview.later.length }}) · puedes agregarlos tú en la lista</v-expansion-panel-title>
                  <v-expansion-panel-text>
                    <div v-for="p in preview.later" :key="p.product_id" class="d-flex text-body-2 py-1">
                      <span>{{ p.label || p.name }}</span><v-spacer />
                      <span class="text-medium-emphasis">en {{ p.due_in }} día{{ p.due_in === 1 ? '' : 's' }}</span>
                    </div>
                  </v-expansion-panel-text>
                </v-expansion-panel>
              </v-expansion-panels>
              <div class="text-caption text-medium-emphasis">
                Después puedes quitar, agregar o cambiar cantidades. Para que acierte más, en cada producto pon "Cada cuánto lo compras";
                con 3 compras cerradas el sistema aprende tu ritmo solo.
              </div>
            </template>
          </template>

          <v-select v-if="mode === 'copy'" v-model="form.copy_from_id" :items="copyOptions" label="¿Cuál compra copio?"
            :error-messages="errors.copy_from_id" :rules="[(v) => !!v || 'Elige una compra']" />
          <v-switch v-if="mode === 'empty' && basics" v-model="form.include_basics" color="primary" inset density="compact" hide-details
            :label="`Agregar mis básicos ★ (${basics})`" />
          <v-alert v-if="!products" type="info" variant="tonal" density="compact" class="mt-2">
            Aún no tienes productos. Carga el catálogo sugerido en "Mis productos" para que la lista se pueda armar sola.
          </v-alert>
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" @click="open = false">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" @click="save">
          {{ mode === 'auto' && preview?.due.length ? `Crear con ${preview.due.length} productos` : 'Crear lista' }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { date, money, today } from '@/utils/format';
import { areaInfo, qtyText } from '@/utils/super';

const open = defineModel({ type: Boolean });
const props = defineProps({
  suggestedName: { type: String, default: '' },
  basics: { type: Number, default: 0 },
  products: { type: Number, default: 0 },
  lists: { type: Array, default: () => [] },
});
const emit = defineEmits(['created', 'household']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});
const mode = ref('auto');
const preview = ref(null);
const loadingPreview = ref(false);
const savingSize = ref(null);

const copyOptions = computed(() => props.lists.filter((l) => l.totals.items > 0).slice(0, 12)
  .map((l) => ({ value: l.id, title: `${l.name} · ${date(l.date)} (${l.totals.items} productos)` })));

async function loadPreview() {
  loadingPreview.value = true;
  try {
    preview.value = (await api.get('/shopping-lists/suggest', { params: { date: form.value.date } })).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loadingPreview.value = false;
  }
}

async function setHousehold(n) {
  savingSize.value = n;
  try {
    const { data } = await api.post('/products/household', { size: n, rescale: true });
    emit('household', data);
    await loadPreview();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    savingSize.value = null;
  }
}

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  preview.value = null;
  form.value = { name: props.suggestedName, date: today(), include_basics: props.basics > 0, copy_from_id: null };
  mode.value = props.products ? 'auto' : 'empty';
  if (mode.value === 'auto') loadPreview();
});
watch(mode, (m) => { if (open.value && m === 'auto' && !preview.value) loadPreview(); });
watch(() => form.value.date, (d, old) => { if (open.value && old && d && mode.value === 'auto') loadPreview(); });

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  const payload = {
    name: form.value.name,
    date: form.value.date,
    auto: mode.value === 'auto',
    include_basics: mode.value === 'empty' && form.value.include_basics,
    copy_from_id: mode.value === 'copy' ? form.value.copy_from_id : null,
  };
  try {
    const { data } = await api.post('/shopping-lists', payload);
    open.value = false;
    emit('created', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>

<style scoped>
.preview-list { max-height: 320px; overflow-y: auto; }
</style>
