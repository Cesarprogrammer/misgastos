<template>
  <div v-if="list">
    <div class="page-header">
      <v-btn icon="mdi-arrow-left" variant="text" to="/super" />
      <div>
        <h1 class="mb-0">{{ list.name }}</h1>
        <div class="text-caption text-medium-emphasis">
          {{ date(list.date) }} ·
          <v-chip :color="isOpen ? 'primary' : 'success'" size="x-small" variant="tonal">{{ isOpen ? 'En curso' : 'Cerrada' }}</v-chip>
        </div>
      </div>
      <v-spacer />
      <v-btn variant="tonal" color="success" prepend-icon="mdi-share-variant" class="d-none d-sm-flex" :disabled="!list.items.length" @click="shareDialog = true">
        Compartir / imprimir
      </v-btn>
      <v-btn icon="mdi-share-variant" variant="text" color="success" class="d-sm-none" :disabled="!list.items.length" @click="shareDialog = true" />
      <v-btn v-if="isOpen" color="primary" variant="flat" prepend-icon="mdi-cart-check" :disabled="!list.totals.checked" @click="closeDialog = true">
        Cerrar compra
      </v-btn>
      <v-menu>
        <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" /></template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-pencil" title="Cambiar nombre o fecha" @click="openEdit" />
          <v-list-item v-if="!isOpen" prepend-icon="mdi-lock-open-variant" title="Reabrir compra" @click="reopen" />
          <v-list-item prepend-icon="mdi-delete" title="Eliminar lista" base-color="error" @click="removeList" />
        </v-list>
      </v-menu>
    </div>

    <!-- Pasos: dónde estás y qué sigue -->
    <div class="steps mb-3">
      <button v-for="(st, k) in steps" :key="st.value" type="button" class="step" :class="{ 'step-on': stepNow === st.value, 'step-done': st.done && stepNow !== st.value }"
        :disabled="st.disabled" @click="goStep(st.value)">
        <span class="step-dot"><v-icon v-if="st.done && stepNow !== st.value" icon="mdi-check" size="14" /><template v-else>{{ k + 1 }}</template></span>
        <span class="step-text">
          <span class="font-weight-medium">{{ st.title }}</span>
          <span class="text-caption step-sub">{{ st.sub }}</span>
        </span>
      </button>
    </div>
    <v-alert :icon="hint.icon" variant="tonal" color="primary" density="compact" class="mb-3 text-body-2">{{ hint.text }}</v-alert>

    <!-- Resumen según el paso -->
    <v-card class="pa-4 mb-4">
      <div class="d-flex flex-wrap align-center ga-4">
        <div v-if="stepNow === 'armar'">
          <div class="stat-label">Tu lista cuesta aprox.</div>
          <div class="text-h5 money font-weight-bold">{{ money(t.estimated) }}</div>
          <div class="text-caption text-medium-emphasis">{{ t.items }} producto(s)<span v-if="t.no_price" class="text-warning"> · {{ t.no_price }} sin precio (no se suman)</span></div>
        </div>
        <div v-else-if="stepNow === 'tienda'" class="flex-grow-1" style="min-width: 240px">
          <div class="d-flex align-end">
            <div>
              <div class="stat-label">En el carrito</div>
              <div class="text-h5 money font-weight-bold">{{ money(t.in_cart) }}</div>
            </div>
            <v-spacer />
            <div class="text-end text-caption text-medium-emphasis">
              <div>{{ t.checked }} de {{ t.items }} productos</div>
              <div v-if="t.items > t.checked">te falta ~{{ money(remaining) }}</div>
            </div>
          </div>
          <v-progress-linear :model-value="t.items ? (t.checked / t.items) * 100 : 0" color="success" height="8" rounded class="my-2" />
          <div v-if="diff !== null && Math.abs(diff) >= 1" class="text-caption" :class="diffColor">
            {{ diff > 0 ? 'Vas' : 'Vas' }} {{ Math.abs(diff).toFixed(0) }}% {{ diff > 0 ? 'arriba' : 'abajo' }} de lo que estimabas en lo que ya llevas.
          </div>
        </div>
        <div v-else>
          <div class="stat-label">Gastaste</div>
          <div class="text-h5 money font-weight-bold">{{ money(t.real) }}</div>
          <div class="text-caption text-medium-emphasis">
            Estimabas {{ money(t.estimated) }}<span v-if="diff !== null" :class="diffColor"> · {{ diff > 0 ? '+' : '' }}{{ diff.toFixed(1) }}%</span>
            · {{ list.tickets.length }} ticket(s)
          </div>
        </div>
        <v-spacer />
        <div class="text-end">
          <template v-if="list.budget">
            <div class="stat-label">Presupuesto del súper</div>
            <div class="money font-weight-medium" :class="budgetLeft < 0 ? 'text-error' : 'text-success'">{{ money(budgetLeft) }}</div>
            <div class="text-caption text-medium-emphasis">{{ isOpen ? 'te quedarían con esta lista' : `disponibles de ${money(list.budget.amount)}` }}</div>
          </template>
          <v-btn v-else size="small" variant="text" to="/presupuestos" prepend-icon="mdi-chart-donut">Ponerle presupuesto al súper</v-btn>
        </div>
      </div>
    </v-card>
    <v-alert v-if="isOpen && list.budget && budgetLeft < 0" type="warning" variant="tonal" density="compact" class="mb-3">
      Esta lista te dejaría {{ money(-budgetLeft) }} arriba de tu presupuesto de Supermercado del mes. Revisa qué puede esperar.
    </v-alert>

    <!-- En la tienda: agregar algo que no estaba en la lista -->
    <template v-if="isOpen && !picking">
      <v-btn v-if="!showAdd" variant="text" color="primary" prepend-icon="mdi-plus" class="mb-2 px-1" @click="showAdd = true; $nextTick(() => addRef?.focus())">
        Agregar algo que no estaba en la lista
      </v-btn>
      <v-card v-else class="pa-3 mb-4">
        <div class="d-flex flex-wrap align-center ga-2">
          <v-combobox ref="addRef" v-model="add.product" v-model:search="add.search" :items="productItems" item-title="label" item-value="id"
            label="¿Qué agregaste al carrito?" placeholder="Busca o escribe uno nuevo" density="compact" hide-details clearable
            style="min-width: 240px; flex: 2" @keydown.enter.prevent="addItem" @update:model-value="onPickProduct">
            <template #item="{ props, item }">
              <v-list-item v-bind="props" :subtitle="item.raw.subtitle">
                <template #prepend><v-icon :icon="areaInfo(item.raw.area).icon" :color="areaInfo(item.raw.area).color" /></template>
              </v-list-item>
            </template>
          </v-combobox>
          <v-text-field v-model.number="add.qty" type="number" min="0" step="0.5" label="Cant." density="compact" hide-details style="max-width: 90px" />
          <StoreSelect v-model="add.store_id" :stores="stores" density="compact" hide-details style="min-width: 170px; flex: 1" @created="onStoreAdded" />
          <v-btn color="primary" variant="tonal" prepend-icon="mdi-basket-plus" :loading="adding" :disabled="!addName" @click="addItem">Agregar</v-btn>
          <v-btn icon="mdi-close" variant="text" size="small" @click="showAdd = false" />
        </div>
      </v-card>
    </template>

    <!-- Armar la lista: catálogo a la izquierda, mi lista a la derecha (en celular, barra abajo) -->
    <v-row v-if="picking">
      <v-col cols="12" md="7">
        <CatalogPicker :products="products" :items="list.items" @add="addFromCatalog" @qty="(i, q) => patch(i, { qty: q })"
          @remove="removeItem" @open="(p, i) => openSheet(p, i)" @custom="addCustom" />
      </v-col>
      <v-col cols="12" md="5" class="d-none d-md-block">
        <div class="sticky-panel">
          <ListSummary :list="list" @open="(i) => openSheet(null, i)" @remove="removeItem" @go="mode = 'comprar'" @share="shareDialog = true" />
        </div>
      </v-col>
    </v-row>
    <template v-if="picking">
      <div class="d-md-none mobile-bar">
        <v-btn block color="primary" size="large" prepend-icon="mdi-cart-outline" @click="sheet = true">
          Mi lista · {{ t.items }} · {{ money(t.estimated) }}
        </v-btn>
      </div>
      <v-bottom-sheet v-model="sheet" scrollable>
        <ListSummary :list="list" @open="(i) => openSheet(null, i)" @remove="removeItem" @go="mode = 'comprar'; sheet = false" @share="sheet = false; shareDialog = true" />
      </v-bottom-sheet>
    </template>

    <template v-else>
    <div class="d-flex flex-wrap align-center ga-3 mb-3">
      <v-btn-toggle v-model="groupBy" density="compact" variant="outlined" divided color="primary" mandatory>
        <v-btn value="store" prepend-icon="mdi-storefront-outline">Por tienda</v-btn>
        <v-btn value="area" prepend-icon="mdi-format-list-checks">Por pasillo</v-btn>
      </v-btn-toggle>
      <v-switch v-if="isOpen" v-model="hideChecked" color="primary" density="compact" hide-details inset label="Ocultar lo que ya está en el carrito" />
    </div>

    <v-card v-if="!list.items.length" class="pa-8 text-center text-medium-emphasis">
      <v-icon icon="mdi-cart-outline" size="48" class="mb-2" /><br>La lista está vacía. Agrega lo que necesitas comprar.
    </v-card>

    <v-card v-for="g in groups" :key="g.key" class="mb-4">
      <div class="d-flex align-center px-4 pt-3 pb-1">
        <v-icon :icon="g.icon" :color="g.color" class="mr-2" />
        <span class="font-weight-medium">{{ g.title }}</span>
        <v-spacer />
        <span class="text-caption text-medium-emphasis mr-2">{{ g.checked }}/{{ g.items.length }}</span>
        <span class="money text-body-2 font-weight-medium">{{ money(g.total) }}</span>
      </div>
      <v-list density="compact" class="py-0">
        <v-list-item v-for="i in g.visible" :key="i.id" class="py-2" :class="{ 'item-done': i.checked && isOpen }" @click="isOpen && patch(i, { checked: !i.checked })">
          <template #prepend>
            <v-checkbox-btn :model-value="i.checked" color="success" :disabled="!isOpen" @click.stop @update:model-value="(v) => patch(i, { checked: v })" />
          </template>
          <v-list-item-title class="text-wrap">
            <v-icon v-if="HEALTH[i.health]" :icon="HEALTH[i.health].icon" :color="HEALTH[i.health].color" size="14" class="mr-1" />{{ i.name }}
            <span v-if="i.brand" class="text-caption text-primary ml-1">{{ i.brand }}</span>
          </v-list-item-title>
          <v-list-item-subtitle class="text-wrap">
            <v-menu v-if="isOpen" :close-on-content-click="false">
              <template #activator="{ props }"><a v-bind="props" href="#" class="text-primary" @click.prevent.stop>{{ qtyText(i.qty, i.unit) }}</a></template>
              <v-card class="pa-3" width="220">
                <v-text-field :model-value="i.qty" type="number" min="0" step="0.5" label="Cantidad" :suffix="i.unit" density="compact" hide-details autofocus
                  @change="(e) => patch(i, { qty: Number(e.target.value) })" />
              </v-card>
            </v-menu>
            <span v-else>{{ qtyText(i.qty, i.unit) }}</span>
            <template v-if="groupBy === 'area'"> · {{ storeName(i.store_id) }}</template>
            <span v-if="i.checked && isOpen && i.estimated_price !== null"> · estimabas {{ money(i.estimated_price) }} c/u</span>
            <span v-if="perUnit(i)"> · {{ money(perUnit(i).value) }}/{{ perUnit(i).noun }}</span>
            <span v-if="cheaper(i)" class="text-success"> · más barato en {{ cheaper(i).name }} {{ money(cheaper(i).price) }}</span>
            <span v-if="i.price?.change" :class="i.price.change.pct > 0 ? 'text-error' : 'text-success'">
              · {{ i.price.change.pct > 0 ? '▲' : '▼' }} {{ Math.abs(i.price.change.pct) }}%</span>
          </v-list-item-subtitle>
          <template #append>
            <div class="d-flex align-center ga-1" @click.stop>
              <template v-if="isOpen">
                <v-text-field v-if="i.checked" :model-value="i.real_price ?? i.estimated_price" type="number" min="0" step="0.5"
                  label="Pagaste c/u" prefix="$" density="compact" hide-details style="width: 124px"
                  :base-color="i.real_price !== null && i.real_price !== i.estimated_price ? 'warning' : undefined"
                  @change="(e) => setPrice(i, e.target.value)" />
                <v-menu v-else :close-on-content-click="false">
                  <template #activator="{ props }">
                    <div v-bind="props" class="text-end price-est" title="Corregir el precio estimado">
                      <div class="money" :class="i.estimated_price === null ? 'text-warning' : ''">{{ i.estimated_price !== null ? '~ ' + money(i.estimated_price) : 'Sin precio' }}</div>
                      <div class="text-caption text-medium-emphasis">c/u{{ i.price?.last?.approx ? ' aprox.' : '' }} <v-icon icon="mdi-pencil" size="10" /></div>
                    </div>
                  </template>
                  <v-card class="pa-3" width="230">
                    <v-text-field :model-value="i.estimated_price" type="number" min="0" step="0.5" label="Precio estimado c/u" prefix="$" density="compact"
                      hide-details autofocus @change="(e) => setPrice(i, e.target.value)" />
                  </v-card>
                </v-menu>
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" size="small" variant="text" /></template>
                  <v-list density="compact">
                    <v-list-item prepend-icon="mdi-tune-variant" title="Cambiar marca, tamaño o cantidad" @click="openSheet(null, i)" />
                    <v-list-subheader>Comprar en</v-list-subheader>
                    <v-list-item v-for="s in activeStores" :key="s.id" :title="s.name" :active="s.id === i.store_id"
                      :subtitle="storePrice(i, s.id) !== null ? money(storePrice(i, s.id)) : ''" @click="patch(i, { store_id: s.id })" />
                    <v-list-item title="Sin tienda" :active="!i.store_id" @click="patch(i, { store_id: null })" />
                    <v-divider />
                    <v-list-item prepend-icon="mdi-delete" title="Quitar de la lista" base-color="error" @click="removeItem(i)" />
                  </v-list>
                </v-menu>
              </template>
              <div v-else class="text-end" style="min-width: 110px">
                <div class="money">{{ money(i.qty * (i.real_price ?? i.estimated_price ?? 0)) }}</div>
                <div v-if="!i.checked" class="text-caption text-medium-emphasis">no se compró</div>
                <div v-else-if="i.real_price !== null && i.estimated_price !== null && i.real_price !== i.estimated_price" class="text-caption"
                  :class="i.real_price > i.estimated_price ? 'text-error' : 'text-success'">est. {{ money(i.estimated_price) }}</div>
              </div>
            </div>
          </template>
        </v-list-item>
        <v-list-item v-if="g.hidden" class="text-caption text-medium-emphasis">{{ g.hidden }} ya en el carrito</v-list-item>
      </v-list>
    </v-card>

    </template>

    <!-- Tickets (compra cerrada) -->
    <v-card v-if="!isOpen && list.tickets.length" class="pa-5 mb-4">
      <div class="stat-label mb-2">Tickets</div>
      <div v-for="tk in list.tickets" :key="tk.id" class="d-flex align-center text-body-2 mb-1">
        <v-icon icon="mdi-receipt-text-outline" class="mr-2" :color="tk.store?.color" />{{ tk.store?.name || 'Sin tienda' }}
        <span v-if="tk.transaction_id" class="text-caption text-success ml-2"><v-icon icon="mdi-link-variant" size="12" /> En Movimientos</span>
        <v-spacer /><span class="money font-weight-medium">{{ money(tk.total) }}</span>
      </div>
    </v-card>

    <!-- Editar nombre/fecha -->
    <v-dialog v-model="editDialog" max-width="420">
      <v-card class="pa-2">
        <v-card-title>Lista</v-card-title>
        <v-card-text>
          <v-text-field v-model="editForm.name" label="Nombre" />
          <v-text-field v-model="editForm.date" type="date" label="Fecha" />
          <v-textarea v-model="editForm.notes" label="Notas" rows="2" auto-grow />
        </v-card-text>
        <v-card-actions><v-spacer /><v-btn variant="text" @click="editDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" @click="saveEdit">Guardar</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <ItemSheet v-model="itemDialog" :product="sheetTarget.product" :item="sheetTarget.item" :stores="stores" @save="onSheetSave" @remove="removeItem" @store-created="onStoreAdded" />
    <ShareListDialog v-model="shareDialog" :list="list" :stores="stores" :default-group="groupBy === 'store' ? 'store' : 'area'" />
    <CloseListDialog v-model="closeDialog" :list="list" :stores="stores" @closed="onClosed" />
  </div>
  <div v-else class="d-flex justify-center pa-12"><v-progress-circular indeterminate color="primary" /></div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { date, money } from '@/utils/format';
