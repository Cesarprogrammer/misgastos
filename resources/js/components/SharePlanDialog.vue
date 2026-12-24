<template>
  <v-dialog v-model="open" max-width="560" :fullscreen="mobile" scrollable>
    <v-card v-if="period">
      <v-card-title class="d-flex align-center pt-4 px-5">
        <div>
          <div>Compartir mi plan</div>
          <div class="text-caption text-medium-emphasis">Quincena del {{ periodLabel(period) }}</div>
        </div>
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>
      <v-card-text class="px-5">
        <v-select v-model="idx" :items="periodItems" label="¿Qué quincena?" density="comfortable" />
        <v-switch v-model="details" color="primary" density="compact" hide-details inset label="Incluir cada pago (fecha y monto)" />

        <v-row dense class="mt-3">
          <v-col v-if="canShareFile" cols="12">
            <v-btn block color="success" variant="flat" size="large" prepend-icon="mdi-share-variant" @click="sharePdf">Compartir PDF (WhatsApp, correo…)</v-btn>
          </v-col>
          <v-col cols="12" sm="6">
            <v-btn block color="success" :variant="canShareFile ? 'tonal' : 'flat'" prepend-icon="mdi-whatsapp" @click="whatsapp">Enviar por WhatsApp</v-btn>
          </v-col>
          <v-col cols="12" sm="6">
            <v-btn block color="primary" variant="tonal" prepend-icon="mdi-file-pdf-box" @click="download">Descargar PDF</v-btn>
          </v-col>
          <v-col cols="12" sm="6">
            <v-btn block variant="tonal" prepend-icon="mdi-printer" @click="print">Imprimir</v-btn>
          </v-col>
          <v-col cols="12" sm="6">
            <v-btn block variant="tonal" prepend-icon="mdi-content-copy" @click="copy">Copiar texto</v-btn>
          </v-col>
        </v-row>
        <div class="text-caption text-medium-emphasis mt-3">
          <b>Enviar por WhatsApp</b> abre WhatsApp con el plan como mensaje; elige tu propio chat ("Tú") para mandártelo a ti.
        </div>

        <div class="stat-label mt-4 mb-1">Vista previa del mensaje</div>
        <pre class="preview">{{ text }}</pre>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import { toast } from '@/api';
import { money } from '@/utils/format';
import { periodLabel, planPdf, planPdfName, planText } from '@/utils/planShare';

const open = defineModel({ type: Boolean });
const props = defineProps({
  periods: { type: Array, default: () => [] },
  selected: { type: Number, default: 0 },
});
const { mobile } = useDisplay();

const idx = ref(0);
const details = ref(localStorage.getItem('plan-share-details') !== '0');
watch(details, (v) => localStorage.setItem('plan-share-details', v ? '1' : '0'));
watch(open, (v) => { if (v) idx.value = props.selected; });

const period = computed(() => props.periods[idx.value] || null);
const periodItems = computed(() => props.periods.map((p, i) => ({
  value: i, title: `${p.current ? 'Esta quincena · ' : ''}${periodLabel(p)} · te queda ${money(p.free_after_usual)}`,
})));
const opts = computed(() => ({ details: details.value }));
const text = computed(() => (period.value ? planText(period.value, opts.value) : ''));

const canShareFile = computed(() => {
  try {
    return !!navigator.canShare?.({ files: [new File(['x'], 'x.pdf', { type: 'application/pdf' })] });
  } catch {
    return false;
  }
});
const makePdf = () => planPdf(period.value, opts.value);

async function sharePdf() {
  const file = new File([makePdf().output('blob')], planPdfName(period.value), { type: 'application/pdf' });
  try {
    await navigator.share({ files: [file], title: 'Plan de la quincena' });
  } catch (e) {
    if (e?.name !== 'AbortError') toast('No se pudo compartir; descarga el PDF y adjúntalo.', 'error');
  }
}
function download() {
  makePdf().save(planPdfName(period.value));
}
function print() {
  const doc = makePdf();
  doc.autoPrint();
  const w = window.open(doc.output('bloburl'), '_blank');
  if (!w) toast('Tu navegador bloqueó la ventana. Usa "Descargar PDF" e imprímelo desde ahí.', 'error');
}
function whatsapp() {
  window.open(`https://wa.me/?text=${encodeURIComponent(text.value)}`, '_blank');
}
async function copy() {
  try {
    await navigator.clipboard.writeText(text.value);
    toast('Plan copiado: pégalo en WhatsApp o donde quieras');
  } catch {
    toast('No se pudo copiar', 'error');
  }
}
</script>

<style scoped>
.preview {
  white-space: pre-wrap;
  font-family: inherit;
  font-size: 13px;
  line-height: 1.45;
  max-height: 300px;
  overflow-y: auto;
  padding: 12px;
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.05);
}
</style>
