<template>
  <v-dialog v-model="open" max-width="620" :fullscreen="mobile" scrollable>
    <v-card v-if="product">
      <v-card-title class="d-flex align-center pt-4 px-5">
        <div class="text-truncate">
          <div class="text-truncate">{{ product.name }}</div>
          <div class="text-caption text-medium-emphasis">Elige cuál, de qué tamaño y cuántos</div>
        </div>
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>

      <v-card-text class="px-5 pt-2">
        <!-- 1. Cuál -->
        <div class="step-title"><span class="step-num">1</span>¿Cuál?</div>
        <template v-if="guide?.options?.length">
          <v-alert v-if="guide.tip" :type="guide.level === 'ocasional' ? 'warning' : 'info'" variant="tonal" density="compact" class="mb-3 text-body-2"
            :icon="HEALTH[guide.level]?.icon || 'mdi-information-outline'">{{ guide.tip }}</v-alert>
          <div v-for="o in guide.options" :key="o.variant" class="option mb-2" :class="{ 'option-on': variantOf(brand) === o.variant }">
            <div class="d-flex align-center flex-wrap ga-2">
              <v-icon v-if="o.level" :icon="HEALTH[o.level].icon" :color="HEALTH[o.level].color" size="16" />
              <span class="font-weight-medium">{{ o.variant }}</span>
              <span v-if="o.level" class="text-caption" :class="`text-${HEALTH[o.level].color}`">{{ HEALTH[o.level].label }}</span>
            </div>
            <div v-if="o.note" class="text-caption text-medium-emphasis">{{ o.note }}</div>
            <div class="d-flex flex-wrap ga-1 mt-2">
              <v-chip v-for="b in o.brands" :key="b" size="small" :variant="brand === brandText(o.variant, b) ? 'flat' : 'outlined'"
                :color="brand === brandText(o.variant, b) ? 'primary' : undefined" @click="pickBrand(brandText(o.variant, b))">
                {{ b }}<span v-if="brandPrice(brandText(o.variant, b))" class="ml-1 text-caption">{{ money(brandPrice(brandText(o.variant, b))) }}</span>
              </v-chip>
              <v-chip size="small" :variant="brand === o.variant ? 'flat' : 'text'" :color="brand === o.variant ? 'primary' : undefined"
                @click="pickBrand(o.variant)">Cualquier marca</v-chip>
            </div>
          </div>
        </template>
        <div class="d-flex ga-2 align-center mb-1">
          <v-text-field v-model="otherBrand" :placeholder="guide?.options?.length ? '¿Otra marca? Escríbela' : 'Marca (opcional)'" density="compact" hide-details
            prepend-inner-icon="mdi-tag-outline" clearable @update:model-value="(v) => (brand = v?.trim() || null)" />
        </div>

        <!-- 2. Tamaño -->
        <template v-if="sizes.length || product.unit === 'pza'">
          <div class="step-title mt-5"><span class="step-num">2</span>¿De qué tamaño?</div>
          <div class="d-flex flex-wrap ga-2">
            <button v-for="s in sizes" :key="s.value" type="button" class="size" :class="{ 'size-on': presentation === s.value }" @click="setSize(s.value)">
              <div class="font-weight-medium">{{ s.value }}</div>
              <div class="text-caption" :class="presentation === s.value ? '' : 'text-medium-emphasis'">
                {{ s.price !== null ? `${s.approx ? '≈ ' : ''}${money(s.price)}` : 'sin precio' }}
              </div>
              <div v-if="s.best" class="text-caption text-success font-weight-medium">Rinde más</div>
            </button>
          </div>
          <v-text-field v-model="otherSize" class="mt-3" placeholder="¿Otro tamaño? Ej. 1.8 L, 700 g, 24 rollos" density="compact" hide-details
            prepend-inner-icon="mdi-resize" clearable @update:model-value="(v) => v?.trim() && (presentation = v.trim())" />
          <div class="text-caption text-medium-emphasis mt-1">Los tamaños cambian según la marca. Si el tuyo no está, escríbelo: el precio se ajusta solo.</div>
        </template>

        <!-- 3. Cantidad y tienda -->
        <div class="step-title mt-5"><span class="step-num">{{ sizes.length || product.unit === 'pza' ? 3 : 2 }}</span>¿Cuántos y dónde?</div>
        <div class="d-flex flex-wrap align-center ga-3">
          <div class="d-flex align-center ga-2">
            <v-btn icon="mdi-minus" size="small" variant="tonal" :disabled="qty <= stepSize" @click="qty = round(qty - stepSize)" />
            <div class="text-h6 text-center" style="min-width: 70px">{{ qtyText(qty, product.unit) }}</div>
            <v-btn icon="mdi-plus" size="small" variant="tonal" color="primary" @click="qty = round(qty + stepSize)" />
          </div>
          <StoreSelect v-model="storeId" :stores="stores" density="compact" hide-details label="Tienda" style="min-width: 200px; flex: 1" @created="(s) => emit('store-created', s)" />
        </div>
      </v-card-text>

      <v-divider />
      <div class="d-flex align-center flex-wrap ga-2 px-5 py-3">
        <div>
          <div class="text-caption text-medium-emphasis">Estimado{{ approx ? ' (aprox.)' : '' }}</div>
          <div class="text-h6 money">{{ estimate !== null ? money(qty * estimate) : '—' }}</div>
          <div v-if="estimate !== null" class="text-caption text-medium-emphasis">
            {{ money(estimate) }} c/u<span v-if="perUnit"> · {{ money(perUnit.value) }} por {{ perUnit.noun }}</span>
          </div>
        </div>
        <v-spacer />
        <v-btn v-if="item" variant="text" color="error" prepend-icon="mdi-delete-outline" @click="remove">Quitar</v-btn>
        <v-btn color="primary" variant="flat" size="large" :prepend-icon="item ? 'mdi-check' : 'mdi-basket-plus'" @click="save">
          {{ item ? 'Guardar' : 'Agregar a mi lista' }}
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import { money } from '@/utils/format';
import { HEALTH, brandText, estimatePrice, qtyText, unitPrice } from '@/utils/super';
import StoreSelect from '@/components/super/StoreSelect.vue';

