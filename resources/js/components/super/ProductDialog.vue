<template>
  <v-dialog v-model="open" max-width="620" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ product ? product.name : 'Nuevo producto' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="7">
              <v-text-field v-model="form.name" label="Producto" placeholder="Ej. Detergente en polvo" :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" />
            </v-col>
            <v-col cols="12" sm="5">
              <v-combobox v-model="form.presentation" :items="product?.guide?.sizes || []" label="Tamaño que compras" placeholder="Ej. 3 kg, 1 L, 12 rollos" :error-messages="errors.presentation" />
            </v-col>
            <v-col cols="12">
              <v-combobox v-model="form.brand" :items="brandOptions" label="Marca u opción preferida" clearable :error-messages="errors.brand"
                hint="Se usa por defecto en tus listas. Las opciones van de la más a la menos saludable." persistent-hint>
                <template #item="{ props, item }">
                  <v-list-item v-bind="props" :subtitle="item.raw.subtitle">
                    <template #prepend><v-icon :icon="HEALTH[item.raw.level]?.icon || 'mdi-tag-outline'" :color="HEALTH[item.raw.level]?.color" /></template>
                  </v-list-item>
                </template>
              </v-combobox>
            </v-col>
            <v-col cols="12" sm="6">
              <v-select v-model="form.area" :items="AREA_ITEMS" label="Área">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" :base-color="item.raw.color" /></template>
              </v-select>
            </v-col>
            <v-col cols="6" sm="3"><v-select v-model="form.unit" :items="UNITS" label="Se vende por" /></v-col>
            <v-col cols="6" sm="3">
              <v-text-field v-model.number="form.default_qty" type="number" min="0" step="0.25" label="Cuánto compras" :suffix="form.unit" :error-messages="errors.default_qty" />
            </v-col>
            <v-col cols="12" sm="6">
              <v-select v-model="form.every_fortnights" :items="FREQUENCIES" label="Cada cuánto lo compras" :error-messages="errors.every_fortnights"
                hint="Para armar tu lista sola: solo entra cuando ya te toca. Si lo compras seguido, el sistema aprende tu ritmo." persistent-hint />
            </v-col>
          </v-row>
          <v-switch v-model="form.is_basic" color="primary" inset density="compact" hide-details
            label="Es de mis básicos (se agrega solo a cada lista nueva)" />
          <v-switch v-if="product" v-model="form.is_active" color="primary" inset density="compact" hide-details label="Activo (lo sigo comprando)" />

          <!-- Precio inicial al crear -->
          <template v-if="!product">
            <div class="stat-label mt-4 mb-1">Precio que conoces (opcional)</div>
            <v-row dense>
              <v-col cols="6"><v-text-field v-model.number="price.price" type="number" min="0" step="0.5" label="Precio" prefix="$" :error-messages="errors.price" /></v-col>
              <v-col cols="6"><StoreSelect v-model="price.store_id" :stores="stores" @created="(s) => emit('store-added', s)" /></v-col>
            </v-row>
          </template>
          <v-textarea v-model="form.notes" label="Notas" rows="1" auto-grow placeholder="Ej. La marca X rinde más" class="mt-2" />
        </v-form>

        <!-- Historial de precios -->
        <template v-if="product && detail">
          <v-divider class="my-3" />
          <div class="d-flex align-center mb-2">
            <div class="stat-label">Historial de precios</div>
            <v-spacer />
            <v-chip v-if="detail.price.change" :color="detail.price.change.pct > 0 ? 'error' : 'success'" size="small" variant="tonal">
              {{ detail.price.change.pct > 0 ? '+' : '' }}{{ detail.price.change.pct }}% desde {{ shortDate(detail.price.change.from_date) }}
            </v-chip>
          </div>
          <div v-if="detail.price.by_store.length > 1" class="d-flex flex-wrap ga-2 mb-3">
            <v-chip v-for="s in sortedByStore" :key="s.store_id ?? 'x'" size="small" :variant="s.store_id === detail.price.cheapest?.store_id ? 'flat' : 'tonal'"
              :color="s.store_id === detail.price.cheapest?.store_id ? 'success' : undefined">
              {{ storeName(s.store_id) }}: {{ money(s.price) }}
            </v-chip>
          </div>
          <div v-if="detail.price.by_brand.length" class="mb-3">
            <div class="text-caption text-medium-emphasis mb-1">Último precio por marca</div>
            <div class="d-flex flex-wrap ga-2">
              <v-chip v-for="(b, k) in detail.price.by_brand" :key="b.brand" size="small" :variant="k === 0 && detail.price.by_brand.length > 1 ? 'flat' : 'tonal'"
                :color="k === 0 && detail.price.by_brand.length > 1 ? 'success' : undefined" prepend-icon="mdi-tag-outline">
                {{ b.brand }} {{ b.presentation }}: {{ money(b.price) }}
              </v-chip>
            </div>
          </div>
          <ChartView v-if="detail.history.filter((x) => !x.is_reference).length > 1" type="line" :data="chart" :height="160" class="mb-2" />
          <v-table density="compact">
            <tbody>
              <tr v-for="h in detail.history.slice(0, 12)" :key="h.id">
                <td>{{ date(h.date) }}</td>
                <td>{{ h.is_reference ? '—' : h.store?.name || 'Sin tienda' }}<div v-if="h.brand || h.presentation" class="text-caption text-medium-emphasis">{{ [h.brand, h.presentation].filter(Boolean).join(' · ') }}</div></td>
                <td class="text-end money">{{ money(h.price) }}</td>
                <td class="text-caption text-medium-emphasis">{{ h.is_reference ? 'aproximado' : h.shopping_list_id ? 'compra' : 'anotado' }}</td>
                <td class="text-end" style="width: 40px">
                  <v-btn v-if="!h.shopping_list_id" icon="mdi-delete" size="x-small" variant="text" @click="removePrice(h)" />
                </td>
              </tr>
              <tr v-if="!detail.history.length"><td class="text-medium-emphasis">Aún no hay precios. Se guardan solos al cerrar una compra.</td></tr>
            </tbody>
          </v-table>
          <div class="d-flex flex-wrap align-center ga-2 mt-3">
            <v-text-field v-model.number="price.price" type="number" min="0" step="0.5" label="Anotar precio visto" prefix="$" density="compact" hide-details style="max-width: 160px" />
            <StoreSelect v-model="price.store_id" :stores="stores" density="compact" hide-details style="min-width: 150px; flex: 1" @created="(s) => emit('store-added', s)" />
            <v-combobox v-model="price.brand" :items="brandOptions" item-title="title" item-value="value" :return-object="false" label="Marca" density="compact" hide-details clearable style="min-width: 170px; flex: 1" />
            <v-combobox v-model="price.presentation" :items="product?.guide?.sizes || []" label="Tamaño" density="compact" hide-details style="max-width: 130px" />
            <v-btn variant="tonal" :disabled="!price.price" :loading="addingPrice" @click="addPrice">Anotar</v-btn>
          </div>
        </template>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="product" color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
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
import { useUiStore } from '@/stores/ui';
import { date, money, shortDate } from '@/utils/format';
import { AREA_ITEMS, FREQUENCIES, HEALTH, UNITS, brandText } from '@/utils/super';
import ChartView from '@/components/ChartView.vue';
import StoreSelect from '@/components/super/StoreSelect.vue';

