<template>
  <v-navigation-drawer v-model="drawer" :rail="rail && !mobile" :permanent="!mobile" width="260">
    <div class="d-flex align-center px-4 py-4" style="gap: 10px">
      <v-avatar color="primary" size="36" rounded="lg"><v-icon icon="mdi-wallet" /></v-avatar>
      <div v-if="!rail || mobile">
        <div class="font-weight-bold">Mis Finanzas</div>
        <div class="text-caption text-medium-emphasis">Control personal</div>
      </div>
    </div>
    <v-divider />
    <v-list nav density="comfortable" color="primary">
      <template v-for="item in menu" :key="item.title || item.header">
        <v-list-subheader v-if="item.header && (!rail || mobile)">{{ item.header }}</v-list-subheader>
        <v-list-item v-else-if="!item.header" :to="item.to" :title="item.title" :exact="item.exact" rounded="lg">
          <template #prepend>
            <v-badge v-if="item.to === '/pagos-fijos' && reminders.due.length" :content="reminders.due.length"
              :color="reminders.overdueCount ? 'error' : 'warning'"><v-icon :icon="item.icon" /></v-badge>
            <v-icon v-else :icon="item.icon" />
          </template>
        </v-list-item>
      </template>
    </v-list>
  </v-navigation-drawer>

  <v-app-bar flat border="b" density="comfortable">
    <v-app-bar-nav-icon @click="mobile ? (drawer = !drawer) : (rail = !rail)" />
    <v-app-bar-title class="text-body-1 font-weight-medium">{{ route.meta.title }}</v-app-bar-title>
    <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" class="mr-2 d-none d-sm-flex" @click="ui.openTransaction()">
      Nuevo movimiento
    </v-btn>
    <v-menu max-width="380">
      <template #activator="{ props }">
        <v-btn v-bind="props" icon variant="text" title="Avisos de pagos">
          <v-badge v-if="reminders.due.length" :content="reminders.due.length" :color="reminders.overdueCount ? 'error' : 'warning'">
            <v-icon icon="mdi-bell-ring" />
          </v-badge>
          <v-icon v-else icon="mdi-bell-outline" />
        </v-btn>
      </template>
      <v-card min-width="300">
        <v-card-title class="text-body-1 font-weight-medium">Pagos por atender</v-card-title>
        <v-list v-if="reminders.due.length" density="compact" class="py-0">
          <v-list-item v-for="r in reminders.due" :key="r.id" to="/pagos-fijos" :style="{ borderLeft: `4px solid rgb(var(--v-theme-${r.status.color}))` }">
            <template #prepend><v-icon :icon="r.status.icon" :color="r.status.color" /></template>
            <v-list-item-title>{{ r.name }}</v-list-item-title>
            <v-list-item-subtitle :class="`text-${r.status.color}`">{{ r.status.label }}</v-list-item-subtitle>
            <template #append><span class="money text-body-2">{{ money(r.amount) }}</span></template>
          </v-list-item>
        </v-list>
        <div v-else class="pa-4 text-body-2 text-medium-emphasis">Todo al corriente 🎉</div>
      </v-card>
    </v-menu>
    <v-btn :icon="isDark ? 'mdi-weather-sunny' : 'mdi-weather-night'" variant="text" title="Cambiar tema" @click="toggleTheme" />
    <v-menu>
      <template #activator="{ props }">
        <v-btn v-bind="props" variant="text" class="mr-2">
          <v-avatar color="secondary" size="30" class="mr-sm-2"><span class="text-caption font-weight-bold">{{ initials }}</span></v-avatar>
          <span class="d-none d-sm-inline">{{ auth.user?.name }}</span>
        </v-btn>
      </template>
      <v-list density="compact">
        <v-list-item prepend-icon="mdi-account" title="Mi perfil" to="/perfil" />
        <v-list-item prepend-icon="mdi-shape" title="Categorías" to="/categorias" />
        <v-divider />
        <v-list-item prepend-icon="mdi-logout" title="Cerrar sesión" @click="logout" />
      </v-list>
    </v-menu>
  </v-app-bar>

  <v-main>
    <v-container fluid class="pa-4 pa-md-6" style="max-width: 1440px">
      <router-view v-if="ready" :key="route.fullPath" />
      <div v-else class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>
    </v-container>
  </v-main>

  <v-btn class="d-sm-none" color="primary" icon="mdi-plus" size="large" position="fixed" location="bottom right"
    style="margin: 16px; z-index: 1000" @click="ui.openTransaction()" />

  <TransactionDialog />
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay, useTheme } from 'vuetify';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { useReminderStore } from '@/stores/reminders';
import { money } from '@/utils/format';
import TransactionDialog from '@/components/TransactionDialog.vue';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const catalogs = useCatalogStore();
const ui = useUiStore();
const reminders = useReminderStore();
const theme = useTheme();
const { mobile } = useDisplay();

const drawer = ref(!mobile.value);
const rail = ref(false);
const ready = ref(false);

const menu = [
  { title: 'Resumen', icon: 'mdi-view-dashboard', to: '/', exact: true },
  { title: 'Movimientos', icon: 'mdi-swap-vertical', to: '/movimientos' },
  { header: 'Dinero' },
  { title: 'Cuentas', icon: 'mdi-bank', to: '/cuentas' },
  { title: 'Tarjetas de crédito', icon: 'mdi-credit-card', to: '/tarjetas' },
  { title: 'Compras a meses', icon: 'mdi-calendar-clock', to: '/meses' },
  { title: 'Préstamos', icon: 'mdi-hand-coin', to: '/prestamos' },
  { title: 'Pagos fijos', icon: 'mdi-calendar-sync', to: '/pagos-fijos' },
  { title: 'Mi auto', icon: 'mdi-car-side', to: '/autos' },
  { title: 'Mi casa', icon: 'mdi-home-variant-outline', to: '/casa' },
  { title: 'Súper', icon: 'mdi-cart-outline', to: '/super' },
  { title: 'Mi salud', icon: 'mdi-heart-pulse', to: '/salud' },
  { header: 'Planeación' },
  { title: 'Plan de la quincena', icon: 'mdi-calendar-range', to: '/quincena' },
  { title: 'Eventos del año', icon: 'mdi-calendar-star', to: '/eventos' },
  { title: 'Presupuestos', icon: 'mdi-chart-donut', to: '/presupuestos' },
  { title: 'Metas de ahorro', icon: 'mdi-piggy-bank', to: '/metas' },
  { title: 'Mi retiro', icon: 'mdi-account-clock', to: '/retiro' },
  { title: 'Deducibles (SAT)', icon: 'mdi-file-percent-outline', to: '/deducibles' },
  { title: 'Reportes', icon: 'mdi-chart-bar', to: '/reportes' },
  { title: 'Herramientas', icon: 'mdi-calculator-variant', to: '/herramientas' },
];

const isDark = computed(() => theme.global.current.value.dark);
const initials = computed(() => (auth.user?.name || '?').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase());

function toggleTheme() {
  theme.global.name.value = isDark.value ? 'light' : 'dark';
  try { localStorage.setItem('theme', theme.global.name.value); } catch { /* sin almacenamiento */ }
}

async function logout() {
  await auth.logout();
  router.push('/login');
}

watch(() => ui.version, () => reminders.load());

onMounted(async () => {
  reminders.load();
  try {
    await Promise.all([auth.user ? null : auth.fetchUser(), catalogs.load()]);
  } finally {
    ready.value = true;
  }
});
</script>
