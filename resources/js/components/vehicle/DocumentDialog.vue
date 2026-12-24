<template>
  <v-dialog v-model="open" max-width="620" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ doc ? 'Editar documento' : 'Nuevo documento' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>

      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <v-row dense>
            <v-col cols="12" sm="6">
              <v-select v-model="form.type" :items="DOC_TYPES" label="Tipo" @update:model-value="suggestName">
                <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template>
              </v-select>
            </v-col>
            <v-col cols="12" sm="6">
              <v-text-field v-model="form.name" label="Nombre" :error-messages="errors.name" :rules="[(v) => !!v || 'Requerido']" />
            </v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.provider" :label="form.type === 'seguro' ? 'Aseguradora' : 'Emisor (opcional)'" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.number" :label="form.type === 'seguro' ? 'Número de póliza' : 'Folio / número (opcional)'" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.issue_date" label="Desde" type="date" :error-messages="errors.issue_date" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.expiry_date" label="Vence" type="date" :error-messages="errors.expiry_date" clearable /></v-col>
            <v-col cols="12" sm="4">
              <v-text-field v-model.number="form.remind_days" label="Avisarme" type="number" suffix="días antes" min="0" />
            </v-col>
            <v-col cols="12" sm="6"><v-text-field v-model.number="form.cost" label="Costo (opcional)" type="number" prefix="$" min="0" /></v-col>
            <v-col v-if="form.cost > 0" cols="12">
              <PaymentFields v-model="pay" :errors="errors" :default-category="form.type === 'seguro' ? 'Seguros' : 'Transporte / Gasolina'" />
            </v-col>
            <v-col cols="12">
              <div v-if="doc?.file_name && !dropFile && !replacing" class="d-flex align-center pa-3 rounded border">
                <v-icon :icon="doc.file_mime === 'application/pdf' ? 'mdi-file-pdf-box' : 'mdi-file-image'" color="primary" class="mr-2" />
                <div class="flex-grow-1 text-truncate"><div class="text-body-2 text-truncate">{{ doc.file_name }}</div><div class="text-caption text-medium-emphasis">{{ fileSize(doc.file_size) }}</div></div>
                <v-btn size="small" variant="text" color="primary" @click="viewFile">Ver</v-btn>
                <v-btn size="small" variant="text" @click="file = null; replacing = true">Cambiar</v-btn>
                <v-btn size="small" variant="text" color="error" @click="dropFile = true">Quitar</v-btn>
              </div>
              <template v-else>
                <v-file-input v-model="file" :accept="FILE_ACCEPT" label="Archivo (opcional)" hint="PDF o foto, hasta 10 MB" persistent-hint
                  prepend-icon="" prepend-inner-icon="mdi-paperclip" show-size :rules="[fileRule]" :error-messages="errors.file" />
                <div v-if="dropFile" class="text-caption text-error mt-1">Se quitará el archivo al guardar. <a href="#" @click.prevent="dropFile = false">Deshacer</a></div>
              </template>
            </v-col>
            <v-col cols="12"><v-textarea v-model="form.notes" label="Notas (opcional)" rows="2" auto-grow
              :placeholder="form.type === 'seguro' ? 'Teléfono de siniestros, cobertura, deducible...' : ''" /></v-col>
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
import { ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { today } from '@/utils/format';
import { DOC_TYPES, paymentFromRecord, paymentPayload } from '@/utils/vehicle';
import PaymentFields from '@/components/PaymentFields.vue';
import { FILE_ACCEPT, fileRule, fileSize, openFile, pickFile, uploadFile } from '@/utils/files';

const open = defineModel({ type: Boolean });
const props = defineProps({
  vehicle: { type: Object, required: true },
  doc: { type: Object, default: null },
  prefill: { type: Object, default: null }, // datos para un documento nuevo (ej. renovar el seguro)
});
const emit = defineEmits(['saved']);
const { mobile } = useDisplay();

const formRef = ref();
const saving = ref(false);
const errors = ref({});
const form = ref({});
const pay = ref({});

watch(open, (v) => {
  if (!v) return;
  errors.value = {};
  file.value = null;
  dropFile.value = false;
  replacing.value = false;
  const d = props.doc;
  const p = props.prefill;
  form.value = d
    ? { ...d }
    : p
      ? { type: p.type, name: p.name, provider: p.provider, number: p.number, issue_date: p.issue_date, expiry_date: p.expiry_date,
          remind_days: p.remind_days, cost: p.cost, notes: p.notes }
      : { type: 'seguro', name: 'Seguro', provider: '', number: '', issue_date: today(), expiry_date: null, remind_days: 30, cost: null, notes: '' };
  pay.value = d ? paymentFromRecord(d) : { ...(p ? paymentFromRecord(p) : {}), expense: true };
});

function suggestName(type) {
  const known = DOC_TYPES.map((t) => t.title);
  if (!form.value.name || known.includes(form.value.name)) form.value.name = DOC_TYPES.find((t) => t.value === type)?.title || '';
}

const file = ref(null);
const dropFile = ref(false);
const replacing = ref(false);
async function viewFile() {
  try { await openFile(`/vehicle-documents/${props.doc.id}/file`, props.doc.file_name); } catch (e) { toast(errorMessage(e), 'error'); }
}
/** Sube, cambia o quita el archivo después de guardar el documento; devuelve el detalle actualizado. */
async function syncFile(data) {
  const id = props.doc?.id ?? data.saved_id;
  const f = pickFile(file.value);
  if (f) {
    try {
      return await uploadFile(`/vehicle-documents/${id}/file`, f);
    } catch (e) {
      toast(`Se guardó, pero no se pudo subir el archivo: ${errorMessage(e)}`, 'error');
      return null;
    }
  }
  if (dropFile.value && props.doc?.file_name) return (await api.delete(`/vehicle-documents/${id}/file`)).data;
  return data;
}

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const payload = { ...form.value, ...paymentPayload({ ...pay.value, expense: pay.value.expense && form.value.cost > 0 }) };
    let { data } = props.doc
      ? await api.put(`/vehicle-documents/${props.doc.id}`, payload)
      : await api.post(`/vehicles/${props.vehicle.id}/documents`, payload);
    data = (await syncFile(data)) || data;
    toast(props.doc ? 'Documento actualizado' : 'Documento registrado');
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
