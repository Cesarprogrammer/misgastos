<template>
  <v-dialog v-model="open" max-width="560" :fullscreen="mobile" scrollable>
    <v-card v-if="list">
      <v-card-title class="d-flex align-center pt-4 px-5">
        <div>
          <div>Compartir o imprimir</div>
          <div class="text-caption text-medium-emphasis">{{ list.name }} · {{ count }} producto(s)</div>
        </div>
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="open = false" />
      </v-card-title>

      <v-card-text class="px-5">
        <div class="stat-label mb-1">Ordenar por</div>
        <v-btn-toggle v-model="groupBy" density="compact" variant="outlined" divided color="primary" mandatory class="mb-3">
          <v-btn value="area" prepend-icon="mdi-format-list-checks">Pasillo</v-btn>
          <v-btn value="store" prepend-icon="mdi-storefront-outline">Tienda</v-btn>
        </v-btn-toggle>
        <v-switch v-model="prices" color="primary" density="compact" hide-details inset label="Incluir precios estimados y total" />
        <v-switch v-if="list.totals.checked && list.totals.checked < list.totals.items" v-model="onlyChecked" color="primary" density="compact" hide-details inset
          :label="`Solo los que palomeaste (${list.totals.checked} de ${list.totals.items})`" />

        <v-row dense class="mt-3">
          <v-col v-if="canShareFile" cols="12">
            <v-btn block color="success" variant="flat" size="large" prepend-icon="mdi-share-variant" :disabled="!count" @click="sharePdf">
              Compartir PDF (WhatsApp, correo…)
            </v-btn>
          </v-col>
          <v-col cols="12" sm="6">
            <v-btn block color="success" :variant="canShareFile ? 'tonal' : 'flat'" prepend-icon="mdi-whatsapp" :disabled="!count" @click="whatsapp">
              Enviar por WhatsApp
            </v-btn>
          </v-col>
          <v-col cols="12" sm="6">
            <v-btn block color="primary" variant="tonal" prepend-icon="mdi-file-pdf-box" :disabled="!count" @click="download">Descargar PDF</v-btn>
          </v-col>
          <v-col cols="12" sm="6">
            <v-btn block variant="tonal" prepend-icon="mdi-printer" :disabled="!count" @click="print">Imprimir</v-btn>
          </v-col>
          <v-col cols="12" sm="6">
            <v-btn block variant="tonal" prepend-icon="mdi-content-copy" :disabled="!count" @click="copy">Copiar texto</v-btn>
          </v-col>
        </v-row>

        <div class="text-caption text-medium-emphasis mt-3">
          <b>Enviar por WhatsApp</b> manda la lista como mensaje de texto (fácil de leer en el celular).
          Para mandar el PDF desde la computadora: descárgalo y adjúntalo en WhatsApp Web con el clip 📎.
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
import { listPdf, listText, pdfName, shareGroups } from '@/utils/shoppingShare';

/** Compartir la lista: PDF (compartir, descargar o imprimir) o texto para WhatsApp. */
const open = defineModel({ type: Boolean });
const props = defineProps({
  list: { type: Object, default: null },
  stores: { type: Array, default: () => [] },
  defaultGroup: { type: String, default: 'area' },
});
const { mobile } = useDisplay();

const groupBy = ref(localStorage.getItem('super-share-group') || props.defaultGroup);
const prices = ref(localStorage.getItem('super-share-prices') !== '0');
const onlyChecked = ref(false);
watch(groupBy, (v) => localStorage.setItem('super-share-group', v));
watch(prices, (v) => localStorage.setItem('super-share-prices', v ? '1' : '0'));
// Si palomeaste algunos, por defecto solo salen esos.
watch(open, (v) => { if (v && props.list) onlyChecked.value = props.list.totals.checked > 0 && props.list.totals.checked < props.list.totals.items; }, { immediate: true });

const opts = computed(() => ({ groupBy: groupBy.value, prices: prices.value, onlyChecked: onlyChecked.value }));
const count = computed(() => (props.list ? shareGroups(props.list, props.stores, opts.value).reduce((n, g) => n + g.items.length, 0) : 0));
const text = computed(() => (props.list ? listText(props.list, props.stores, opts.value) : ''));

// Compartir archivos solo existe en celulares (y en https o localhost).
const canShareFile = computed(() => {
  try {
    return !!navigator.canShare?.({ files: [new File(['x'], 'x.pdf', { type: 'application/pdf' })] });
  } catch {
    return false;
  }
});

const makePdf = () => listPdf(props.list, props.stores, opts.value);

async function sharePdf() {
  const file = new File([makePdf().output('blob')], pdfName(props.list), { type: 'application/pdf' });
  try {
    await navigator.share({ files: [file], title: props.list.name });
  } catch (e) {
    if (e?.name !== 'AbortError') toast('No se pudo compartir; descarga el PDF y adjúntalo.', 'error');
  }
}

function download() {
  makePdf().save(pdfName(props.list));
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
    toast('Lista copiada: pégala en WhatsApp o donde quieras');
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
  max-height: 260px;
  overflow-y: auto;
  padding: 12px;
  border-radius: 8px;
  background: rgba(var(--v-theme-on-surface), 0.05);
}
</style>
