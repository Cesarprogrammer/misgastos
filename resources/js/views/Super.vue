<template>
  <div>
    <div class="page-header">
      <h1>Súper</h1>
      <v-spacer />
      <v-btn color="primary" variant="flat" prepend-icon="mdi-cart-plus" @click="newDialog = true">Nueva lista</v-btn>
    </div>

    <v-tabs v-model="tab" color="primary" class="mb-4" show-arrows>
      <v-tab value="listas" prepend-icon="mdi-format-list-checks">Listas</v-tab>
      <v-tab value="productos" prepend-icon="mdi-basket">Mis productos</v-tab>
      <v-tab value="marcas" prepend-icon="mdi-tag-multiple-outline">Guía de marcas</v-tab>
      <v-tab value="tiendas" prepend-icon="mdi-storefront-outline">Tiendas</v-tab>
      <v-tab value="analisis" prepend-icon="mdi-chart-line-variant">Análisis</v-tab>
    </v-tabs>

    <v-window v-model="tab">
      <!-- ========== LISTAS ========== -->
      <v-window-item value="listas">
        <!-- Cómo funciona -->
        <GuideSteps v-if="showGuide" title="Así funciona tu súper" :steps="guide" @hide="setGuide(false)" />
        <div v-else class="d-flex mb-2">
          <v-spacer /><v-btn size="small" variant="text" prepend-icon="mdi-help-circle-outline" @click="setGuide(true)">¿Cómo funciona?</v-btn>
        </div>

        <v-card v-if="budget" class="pa-4 mb-4">
          <div class="d-flex align-center text-body-2 mb-1">
            <v-icon icon="mdi-cart" class="mr-2" />Presupuesto de Supermercado del mes
            <v-spacer /><span class="money">{{ money(budget.spent) }} de {{ money(budget.amount) }}</span>
          </div>
          <v-progress-linear :model-value="Math.min(100, (budget.spent / budget.amount) * 100)" :color="budget.remaining < 0 ? 'error' : budget.spent / budget.amount > 0.8 ? 'warning' : 'success'" height="8" rounded />
        </v-card>

        <!-- Compra en curso -->
        <template v-if="openLists.length">
          <div class="stat-label mb-2">{{ openLists.length > 1 ? 'Compras en curso' : 'Tu compra en curso' }}</div>
          <v-card v-for="l in openLists" :key="l.id" class="pa-4 mb-4" variant="outlined" color="primary" :to="`/super/lista/${l.id}`">
            <div class="d-flex align-center flex-wrap ga-3">
              <v-avatar color="primary" variant="tonal" size="44"><v-icon icon="mdi-cart-outline" /></v-avatar>
              <div class="flex-grow-1">
                <div class="font-weight-medium text-high-emphasis">{{ l.name }}</div>
                <div class="text-caption text-medium-emphasis">{{ date(l.date) }} · {{ openStage(l).label }}</div>
              </div>
              <div class="text-end text-high-emphasis">
                <div class="money text-h6">{{ money(l.totals.checked ? l.totals.in_cart : l.totals.estimated) }}</div>
                <div class="text-caption text-medium-emphasis">{{ l.totals.checked ? `en el carrito · ${l.totals.checked}/${l.totals.items}` : `aprox. · ${l.totals.items} producto(s)` }}</div>
              </div>
              <v-btn color="primary" variant="flat" :prepend-icon="openStage(l).icon">{{ openStage(l).cta }}</v-btn>
            </div>
            <v-progress-linear v-if="l.totals.checked" :model-value="(l.totals.checked / l.totals.items) * 100" color="success" height="6" rounded class="mt-3" />
          </v-card>
        </template>

        <!-- Compras anteriores -->
        <div v-if="closedLists.length" class="stat-label mb-2">Compras anteriores</div>
        <v-row>
          <v-col v-for="l in closedLists" :key="l.id" cols="12" md="6" xl="4">
            <v-card class="pa-4 h-100" :to="`/super/lista/${l.id}`">
              <div class="d-flex align-start">
                <v-avatar color="success" variant="tonal" size="40" class="mr-3"><v-icon icon="mdi-cart-check" /></v-avatar>
                <div class="flex-grow-1">
                  <div class="font-weight-medium text-high-emphasis">{{ l.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ date(l.date) }}<span v-if="l.stores.length"> · {{ l.stores.join(', ') }}</span></div>
                </div>
              </div>
              <v-row dense class="mt-3 text-high-emphasis">
                <v-col cols="4"><div class="stat-label">Estimabas</div><div class="money">{{ money(l.totals.estimated) }}</div></v-col>
                <v-col cols="4"><div class="stat-label">Gastaste</div><div class="money font-weight-medium">{{ money(l.totals.real) }}</div></v-col>
                <v-col cols="4"><div class="stat-label">Diferencia</div>
                  <div :class="listDiff(l) > 2 ? 'text-error' : listDiff(l) < -2 ? 'text-success' : ''">
                    {{ listDiff(l) === null ? '—' : `${listDiff(l) > 0 ? '+' : ''}${listDiff(l).toFixed(1)}%` }}</div></v-col>
              </v-row>
            </v-card>
          </v-col>
        </v-row>
        <v-card v-if="loaded && !lists.length && products.length" class="pa-8 text-center">
          <v-icon icon="mdi-cart-outline" size="56" class="mb-2 text-medium-emphasis" />
          <div class="text-h6 mb-1">Tu primera lista</div>
          <div class="text-body-2 text-medium-emphasis mb-4" style="max-width: 560px; margin: 0 auto">
            Crea la lista de esta quincena: tus básicos ★ entran solos y ves cuánto te va a costar antes de salir.
          </div>
          <v-btn color="primary" variant="flat" prepend-icon="mdi-cart-plus" @click="newDialog = true">Crear mi primera lista</v-btn>
        </v-card>
      </v-window-item>

      <!-- ========== PRODUCTOS ========== -->
      <v-window-item value="productos">
        <div class="d-flex flex-wrap align-center ga-3 mb-3">
          <v-text-field v-model="search" prepend-inner-icon="mdi-magnify" label="Buscar" density="compact" hide-details clearable style="max-width: 280px" />
          <v-switch v-model="onlyBasics" color="primary" density="compact" hide-details inset label="Solo mis básicos" />
          <v-switch v-model="showInactive" color="primary" density="compact" hide-details inset label="Ver inactivos" />
          <v-spacer />
          <v-menu v-model="householdMenu" :close-on-content-click="false" location="bottom end">
            <template #activator="{ props }">
              <v-btn v-bind="props" variant="tonal" prepend-icon="mdi-account-group">
                {{ household ? `${household} persona${household === 1 ? '' : 's'} en casa` : '¿Cuántos viven en casa?' }}
              </v-btn>
            </template>
            <v-card max-width="340" class="pa-4">
              <div class="font-weight-medium mb-1">¿Cuántas personas viven en tu casa?</div>
              <div class="text-caption text-medium-emphasis mb-3">Ajusto las cantidades de comida e higiene del catálogo sugerido. Lo de limpieza y lavandería no cambia.</div>
              <div class="d-flex flex-wrap ga-2">
                <v-btn v-for="n in 8" :key="n" size="small" :variant="household === n ? 'flat' : 'outlined'" :color="household === n ? 'primary' : undefined"
                  :loading="savingHousehold === n" @click="setHousehold(n)">{{ n }}</v-btn>
              </div>
            </v-card>
          </v-menu>
          <v-btn variant="tonal" prepend-icon="mdi-playlist-plus" :loading="seeding" @click="seed">Cargar catálogo sugerido</v-btn>
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openProduct()">Agregar producto</v-btn>
        </div>
        <div class="text-caption text-medium-emphasis mb-3">
          La <v-icon icon="mdi-star" size="14" color="amber" /> marca tus básicos: entran a cada lista que se arma sola. "Cada cuánto" decide cuándo te toca lo demás (el detergente, cada mes; la sal, cada 4 meses).
          Semáforo: <v-icon icon="mdi-heart" size="14" color="success" /> recomendado · <v-icon icon="mdi-scale-balance" size="14" color="warning" /> con moderación ·
          <v-icon icon="mdi-alert-circle-outline" size="14" color="error" /> de vez en cuando (según la opción que elijas).
        </div>
        <v-card v-if="!products.length && loaded" class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-basket" size="48" class="mb-2" /><br>
          Carga el catálogo sugerido (tortillas, huevo, leche, aceite, detergente, suavizante, cloro, papel…) y ajústalo a lo que compras.
        </v-card>
        <v-card v-for="g in productGroups" :key="g.area" class="mb-4">
          <div class="d-flex align-center px-4 pt-3">
            <v-icon :icon="g.icon" :color="g.color" class="mr-2" /><span class="font-weight-medium">{{ g.title }}</span>
            <span class="text-caption text-medium-emphasis ml-2">{{ g.items.length }}</span>
          </div>
          <v-table density="comfortable" hover>
            <thead>
              <tr>
                <th style="width: 40px"></th><th>Producto</th><th class="d-none d-sm-table-cell">Cuánto · cada cuánto</th>
                <th class="text-end">Último precio</th><th class="d-none d-md-table-cell">Más barato</th><th class="text-end d-none d-sm-table-cell">Cambio</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in g.items" :key="p.id" class="cursor-pointer" :class="{ 'opacity-60': !p.is_active }" @click="openProduct(p)">
                <td><v-btn :icon="p.is_basic ? 'mdi-star' : 'mdi-star-outline'" :color="p.is_basic ? 'amber' : undefined" size="small" variant="text" @click.stop="toggleBasic(p)" /></td>
                <td>
                  <div><v-icon v-if="HEALTH[p.health]" :icon="HEALTH[p.health].icon" :color="HEALTH[p.health].color" size="14" class="mr-1" :title="HEALTH[p.health].label" />{{ p.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ [p.presentation, p.brand].filter(Boolean).join(' · ') }}</div>
                </td>
                <td class="d-none d-sm-table-cell">{{ qtyText(p.default_qty, p.unit) }}<div class="text-caption text-medium-emphasis">{{ frequencyText(p.every_fortnights) }}</div></td>
                <td class="text-end" @click.stop>
                  <v-menu :close-on-content-click="false" location="bottom end" @update:model-value="(v) => v && startPrice(p)">
                    <template #activator="{ props }">
                      <div v-bind="props" class="cursor-pointer price-cell" title="Actualizar precio">
                        <template v-if="p.price.last?.approx"><div class="money text-medium-emphasis">≈ {{ money(p.price.last.price) }} <v-icon icon="mdi-pencil" size="12" /></div>
                          <div class="text-caption text-medium-emphasis">aproximado{{ sizeNote(p) }}</div></template>
                        <template v-else-if="p.price.last"><div class="money">{{ money(p.price.last.price) }} <v-icon icon="mdi-pencil" size="12" class="text-medium-emphasis" /></div>
                          <div class="text-caption text-medium-emphasis">{{ storeName(p.price.last.store_id) }} · {{ shortDate(p.price.last.date) }}{{ sizeNote(p) }}</div></template>
                        <span v-else class="text-primary text-body-2">Poner precio</span>
                      </div>
                    </template>
                    <v-card class="pa-3" width="280">
                      <div class="text-body-2 font-weight-medium mb-2">Precio actual de {{ p.name }}</div>
                      <v-text-field v-model.number="priceForm.price" type="number" min="0" step="0.5" label="Precio" prefix="$" density="compact" autofocus
                        :suffix="p.unit === 'pza' ? '' : `por ${p.unit}`" @keydown.enter="savePrice(p)" />
                      <v-combobox v-if="p.unit === 'pza' || p.guide?.sizes?.length" v-model="priceForm.presentation" :items="sizesOf(p)" label="Tamaño"
                        density="compact" placeholder="Ej. 3.75 L" />
                      <StoreSelect v-model="priceForm.store_id" :stores="stores" density="compact" @created="(s) => stores.push(s)" />
                      <v-btn block color="primary" variant="flat" :loading="savingPrice" :disabled="!priceForm.price" @click="savePrice(p)">Guardar precio</v-btn>
                    </v-card>
                  </v-menu>
                </td>
                <td class="d-none d-md-table-cell">
                  <span v-if="p.price.cheapest" class="text-success">{{ storeName(p.price.cheapest.store_id) }} {{ money(p.price.cheapest.price) }}</span>
                  <span v-else class="text-medium-emphasis text-caption">compara en 2+ tiendas</span>
                </td>
                <td class="text-end d-none d-sm-table-cell">
                  <span v-if="p.price.change" :class="p.price.change.pct > 0 ? 'text-error' : p.price.change.pct < 0 ? 'text-success' : ''">
                    {{ p.price.change.pct > 0 ? '+' : '' }}{{ p.price.change.pct }}%</span>
                  <span v-else class="text-medium-emphasis">—</span>
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-card>
      </v-window-item>

      <!-- ========== GUÍA DE MARCAS ========== -->
      <v-window-item value="marcas">
        <div class="d-flex flex-wrap align-center ga-3 mb-2">
          <v-text-field v-model="brandSearch" prepend-inner-icon="mdi-magnify" placeholder="Buscar producto o marca" density="compact" hide-details clearable style="max-width: 300px" />
          <v-chip-group v-model="brandArea" selected-class="text-primary">
            <v-chip value="todas" size="small" filter>Todas</v-chip>
            <v-chip v-for="a in guideAreas" :key="a.value" :value="a.value" size="small" filter :prepend-icon="a.icon">{{ a.title }}</v-chip>
          </v-chip-group>
        </div>
        <div class="text-caption text-medium-emphasis mb-4">
          Opciones de la más a la menos saludable. Toca una marca para dejarla como tu preferida: se usa sola en tus listas.
          Las marcas propias de la tienda (Great Value, Aurrera, Member's Mark, Kirkland Signature) suelen costar menos.
          Si ya compraste una marca, verás el precio que pagaste.
        </div>
        <div v-if="!guideGroups.length" class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-tag-multiple-outline" size="48" class="mb-2" /><br>Carga el catálogo sugerido en Productos para ver la guía.
        </div>
        <template v-for="g in guideGroups" :key="g.area">
          <div class="d-flex align-center mb-2 mt-2">
            <v-icon :icon="g.icon" :color="g.color" class="mr-2" /><span class="font-weight-medium">{{ g.title }}</span>
          </div>
          <v-row dense class="mb-3">
            <v-col v-for="p in g.items" :key="p.id" cols="12" md="6" xl="4">
              <v-card class="pa-4 h-100">
                <div class="d-flex align-center">
                  <v-icon v-if="HEALTH[p.guide.level]" :icon="HEALTH[p.guide.level].icon" :color="HEALTH[p.guide.level].color" size="18" class="mr-2" />
                  <span class="font-weight-medium">{{ p.name }}</span>
                  <span class="text-caption text-medium-emphasis ml-2">{{ p.presentation }}</span>
                  <v-spacer />
                  <v-chip v-if="HEALTH[p.guide.level]" :color="HEALTH[p.guide.level].color" size="x-small" variant="tonal">{{ HEALTH[p.guide.level].label }}</v-chip>
                </div>
                <div v-if="p.guide.tip" class="text-caption text-medium-emphasis mt-1">{{ p.guide.tip }}</div>
                <div v-for="o in p.guide.options" :key="o.variant" class="mt-3">
                  <div class="d-flex align-center text-body-2">
                    <v-icon v-if="HEALTH[o.level]" :icon="HEALTH[o.level].icon" :color="HEALTH[o.level].color" size="14" class="mr-1" />
                    <span class="font-weight-medium">{{ o.variant }}</span>
                    <span v-if="o.note" class="text-caption text-medium-emphasis ml-2">{{ o.note }}</span>
                  </div>
                  <div class="d-flex flex-wrap ga-1 mt-1">
                    <v-chip v-for="b in o.brands" :key="b" size="small" :variant="p.brand === brandText(o.variant, b) ? 'flat' : 'outlined'"
                      :color="p.brand === brandText(o.variant, b) ? 'primary' : undefined" @click="setPreferred(p, brandText(o.variant, b))">
                      <v-icon v-if="p.brand === brandText(o.variant, b)" icon="mdi-star" size="14" start />{{ b }}
                      <span v-if="brandPrice(p, brandText(o.variant, b)) !== null" class="ml-1 text-caption">{{ money(brandPrice(p, brandText(o.variant, b))) }}</span>
                    </v-chip>
                  </div>
                </div>
                <div v-if="p.guide.sizes?.length" class="mt-3">
                  <div class="text-caption text-medium-emphasis mb-1">Tamaños · toca el que compras normalmente</div>
                  <v-chip v-for="s in sizesOf(p)" :key="s" size="small" class="mr-1 mb-1" :variant="p.presentation === s ? 'flat' : 'outlined'"
                    :color="p.presentation === s ? 'primary' : undefined" @click="setSize(p, s)">
                    <v-icon v-if="p.presentation === s" icon="mdi-star" size="14" start />{{ s }}
                  </v-chip>
                </div>
                <div v-if="otherBrands(p).length" class="mt-3">
                  <div class="text-caption text-medium-emphasis mb-1">Otras marcas que has comprado</div>
                  <v-chip v-for="b in otherBrands(p)" :key="b.brand" size="small" variant="tonal" class="mr-1">{{ b.brand }} {{ b.presentation }} {{ money(b.price) }}</v-chip>
                </div>
              </v-card>
            </v-col>
          </v-row>
        </template>
      </v-window-item>

      <!-- ========== TIENDAS ========== -->
      <v-window-item value="tiendas">
        <v-card class="pa-4 mb-4">
          <div class="d-flex flex-wrap align-center ga-2">
            <v-combobox v-model="newStore" :items="suggestedStores" label="Agregar tienda" density="compact" hide-details style="max-width: 320px"
              @keydown.enter.prevent="addStore" />
            <v-btn color="primary" variant="tonal" prepend-icon="mdi-plus" :disabled="!newStore" @click="addStore">Agregar</v-btn>
          </div>
        </v-card>
        <v-row>
          <v-col v-for="s in stores" :key="s.id" cols="12" sm="6" lg="4">
            <v-card class="pa-4 h-100" :class="{ 'opacity-60': !s.is_active }">
              <div class="d-flex align-center">
                <v-avatar :color="s.color" variant="tonal" size="40" class="mr-3"><v-icon icon="mdi-storefront-outline" /></v-avatar>
                <div class="flex-grow-1">
                  <div class="font-weight-medium">{{ s.name }} <v-chip v-if="!s.is_active" size="x-small">inactiva</v-chip></div>
                  <div class="text-caption text-medium-emphasis">{{ s.prices ? `${s.prices} precio(s) · último ${shortDate(s.last_date)}` : 'Sin precios aún' }}</div>
                  <div v-if="winsOf(s.id)" class="text-caption text-success">Más barata en {{ winsOf(s.id) }} producto(s)</div>
                </div>
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" size="small" variant="text" /></template>
                  <v-list density="compact">
                    <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="openStore(s)" />
                    <v-list-item v-if="!s.is_active" prepend-icon="mdi-check" title="Reactivar" @click="saveStore(s, { is_active: true })" />
                    <v-list-item v-else prepend-icon="mdi-delete" :title="s.prices ? 'Desactivar' : 'Eliminar'" base-color="error" @click="removeStore(s)" />
                  </v-list>
                </v-menu>
              </div>
            </v-card>
          </v-col>
          <v-col v-if="loaded && !stores.length" cols="12">
            <v-card class="pa-8 text-center text-medium-emphasis">
              <v-icon icon="mdi-storefront-outline" size="48" class="mb-2" /><br>Agrega las tiendas donde compras para comparar precios entre ellas.
            </v-card>
          </v-col>
        </v-row>
        <v-dialog v-model="storeDialog" max-width="400">
          <v-card class="pa-2">
            <v-card-title>Tienda</v-card-title>
            <v-card-text>
              <v-text-field v-model="storeForm.name" label="Nombre" />
              <div class="stat-label mb-1">Color</div>
              <div class="d-flex flex-wrap ga-2">
                <v-avatar v-for="c in PALETTE" :key="c" :color="c" size="28" class="cursor-pointer" :class="{ 'elevation-4': storeForm.color === c }" @click="storeForm.color = c">
                  <v-icon v-if="storeForm.color === c" icon="mdi-check" size="16" color="white" />
                </v-avatar>
              </div>
            </v-card-text>
            <v-card-actions><v-spacer /><v-btn variant="text" @click="storeDialog = false">Cancelar</v-btn>
              <v-btn color="primary" variant="flat" @click="saveStore(storeForm, storeForm, true)">Guardar</v-btn></v-card-actions>
          </v-card>
        </v-dialog>
      </v-window-item>

      <!-- ========== ANÁLISIS ========== -->
      <v-window-item value="analisis">
        <div v-if="!an" class="d-flex justify-center pa-8"><v-progress-circular indeterminate color="primary" /></div>
        <template v-else>
          <v-row class="mb-1">
            <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Gasto promedio por compra</div>
              <div class="text-h6 money">{{ money(an.avg_list) }}</div><div class="text-caption text-medium-emphasis">{{ an.lists.length }} compra(s) cerrada(s)</div></v-card></v-col>
            <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Precisión de tu estimado</div>
              <div class="text-h6">{{ an.avg_accuracy === null ? '—' : `±${an.avg_accuracy}%` }}</div><div class="text-caption text-medium-emphasis">diferencia promedio real vs estimado</div></v-card></v-col>
            <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Tu inflación</div>
              <div class="text-h6" :class="an.inflation > 0 ? 'text-error' : an.inflation < 0 ? 'text-success' : ''">
                {{ an.inflation === null ? '—' : `${an.inflation > 0 ? '+' : ''}${an.inflation}%` }}</div>
              <div class="text-caption text-medium-emphasis">{{ an.inflation_products ? `en ${an.inflation_products} producto(s) que compras` : 'necesita precios de 1 mes o más' }}</div></v-card></v-col>
            <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Ahorro posible por quincena</div>
              <div class="text-h6 money text-success">{{ money(an.saving_total) }}</div><div class="text-caption text-medium-emphasis">comprando cada cosa donde está más barata</div></v-card></v-col>
          </v-row>
          <v-row>
            <v-col cols="12" lg="7">
              <v-card class="pa-5 mb-4">
                <div class="stat-label mb-2">Estimado vs real por compra</div>
                <ChartView v-if="an.lists.length" type="bar" :data="listsChart" :height="240" />
                <div v-else class="text-medium-emphasis text-body-2 py-6 text-center">Aparece cuando cierres tu primera compra.</div>
              </v-card>
              <v-card class="pa-5 mb-4">
                <div class="stat-label mb-2">¿Dónde conviene comprar?</div>
                <div v-if="!an.compare.length" class="text-medium-emphasis text-body-2 py-4">
                  Cuando tengas precios del mismo producto en dos o más tiendas (últimos 4 meses), aquí verás dónde está más barato.
                </div>
                <v-table v-else density="compact">
                  <thead><tr><th>Producto</th><th>Precios</th><th class="text-end">Ahorro/quincena</th></tr></thead>
                  <tbody>
                    <tr v-for="c in an.compare.slice(0, 15)" :key="c.product_id">
                      <td>{{ c.name }}</td>
                      <td><v-chip v-for="s in c.stores" :key="s.store_id" size="x-small" class="mr-1 my-1" :color="s.store_id === c.cheapest_store_id ? 'success' : undefined"
                        :variant="s.store_id === c.cheapest_store_id ? 'flat' : 'tonal'">{{ s.store }} {{ money(s.price) }}<span v-if="c.by_unit && s.unit_price" class="ml-1">({{ s.presentation }} · {{ money(s.unit_price) }}/{{ unitPrice(s.price, s.presentation)?.noun }})</span></v-chip></td>
                      <td class="text-end money" :class="c.saving ? 'text-success' : 'text-medium-emphasis'">{{ c.saving ? money(c.saving) : '—' }}</td>
                    </tr>
                  </tbody>
                </v-table>
              </v-card>
            </v-col>
            <v-col cols="12" lg="5">
              <v-card class="pa-5 mb-4">
                <div class="stat-label mb-2">Gasto en el súper por mes</div>
                <ChartView type="bar" :data="monthsChart" :height="180" />
              </v-card>
              <v-card class="pa-5 mb-4">
                <div class="stat-label mb-2">Lo que más ha subido</div>
                <div v-if="!an.increases.length" class="text-medium-emphasis text-body-2">Se calcula con precios de al menos un mes de diferencia.</div>
                <div v-for="c in an.increases" :key="c.product_id" class="d-flex align-center text-body-2 mb-1">
                  <v-icon :icon="c.pct > 0 ? 'mdi-trending-up' : 'mdi-trending-down'" :color="c.pct > 0 ? 'error' : 'success'" size="18" class="mr-2" />
                  <span class="flex-grow-1">{{ c.name }}</span>
                  <span class="text-caption text-medium-emphasis mr-2">{{ money(c.from) }} → {{ money(c.to) }}</span>
                  <span :class="c.pct > 0 ? 'text-error' : 'text-success'" style="width: 56px; text-align: right">{{ c.pct > 0 ? '+' : '' }}{{ c.pct }}%</span>
                </div>
              </v-card>
              <v-card class="pa-5 mb-4">
                <div class="stat-label mb-3">En qué se va (últimos 90 días)</div>
                <div v-if="!an.by_area.length" class="text-medium-emphasis text-body-2">Aparece cuando cierres compras.</div>
                <div v-for="a in an.by_area" :key="a.area" class="mb-3">
                  <div class="d-flex text-body-2 mb-1">
                    <v-icon :icon="areaInfo(a.area).icon" :color="areaInfo(a.area).color" size="18" class="mr-2" />{{ areaInfo(a.area).title }}<v-spacer />
                    <span class="money">{{ money(a.total) }}</span>
                  </div>
                  <v-progress-linear :model-value="(a.total / areaMax) * 100" :color="areaInfo(a.area).color" height="6" rounded />
                </div>
              </v-card>
            </v-col>
          </v-row>
        </template>
      </v-window-item>
    </v-window>

    <NewListDialog v-model="newDialog" :suggested-name="suggestedName" :basics="basicsCount" :products="activeCount" :lists="lists" @household="onHousehold" @created="(l) => router.push(`/super/lista/${l.id}`)" />
    <ProductDialog v-model="productDialog" :product="editingProduct" :stores="stores" @saved="loadProducts" @deleted="loadProducts" @store-added="(s) => { stores.push(s); loadStores(); }" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { PALETTE, date, money, monthLabel, shortDate } from '@/utils/format';
import { AREAS, HEALTH, areaInfo, brandText, diffPct, estimatePrice, frequencyText, healthRank, normalize, qtyText, searchText, unitPrice } from '@/utils/super';
import ChartView from '@/components/ChartView.vue';
import GuideSteps from '@/components/GuideSteps.vue';
import NewListDialog from '@/components/super/NewListDialog.vue';
import ProductDialog from '@/components/super/ProductDialog.vue';
import StoreSelect from '@/components/super/StoreSelect.vue';

const route = useRoute();
const router = useRouter();
const ui = useUiStore();

const tab = ref(route.query.tab || 'listas');
const loaded = ref(false);
const lists = ref([]);
const budget = ref(null);
const suggestedName = ref('');
const products = ref([]);
const stores = ref([]);
const suggestedStores = ref([]);
const an = ref(null);

const newDialog = ref(false);
const productDialog = ref(false);
const editingProduct = ref(null);
const storeDialog = ref(false);
const storeForm = ref({});
const newStore = ref(null);
const seeding = ref(false);
const household = ref(null);
const householdMenu = ref(false);
const savingHousehold = ref(null);
const search = ref('');
const onlyBasics = ref(false);
const showInactive = ref(false);
const brandSearch = ref('');
const brandArea = ref('todas');
const priceForm = ref({ price: null, store_id: null });
const savingPrice = ref(false);

const storeName = (id) => stores.value.find((s) => s.id === id)?.name || 'Sin tienda';

// ---- Guía de pasos ----
const openLists = computed(() => lists.value.filter((l) => l.status !== 'cerrada'));
const closedLists = computed(() => lists.value.filter((l) => l.status === 'cerrada'));
const guidePref = ref(localStorage.getItem('super-guide'));
const showGuide = computed(() => (guidePref.value === null ? !closedLists.value.length : guidePref.value === '1'));
function setGuide(v) {
  guidePref.value = v ? '1' : '0';
  localStorage.setItem('super-guide', guidePref.value);
}
const guide = computed(() => {
  const n = products.value.filter((p) => p.is_active).length;
  const open = openLists.value[0];
  const shopping = lists.value.some((l) => l.totals.checked > 0 || l.status === 'cerrada');
  return [
    { title: 'Tu catálogo', text: 'Lo que compras normalmente, con su precio y cada cuánto lo compras. Marca con ★ tus básicos.',
      done: n > 0 && basicsCount.value > 0, status: n ? `${n} productos · ${basicsCount.value} básicos ★` : '',
      action: n ? () => { tab.value = 'productos'; } : seed, actionLabel: n ? 'Marcar mis básicos' : 'Cargar catálogo sugerido', loading: seeding.value },
    { title: 'Arma tu lista', text: 'Se arma sola con tus básicos y lo que ya te toca; tú solo ajustas. Ves el costo aproximado y la compartes por WhatsApp.',
      done: lists.value.length > 0, status: lists.value.length ? 'Lista creada' : '',
      action: open ? () => router.push(`/super/lista/${open.id}`) : () => { newDialog.value = true; }, actionLabel: open ? 'Seguir con mi lista' : 'Crear mi lista' },
    { title: 'En la tienda', text: 'Palomea lo que echas al carrito y corrige el precio si cambió. Ves cuánto llevas.',
      done: shopping, status: shopping ? 'Ya lo usaste' : '',
      action: open ? () => router.push(`/super/lista/${open.id}`) : null, actionLabel: 'Ir a mi lista' },
    { title: 'Cierra la compra', text: 'Escribe el total de cada ticket: se registra el gasto y tus precios quedan actualizados para la próxima.',
      done: closedLists.value.length > 0, status: closedLists.value.length ? `${closedLists.value.length} compra(s) cerrada(s)` : '',
      action: open ? () => router.push(`/super/lista/${open.id}`) : null, actionLabel: 'Ir a mi lista' },
  ];
});
/** En qué va una compra abierta, para el botón de la tarjeta. */
function openStage(l) {
  if (!l.totals.items) return { label: 'lista vacía', cta: 'Armar mi lista', icon: 'mdi-basket-plus' };
  if (!l.totals.checked) return { label: 'lista para ir a comprar', cta: 'Continuar', icon: 'mdi-arrow-right' };
  if (l.totals.checked < l.totals.items) return { label: 'comprando', cta: 'Seguir comprando', icon: 'mdi-cart-check' };
  return { label: 'todo en el carrito', cta: 'Cerrar compra', icon: 'mdi-cart-check' };
}
const activeCount = computed(() => products.value.filter((p) => p.is_active).length);
const basicsCount = computed(() => products.value.filter((p) => p.is_basic && p.is_active).length);
const listDiff = (l) => diffPct(l.totals.real, l.totals.estimated);
const winsOf = (id) => an.value?.wins_by_store.find((w) => w.store_id === id)?.cheapest_in || 0;
const areaMax = computed(() => Math.max(1, ...(an.value?.by_area.map((a) => a.total) || [1])));

const productGroups = computed(() => {
  const q = (search.value || '').toLowerCase().trim();
  const visible = products.value.filter((p) => (showInactive.value || p.is_active) && (!onlyBasics.value || p.is_basic)
    && (!q || searchText(p).includes(normalize(q))));
  return Object.entries(AREAS)
    .map(([area, a]) => ({ area, ...a, items: visible.filter((p) => p.area === area) }))
    .filter((g) => g.items.length);
});

const listsChart = computed(() => ({
  labels: an.value.lists.map((l) => shortDate(l.date)),
  datasets: [
    { label: 'Estimado', data: an.value.lists.map((l) => l.estimated), backgroundColor: '#94A3B8', borderRadius: 4 },
    { label: 'Real', data: an.value.lists.map((l) => l.real), backgroundColor: '#1E4FD8', borderRadius: 4 },
  ],
}));
const monthsChart = computed(() => ({
  labels: an.value.months.map((m) => monthLabel(m.month)),
  datasets: [{ label: 'Súper', data: an.value.months.map((m) => m.total), backgroundColor: '#FB8C00', borderRadius: 4 }],
}));

// ---- Productos ----
function openProduct(p = null) {
  editingProduct.value = p;
  productDialog.value = true;
}
async function toggleBasic(p) {
  try {
    const { data } = await api.put(`/products/${p.id}`, { ...p, is_basic: !p.is_basic });
    Object.assign(p, data);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
function onHousehold(data) {
  household.value = data.household_size;
  products.value = data.products;
}
async function setHousehold(n) {
  savingHousehold.value = n;
  try {
    const { data } = await api.post('/products/household', { size: n, rescale: true });
    onHousehold(data);
    householdMenu.value = false;
    toast(data.changed ? `Listo: ajusté la cantidad de ${data.changed} productos para ${n} persona${n === 1 ? '' : 's'}` : 'Guardado');
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    savingHousehold.value = null;
  }
}
async function seed() {
  seeding.value = true;
  try {
    const { data } = await api.post('/products/seed', household.value ? { household_size: household.value } : {});
    products.value = data.products;
    toast(data.added ? `Se agregaron ${data.added} productos con precio aproximado. Marca con ★ tus básicos y ajusta cantidades.` : 'Ya tenías todos los productos sugeridos');
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    seeding.value = false;
  }
}

/** Corrección rápida del precio desde la tabla: queda como precio real (reemplaza al aproximado). */
function startPrice(p) {
  priceForm.value = { price: p.price.last?.price ?? null, store_id: p.price.last?.approx ? null : p.price.last?.store_id ?? null,
    presentation: p.price.last?.presentation ?? p.presentation ?? null };
}
/** Tamaños para elegir: los comunes de la guía más el tuyo. */
const sizesOf = (p) => [...new Set([p.presentation, ...(p.guide?.sizes || [])].filter(Boolean))];
/** " · 3.75 L · $16.53/litro" debajo del precio. */
function sizeNote(p) {
  const l = p.price.last;
  if (!l?.presentation) return '';
  const u = unitPrice(l.price, l.presentation);
  return ` · ${l.presentation}${u && Math.abs(u.value - l.price) > 0.005 ? ` · ${money(u.value)}/${u.noun}` : ''}`;
}
async function savePrice(p) {
  if (!priceForm.value.price) return;
  savingPrice.value = true;
  try {
    const { data } = await api.post(`/products/${p.id}/prices`, priceForm.value);
    Object.assign(p, { price: data.price });
    toast(`Precio de ${p.name} actualizado`);
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    savingPrice.value = false;
  }
}

// ---- Guía de marcas ----
const withGuide = computed(() => products.value.filter((p) => p.is_active && p.guide));
const guideAreas = computed(() => Object.entries(AREAS).filter(([k]) => withGuide.value.some((p) => p.area === k)).map(([value, a]) => ({ value, ...a })));
const guideGroups = computed(() => {
  const q = (brandSearch.value || '').toLowerCase().trim();
  const match = (p) => !q || searchText(p).includes(normalize(q));
  const list = withGuide.value.filter((p) => (brandArea.value === 'todas' || !brandArea.value || p.area === brandArea.value) && match(p));
  return Object.entries(AREAS)
    .map(([area, a]) => ({ area, ...a, items: list.filter((p) => p.area === area).sort((x, y) => healthRank(x.guide.level) - healthRank(y.guide.level) || x.name.localeCompare(y.name, 'es')) }))
    .filter((g) => g.items.length);
});
/** Último precio de la marca, llevado a tu tamaño (si lo compraste en otro, por litro/kilo). */
const brandPrice = (p, brand) => {
  const rows = (p.price.records || []).filter((r) => !r.approx && r.brand === brand);
  return rows.length ? estimatePrice(rows, { presentation: p.presentation, brand }) : null;
};
/** Marcas que compraste y que no están en la guía. */
function otherBrands(p) {
  const known = new Set(p.guide.options.flatMap((o) => o.brands.map((b) => brandText(o.variant, b))));
  return (p.price.by_brand || []).filter((b) => !known.has(b.brand));
}
async function setSize(p, presentation) {
  if (p.presentation === presentation) return;
  try {
    const { data } = await api.put(`/products/${p.id}`, { ...p, presentation });
    Object.assign(p, data);
    toast(`${p.name}: normalmente compras ${presentation}`);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
async function setPreferred(p, brand) {
  const value = p.brand === brand ? null : brand;
  try {
    const { data } = await api.put(`/products/${p.id}`, { ...p, brand: value });
    Object.assign(p, data);
    toast(value ? `${p.name}: tu marca preferida es ${brand}` : `${p.name}: sin marca preferida`);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Tiendas ----
async function addStore() {
  const name = (typeof newStore.value === 'string' ? newStore.value : newStore.value?.title || '').trim();
  if (!name) return;
  try {
    await api.post('/stores', { name, color: PALETTE[stores.value.length % PALETTE.length] });
    newStore.value = null;
    loadStores();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
function openStore(s) {
  storeForm.value = { ...s };
  storeDialog.value = true;
}
async function saveStore(s, changes, fromDialog = false) {
  try {
    await api.put(`/stores/${s.id}`, { name: s.name, color: s.color, is_active: s.is_active, ...changes });
    if (fromDialog) storeDialog.value = false;
    loadStores();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
async function removeStore(s) {
  const text = s.prices ? 'Tiene precios registrados: se desactiva y su historial se conserva para comparar.' : 'Se elimina la tienda.';
  if (!(await ui.ask(`¿${s.prices ? 'Desactivar' : 'Eliminar'} “${s.name}”?`, text))) return;
  try {
    await api.delete(`/stores/${s.id}`);
    loadStores();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Carga ----
async function loadLists() {
  const { data } = await api.get('/shopping-lists');
  lists.value = data.lists;
  budget.value = data.budget;
  suggestedName.value = data.suggested_name;
}
async function loadProducts() {
  products.value = (await api.get('/products')).data;
}
async function loadStores() {
  const { data } = await api.get('/stores');
  stores.value = data.stores;
  suggestedStores.value = data.suggested.filter((n) => !data.stores.some((s) => s.name.toLowerCase() === n.toLowerCase()));
}
async function loadAnalysis() {
  try { an.value = (await api.get('/shopping/analysis')).data; } catch (e) { toast(errorMessage(e), 'error'); }
}

watch(tab, (v) => {
  router.replace({ query: { ...route.query, tab: v === 'listas' ? undefined : v } });
  if (v === 'analisis' || v === 'tiendas') loadAnalysis();
});

onMounted(async () => {
  try {
    await Promise.all([loadLists(), loadProducts(), loadStores(), api.get('/me').then(({ data }) => { household.value = data.household_size ?? null; })]);
    if (tab.value === 'analisis' || tab.value === 'tiendas') loadAnalysis();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loaded.value = true;
  }
});
</script>

<style scoped>
.price-cell:hover { opacity: 0.75; }
</style>
