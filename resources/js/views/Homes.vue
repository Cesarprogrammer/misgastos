<template>
  <div>
    <div class="page-header">
      <h1>Mi casa</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="dialog = true">{{ homes.length ? 'Agregar casa' : 'Registrar mi casa' }}</v-btn>
    </div>

    <v-row>
      <v-col v-for="h in homes" :key="h.id" cols="12" md="6" xl="4">
        <v-card class="pa-4 h-100" :to="`/casa/${h.id}`" :class="{ 'opacity-60': !h.is_active }">
          <div class="d-flex align-start">
            <v-avatar :color="h.color" variant="tonal" size="44" class="mr-3"><v-icon icon="mdi-home-variant-outline" /></v-avatar>
            <div class="flex-grow-1">
              <div class="font-weight-medium">{{ h.name }}</div>
              <div class="text-caption text-medium-emphasis">{{ h.address || `${h.equipment_count} equipo(s)` }}</div>
            </div>
            <v-chip v-if="h.summary.maintenance_overdue" color="error" size="small" variant="flat">{{ h.summary.maintenance_overdue }} pendiente(s)</v-chip>
            <v-chip v-else-if="h.summary.maintenance_soon" color="warning" size="small" variant="tonal">{{ h.summary.maintenance_soon }} próximo(s)</v-chip>
            <v-chip v-else color="success" size="small" variant="tonal" prepend-icon="mdi-check">Al día</v-chip>
          </div>
          <v-row dense class="mt-3">
            <v-col cols="4"><div class="stat-label">Gasto {{ year }}</div><div class="font-weight-medium money">{{ money(h.summary.year_spent) }}</div></v-col>
            <v-col cols="4"><div class="stat-label">Luz (DAC)</div><div class="font-weight-medium">{{ h.dac.pct !== null ? h.dac.pct + '%' : '—' }}</div></v-col>
            <v-col cols="4"><div class="stat-label">Gas</div>
              <div class="font-weight-medium">{{ h.gas.level_now !== null ? h.gas.level_now + '%' : h.gas.next_date ? shortDate(h.gas.next_date) : '—' }}</div></v-col>
          </v-row>
          <v-divider class="my-3" />
          <div v-if="h.summary.alerts.length" class="d-flex flex-column ga-1">
            <div v-for="(a, i) in h.summary.alerts.slice(0, 3)" :key="i" class="d-flex align-center text-body-2">
              <v-icon :icon="a.icon" :color="a.level" size="16" class="mr-2" />{{ a.text }}
            </div>
            <div v-if="h.summary.alerts.length > 3" class="text-caption text-medium-emphasis">y {{ h.summary.alerts.length - 3 }} aviso(s) más…</div>
          </div>
          <div v-else class="text-body-2 text-medium-emphasis">Todo en orden.</div>
        </v-card>
      </v-col>

      <v-col v-if="loaded && !homes.length" cols="12">
        <v-card class="pa-8 text-center">
          <v-icon icon="mdi-home-variant-outline" size="56" class="mb-2 text-medium-emphasis" />
          <div class="text-h6 mb-1">Lleva el control de tu casa</div>
          <div class="text-body-2 text-medium-emphasis mb-4" style="max-width: 600px; margin: 0 auto">
            Mantenimiento de minisplits, boiler, tinaco, fumigación e impermeabilización; consumo de luz con alerta de tarifa DAC,
            agua con detección de fugas y gas estacionario con aviso de cuándo pedir; predial, seguro y tus proveedores de confianza.
          </div>
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="dialog = true">Registrar mi casa</v-btn>
        </v-card>
      </v-col>
    </v-row>

    <HomeDialog v-model="dialog" @saved="(h) => router.push(`/casa/${h.id}`)" />
  </div>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { money, shortDate } from '@/utils/format';
import HomeDialog from '@/components/home/HomeDialog.vue';

const router = useRouter();
const ui = useUiStore();
const homes = ref([]);
const loaded = ref(false);
const dialog = ref(false);
const year = new Date().getFullYear();

async function load() {
  try {
    homes.value = (await api.get('/homes')).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loaded.value = true;
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>
