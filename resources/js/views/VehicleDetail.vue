<template>
  <div v-if="v">
    <!-- Encabezado -->
    <div class="page-header">
      <v-btn icon="mdi-arrow-left" variant="text" to="/autos" />
      <v-avatar :color="v.color" variant="tonal" size="44"><v-icon icon="mdi-car-side" /></v-avatar>
      <div>
        <h1 class="mb-0">{{ v.name }}</h1>
        <div class="text-caption text-medium-emphasis">
          {{ vehicleTitle(v) || 'Sin datos del modelo' }}<span v-if="v.plate"> · Placas {{ v.plate }}</span>
        </div>
      </div>
      <v-spacer />
      <v-btn variant="tonal" prepend-icon="mdi-speedometer" @click="openOdometer">Actualizar km</v-btn>
      <v-btn variant="tonal" color="primary" prepend-icon="mdi-gas-station" @click="openFuel()">Gasolina</v-btn>
      <v-btn variant="flat" color="primary" prepend-icon="mdi-wrench" @click="openService()">Servicio</v-btn>
      <v-menu>
        <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" /></template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-pencil" title="Editar datos del auto" @click="vehicleDialog = true" />
          <v-list-item prepend-icon="mdi-delete" title="Eliminar auto" base-color="error" @click="removeVehicle" />
        </v-list>
      </v-menu>
    </div>

    <v-tabs v-model="tab" color="primary" class="mb-4" show-arrows>
      <v-tab value="resumen" prepend-icon="mdi-view-dashboard-outline">Resumen</v-tab>
      <v-tab value="mantenimiento" prepend-icon="mdi-wrench-clock">
        Mantenimiento
        <v-badge v-if="s.maintenance_overdue" :content="s.maintenance_overdue" color="error" inline />
      </v-tab>
      <v-tab value="servicios" prepend-icon="mdi-history">Servicios</v-tab>
      <v-tab value="gasolina" prepend-icon="mdi-gas-station">Gasolina</v-tab>
      <v-tab value="llantas" prepend-icon="mdi-tire">Llantas</v-tab>
      <v-tab value="documentos" prepend-icon="mdi-file-certificate-outline">
        Documentos
        <v-badge v-if="docsAttention" :content="docsAttention" color="warning" inline />
      </v-tab>
    </v-tabs>

    <v-window v-model="tab">
      <!-- ================= RESUMEN ================= -->
      <v-window-item value="resumen">
        <v-row class="mb-2">
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Kilometraje</div><div class="text-h6">{{ km(s.km) }}</div>
            <div class="text-caption text-medium-emphasis">{{ s.km_per_month ? `≈ ${s.km_per_month.toLocaleString('es-MX')} km al mes` : 'Aún sin ritmo de manejo' }}</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Rendimiento</div>
            <div class="text-h6">{{ s.fuel.avg_kml ? `${s.fuel.avg_kml} km/l` : '—' }}</div>
            <div class="text-caption text-medium-emphasis">{{ s.fuel.cost_per_km ? `Gasolina: ${money(s.fuel.cost_per_km)} por km` : 'Registra 2 cargas a tanque lleno' }}</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Gasto {{ year }}</div><div class="text-h6 money">{{ money(s.year_spent) }}</div>
            <div class="text-caption text-medium-emphasis">Promedio: {{ money(s.monthly_avg) }} al mes</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Costo por km</div>
            <div class="text-h6 money">{{ s.cost_per_km ? money(s.cost_per_km) : '—' }}</div>
            <div class="text-caption text-medium-emphasis">Total registrado: {{ money(s.total_spent) }}</div></v-card></v-col>
        </v-row>

        <v-row>
          <v-col cols="12" lg="5">
            <v-card class="pa-5 mb-4">
              <div class="stat-label mb-2">Avisos</div>
              <div v-if="!s.alerts.length" class="text-body-2 text-success d-flex align-center">
                <v-icon icon="mdi-check-circle" class="mr-2" />Todo en orden.
                <span v-if="s.maintenance_unknown" class="text-medium-emphasis ml-1">({{ s.maintenance_unknown }} conceptos sin registro)</span>
              </div>
              <v-list v-else class="py-0" bg-color="transparent" density="compact">
                <v-list-item v-for="(a, i) in s.alerts" :key="i" class="px-0" @click="goAlert(a)">
                  <template #prepend><v-icon :icon="a.icon" :color="a.level" /></template>
                  <v-list-item-title class="text-wrap text-body-2">{{ a.text }}</v-list-item-title>
                </v-list-item>
              </v-list>
              <v-alert v-if="s.maintenance_unknown" type="info" variant="tonal" density="compact" class="mt-3">
                {{ s.maintenance_unknown }} conceptos del plan no tienen registro. En <a href="#" @click.prevent="tab = 'mantenimiento'">Mantenimiento</a>
                anota cuándo se hicieron por última vez para que el sistema calcule cuándo tocan.
              </v-alert>
            </v-card>

            <v-card class="pa-5">
              <div class="stat-label mb-3">Ficha del auto</div>
              <v-row dense class="text-body-2">
                <v-col v-for="f in specs" :key="f.label" cols="6">
                  <div class="text-caption text-medium-emphasis">{{ f.label }}</div><div>{{ f.value || '—' }}</div>
                </v-col>
              </v-row>
              <div v-if="v.notes" class="text-body-2 mt-3" style="white-space: pre-line">{{ v.notes }}</div>
            </v-card>
          </v-col>

          <v-col cols="12" lg="7">
            <v-card class="pa-5 mb-4">
              <div class="stat-label mb-2">Gasto mensual (12 meses)</div>
              <ChartView type="bar" :data="monthlyChart" :height="260" :options="{ scales: { x: { stacked: true }, y: { stacked: true } } }" />
            </v-card>
            <v-card class="pa-5">
              <div class="stat-label mb-3">¿En qué se va el dinero del auto en {{ year }}?</div>
              <div v-for="t in yearBreakdown" :key="t.key" class="mb-3">
                <div class="d-flex text-body-2 mb-1">
                  <v-icon :icon="t.icon" :color="t.color" size="18" class="mr-2" />{{ t.label }}<v-spacer />
                  <span class="money font-weight-medium">{{ money(t.amount) }}</span>
                  <span class="text-medium-emphasis ml-2" style="width: 44px; text-align: right">{{ t.pct }}%</span>
                </div>
                <v-progress-linear :model-value="t.pct" :color="t.color" height="6" rounded />
              </div>
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>

      <!-- ================= MANTENIMIENTO ================= -->
      <v-window-item value="mantenimiento">
        <div class="d-flex flex-wrap align-center ga-3 mb-4">
          <v-btn-toggle v-model="planFilter" density="compact" variant="outlined" divided color="primary">
            <v-btn value="pending">Pendientes</v-btn><v-btn value="all">Todo el plan</v-btn>
          </v-btn-toggle>
          <div class="text-body-2 text-medium-emphasis">
            <v-icon icon="mdi-information-outline" size="16" /> Toca por kilómetros o por tiempo, lo que llegue primero.
          </div>
          <v-spacer />
          <v-btn variant="tonal" prepend-icon="mdi-plus" @click="openItem()">Agregar concepto</v-btn>
        </div>

        <v-card v-if="!planGroups.length" class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-check-decagram" size="48" color="success" class="mb-2" /><br>Nada pendiente por ahora.
        </v-card>

        <div v-for="g in planGroups" :key="g.system" class="mb-5">
          <div class="d-flex align-center mb-2">
            <v-icon :icon="SYSTEMS[g.system].icon" :color="SYSTEMS[g.system].color" class="mr-2" />
            <span class="font-weight-medium">{{ SYSTEMS[g.system].title }}</span>
          </div>
          <v-row dense>
            <v-col v-for="m in g.items" :key="m.id" cols="12" md="6" xl="4">
              <v-card class="pa-4 h-100" :class="{ 'opacity-60': !m.is_active }">
                <div class="d-flex align-start">
                  <div class="flex-grow-1">
                    <div class="font-weight-medium">{{ m.name }}</div>
                    <div class="text-caption text-medium-emphasis">{{ intervalText(m) }}</div>
                  </div>
                  <v-chip :color="PLAN_STATUS[m.status].color" size="small" :variant="m.status === 'vencido' ? 'flat' : 'tonal'"
                    :prepend-icon="PLAN_STATUS[m.status].icon">{{ PLAN_STATUS[m.status].label }}</v-chip>
                </div>
                <template v-if="m.status !== 'sin_registro' && m.status !== 'inactivo'">
                  <v-progress-linear :model-value="Math.min(100, m.progress)" :color="PLAN_STATUS[m.status].color" height="6" rounded class="my-3" />
                  <div class="text-body-2">{{ planDueText(m) }}</div>
                  <div class="text-caption text-medium-emphasis">
                    Última vez: {{ m.last_date ? date(m.last_date) : '—' }}<span v-if="m.last_km"> · {{ km(m.last_km) }}</span>
                    <span v-if="m.last_cost"> · {{ money(m.last_cost) }}</span>
                    <template v-if="m.due_date"><br>Fecha estimada: {{ date(m.due_date) }}</template>
                  </div>
                </template>
                <div v-else-if="m.status === 'sin_registro'" class="text-body-2 text-medium-emphasis mt-2">
                  No sé cuándo se hizo. Regístralo o anota la última vez.
                </div>
                <div class="d-flex ga-2 mt-3">
                  <v-btn v-if="m.is_active" size="small" variant="tonal" color="primary" prepend-icon="mdi-check" @click="openService(null, [m.id])">Ya se hizo</v-btn>
                  <v-btn size="small" variant="text" prepend-icon="mdi-pencil" @click="openItem(m)">
                    {{ m.status === 'sin_registro' ? 'Anotar última vez' : 'Ajustar' }}
                  </v-btn>
                </div>
              </v-card>
            </v-col>
          </v-row>
        </div>
      </v-window-item>

      <!-- ================= SERVICIOS ================= -->
      <v-window-item value="servicios">
        <div class="d-flex flex-wrap align-center ga-3 mb-4">
          <div class="text-body-2 text-medium-emphasis">{{ v.services.length }} servicio(s) · {{ money(servicesTotal) }} en total</div>
          <v-spacer />
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openService()">Registrar servicio</v-btn>
        </div>
        <v-card v-if="upcoming.length" class="pa-4 mb-4">
          <div class="stat-label mb-2"><v-icon icon="mdi-calendar-clock" size="16" class="mr-1" />Lo que sigue</div>
          <div v-for="m in upcoming" :key="m.id" class="d-flex align-center flex-wrap ga-2 py-1">
            <v-icon :icon="PLAN_STATUS[m.status].icon" :color="PLAN_STATUS[m.status].color" size="18" />
            <span class="font-weight-medium">{{ m.name }}</span>
            <span class="text-body-2" :class="`text-${PLAN_STATUS[m.status].color}`">{{ nextText(m) }}</span>
            <v-spacer />
            <v-btn size="small" variant="text" color="primary" prepend-icon="mdi-check" @click="openService(null, [m.id])">Ya se hizo</v-btn>
          </div>
        </v-card>
        <v-card v-if="!v.services.length" class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-history" size="48" class="mb-2" /><br>
          Aún no hay servicios. Registra el último que le hicieron (aunque sea de hace meses) para empezar el historial.
        </v-card>
        <v-timeline v-else side="end" density="compact" truncate-line="both" align="start">
          <v-timeline-item v-for="sv in v.services" :key="sv.id" :dot-color="kindInfo(sv.kind).color" size="small" :icon="kindInfo(sv.kind).icon" fill-dot>
            <v-card class="pa-4">
              <div class="d-flex align-start flex-wrap ga-2">
                <div class="flex-grow-1">
                  <div class="font-weight-medium">{{ sv.description || kindInfo(sv.kind).title }}</div>
                  <div class="text-caption text-medium-emphasis">
                    {{ date(sv.date) }}<span v-if="sv.odometer"> · {{ km(sv.odometer) }}</span><span v-if="sv.workshop"> · {{ sv.workshop }}</span>
                  </div>
                </div>
                <div class="text-end">
                  <div class="money font-weight-medium">{{ money(sv.total) }}</div>
                  <div v-if="sv.transaction_id" class="text-caption text-success"><v-icon icon="mdi-link-variant" size="12" /> En Movimientos</div>
                </div>
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" size="small" variant="text" /></template>
                  <v-list density="compact">
                    <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="openService(sv)" />
                    <v-list-item prepend-icon="mdi-delete" title="Eliminar" base-color="error" @click="removeRecord(`/vehicle-services/${sv.id}`, 'el servicio', sv.transaction_id)" />
                  </v-list>
                </v-menu>
              </div>
              <div v-if="sv.items.length" class="d-flex flex-wrap ga-1 mt-2">
                <v-chip v-for="it in sv.items" :key="it.id" size="small" variant="tonal" :color="it.maintenance_item_id ? 'primary' : undefined">
                  {{ it.description }}<span v-if="it.cost" class="ml-1 text-medium-emphasis">{{ money(it.cost) }}</span>
                </v-chip>
              </div>
              <div v-for="m in nextOf(sv)" :key="m.id" class="next-box mt-2 text-body-2" :style="{ borderLeftColor: `rgb(var(--v-theme-${PLAN_STATUS[m.status].color}))` }">
                <v-icon icon="mdi-calendar-arrow-right" size="16" :color="PLAN_STATUS[m.status].color" class="mr-1" />
                <b>Próximo {{ m.name.toLowerCase() }}:</b> {{ nextText(m) }}
              </div>
              <div v-if="sv.warranty_until" class="text-caption mt-2" :class="daysUntil(sv.warranty_until) >= 0 ? 'text-success' : 'text-medium-emphasis'">
                <v-icon icon="mdi-shield-check-outline" size="14" /> Garantía {{ daysUntil(sv.warranty_until) >= 0 ? 'hasta' : 'venció el' }} {{ date(sv.warranty_until) }}
              </div>
              <div v-if="sv.notes" class="text-body-2 text-medium-emphasis mt-2" style="white-space: pre-line">{{ sv.notes }}</div>
            </v-card>
          </v-timeline-item>
        </v-timeline>
      </v-window-item>

      <!-- ================= GASOLINA ================= -->
      <v-window-item value="gasolina">
        <v-row class="mb-2">
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Promedio</div><div class="text-h6">{{ s.fuel.avg_kml ? `${s.fuel.avg_kml} km/l` : '—' }}</div>
            <div class="text-caption text-medium-emphasis">Última: {{ s.fuel.last_kml ? `${s.fuel.last_kml} km/l` : '—' }}</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Mejor / peor</div>
            <div class="text-h6">{{ s.fuel.best_kml ? `${s.fuel.best_kml} / ${s.fuel.worst_kml}` : '—' }}</div><div class="text-caption text-medium-emphasis">km/l</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Gasolina por km</div>
            <div class="text-h6 money">{{ s.fuel.cost_per_km ? money(s.fuel.cost_per_km) : '—' }}</div>
            <div class="text-caption text-medium-emphasis">Precio reciente: {{ s.fuel.avg_price ? money(s.fuel.avg_price) + '/L' : '—' }}</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">En {{ year }}</div><div class="text-h6 money">{{ money(s.fuel.year_spent) }}</div>
            <div class="text-caption text-medium-emphasis">{{ s.fuel.year_liters.toLocaleString('es-MX') }} litros</div></v-card></v-col>
        </v-row>

        <v-alert v-if="s.fuel.efficiency_drop" type="warning" variant="tonal" class="mb-4" icon="mdi-gas-station-off">
          Tu última medición ({{ s.fuel.last_kml }} km/l) está más de 15% por debajo de tu promedio. Revisa presión de llantas, filtro de aire, bujías
          y que no lleves peso de más. Si sigue igual, puede ser un sensor de oxígeno o un inyector.
        </v-alert>

        <v-card v-if="v.fuel_history.length >= 2" class="pa-5 mb-4">
          <div class="stat-label mb-2">Rendimiento en el tiempo (km/l)</div>
          <ChartView type="line" :data="fuelChart" :height="220" :money-axis="false"
            :options="{ plugins: { legend: { display: false } }, scales: { y: { beginAtZero: false } } }" />
        </v-card>

        <v-card>
          <div class="d-flex align-center pa-4">
            <div class="font-weight-medium">Cargas</div><v-spacer />
            <v-btn color="primary" variant="flat" prepend-icon="mdi-gas-station" @click="openFuel()">Cargar gasolina</v-btn>
          </div>
          <v-table density="compact">
            <thead><tr><th>Fecha</th><th class="text-end">Km</th><th class="text-end">Litros</th><th class="text-end d-none d-sm-table-cell">$/L</th>
              <th class="text-end">Total</th><th class="text-end">Rendimiento</th><th /></tr></thead>
            <tbody>
              <tr v-for="f in v.fuel_logs" :key="f.id">
                <td>{{ date(f.date) }}<v-icon v-if="!f.full_tank" icon="mdi-gauge" size="14" class="ml-1" title="Carga parcial" /></td>
                <td class="text-end">{{ f.odometer.toLocaleString('es-MX') }}</td>
                <td class="text-end">{{ f.liters }}</td>
                <td class="text-end d-none d-sm-table-cell money">{{ money(f.price_per_liter) }}</td>
                <td class="text-end money">{{ money(f.total) }}</td>
                <td class="text-end">
                  <span v-if="f.efficiency" :class="effClass(f.efficiency.kml)">{{ f.efficiency.kml }} km/l</span>
                  <span v-else class="text-medium-emphasis">—</span>
                </td>
                <td class="text-end" style="white-space: nowrap">
                  <v-icon v-if="f.transaction_id" icon="mdi-link-variant" size="14" color="success" title="Registrado en Movimientos" />
                  <v-btn icon="mdi-pencil" size="x-small" variant="text" @click="openFuel(f)" />
                  <v-btn icon="mdi-delete" size="x-small" variant="text" @click="removeRecord(`/fuel-logs/${f.id}`, 'la carga', f.transaction_id)" />
                </td>
              </tr>
              <tr v-if="!v.fuel_logs.length"><td colspan="7" class="text-center text-medium-emphasis py-6">
                Registra cada carga con el kilometraje del tablero. Llena el tanque para medir el rendimiento.
              </td></tr>
            </tbody>
          </v-table>
        </v-card>
      </v-window-item>

      <!-- ================= LLANTAS ================= -->
      <v-window-item value="llantas">
        <v-row>
          <v-col cols="12" lg="7">
            <v-card class="pa-5">
              <div class="d-flex align-center mb-4">
                <div class="stat-label">Llantas montadas</div><v-spacer />
                <v-btn v-if="mounted.length >= 2" size="small" variant="tonal" prepend-icon="mdi-rotate-3d-variant" @click="openRotate">Registrar rotación</v-btn>
              </div>
              <div class="tire-grid">
                <div v-for="p in TIRE_POSITIONS" :key="p.value" :class="`tire-${p.value}`">
                  <v-card v-if="tireAt(p.value)" variant="outlined" class="pa-3 h-100" :color="TIRE_STATUS[tireAt(p.value).status].color" @click="openTire(tireAt(p.value))">
                    <div class="d-flex align-center mb-1">
                      <v-icon icon="mdi-tire" class="mr-2" /><span class="font-weight-medium text-body-2">{{ p.title }}</span>
                    </div>
                    <div class="text-body-2 text-high-emphasis">{{ tireAt(p.value).brand }} {{ tireAt(p.value).model }}</div>
                    <div class="text-caption text-medium-emphasis">
                      <span v-if="tireAt(p.value).km_used !== null">{{ km(tireAt(p.value).km_used) }} recorridos</span>
                      <span v-if="tireAt(p.value).tread_mm !== null"> · {{ tireAt(p.value).tread_mm }} mm</span>
                      <span v-if="tireAt(p.value).age_years !== null"> · {{ tireAt(p.value).age_years }} años</span>
                    </div>
                    <v-chip size="x-small" :color="TIRE_STATUS[tireAt(p.value).status].color" variant="flat" class="mt-1">{{ TIRE_STATUS[tireAt(p.value).status].label }}</v-chip>
                  </v-card>
                  <v-card v-else variant="outlined" class="pa-3 h-100 d-flex flex-column align-center justify-center text-medium-emphasis" style="border-style: dashed"
                    @click="openTire(null, p.value)">
                    <v-icon icon="mdi-plus" /><span class="text-caption">{{ p.title }}</span>
                  </v-card>
                </div>
                <div class="tire-car"><v-icon icon="mdi-car-side" size="64" :color="v.color" style="transform: rotate(-90deg)" /></div>
              </div>
            </v-card>
          </v-col>
          <v-col cols="12" lg="5">
            <v-card class="pa-5 mb-4">
              <div class="stat-label mb-3">Alineación, balanceo y rotación</div>
              <div v-for="m in tirePlan" :key="m.id" class="d-flex align-center mb-2 text-body-2">
                <v-icon :icon="PLAN_STATUS[m.status].icon" :color="PLAN_STATUS[m.status].color" size="18" class="mr-2" />
                <div class="flex-grow-1">{{ m.name }}<div class="text-caption text-medium-emphasis">{{ m.status === 'sin_registro' ? 'Sin registro' : planDueText(m) }}</div></div>
                <v-btn size="x-small" variant="tonal" @click="openService(null, [m.id])">Ya se hizo</v-btn>
              </div>
              <div class="text-caption text-medium-emphasis mt-2">
                Presión recomendada: <strong>{{ v.tire_pressure || 'anótala en los datos del auto' }}</strong>
                <span v-if="v.tire_size"> · Medida: {{ v.tire_size }}</span>
              </div>
            </v-card>
            <v-card class="pa-5">
              <div class="stat-label mb-2">Consejos</div>
              <ul class="text-body-2 text-medium-emphasis pl-4">
                <li>Revisa la presión en frío cada 2 semanas: 4 psi de menos gastan hasta 2% más gasolina.</li>
                <li>Cambia la llanta con dibujo menor a 1.6 mm (prueba de la moneda: si ves todo el borde, ya toca).</li>
                <li>Aunque se vean bien, cambia llantas de más de 6 años de fabricación (DOT).</li>
                <li>Si el volante tiembla o el auto se va de lado, toca balanceo o alineación.</li>
              </ul>
            </v-card>
          </v-col>
          <v-col v-if="removedTires.length" cols="12">
            <v-card>
              <v-card-title class="text-body-1 font-weight-medium pa-4">Historial de llantas retiradas</v-card-title>
              <v-table density="compact">
                <thead><tr><th>Posición</th><th>Llanta</th><th>Instalada</th><th>Retirada</th><th class="text-end">Recorrió</th><th class="text-end">Costo/km</th><th /></tr></thead>
                <tbody>
                  <tr v-for="t in removedTires" :key="t.id">
                    <td>{{ t.position_label }}</td><td>{{ t.brand }} {{ t.model }}</td><td>{{ date(t.installed_date) }}</td><td>{{ date(t.removed_date) }}</td>
                    <td class="text-end">{{ km(t.km_used) }}</td>
                    <td class="text-end money">{{ t.cost && t.km_used ? money(t.cost / t.km_used) : '—' }}</td>
                    <td class="text-end"><v-btn icon="mdi-pencil" size="x-small" variant="text" @click="openTire(t)" /></td>
                  </tr>
                </tbody>
              </v-table>
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>

      <!-- ================= DOCUMENTOS ================= -->
      <v-window-item value="documentos">
        <div class="d-flex align-center mb-4">
          <div class="text-body-2 text-medium-emphasis">Seguro, tenencia/refrendo, verificación, licencia… con aviso antes de que venzan.</div>
          <v-spacer />
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openDoc()">Agregar documento</v-btn>
        </div>
        <v-row>
          <v-col v-for="d in v.documents" :key="d.id" cols="12" md="6" xl="4">
            <v-card class="pa-4 h-100">
              <div class="d-flex align-start">
                <v-avatar :color="DOC_STATUS[d.status].color" variant="tonal" size="40" class="mr-3"><v-icon :icon="docInfo(d.type).icon" /></v-avatar>
                <div class="flex-grow-1">
                  <div class="font-weight-medium">{{ d.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ [d.provider, d.number].filter(Boolean).join(' · ') || docInfo(d.type).title }}</div>
                </div>
                <v-chip :color="DOC_STATUS[d.status].color" size="small" :variant="d.status === 'vencido' ? 'flat' : 'tonal'">{{ DOC_STATUS[d.status].label }}</v-chip>
              </div>
              <div class="d-flex mt-3 text-body-2">
                <div v-if="d.expiry_date">
                  Vence: <strong>{{ date(d.expiry_date) }}</strong>
                  <span :class="d.days_left < 0 ? 'text-error' : d.status === 'proximo' ? 'text-warning' : 'text-medium-emphasis'">
                    ({{ d.days_left < 0 ? `hace ${-d.days_left} días` : d.days_left === 0 ? 'hoy' : `en ${d.days_left} días` }})
                  </span>
                </div>
                <v-spacer />
                <span v-if="d.cost" class="money">{{ money(d.cost) }}</span>
              </div>
              <div v-if="d.notes" class="text-caption text-medium-emphasis mt-2" style="white-space: pre-line">{{ d.notes }}</div>
              <div class="d-flex ga-2 mt-3">
                <v-btn v-if="d.expiry_date && d.status !== 'vigente'" size="small" variant="tonal" color="primary" prepend-icon="mdi-autorenew" @click="renewDoc(d)">Renovar</v-btn>
                <v-btn v-if="d.file_name" size="small" variant="tonal" color="primary" :prepend-icon="d.file_mime === 'application/pdf' ? 'mdi-file-pdf-box' : 'mdi-file-image'" @click="viewDocFile(d)">Ver</v-btn>
                <v-btn size="small" variant="text" prepend-icon="mdi-pencil" @click="openDoc(d)">Editar</v-btn>
                <v-btn size="small" variant="text" prepend-icon="mdi-delete" @click="removeRecord(`/vehicle-documents/${d.id}`, 'el documento', d.transaction_id)">Eliminar</v-btn>
              </div>
            </v-card>
          </v-col>
          <v-col v-if="!v.documents.length" cols="12">
            <v-card class="pa-8 text-center text-medium-emphasis">
              <v-icon icon="mdi-file-certificate-outline" size="48" class="mb-2" /><br>
              Agrega tu seguro y la fecha de tu próxima verificación para que te avise a tiempo.
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>
    </v-window>

    <!-- Diálogos -->
    <VehicleDialog v-model="vehicleDialog" :vehicle="v" @saved="onSaved" />
    <ServiceDialog v-model="serviceDialog" :vehicle="v" :service="editing.service" :preselect="editing.preselect" @saved="onSaved" />
    <FuelDialog v-model="fuelDialog" :vehicle="v" :log="editing.fuel" @saved="onSaved" />
    <DocumentDialog v-model="docDialog" :vehicle="v" :doc="editing.doc" :prefill="editing.docPrefill" @saved="onSaved" />
    <TireDialog v-model="tireDialog" :vehicle="v" :tire="editing.tire" :position="editing.position" @saved="onSaved" />
    <MaintenanceItemDialog v-model="itemDialog" :vehicle="v" :item="editing.item" @saved="onSaved" />

    <v-dialog v-model="odoDialog" max-width="400">
      <v-card>
        <v-card-title class="pt-4 px-6">Actualizar kilometraje</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model.number="odo.value" label="Km en el tablero" type="number" suffix="km" autofocus :hint="`Último conocido: ${km(s.km)}`" persistent-hint />
          <v-text-field v-model="odo.date" label="Fecha" type="date" class="mt-2" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer /><v-btn variant="text" @click="odoDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :disabled="!(odo.value >= 0)" @click="saveOdometer">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="rotateDialog" max-width="460">
      <v-card>
        <v-card-title class="pt-4 px-6">Rotación de llantas</v-card-title>
        <v-card-text class="px-6">
          <div class="text-body-2 text-medium-emphasis mb-3">¿A qué posición pasó cada llanta?</div>
          <v-select v-for="t in mounted" :key="t.id" v-model="rotation[t.id]" :items="TIRE_POSITIONS" density="compact"
            :label="`${t.brand} (estaba en ${t.position_label.toLowerCase()})`" />
          <v-alert v-if="rotationConflict" type="warning" variant="tonal" density="compact">Hay dos llantas en la misma posición.</v-alert>
          <v-checkbox v-model="rotationService" density="compact" hide-details label="Registrar también como servicio de “Rotación de llantas”" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer /><v-btn variant="text" @click="rotateDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :disabled="rotationConflict" @click="saveRotation">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
  <div v-else class="d-flex justify-center pa-12"><v-progress-circular indeterminate color="primary" /></div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { date, daysUntil, monthLabel, money, today } from '@/utils/format';