import { AREAS, HEALTH, areaInfo, diffPct, qtyText, scalePrice, unitPrice } from '@/utils/super';
import StoreSelect from '@/components/super/StoreSelect.vue';
import CloseListDialog from '@/components/super/CloseListDialog.vue';
import CatalogPicker from '@/components/super/CatalogPicker.vue';
import ListSummary from '@/components/super/ListSummary.vue';
import ItemSheet from '@/components/super/ItemSheet.vue';
import ShareListDialog from '@/components/super/ShareListDialog.vue';

const route = useRoute();
const router = useRouter();
const ui = useUiStore();
const catalogs = useCatalogStore();

const list = ref(null);
const products = ref([]);
const stores = ref([]);
const groupBy = ref(localStorage.getItem('super-group') || 'store');
const hideChecked = ref(false);
const closeDialog = ref(false);
const editDialog = ref(false);
const editForm = ref({});
const adding = ref(false);
const addRef = ref();
const add = reactive({ product: null, search: '', qty: 1, store_id: null });
const mode = ref('elegir');
const showAdd = ref(false);
const sheet = ref(false);
const itemDialog = ref(false);
const shareDialog = ref(false);
const sheetTarget = ref({ product: null, item: null });
const picking = computed(() => isOpen.value && mode.value === 'elegir');

