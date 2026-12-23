<template>
  <v-dialog v-model="open" max-width="600" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ project ? 'Editar proyecto' : 'Nuevo proyecto' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12"><v-text-field v-model="form.name" label="¿Qué quieres hacer?" placeholder="Ej. Pintar fachada, cocina nueva, poner minisplit en la sala"
              :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" autofocus /></v-col>
            <v-col cols="12" sm="6">
              <v-select v-model="form.category" :items="PROJECT_CATEGORIES" label="Tipo">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template>
              </v-select>
            </v-col>
            <v-col cols="12" sm="6">
              <v-select v-model="form.status" :items="PROJECT_STATUSES" label="Estado">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" :base-color="item.raw.color" /></template>
              </v-select>
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model.number="form.budget" label="Presupuesto (opcional)" type="number" prefix="$" min="0"
                hint="Si no lo sabes, elige una cotización y se pone sola" persistent-hint />
            </v-col>
            <v-col cols="12" sm="6">
              <v-select v-model="form.provider_id" :items="providers" item-title="name" item-value="id" label="Quién lo hace (opcional)" clearable />
            </v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.start_date" label="Inicio" type="date" clearable /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.target_date" label="Para cuándo" type="date" clearable /></v-col>
            <v-col v-if="form.status === 'terminado'" cols="12" sm="4"><v-text-field v-model="form.end_date" label="Terminó" type="date" clearable /></v-col>
            <v-col cols="12">
              <v-switch v-model="form.adds_value" color="success" inset hide-details
                label="Sube el valor de la casa (remodelación, ampliación, cocina, baño…)" />
            </v-col>
            <v-col v-if="!project" cols="12">
              <v-switch v-model="form.seed_stages" color="primary" inset hide-details label="Agregar etapas sugeridas (cotizar, comprar material, obra…)" />
            </v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (medidas, colores, ideas…)" rows="2" auto-grow /></v-col>
          </v-row>
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="project" variant="text" color="error" prepend-icon="mdi-delete-outline" @click="remove">Eliminar</v-btn>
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
import { PROJECT_CATEGORIES, PROJECT_STATUSES } from '@/utils/home';

const open = defineModel({ type: Boolean });
const props = defineProps({
  home: { type: Object, required: true },
  project: { type: Object, default: null },
  providers: { type: Array, default: () => [] },
});
const emit = defineEmits(['saved', 'deleted']);
const { mobile } = useDisplay();
const ui = useUiStore();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  const p = props.project;
  form.value = p
    ? { name: p.name, category: p.category, status: p.status, budget: p.budget, provider_id: p.provider_id, start_date: p.start_date,
      target_date: p.target_date, end_date: p.end_date, adds_value: p.adds_value, notes: p.notes }
    : { name: '', category: 'remodelacion', status: 'idea', budget: null, provider_id: null, start_date: null, target_date: null, end_date: null,
      adds_value: true, seed_stages: true, notes: '' };
});
watch(() => form.value.category, (c) => {
  if (!props.project) form.value.adds_value = ['remodelacion', 'ampliacion', 'mejora'].includes(c);
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const { data } = props.project
      ? await api.put(`/home-projects/${props.project.id}`, form.value)
      : await api.post(`/homes/${props.home.id}/projects`, form.value);
    toast(props.project ? 'Proyecto actualizado' : 'Proyecto creado');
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
  if (!(await ui.ask(`¿Eliminar “${props.project.name}”?`, 'Se borran sus cotizaciones, gastos y etapas. Los gastos ya registrados en Movimientos se conservan.'))) return;
  try {
    const { data } = await api.delete(`/home-projects/${props.project.id}`);
    open.value = false;
    emit('saved', data);
    emit('deleted');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