import { openFile } from '@/utils/files';
import {
  DOC_STATUS, DOC_TYPES, FUEL_TYPES, PLAN_STATUS, SERVICE_KINDS, SYSTEMS, TIRE_POSITIONS, TIRE_STATUS,
  intervalText, km, planDueText, vehicleTitle,
} from '@/utils/vehicle';
import ChartView from '@/components/ChartView.vue';
import VehicleDialog from '@/components/vehicle/VehicleDialog.vue';
import ServiceDialog from '@/components/vehicle/ServiceDialog.vue';
import FuelDialog from '@/components/vehicle/FuelDialog.vue';
import DocumentDialog from '@/components/vehicle/DocumentDialog.vue';
import TireDialog from '@/components/vehicle/TireDialog.vue';
import MaintenanceItemDialog from '@/components/vehicle/MaintenanceItemDialog.vue';

const route = useRoute();
const router = useRouter();
const ui = useUiStore();
const catalogs = useCatalogStore();

const v = ref(null);
const tab = ref(route.query.tab || 'resumen');
const planFilter = ref('pending');
const year = new Date().getFullYear();

const vehicleDialog = ref(false);
const serviceDialog = ref(false);
const fuelDialog = ref(false);
const docDialog = ref(false);
const tireDialog = ref(false);
const itemDialog = ref(false);
const odoDialog = ref(false);
const rotateDialog = ref(false);
const editing = reactive({ service: null, preselect: [], fuel: null, doc: null, docPrefill: null, tire: null, position: null, item: null });
const odo = reactive({ value: null, date: today() });
const rotation = ref({});
const rotationService = ref(true);