const isOpen = computed(() => list.value.status === 'abierta');
const t = computed(() => list.value.totals);
const activeStores = computed(() => stores.value.filter((s) => s.is_active));
const storeName = (id) => stores.value.find((s) => s.id === id)?.name || 'Sin tienda';

const diff = computed(() => (isOpen.value ? diffPct(t.value.in_cart, t.value.in_cart_estimated) : diffPct(t.value.real, t.value.estimated)));
const diffColor = computed(() => (diff.value === null ? '' : diff.value > 2 ? 'text-error' : diff.value < -2 ? 'text-success' : ''));
const budgetLeft = computed(() => {
  const b = list.value.budget;
  if (!b) return 0;
  // Abierta: lo que te quedaría si compras lo estimado. Cerrada: lo que queda del mes (ya incluye esta compra si se registró como gasto).
  return isOpen.value ? b.remaining - t.value.estimated : b.remaining;
});

const productItems = computed(() => products.value.filter((p) => p.is_active).map((p) => ({
  id: p.id, area: p.area, label: p.presentation ? `${p.name} ${p.presentation}` : p.name,
  subtitle: !p.price.last ? 'sin precio aún' : p.price.last.approx ? `≈ ${money(p.price.last.price)} aprox.` : `${money(p.price.last.price)} · ${storeName(p.price.last.store_id)}`,
})));
const addName = computed(() => (typeof add.product === 'object' && add.product ? add.product.label : add.product || add.search || '').trim());

