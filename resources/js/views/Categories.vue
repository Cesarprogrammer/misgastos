<template>
  <div>
    <div class="page-header">
      <h1>Categorías</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="edit()">Nueva categoría</v-btn>
    </div>

    <v-row>
      <v-col v-for="group in groups" :key="group.type" cols="12" md="6">
        <v-card class="pa-4">
          <div class="stat-label mb-2">{{ group.title }}</div>
          <v-list class="py-0" bg-color="transparent">
            <v-list-item v-for="c in group.items" :key="c.id" class="px-0" @click="edit(c)">
              <template #prepend>
                <v-avatar :color="c.color" variant="tonal" size="36"><v-icon :icon="c.icon" size="18" /></v-avatar>
              </template>
              <v-list-item-title>{{ c.name }}</v-list-item-title>
              <v-list-item-subtitle>
                <v-chip v-if="c.classification" :color="classColors[c.classification]" variant="tonal" size="x-small" class="mr-1">{{ c.classification }}</v-chip>
                {{ c.transactions_count }} movimientos
              </v-list-item-subtitle>
              <template #append>
                <v-btn icon="mdi-delete-outline" size="small" variant="text" @click.stop="remove(c)" />
              </template>
            </v-list-item>
          </v-list>
        </v-card>
      </v-col>
    </v-row>

    <v-dialog v-model="dialog" max-width="480">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ form.id ? 'Editar categoría' : 'Nueva categoría' }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="form.name" label="Nombre" :error-messages="errors.name" />
          <v-select v-model="form.type" :items="[{ value: 'gasto', title: 'Gasto' }, { value: 'ingreso', title: 'Ingreso' }]" label="Tipo" />
          <v-select v-if="form.type === 'gasto'" v-model="form.classification" :items="classItems" label="Clasificación (regla 50/30/20)"
            hint="Necesidad: indispensable · Deseo: prescindible · Ahorro: ahorro, inversión o pago de deudas" persistent-hint class="mb-3" />
          <ColorIconPicker v-model:color="form.color" v-model:icon="form.icon" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer /><v-btn variant="text" @click="dialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import ColorIconPicker from '@/components/ColorIconPicker.vue';

const catalogs = useCatalogStore();
const ui = useUiStore();
const dialog = ref(false);
const saving = ref(false);
const errors = ref({});
const form = ref({});

const classColors = { necesidad: 'info', deseo: 'warning', ahorro: 'success' };
const classItems = [
  { value: 'necesidad', title: 'Necesidad (50%)' },
  { value: 'deseo', title: 'Deseo (30%)' },
  { value: 'ahorro', title: 'Ahorro / deudas (20%)' },
];
const groups = computed(() => [
  { type: 'gasto', title: 'Gastos', items: catalogs.expenseCategories },
  { type: 'ingreso', title: 'Ingresos', items: catalogs.incomeCategories },
]);

function edit(c = null) {
  errors.value = {};
  form.value = c ? { ...c } : { name: '', type: 'gasto', classification: 'necesidad', color: '#1E4FD8', icon: 'mdi-tag' };
  dialog.value = true;
}

async function save() {
  saving.value = true;
  try {
    if (form.value.type === 'ingreso') form.value.classification = null;
    if (form.value.id) await api.put(`/categories/${form.value.id}`, form.value);
    else await api.post('/categories', form.value);
    await catalogs.refresh();
    dialog.value = false;
    toast('Categoría guardada');
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove(c) {
  const msg = c.transactions_count ? `Sus ${c.transactions_count} movimientos quedarán sin categoría y se eliminará su presupuesto.` : undefined;
  if (!(await ui.ask(`¿Eliminar "${c.name}"?`, msg))) return;
  try {
    await api.delete(`/categories/${c.id}`);
    await catalogs.refresh();
    toast('Categoría eliminada');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