const s = computed(() => v.value.summary);

const specs = computed(() => [
  { label: 'Combustible', value: FUEL_TYPES.find((f) => f.value === v.value.fuel_type)?.title },
  { label: 'Tanque', value: v.value.tank_liters ? `${v.value.tank_liters} L` : null },
  { label: 'Aceite', value: v.value.oil_type },
  { label: 'Llantas', value: [v.value.tire_size, v.value.tire_pressure].filter(Boolean).join(' · ') },
  { label: 'Número de serie (VIN)', value: v.value.vin },
  { label: 'Compra', value: v.value.purchase_date ? `${date(v.value.purchase_date)}${v.value.purchase_price ? ' · ' + money(v.value.purchase_price) : ''}` : null },
]);

const TYPE_META = {
  gasolina: { label: 'Gasolina', color: '#F59E0B', icon: 'mdi-gas-station' },
  servicios: { label: 'Servicios y reparaciones', color: '#3B82F6', icon: 'mdi-wrench' },
  llantas: { label: 'Llantas', color: '#64748B', icon: 'mdi-tire' },
  documentos: { label: 'Seguro, tenencia y trámites', color: '#8B5CF6', icon: 'mdi-file-certificate-outline' },
};

const monthlyChart = computed(() => ({
  labels: s.value.monthly.map((m) => monthLabel(m.month)),
  datasets: Object.entries(TYPE_META).map(([k, t]) => ({
    label: t.label, data: s.value.monthly.map((m) => m[k]), backgroundColor: t.color, borderRadius: 4, stack: 'a',
  })),
}));