/** Precio de un registro llevado al tamaño del renglón (si compraste otro tamaño, se compara por litro/kilo). */
const atSize = (r, i) => (r ? scalePrice(r.price, r.presentation, i.presentation) : null);
const storePrice = (i, storeId) => atSize(i.price?.by_store.find((s) => s.store_id === storeId), i);
function cheaper(i) {
  const c = i.price?.cheapest;
  if (!c || !isOpen.value || c.store_id === i.store_id) return null;
  const price = atSize(c, i);
  return price !== null && price < (i.estimated_price ?? Infinity) ? { name: storeName(c.store_id), price } : null;
}

/** "$16.50/litro" para comparar en el anaquel contra otros tamaños (no se muestra si es una sola pieza). */
function perUnit(i) {
  const p = (i.checked ? i.real_price : null) ?? i.estimated_price;
  const u = p ? unitPrice(p, i.presentation) : null;
  return u && Math.abs(u.value - p) > 0.005 ? u : null;
}

watch(groupBy, (v) => localStorage.setItem('super-group', v));
watch(mode, (v) => list.value && localStorage.setItem(`super-mode-${list.value.id}`, v));

// ---- Pasos ----
const remaining = computed(() => Math.max(0, t.value.estimated - (t.value.in_cart_estimated || 0)));
const stepNow = computed(() => (!isOpen.value ? 'cerrar' : mode.value === 'elegir' ? 'armar' : 'tienda'));
const steps = computed(() => [
  { value: 'armar', title: 'Arma tu lista', sub: t.value.items ? `${t.value.items} producto(s) · ~${money(t.value.estimated)}` : 'elige qué comprar', done: t.value.items > 0, disabled: !isOpen.value },
  { value: 'tienda', title: 'En la tienda', sub: t.value.checked ? `${t.value.checked} de ${t.value.items} en el carrito` : 'palomea lo que echas al carrito', done: t.value.checked > 0, disabled: !isOpen.value || !t.value.items },
  { value: 'cerrar', title: 'Cierra la compra', sub: isOpen.value ? 'registra lo que pagaste' : 'compra registrada', done: !isOpen.value, disabled: isOpen.value && !t.value.checked },
]);
const hint = computed(() => {
  if (stepNow.value === 'armar') {
    return { icon: 'mdi-gesture-tap', text: t.value.items
      ? 'Toca + para sumar con tu marca y tamaño de siempre, o toca el nombre para elegir otra. Cuando termines, pasa al paso 2 (o comparte la lista por WhatsApp).'
      : 'Busca o elige en el catálogo lo que necesitas. Toca + para agregarlo con tu marca y tamaño de siempre, o toca el nombre para elegir otra marca o tamaño.' };
  }
  if (stepNow.value === 'tienda') {
    return { icon: 'mdi-cart-check', text: 'Toca cada producto cuando lo eches al carrito. Si el precio del anaquel es otro, corrígelo en "Pagaste": así tu próxima lista sale más exacta. Al pagar, ve al paso 3.' };
  }
  return { icon: 'mdi-check-decagram', text: 'Compra cerrada: el gasto de cada tienda quedó en Movimientos y tus productos guardaron el precio que pagaste.' };
});
function goStep(v) {
  if (v === 'armar') mode.value = 'elegir';
  else if (v === 'tienda') mode.value = 'comprar';
  else if (isOpen.value) closeDialog.value = true;
}