/**
 * Elegir un producto para la lista en un solo lugar: opción/marca (lo más saludable primero),
 * tamaño (con su precio estimado), cantidad y tienda. Emite "save" con { brand, presentation, qty, store_id }.
 */
const open = defineModel({ type: Boolean });
const props = defineProps({
  product: { type: Object, default: null }, // producto del catálogo (o { name, unit, price } para algo escrito a mano)
  item: { type: Object, default: null }, // renglón de la lista si ya está
  stores: { type: Array, default: () => [] },
});
const emit = defineEmits(['save', 'remove', 'store-created']);
const { mobile } = useDisplay();

const brand = ref(null);
const presentation = ref(null);
const qty = ref(1);
const storeId = ref(null);
const otherBrand = ref('');
const otherSize = ref('');

const guide = computed(() => props.product?.guide);
const records = computed(() => props.product?.price?.records || []);
const stepSize = computed(() => (props.product?.unit === 'pza' ? 1 : 0.5));
const round = (n) => Math.round(n * 100) / 100;

watch(open, (v) => {
  if (!v || !props.product) return;
  const p = props.product;
  const i = props.item;
  brand.value = i ? i.brand : p.brand ?? null;
  presentation.value = (i ? i.presentation : null) ?? p.presentation ?? null;
  qty.value = i?.qty ?? p.default_qty ?? 1;
  storeId.value = i ? i.store_id : p.price?.last?.store_id ?? null;
  const known = (guide.value?.options || []).some((o) => brand.value === o.variant || o.brands.some((b) => brandText(o.variant, b) === brand.value));
  otherBrand.value = brand.value && !known ? brand.value : '';
  otherSize.value = '';
});

const variantOf = (b) => (guide.value?.options || []).find((o) => b && (b === o.variant || b.startsWith(`${o.variant} · `)))?.variant ?? null;
const estimateFor = (pres, b = brand.value) => estimatePrice(records.value, { presentation: pres, brand: b, storeId: storeId.value });

/** Último precio real de una marca (en cualquier tamaño, llevado al tamaño elegido). */
function brandPrice(b) {
  const r = records.value.filter((x) => !x.approx && x.brand === b);
  return r.length ? estimatePrice(r, { presentation: presentation.value, brand: b, storeId: storeId.value }) : null;
}

/** Tamaños: los comunes de la guía + el tuyo + los que ya has comprado, cada uno con su estimado. */
const sizes = computed(() => {
  const list = [...(guide.value?.sizes || [])];
  for (const s of [props.product?.presentation, ...records.value.map((r) => r.presentation), presentation.value]) {
    if (s && !list.includes(s) && s !== otherSize.value?.trim()) list.push(s);
  }
  const rows = list.map((value) => {
    const seen = records.value.some((r) => !r.approx && r.presentation === value);
    const price = estimateFor(value);
    return { value, price, approx: !records.value.some((r) => !r.approx) && price !== null, seen, unit: price !== null ? unitPrice(price, value) : null };
  });
  // "Rinde más": solo si ya pagaste al menos dos tamaños distintos y uno sale más barato por litro/kilo/rollo.
  const seen = rows.filter((r) => r.seen && r.unit);
  if (seen.length >= 2 && new Set(seen.map((r) => r.unit.noun)).size === 1) {
    const best = seen.reduce((a, b) => (b.unit.value < a.unit.value ? b : a));
    if (seen.some((r) => r.unit.value > best.unit.value * 1.03)) best.best = true;
  }
  return rows;
});

function pickBrand(v) {
  brand.value = v;
  otherBrand.value = '';
}

function setSize(v) {
  presentation.value = v;
  otherSize.value = '';
}

const estimate = computed(() => {
  if (!records.value.length && props.item) return props.item.estimated_price;
  return estimateFor(presentation.value);
});
const approx = computed(() => estimate.value !== null && records.value.length > 0 && !records.value.some((r) => !r.approx));
const perUnit = computed(() => {
  const u = estimate.value !== null ? unitPrice(estimate.value, presentation.value) : null;
  // "por pieza" con una sola pieza no aporta nada.
  return u && Math.abs(u.value - estimate.value) > 0.005 ? u : null;
});

function save() {
  emit('save', { brand: brand.value || null, presentation: presentation.value || null, qty: qty.value, store_id: storeId.value || null });
  open.value = false;
}
function remove() {
  emit('remove', props.item);
  open.value = false;
}
</script>

<style scoped>
.step-title {
  display: flex;
  align-items: center;
  font-weight: 600;
  margin-bottom: 8px;
}
.step-num {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  margin-right: 8px;
  font-size: 12px;
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}
.option {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 10px;
  padding: 10px 12px;
}
.option-on {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.06);
}
.size {
  min-width: 84px;
  padding: 8px 12px;
  border-radius: 10px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  text-align: center;
  line-height: 1.25;
  cursor: pointer;
  background: transparent;
  color: inherit;
}
.size:hover {
  border-color: rgb(var(--v-theme-primary));
}
.size-on {
  background: rgb(var(--v-theme-primary));
  border-color: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
}
</style>