const open = defineModel({ type: Boolean });
const props = defineProps({ product: { type: Object, default: null }, stores: { type: Array, default: () => [] }, area: { type: String, default: null } });
const emit = defineEmits(['saved', 'deleted', 'store-added']);
const { mobile } = useDisplay();
const ui = useUiStore();

const formRef = ref();
const saving = ref(false);
const addingPrice = ref(false);
const errors = ref({});
const form = ref({});
const price = ref({ price: null, store_id: null });
const detail = ref(null);

/** Opciones de la guía (más saludable primero) con sus marcas, para el campo de marca preferida. */
const brandOptions = computed(() => (props.product?.guide?.options || []).flatMap((o) => [
  { title: o.variant, value: o.variant, level: o.level, subtitle: HEALTH[o.level]?.label },
  ...o.brands.map((b) => ({ title: brandText(o.variant, b), value: brandText(o.variant, b), level: o.level, subtitle: HEALTH[o.level]?.label })),
]));
const storeName = (id) => props.stores.find((s) => s.id === id)?.name || 'Sin tienda';
const sortedByStore = computed(() => [...detail.value.price.by_store].sort((a, b) => a.price - b.price));
const chart = computed(() => {
  const h = detail.value.history.filter((x) => !x.is_reference).reverse();
  return {
    labels: h.map((x) => shortDate(x.date)),
    datasets: [{ label: 'Precio', data: h.map((x) => x.price), borderColor: '#1E4FD8', backgroundColor: '#1E4FD833', fill: true, tension: 0.3, pointRadius: 3 }],
  };
});

watch(open, async (v) => {
  if (!v) return;
  errors.value = {};
  detail.value = null;
  price.value = { price: null, store_id: null, brand: props.product?.brand || null, presentation: props.product?.presentation || null };
  form.value = props.product
    ? { ...props.product }
    : { name: '', presentation: '', area: props.area || 'despensa', unit: 'pza', default_qty: 1, every_fortnights: 1, is_basic: false, is_active: true, notes: '' };
  if (props.product) {
    try { detail.value = (await api.get(`/products/${props.product.id}`)).data; } catch (e) { toast(errorMessage(e), 'error'); }
  }
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const brand = typeof form.value.brand === 'object' && form.value.brand ? form.value.brand.value : form.value.brand;
    const payload = { ...form.value, brand: brand || null, ...(props.product ? {} : price.value) };
    const { data } = props.product ? await api.put(`/products/${props.product.id}`, payload) : await api.post('/products', payload);
    toast(props.product ? 'Producto actualizado' : 'Producto agregado');
    open.value = false;
    emit('saved', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function addPrice() {
  addingPrice.value = true;
  try {
    detail.value = (await api.post(`/products/${props.product.id}/prices`, price.value)).data;
    price.value = { price: null, store_id: price.value.store_id, brand: price.value.brand, presentation: price.value.presentation };
    emit('saved', detail.value);
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    addingPrice.value = false;
  }
}

async function removePrice(h) {
  try {
    detail.value = (await api.delete(`/product-prices/${h.id}`)).data;
    emit('saved', detail.value);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function remove() {
  if (!(await ui.ask(`¿Eliminar “${props.product.name}”?`, 'Se borra su historial de precios. Las listas donde aparece se conservan.'))) return;
  try {
    await api.delete(`/products/${props.product.id}`);
    toast('Producto eliminado');
    open.value = false;
    emit('deleted', props.product.id);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