const groups = computed(() => {
  const map = new Map();
  const keyOf = (i) => (groupBy.value === 'store' ? `s${i.store_id ?? 0}` : i.area);
  const order = groupBy.value === 'store'
    ? [...activeStores.value.map((s) => `s${s.id}`), ...stores.value.filter((s) => !s.is_active).map((s) => `s${s.id}`), 's0']
    : Object.keys(AREAS);
  for (const i of list.value.items) {
    const k = keyOf(i);
    if (!map.has(k)) {
      const s = stores.value.find((x) => `s${x.id}` === k);
      const a = areaInfo(i.area);
      map.set(k, groupBy.value === 'store'
        ? { key: k, title: s?.name || 'Sin tienda', icon: 'mdi-storefront-outline', color: s?.color, items: [] }
        : { key: k, title: a.title, icon: a.icon, color: a.color, items: [] });
    }
    map.get(k).items.push(i);
  }
  return [...map.values()]
    .sort((a, b) => order.indexOf(a.key) - order.indexOf(b.key))
    .map((g) => {
      const visible = hideChecked.value && isOpen.value ? g.items.filter((i) => !i.checked) : g.items;
      return {
        ...g,
        visible,
        hidden: g.items.length - visible.length,
        checked: g.items.filter((i) => i.checked).length,
        total: g.items.reduce((a, i) => a + i.qty * ((i.checked ? i.real_price : null) ?? i.estimated_price ?? 0), 0),
      };
    })
    .filter((g) => g.visible.length || g.hidden);
});

