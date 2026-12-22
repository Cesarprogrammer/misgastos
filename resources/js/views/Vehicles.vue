<template>
  <div>
    <div class="page-header">
      <h1>Mi auto</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="dialog = true">Agregar auto</v-btn>
    </div>

    <v-row>
      <v-col v-for="v in vehicles" :key="v.id" cols="12" md="6" xl="4">
        <v-card class="pa-4 h-100" :to="`/autos/${v.id}`" :class="{ 'opacity-60': !v.is_active }">
          <div class="d-flex align-start">
            <v-avatar :color="v.color" variant="tonal" size="44" class="mr-3"><v-icon icon="mdi-car-side" /></v-avatar>
            <div class="flex-grow-1">
              <div class="font-weight-medium">{{ v.name }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ vehicleTitle(v) || 'Sin datos del modelo' }}<span v-if="v.plate"> · {{ v.plate }}</span>
              </div>
            </div>
            <v-chip v-if="!v.is_active" size="small" variant="tonal">Inactivo</v-chip>
            <v-chip v-else-if="v.summary.maintenance_overdue" color="error" size="small" variant="flat" prepend-icon="mdi-wrench-clock">
              {{ v.summary.maintenance_overdue }} pendiente(s)
            </v-chip>
            <v-chip v-else-if="v.summary.maintenance_soon" color="warning" size="small" variant="tonal">{{ v.summary.maintenance_soon }} próximo(s)</v-chip>
            <v-chip v-else color="success" size="small" variant="tonal" prepend-icon="mdi-check">Al día</v-chip>
          </div>

          <v-row dense class="mt-3">
            <v-col cols="4"><div class="stat-label">Kilometraje</div><div class="font-weight-medium">{{ km(v.summary.km) }}</div></v-col>
            <v-col cols="4"><div class="stat-label">Rendimiento</div>
              <div class="font-weight-medium">{{ v.summary.fuel.avg_kml ? `${v.summary.fuel.avg_kml} km/l` : '—' }}</div></v-col>
            <v-col cols="4"><div class="stat-label">Gasto {{ year }}</div><div class="font-weight-medium money">{{ money(v.summary.year_spent) }}</div></v-col>
          </v-row>

          <v-divider class="my-3" />
          <div v-if="v.summary.alerts.length" class="d-flex flex-column ga-1">
            <div v-for="(a, i) in v.summary.alerts.slice(0, 3)" :key="i" class="d-flex align-center text-body-2">
              <v-icon :icon="a.icon" :color="a.level" size="16" class="mr-2" />{{ a.text }}
            </div>
            <div v-if="v.summary.alerts.length > 3" class="text-caption text-medium-emphasis">y {{ v.summary.alerts.length - 3 }} aviso(s) más…</div>
          </div>
          <div v-else-if="v.summary.next_maintenance" class="text-body-2 text-medium-emphasis">
            <v-icon icon="mdi-calendar-check" size="16" class="mr-1" />
            Próximo: {{ v.summary.next_maintenance.name }} · {{ date(v.summary.next_maintenance.due_date) }}
          </div>
          <div v-else class="text-body-2 text-medium-emphasis">Registra servicios o la última vez que se hizo cada concepto para ver qué sigue.</div>
        </v-card>
      </v-col>

      <v-col v-if="loaded && !vehicles.length" cols="12">
        <v-card class="pa-8 text-center">
          <v-icon icon="mdi-car-side" size="56" class="mb-2 text-medium-emphasis" />
          <div class="text-h6 mb-1">Lleva el control de tu auto</div>
          <div class="text-body-2 text-medium-emphasis mb-4" style="max-width: 560px; margin: 0 auto">
            Servicios, aceite, afinación, frenos, llantas, alineación y balanceo, clima, gasolina y rendimiento, seguro, verificación y tenencia.
            Te avisa qué toca por kilómetros o por tiempo, y cada gasto puede quedar registrado en tus finanzas.
          </div>
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="dialog = true">Agregar mi auto</v-btn>
        </v-card>
      </v-col>
    </v-row>

    <VehicleDialog v-model="dialog" @saved="(v) => router.push(`/autos/${v.id}`)" />
  </div>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { date, money } from '@/utils/format';
import { km, vehicleTitle } from '@/utils/vehicle';
import VehicleDialog from '@/components/vehicle/VehicleDialog.vue';

const router = useRouter();
const ui = useUiStore();
const vehicles = ref([]);
const loaded = ref(false);
const dialog = ref(false);
const year = new Date().getFullYear();

async function load() {
  try {
    vehicles.value = (await api.get('/vehicles')).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loaded.value = true;
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>
