<template>
  <v-main class="d-flex align-center justify-center" style="min-height: 100vh">
    <v-container style="max-width: 980px">
      <v-row class="align-center">
        <v-col cols="12" md="6" class="d-none d-md-block pr-md-10">
          <v-avatar color="primary" size="56" rounded="lg" class="mb-6"><v-icon icon="mdi-wallet" size="30" /></v-avatar>
          <h1 class="text-h4 font-weight-bold mb-3">Toma el control de tu dinero</h1>
          <p class="text-medium-emphasis mb-6">Registra ingresos y gastos, controla tus tarjetas de crédito y compras a meses, y recibe consejos para mejorar tus finanzas.</p>
          <div v-for="f in features" :key="f.text" class="d-flex align-center mb-3">
            <v-icon :icon="f.icon" color="secondary" class="mr-3" />{{ f.text }}
          </div>
        </v-col>
        <v-col cols="12" md="6">
          <v-card class="pa-6 pa-sm-8">
            <slot />
          </v-card>
        </v-col>
      </v-row>
    </v-container>
  </v-main>
</template>

<script setup>
const features = [
  { icon: 'mdi-credit-card-clock', text: 'Fechas de corte, pago y meses sin intereses' },
  { icon: 'mdi-chart-donut', text: 'Presupuestos y regla 50/30/20' },
  { icon: 'mdi-piggy-bank', text: 'Metas de ahorro y fondo de emergencia' },
  { icon: 'mdi-calculator-variant', text: 'Simuladores de deuda e inversión' },
];
</script>