// ---- Acciones ----
function onPickProduct(p) {
  if (p && typeof p === 'object') {
    const prod = products.value.find((x) => x.id === p.id);
    add.qty = prod?.default_qty || 1;
    if (!add.store_id && prod?.price.last?.store_id) add.store_id = prod.price.last.store_id;
  }
}

async function addItem() {
  if (!addName.value) return;
  adding.value = true;
  try {
    const picked = typeof add.product === 'object' && add.product ? add.product : null;
    const payload = { qty: add.qty || null, store_id: add.store_id, ...(picked ? { product_id: picked.id } : { name: addName.value }) };
    list.value = (await api.post(`/shopping-lists/${list.value.id}/items`, payload)).data;
    Object.assign(add, { product: null, search: '', qty: 1 });
    addRef.value?.focus();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    adding.value = false;
  }
}

async function patch(i, data) {
  try {
    list.value = (await api.patch(`/shopping-list-items/${i.id}`, data)).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

function setPrice(i, raw) {
  const v = raw === '' || raw === null ? null : Number(raw);
  // Antes de palomear es el precio estimado; ya en el carrito es lo que pagaste.
  return patch(i, i.checked ? { real_price: v } : { estimated_price: v });
}

async function removeItem(i) {
  try {
    list.value = (await api.delete(`/shopping-list-items/${i.id}`)).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function addCustom(name) {
  try {
    list.value = (await api.post(`/shopping-lists/${list.value.id}/items`, { name })).data;
    toast(`Agregaste "${name}" a tu lista`);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function addFromCatalog(p) {
  try {
    list.value = (await api.post(`/shopping-lists/${list.value.id}/items`, { product_id: p.id })).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

/** Abre la ventana para elegir marca, tamaño, cantidad y tienda. product: del catálogo; item: renglón de la lista (si ya está). */
function openSheet(product, item = null) {
  const p = product || (item?.product_id && products.value.find((x) => x.id === item.product_id))
    // Algo escrito a mano: sin guía, solo marca, tamaño, cantidad y tienda.
    || { name: item.name, unit: item.unit || 'pza', presentation: item.presentation, price: { records: [] }, guide: null };
  sheetTarget.value = { product: p, item };
  itemDialog.value = true;
}

async function onSheetSave(data) {
  const { product, item } = sheetTarget.value;
  try {
    if (item) {
      const changed = Object.fromEntries(Object.entries(data).filter(([k, v]) => (item[k] ?? null) !== v));
      if (!Object.keys(changed).length) return;
      list.value = (await api.patch(`/shopping-list-items/${item.id}`, changed)).data;
    } else {
      list.value = (await api.post(`/shopping-lists/${list.value.id}/items`, { product_id: product.id, ...data })).data;
    }
    loadCatalog();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

function onStoreAdded(s) {
  if (!stores.value.some((x) => x.id === s.id)) stores.value.push(s);
}

function onClosed(data) {
  list.value = data;
  catalogs.refresh();
  ui.changed();
  loadCatalog();
}

async function reopen() {
  if (!(await ui.ask('¿Reabrir la compra?', 'Se quitan sus tickets (y los gastos ligados en Movimientos) y los precios que registró. Al cerrarla de nuevo se vuelven a crear.', 'primary'))) return;
  try {
    list.value = (await api.post(`/shopping-lists/${list.value.id}/reopen`)).data;
    catalogs.refresh();
    ui.changed();
    loadCatalog();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function removeList() {
  const extra = list.value.tickets.some((tk) => tk.transaction_id) ? ' También se borran sus gastos ligados en Movimientos y los precios que registró.' : '';
  if (!(await ui.ask(`¿Eliminar “${list.value.name}”?`, `Esta acción no se puede deshacer.${extra}`))) return;
  try {
    await api.delete(`/shopping-lists/${list.value.id}`);
    toast('Lista eliminada');
    catalogs.refresh();
    ui.changed();
    router.push('/super');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

function openEdit() {
  editForm.value = { name: list.value.name, date: list.value.date, notes: list.value.notes };
  editDialog.value = true;
}
async function saveEdit() {
  try {
    list.value = (await api.put(`/shopping-lists/${list.value.id}`, editForm.value)).data;
    editDialog.value = false;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function loadCatalog() {
  const [p, s] = await Promise.all([api.get('/products'), api.get('/stores')]);
  products.value = p.data;
  stores.value = s.data.stores;
}

onMounted(async () => {
  try {
    const [l] = await Promise.all([api.get(`/shopping-lists/${route.params.id}`), loadCatalog()]);
    list.value = l.data;
    const saved = localStorage.getItem(`super-mode-${list.value.id}`);
    mode.value = saved || (list.value.totals.checked > 0 ? 'comprar' : 'elegir');
  } catch (e) {
    toast(errorMessage(e), 'error');
    router.push('/super');
  }
});
</script>

<style scoped>
.item-done :deep(.v-list-item-title) {
  text-decoration: line-through;
  opacity: 0.6;
}
.steps {
  display: flex;
  gap: 8px;
}
.step {
  flex: 1;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: transparent;
  color: inherit;
  text-align: left;
  cursor: pointer;
  min-width: 0;
}
.step:disabled { opacity: 0.45; cursor: default; }
.step:not(:disabled):hover { border-color: rgb(var(--v-theme-primary)); }
.step-on {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
}
.step-dot {
  flex: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  font-size: 13px;
  font-weight: 600;
  border: 2px solid rgba(var(--v-theme-on-surface), 0.3);
}
.step-on .step-dot { background: rgb(var(--v-theme-primary)); border-color: rgb(var(--v-theme-primary)); color: rgb(var(--v-theme-on-primary)); }
.step-done .step-dot { background: rgb(var(--v-theme-success)); border-color: rgb(var(--v-theme-success)); color: #fff; }
.step-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
.step-sub { opacity: 0.7; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media (max-width: 600px) {
  .step { flex-direction: column; text-align: center; gap: 4px; padding: 8px 4px; }
  .step-sub { display: none; }
}
.price-est { cursor: pointer; min-width: 90px; }
.price-est:hover { opacity: 0.75; }
.sticky-panel {
  position: sticky;
  top: 80px;
}
.mobile-bar {
  position: sticky;
  bottom: 12px;
  z-index: 5;
  margin-top: 12px;
}
</style>