const yearBreakdown = computed(() => {
  const total = Object.values(s.value.year_by_type).reduce((a, b) => a + b, 0);
  return Object.entries(TYPE_META).map(([k, t]) => ({
    key: k, ...t, amount: s.value.year_by_type[k], pct: total ? Math.round((s.value.year_by_type[k] / total) * 100) : 0,
  }));
});

const fuelChart = computed(() => ({
  labels: v.value.fuel_history.map((h) => date(h.date, { day: '2-digit', month: 'short' })),
  datasets: [{ label: 'km/l', data: v.value.fuel_history.map((h) => h.kml), borderColor: '#F59E0B', backgroundColor: 'rgba(245,158,11,.15)', fill: true, tension: 0.3 }],
}));
const effClass = (kml) => {
  const avg = s.value.fuel.avg_kml;
  if (!avg) return '';
  return kml < avg * 0.85 ? 'text-error' : kml > avg * 1.05 ? 'text-success' : '';
};

// Plan agrupado por sistema
const STATUS_ORDER = { vencido: 0, proximo: 1, sin_registro: 2, ok: 3, inactivo: 4 };
const planGroups = computed(() => {
  const items = v.value.plan.filter((m) => planFilter.value === 'all' || ['vencido', 'proximo'].includes(m.status));
  return Object.keys(SYSTEMS)
    .map((system) => ({
      system,
      items: items.filter((m) => m.system === system)
        .sort((a, b) => (STATUS_ORDER[a.status] - STATUS_ORDER[b.status]) || String(a.due_date || '9').localeCompare(String(b.due_date || '9'))),
    }))
    .filter((g) => g.items.length);
});
const tirePlan = computed(() => v.value.plan.filter((m) => m.system === 'llantas' && m.is_active));

