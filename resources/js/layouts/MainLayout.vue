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
        <v-list-item v-else-if="!item.header" :to="item.to" :prepend-icon="item.icon" :title="item.title" :exact="item.exact" rounded="lg" />
      </template>
    </v-list>
  </v-navigation-drawer>

  <v-app-bar flat border="b" density="comfortable">
    <v-app-bar-nav-icon @click="mobile ? (drawer = !drawer) : (rail = !rail)" />
    <v-app-bar-title class="text-body-1 font-weight-medium">{{ route.meta.title }}</v-app-bar-title>
    <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" class="mr-2 d-none d-sm-flex" @click="ui.openTransaction()">
      Nuevo movimiento
    </v-btn>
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
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay, useTheme } from 'vuetify';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import TransactionDialog from '@/components/TransactionDialog.vue';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const catalogs = useCatalogStore();
const ui = useUiStore();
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
  { header: 'Planeación' },
  { title: 'Presupuestos', icon: 'mdi-chart-donut', to: '/presupuestos' },
  { title: 'Metas de ahorro', icon: 'mdi-piggy-bank', to: '/metas' },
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

onMounted(async () => {
  try {
    await Promise.all([auth.user ? null : auth.fetchUser(), catalogs.load()]);
  } finally {
    ready.value = true;
  }
});
</script>
