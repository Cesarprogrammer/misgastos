<template>
  <div>
    <div class="d-flex align-center flex-wrap ga-2 mb-3">
      <v-btn-toggle v-model="filter" density="compact" variant="outlined" divided color="primary" mandatory>
        <v-btn value="activos">Activos</v-btn>
        <v-btn value="terminados">Terminados</v-btn>
        <v-btn value="todos">Todos</v-btn>
      </v-btn-toggle>
      <v-spacer />
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openProject()">Nuevo proyecto</v-btn>
    </div>

    <v-row v-if="totals.count" class="mb-1">
      <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">En obra / por hacer</div><div class="text-h6">{{ totals.active }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Presupuesto pendiente</div><div class="text-h6 money">{{ money(totals.pending) }}</div>
        <div class="text-caption text-medium-emphasis">lo que falta gastar de lo activo</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Gastado {{ year }}</div><div class="text-h6 money">{{ money(totals.yearSpent) }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Invertido en mejoras</div><div class="text-h6 money text-success">{{ money(home.wealth.invested_improvements) }}</div>
        <div class="text-caption text-medium-emphasis">suben el valor de tu casa</div></v-card></v-col>
    </v-row>

    <v-card v-if="!list.length" class="pa-8 text-center text-medium-emphasis">
      <v-icon icon="mdi-hammer-wrench" size="44" class="mb-2" /><br>
      {{ filter === 'terminados' ? 'Aún no terminas ningún proyecto.' : 'Anota lo que quieres hacerle a tu casa: pintar, remodelar la cocina, ampliar un cuarto…' }}<br>
      <span class="text-caption">Compara cotizaciones, lleva lo que gastas contra tu presupuesto y el avance por etapas.</span>
    </v-card>

    <v-row>
      <v-col v-for="p in list" :key="p.id" cols="12" md="6">
        <v-card class="pa-4 h-100 cursor-pointer" @click="openSheet(p)">
          <div class="d-flex align-center ga-2">
            <v-icon :icon="projectCategory(p.category).icon" color="primary" />
            <span class="font-weight-medium text-truncate">{{ p.name }}</span>
            <v-spacer />
            <v-chip size="x-small" :color="projectStatus(p.status).color" variant="tonal" :prepend-icon="projectStatus(p.status).icon">{{ projectStatus(p.status).title }}</v-chip>
          </div>
          <div class="text-caption text-medium-emphasis mt-1">
            {{ projectCategory(p.category).title }}<span v-if="p.provider"> · {{ p.provider.name }}</span><span v-if="p.target_date && p.status !== 'terminado'"> · para {{ date(p.target_date) }}</span>
          </div>
          <div class="d-flex align-end mt-3">
            <div>
              <div class="text-caption text-medium-emphasis">Gastado</div>
              <div class="text-h6 money" :class="p.over_pct ? 'text-error' : ''">{{ money(p.spent) }}</div>
            </div>
            <v-spacer />
            <div class="text-end">
              <div class="text-caption text-medium-emphasis">{{ p.budget_used !== null ? 'Presupuesto' : 'Cotización más baja' }}</div>
              <div class="money">{{ p.budget_used !== null ? money(p.budget_used) : p.cheapest_quote ? money(p.cheapest_quote) : '—' }}</div>
            </div>
          </div>
          <v-progress-linear v-if="p.budget_used" :model-value="Math.min(100, (p.spent / p.budget_used) * 100)" :color="p.over_pct ? 'error' : 'primary'" height="6" rounded class="mt-2" />
          <div v-if="p.over_pct" class="text-caption text-error mt-1">{{ p.over_pct }}% arriba del presupuesto</div>
          <div class="d-flex text-caption text-medium-emphasis mt-2 ga-3">
            <span v-if="p.progress !== null"><v-icon icon="mdi-format-list-checks" size="14" /> {{ p.progress }}% de avance</span>
            <span v-if="p.quotes.length"><v-icon icon="mdi-file-document-multiple-outline" size="14" /> {{ p.quotes.length }} cotización(es)</span>
            <span v-if="p.adds_value" class="text-success"><v-icon icon="mdi-trending-up" size="14" /> sube el valor</span>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Ficha del proyecto -->
    <v-dialog v-model="sheet" max-width="760" :fullscreen="mobile" scrollable>
      <v-card v-if="current">
        <v-card-title class="d-flex align-center pt-4 px-5">
          <v-icon :icon="projectCategory(current.category).icon" color="primary" class="mr-2" />
          <div class="text-truncate">
            <div class="text-truncate">{{ current.name }}</div>
            <div class="text-caption text-medium-emphasis">{{ projectCategory(current.category).title }}</div>
          </div>
          <v-spacer />
          <v-menu>
            <template #activator="{ props }">
              <v-chip v-bind="props" :color="projectStatus(current.status).color" variant="tonal" :prepend-icon="projectStatus(current.status).icon" append-icon="mdi-menu-down" class="mr-1">
                {{ projectStatus(current.status).title }}</v-chip>
            </template>
            <v-list density="compact">
              <v-list-item v-for="s in PROJECT_STATUSES" :key="s.value" :title="s.title" :prepend-icon="s.icon" :base-color="s.color" @click="setStatus(s.value)" />
            </v-list>
          </v-menu>
          <v-btn icon="mdi-pencil" size="small" variant="text" @click="openProject(current)" />
          <v-btn icon="mdi-close" size="small" variant="text" @click="sheet = false" />
        </v-card-title>

        <v-card-text class="px-5">
          <v-row dense class="mb-2">
            <v-col cols="4"><div class="stat-label">Presupuesto</div><div class="text-h6 money">{{ current.budget_used !== null ? money(current.budget_used) : '—' }}</div></v-col>
            <v-col cols="4"><div class="stat-label">Gastado</div><div class="text-h6 money" :class="current.over_pct ? 'text-error' : ''">{{ money(current.spent) }}</div></v-col>
            <v-col cols="4"><div class="stat-label">{{ current.remaining !== null && current.remaining < 0 ? 'Te pasaste' : 'Queda' }}</div>
              <div class="text-h6 money" :class="current.remaining < 0 ? 'text-error' : 'text-success'">{{ current.remaining !== null ? money(Math.abs(current.remaining)) : '—' }}</div></v-col>
          </v-row>
          <div v-if="current.notes" class="text-body-2 text-medium-emphasis mb-3" style="white-space: pre-wrap">{{ current.notes }}</div>

          <v-tabs v-model="sheetTab" color="primary" density="compact" class="mb-3">
            <v-tab value="cotizaciones">Cotizaciones ({{ current.quotes.length }})</v-tab>
            <v-tab value="gastos">Gastos ({{ current.expenses.length }})</v-tab>
            <v-tab value="etapas">Etapas{{ current.progress !== null ? ` (${current.progress}%)` : '' }}</v-tab>
          </v-tabs>

          <!-- Cotizaciones -->
          <div v-if="sheetTab === 'cotizaciones'">
            <div v-if="current.quotes.length > 1" class="text-caption text-medium-emphasis mb-2">
              Diferencia entre la más cara y la más barata: <b>{{ money(maxQuote - current.cheapest_quote) }}</b>. Antes de elegir, compara qué incluye cada una.
            </div>
            <v-alert v-else-if="current.quotes.length === 1" type="info" variant="tonal" density="compact" class="mb-2">Pide al menos 2 cotizaciones más para comparar precio y qué incluye.</v-alert>
            <v-card v-for="q in current.quotes" :key="q.id" variant="outlined" class="pa-3 mb-2" :color="q.chosen ? 'success' : undefined">
              <div class="d-flex align-center ga-2">
                <v-icon :icon="q.chosen ? 'mdi-check-circle' : 'mdi-file-document-outline'" :color="q.chosen ? 'success' : undefined" />
                <span class="font-weight-medium">{{ q.provider?.name || q.provider_name }}</span>
                <v-chip v-if="q.amount === current.cheapest_quote && current.quotes.length > 1" size="x-small" color="success" variant="tonal">más barata</v-chip>
                <v-spacer />
                <span class="money font-weight-medium">{{ money(q.amount) }}</span>
              </div>
              <div v-if="q.includes" class="text-caption text-medium-emphasis mt-1">Incluye: {{ q.includes }}</div>
              <div class="d-flex align-center mt-1">
                <span class="text-caption text-medium-emphasis">{{ q.date ? date(q.date) : '' }}</span>
                <v-spacer />
                <v-btn size="small" variant="text" :color="q.chosen ? undefined : 'success'" @click="choose(q)">{{ q.chosen ? 'Quitar elección' : 'Elegir esta' }}</v-btn>
                <v-btn icon="mdi-delete" size="x-small" variant="text" @click="del(`/home-project-quotes/${q.id}`, 'la cotización')" />
              </div>
            </v-card>
            <v-card variant="tonal" class="pa-3">
              <div class="text-body-2 font-weight-medium mb-2">Agregar cotización</div>
              <v-row dense>
                <v-col cols="12" sm="6">
                  <v-combobox v-model="quote.who" :items="providers" item-title="name" label="¿De quién?" density="compact" hide-details
                    placeholder="Elige o escribe el nombre" />
                </v-col>
                <v-col cols="12" sm="6"><v-text-field v-model.number="quote.amount" label="Monto" type="number" prefix="$" min="0" density="compact" hide-details /></v-col>
                <v-col cols="12"><v-text-field v-model="quote.includes" label="¿Qué incluye? (material, mano de obra, tiempo, garantía…)" density="compact" hide-details /></v-col>
              </v-row>
              <div class="d-flex mt-2"><v-spacer /><v-btn color="primary" variant="flat" size="small" :disabled="!quote.who || !quote.amount" :loading="saving" @click="addQuote">Agregar</v-btn></div>
            </v-card>
          </div>

          <!-- Gastos -->
          <div v-if="sheetTab === 'gastos'">
            <v-table v-if="current.expenses.length" density="compact" class="mb-3">
              <tbody>
                <tr v-for="e in current.expenses" :key="e.id">
                  <td style="width: 100px">{{ shortDate(e.date) }}</td>
                  <td>{{ e.concept }}<span v-if="e.transaction_id" class="text-caption text-success ml-1"><v-icon icon="mdi-link-variant" size="12" /> Movimientos</span></td>
                  <td class="money text-end">{{ money(e.amount) }}</td>
                  <td class="text-end" style="width: 40px"><v-btn icon="mdi-delete" size="x-small" variant="text" @click="del(`/home-project-expenses/${e.id}`, 'el gasto', e.transaction_id)" /></td>
                </tr>
                <tr class="font-weight-medium"><td /><td>Total</td><td class="money text-end">{{ money(current.spent) }}</td><td /></tr>
              </tbody>
            </v-table>
            <v-card variant="tonal" class="pa-3">
              <div class="text-body-2 font-weight-medium mb-2">Anotar gasto</div>
              <v-row dense>
                <v-col cols="12" sm="6"><v-combobox v-model="expense.concept" :items="CONCEPTS" label="Concepto" density="compact" hide-details /></v-col>
                <v-col cols="6" sm="3"><v-text-field v-model.number="expense.amount" label="Monto" type="number" prefix="$" min="0" density="compact" hide-details /></v-col>
                <v-col cols="6" sm="3"><v-text-field v-model="expense.date" label="Fecha" type="date" density="compact" hide-details /></v-col>
                <v-col cols="12"><PaymentFields v-model="pay" :errors="errors" default-category="Vivienda / Renta" /></v-col>
              </v-row>
              <div class="d-flex mt-2"><v-spacer /><v-btn color="primary" variant="flat" size="small" :disabled="!expense.concept || !expense.amount" :loading="saving" @click="addExpense">Agregar</v-btn></div>
            </v-card>
          </div>

          <!-- Etapas -->
          <div v-if="sheetTab === 'etapas'">
            <v-progress-linear v-if="current.progress !== null" :model-value="current.progress" color="success" height="8" rounded class="mb-3" />
            <v-list density="compact" class="py-0">
              <v-list-item v-for="t in current.tasks" :key="t.id" class="px-0">
                <template #prepend><v-checkbox-btn :model-value="t.done" color="success" @update:model-value="(v) => toggleTask(t, v)" /></template>
                <v-list-item-title :class="{ 'text-decoration-line-through text-medium-emphasis': t.done }">{{ t.name }}</v-list-item-title>
                <template #append><v-btn icon="mdi-close" size="x-small" variant="text" @click="del(`/home-project-tasks/${t.id}`, 'la etapa')" /></template>
              </v-list-item>
            </v-list>
            <div class="d-flex ga-2 mt-2">
              <v-text-field v-model="taskName" placeholder="Agregar etapa o pendiente" density="compact" hide-details @keydown.enter="addTask" />
              <v-btn variant="tonal" :disabled="!taskName.trim()" @click="addTask">Agregar</v-btn>
            </div>
          </div>
        </v-card-text>
      </v-card>
    </v-dialog>

    <ProjectDialog v-model="projectDialog" :home="home" :project="editingProject" :providers="providers" @saved="onSaved" @deleted="sheet = false" />
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { date, money, shortDate, today } from '@/utils/format';
import { PROJECT_STATUSES, projectCategory, projectStatus } from '@/utils/home';
import { paymentPayload } from '@/utils/vehicle';
import PaymentFields from '@/components/PaymentFields.vue';
import ProjectDialog from '@/components/home/ProjectDialog.vue';

/** Pestaña Proyectos de Mi casa: remodelaciones y mejoras con cotizaciones, gastos y etapas. */
const props = defineProps({
  home: { type: Object, required: true },
  providers: { type: Array, default: () => [] },
});
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();
const ui = useUiStore();
const year = new Date().getFullYear();

const CONCEPTS = ['Material', 'Mano de obra', 'Anticipo', 'Liquidación', 'Flete / acarreo', 'Herramienta', 'Permiso / trámite', 'Muebles o equipo'];

const filter = ref('activos');
const list = computed(() => props.home.projects.filter((p) => filter.value === 'todos'
  || (filter.value === 'terminados' ? ['terminado', 'cancelado'].includes(p.status) : !['terminado', 'cancelado'].includes(p.status))));
const totals = computed(() => {
  const ps = props.home.projects;
  const active = ps.filter((p) => !['terminado', 'cancelado'].includes(p.status));
  return {
    count: ps.length,
    active: active.length,
    pending: active.reduce((s, p) => s + Math.max(0, (p.budget_used ?? 0) - p.spent), 0),
    yearSpent: ps.flatMap((p) => p.expenses).filter((e) => e.date.startsWith(String(year))).reduce((s, e) => s + e.amount, 0),
  };
});

// ---- Ficha ----
const sheet = ref(false);
const sheetTab = ref('cotizaciones');
const currentId = ref(null);
const current = computed(() => props.home.projects.find((p) => p.id === currentId.value) || null);
const maxQuote = computed(() => Math.max(...(current.value?.quotes || []).map((q) => q.amount)));
const saving = ref(false);
const errors = ref({});

function openSheet(p) {
  currentId.value = p.id;
  sheetTab.value = p.status === 'en_curso' ? 'gastos' : p.quotes.length || p.status === 'cotizando' || p.status === 'idea' ? 'cotizaciones' : 'gastos';
  resetForms();
  sheet.value = true;
}

const quote = ref({});
const expense = ref({});
const pay = ref({});
const taskName = ref('');
function resetForms() {
  quote.value = { who: null, amount: null, includes: '' };
  expense.value = { concept: 'Material', amount: null, date: today() };
  pay.value = { expense: true };
  taskName.value = '';
  errors.value = {};
}

async function run(fn, msg) {
  saving.value = true;
  errors.value = {};
  try {
    emit('saved', (await fn()).data);
    if (msg) toast(msg);
    return true;
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
    return false;
  } finally {
    saving.value = false;
  }
}

async function addQuote() {
  const who = quote.value.who;
  const payload = { amount: quote.value.amount, includes: quote.value.includes, date: today(),
    ...(typeof who === 'object' && who ? { provider_id: who.id } : { provider_name: String(who).trim() }) };
  if (await run(() => api.post(`/home-projects/${current.value.id}/quotes`, payload), 'Cotización agregada')) resetForms();
}
const choose = (q) => run(() => api.post(`/home-project-quotes/${q.id}/choose`), q.chosen ? null : 'Cotización elegida');

async function addExpense() {
  const payload = { ...expense.value, ...paymentPayload(pay.value) };
  if (await run(() => api.post(`/home-projects/${current.value.id}/expenses`, payload), 'Gasto anotado')) resetForms();
}

const toggleTask = (t, done) => run(() => api.patch(`/home-project-tasks/${t.id}`, { done }));
async function addTask() {
  if (!taskName.value.trim()) return;
  if (await run(() => api.post(`/home-projects/${current.value.id}/tasks`, { name: taskName.value.trim() }))) taskName.value = '';
}

async function setStatus(status) {
  const p = current.value;
  if (status === 'terminado' && p.adds_value) toast('¡Listo! Si subió lo que vale tu casa, actualiza su valor en Patrimonio.');
  await run(() => api.put(`/home-projects/${p.id}`, { name: p.name, category: p.category, status, budget: p.budget, provider_id: p.provider_id,
    start_date: p.start_date, target_date: p.target_date, end_date: status === 'terminado' ? p.end_date : null, adds_value: p.adds_value, notes: p.notes }));
}

async function del(url, what, linked = false) {
  if (!(await ui.ask(`¿Eliminar ${what}?`, linked ? 'También se eliminará el gasto ligado en Movimientos.' : 'Esta acción no se puede deshacer.'))) return;
  await run(() => api.delete(url));
}

// ---- Alta / edición ----
const projectDialog = ref(false);
const editingProject = ref(null);
function openProject(p = null) {
  editingProject.value = p;
  projectDialog.value = true;
}
function onSaved(data) {
  emit('saved', data);
  if (!editingProject.value && data.projects?.length) {
    // Recién creado: abre su ficha.
    openSheet(data.projects[0]);
  }
}
</script>