/** El servicio más reciente de cada concepto del plan es el que muestra cuándo toca el siguiente. */
const latestServiceOf = computed(() => {
  const map = {};
  const sorted = [...v.value.services].sort((a, b) => String(b.date).localeCompare(String(a.date)) || b.id - a.id);
  for (const sv of sorted) for (const it of sv.items) if (it.maintenance_item_id && !(it.maintenance_item_id in map)) map[it.maintenance_item_id] = sv.id;
  return map;
});
const nextOf = (sv) => v.value.plan.filter((m) => m.is_active && latestServiceOf.value[m.id] === sv.id && (m.next_date || m.next_km));
/** "15 jun 2027 (en 173 días) o a los 45,000 km (faltan 3,200 km)". */
function nextText(m) {
  const parts = [];
  if (m.next_date) parts.push(`${date(m.next_date)} (${m.days_left < 0 ? `vencido hace ${-m.days_left} días` : m.days_left === 0 ? 'hoy' : `en ${m.days_left} días`})`);
  if (m.next_km) parts.push(`a los ${km(m.next_km)} (${m.km_left < 0 ? `pasado por ${km(-m.km_left)}` : `faltan ${km(m.km_left)}`})`);
  if (!m.next_date && m.due_date) parts.push(`aprox. ${date(m.due_date)}`);
  return parts.join(' o ');
}
/** Los 4 más cercanos que ya tienen fecha o kilometraje. */
const upcoming = computed(() => v.value.plan
  .filter((m) => m.is_active && ['vencido', 'proximo', 'ok'].includes(m.status) && (m.next_date || m.next_km))
  .sort((a, b) => (STATUS_ORDER[a.status] - STATUS_ORDER[b.status]) || String(a.due_date || a.next_date || '9').localeCompare(String(b.due_date || b.next_date || '9')))
  .slice(0, 4));
const servicesTotal = computed(() => v.value.services.reduce((a, x) => a + x.total, 0));
const docsAttention = computed(() => v.value.documents.filter((d) => ['vencido', 'proximo'].includes(d.status)).length);

const mounted = computed(() => v.value.tires.filter((t) => !t.removed_date));
const removedTires = computed(() => v.value.tires.filter((t) => t.removed_date));
const tireAt = (pos) => mounted.value.find((t) => t.position === pos);
const rotationConflict = computed(() => {
  const vals = Object.values(rotation.value);
  return new Set(vals).size !== vals.length;
});

const kindInfo = (k) => {
  const info = SERVICE_KINDS.find((x) => x.value === k) || SERVICE_KINDS[0];
  return { ...info, color: { mantenimiento: 'primary', reparacion: 'error', revision: 'info', otro: 'grey' }[k] };
};
const docInfo = (t) => DOC_TYPES.find((d) => d.value === t) || DOC_TYPES.at(-1);

// ---- Acciones ----
function openService(service = null, preselect = []) {
  Object.assign(editing, { service, preselect });
  serviceDialog.value = true;
}
function openFuel(log = null) {
  editing.fuel = log;
  fuelDialog.value = true;
}
function openDoc(doc = null) {
  Object.assign(editing, { doc, docPrefill: null });
  docDialog.value = true;
}
function openTire(tire = null, position = null) {
  Object.assign(editing, { tire, position });
  tireDialog.value = true;
}
function openItem(item = null) {
  editing.item = item;
  itemDialog.value = true;
}
function openOdometer() {
  Object.assign(odo, { value: null, date: today() });
  odoDialog.value = true;
}
function openRotate() {
  rotation.value = Object.fromEntries(mounted.value.map((t) => [t.id, t.position]));
  rotationService.value = true;
  rotateDialog.value = true;
}

/** Al renovar se abre un documento nuevo con los mismos datos y vigencia de un año a partir del vencimiento anterior. */
function renewDoc(d) {
  const from = d.expiry_date && daysUntil(d.expiry_date) > 0 ? d.expiry_date : today();
  const [y, m, day] = from.split('-').map(Number);
  const to = `${y + 1}-${String(m).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
  Object.assign(editing, { doc: null, docPrefill: { ...d, issue_date: from, expiry_date: to } });
  docDialog.value = true;
}

function goAlert(a) {
  tab.value = { mantenimiento: 'mantenimiento', documento: 'documentos', llanta: 'llantas', gasolina: 'gasolina' }[a.kind] || 'resumen';
}

function onSaved(data) {
  v.value = data;
  catalogs.refresh();
  ui.changed();
}

async function saveOdometer() {
  try {
    onSaved((await api.put(`/vehicles/${v.value.id}/odometer`, { odometer: odo.value, date: odo.date })).data);
    odoDialog.value = false;
    toast('Kilometraje actualizado');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function saveRotation() {
  try {
    const { data } = await api.post(`/vehicles/${v.value.id}/tires/rotate`, { positions: rotation.value });
    onSaved(data);
    rotateDialog.value = false;
    toast('Rotación registrada');
    if (rotationService.value) {
      const item = v.value.plan.find((m) => m.name.toLowerCase().includes('rotación'));
      openService(null, item ? [item.id] : []);
    }
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function removeRecord(url, what, linked) {
  const text = linked ? 'También se eliminará el gasto ligado en Movimientos.' : 'Esta acción no se puede deshacer.';
  if (!(await ui.ask(`¿Eliminar ${what}?`, text))) return;
  try {
    onSaved((await api.delete(url)).data);
    toast('Eliminado');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function removeVehicle() {
  if (!(await ui.ask(`¿Eliminar “${v.value.name}”?`, 'Se borra todo su historial (servicios, gasolina, llantas y documentos). Los gastos ya registrados en Movimientos se conservan.'))) return;
  try {
    await api.delete(`/vehicles/${v.value.id}`);
    toast('Auto eliminado');
    ui.changed();
    router.push('/autos');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function load() {
  try {
    v.value = (await api.get(`/vehicles/${route.params.id}`)).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
    router.push('/autos');
  }
}

watch(tab, (t) => router.replace({ query: { ...route.query, tab: t === 'resumen' ? undefined : t } }));
watch(() => route.params.id, (id) => id && load());
onMounted(() => {
  catalogs.load();
  load();
});

async function viewDocFile(d) {
  try { await openFile(`/vehicle-documents/${d.id}/file`, d.file_name); } catch (e) { toast(errorMessage(e), 'error'); }
}
</script>

<style scoped>
.tire-grid {
  display: grid;
  grid-template-columns: 1fr 90px 1fr;
  grid-template-areas: 'di car dd' 'ti car td' 'r r r';
  gap: 12px;
  align-items: stretch;
}
.tire-del_izq { grid-area: di; }
.tire-del_der { grid-area: dd; }
.tire-tras_izq { grid-area: ti; }
.tire-tras_der { grid-area: td; }
.tire-refaccion { grid-area: r; max-width: 50%; margin: 0 auto; width: 100%; }
.tire-car { grid-area: car; display: flex; align-items: center; justify-content: center; }
.next-box { border-left: 3px solid; padding: 4px 10px; border-radius: 4px; background: rgba(var(--v-theme-on-surface), 0.04); }
</style>
