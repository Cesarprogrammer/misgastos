<template>
  <div v-if="h">
    <div class="page-header">
      <v-btn icon="mdi-arrow-left" variant="text" to="/casa" />
      <v-avatar :color="h.color" variant="tonal" size="44"><v-icon icon="mdi-home-variant-outline" /></v-avatar>
      <div>
        <h1 class="mb-0">{{ h.name }}</h1>
        <div class="text-caption text-medium-emphasis">{{ h.address || OWNERSHIP.find((o) => o.value === h.ownership)?.title }}</div>
      </div>
      <v-spacer />
      <v-menu>
        <template #activator="{ props }"><v-btn v-bind="props" color="primary" variant="flat" prepend-icon="mdi-plus">Registrar</v-btn></template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-flash" title="Recibo de luz" @click="openBill('luz')" />
          <v-list-item prepend-icon="mdi-water" title="Recibo de agua" @click="openBill('agua')" />
          <v-list-item v-if="h.gas_type !== 'ninguno'" prepend-icon="mdi-fire" :title="h.gas_type === 'natural' ? 'Recibo de gas' : 'Carga de gas'" @click="openBill('gas')" />
          <v-list-item prepend-icon="mdi-wrench" title="Servicio o trabajo" @click="openService()" />
          <v-list-item prepend-icon="mdi-file-certificate-outline" title="Pago o documento" @click="openDoc()" />
          <v-list-item prepend-icon="mdi-devices" title="Equipo" @click="openEquipment()" />
        </v-list>
      </v-menu>
      <v-menu>
        <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" /></template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-pencil" title="Editar datos de la casa" @click="homeDialog = true" />
          <v-list-item prepend-icon="mdi-delete" title="Eliminar casa" base-color="error" @click="removeHome" />
        </v-list>
      </v-menu>
    </div>

    <v-tabs v-model="tab" color="primary" class="mb-4" show-arrows>
      <v-tab value="resumen" prepend-icon="mdi-view-dashboard-outline">Resumen</v-tab>
      <v-tab value="mantenimiento" prepend-icon="mdi-calendar-check">Mantenimiento
        <v-badge v-if="s.maintenance_overdue" :content="s.maintenance_overdue" color="error" inline /></v-tab>
      <v-tab value="equipos" prepend-icon="mdi-devices">Equipos</v-tab>
      <v-tab value="luz" prepend-icon="mdi-flash">Luz</v-tab>
      <v-tab value="agua" prepend-icon="mdi-water">Agua</v-tab>
      <v-tab v-if="h.gas_type !== 'ninguno'" value="gas" prepend-icon="mdi-fire">Gas</v-tab>
      <v-tab value="pagos" prepend-icon="mdi-file-certificate-outline">Pagos
        <v-badge v-if="docsAttention" :content="docsAttention" color="warning" inline /></v-tab>
      <v-tab value="proyectos" prepend-icon="mdi-hammer-wrench">Proyectos
        <v-badge v-if="activeProjects" :content="activeProjects" color="primary" inline /></v-tab>
      <v-tab v-if="h.ownership === 'propia' || h.wealth.mortgages.length || h.wealth.valuations.length" value="patrimonio" prepend-icon="mdi-home-analytics">Patrimonio</v-tab>
      <v-tab value="historial" prepend-icon="mdi-history">Historial</v-tab>
      <v-tab value="proveedores" prepend-icon="mdi-account-hard-hat">Proveedores</v-tab>
    </v-tabs>

    <v-window v-model="tab">
      <!-- ========== RESUMEN ========== -->
      <v-window-item value="resumen">
        <v-row class="mb-2">
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Gasto {{ year }}</div><div class="text-h6 money">{{ money(s.year_spent) }}</div>
            <div class="text-caption text-medium-emphasis">Promedio {{ money(s.monthly_avg) }} al mes</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100"><div class="stat-label">Mantenimiento</div>
            <div class="text-h6" :class="s.maintenance_overdue ? 'text-error' : ''">{{ s.maintenance_overdue ? `${s.maintenance_overdue} pendiente(s)` : 'Al día' }}</div>
            <div class="text-caption text-medium-emphasis">{{ s.maintenance_soon }} próximo(s) · {{ s.maintenance_unknown }} sin registro</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100 cursor-pointer" @click="tab = 'luz'"><div class="stat-label">Luz · DAC</div>
            <div class="text-h6">{{ h.dac.monthly_avg ? `${h.dac.monthly_avg} kWh` : '—' }}</div>
            <v-progress-linear :model-value="Math.min(100, h.dac.pct || 0)" :color="{ dac: 'error', riesgo: 'warning', ok: 'success' }[h.dac.status] || 'grey'" height="6" rounded class="mt-1" />
            <div class="text-caption text-medium-emphasis mt-1">{{ h.dac.pct !== null ? `${h.dac.pct}% del límite (${h.dac.limit})` : 'Captura tus recibos' }}</div></v-card></v-col>
          <v-col cols="6" md="3"><v-card class="pa-4 h-100 cursor-pointer" @click="tab = 'gas'"><div class="stat-label">Gas</div>
            <template v-if="h.gas_type === 'natural' || h.gas_type === 'ninguno'"><div class="text-h6">{{ h.gas_type === 'natural' ? 'Gas natural' : 'Sin gas' }}</div></template>
            <template v-else>
              <div class="text-h6">{{ h.gas.level_now !== null ? `≈ ${h.gas.level_now}%` : '—' }}</div>
              <div class="text-caption text-medium-emphasis">{{ h.gas.next_date ? `Pedir: ${date(h.gas.next_date)}` : 'Registra tus cargas' }}</div>
            </template></v-card></v-col>
        </v-row>
        <v-row>
          <v-col cols="12" lg="5">
            <v-card class="pa-5 h-100">
              <div class="stat-label mb-2">Avisos</div>
              <div v-if="!s.alerts.length" class="text-body-2 text-success d-flex align-center"><v-icon icon="mdi-check-circle" class="mr-2" />Todo en orden.</div>
              <v-list v-else class="py-0" bg-color="transparent" density="compact">
                <v-list-item v-for="(a, i) in s.alerts" :key="i" class="px-0" @click="tab = alertTab(a)">
                  <template #prepend><v-icon :icon="a.icon" :color="a.level" /></template>
                  <v-list-item-title class="text-wrap text-body-2">{{ a.text }}</v-list-item-title>
                </v-list-item>
              </v-list>
              <v-alert v-if="s.maintenance_unknown" type="info" variant="tonal" density="compact" class="mt-3">
                {{ s.maintenance_unknown }} mantenimientos no tienen registro. En <a href="#" @click.prevent="tab = 'mantenimiento'">Mantenimiento</a>
                anota cuándo se hicieron por última vez (aunque sea aproximado).
              </v-alert>
            </v-card>
          </v-col>
          <v-col cols="12" lg="7">
            <v-card class="pa-5 mb-4">
              <div class="stat-label mb-2">Gasto mensual de la casa (12 meses)</div>
              <ChartView type="bar" :data="monthlyChart" :height="240" :options="{ scales: { x: { stacked: true }, y: { stacked: true } } }" />
            </v-card>
            <v-card class="pa-5">
              <div class="stat-label mb-3">¿En qué se va el dinero de la casa en {{ year }}?</div>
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

      <!-- ========== MANTENIMIENTO ========== -->
      <v-window-item value="mantenimiento">
        <div class="d-flex flex-wrap align-center ga-3 mb-4">
          <v-btn-toggle v-model="planFilter" density="compact" variant="outlined" divided color="primary">
            <v-btn value="pending">Pendientes</v-btn><v-btn value="all">Todo el plan</v-btn>
          </v-btn-toggle>
          <v-spacer />
          <v-btn variant="tonal" prepend-icon="mdi-plus" @click="openItem()">Agregar mantenimiento</v-btn>
        </div>
        <v-card v-if="!planGroups.length" class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-check-decagram" size="48" color="success" class="mb-2" /><br>Nada pendiente por ahora.
          <div v-if="planFilter === 'pending'"><v-btn variant="text" @click="planFilter = 'all'">Ver todo el plan</v-btn></div>
        </v-card>
        <div v-for="g in planGroups" :key="g.key" class="mb-5">
          <div class="d-flex align-center mb-2">
            <v-icon :icon="g.icon" class="mr-2" /><span class="font-weight-medium">{{ g.title }}</span>
            <span v-if="g.subtitle" class="text-caption text-medium-emphasis ml-2">{{ g.subtitle }}</span>
          </div>
          <v-row dense>
            <v-col v-for="m in g.items" :key="m.id" cols="12" md="6" xl="4">
              <v-card class="pa-4 h-100" :class="{ 'opacity-60': m.status === 'inactivo' }">
                <div class="d-flex align-start">
                  <v-icon :icon="AREAS[m.area]?.icon" :color="AREAS[m.area]?.color" size="20" class="mr-2 mt-1" />
                  <div class="flex-grow-1">
                    <div class="font-weight-medium">{{ m.name }}</div>
                    <div class="text-caption text-medium-emphasis">{{ monthsText(m.interval_months) }}</div>
                  </div>
                  <v-chip :color="PLAN_STATUS[m.status].color" size="small" :variant="m.status === 'vencido' ? 'flat' : 'tonal'">{{ PLAN_STATUS[m.status].label }}</v-chip>
                </div>
                <template v-if="m.status !== 'sin_registro' && m.status !== 'inactivo'">
                  <v-progress-linear :model-value="Math.min(100, m.progress)" :color="PLAN_STATUS[m.status].color" height="6" rounded class="my-3" />
                  <div class="text-body-2">{{ homeDueText(m) }} · {{ date(m.next_date) }}</div>
                  <div class="text-caption text-medium-emphasis">Última vez: {{ date(m.last_date) }}<span v-if="m.last_provider"> · {{ m.last_provider }}</span>
                    <span v-if="m.last_cost"> · {{ money(m.last_cost) }}</span></div>
                </template>
                <div v-else-if="m.status === 'sin_registro'" class="text-body-2 text-medium-emphasis mt-2">No sé cuándo se hizo. Regístralo o anota la última vez.</div>
                <div class="d-flex ga-2 mt-3">
                  <v-btn v-if="m.status !== 'inactivo'" size="small" variant="tonal" color="primary" prepend-icon="mdi-check" @click="openService(null, [m.id])">Ya se hizo</v-btn>
                  <v-btn size="small" variant="text" prepend-icon="mdi-pencil" @click="openItem(m)">{{ m.status === 'sin_registro' ? 'Anotar última vez' : 'Ajustar' }}</v-btn>
                </div>
              </v-card>
            </v-col>
          </v-row>
        </div>
      </v-window-item>

      <!-- ========== EQUIPOS ========== -->
      <v-window-item value="equipos">
        <div class="d-flex align-center mb-4">
          <div class="text-body-2 text-medium-emphasis">Al agregar un equipo se crea su mantenimiento (ej. minisplit: filtros cada mes, preventivo cada 6 meses).</div>
          <v-spacer />
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openEquipment()">Agregar equipo</v-btn>
        </div>
        <v-row>
          <v-col v-for="e in h.equipment" :key="e.id" cols="12" md="6" xl="4">
            <v-card class="pa-4 h-100" :class="{ 'opacity-60': !e.is_active }" @click="openEquipment(e)">
              <div class="d-flex align-start">
                <v-avatar color="primary" variant="tonal" size="40" class="mr-3"><v-icon :icon="equipmentInfo(e.type).icon" /></v-avatar>
                <div class="flex-grow-1">
                  <div class="font-weight-medium">{{ e.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ [e.brand, e.model, e.capacity].filter(Boolean).join(' · ') || equipmentInfo(e.type).title }}</div>
                  <div v-if="e.location" class="text-caption text-medium-emphasis"><v-icon icon="mdi-map-marker-outline" size="12" /> {{ e.location }}</div>
                </div>
                <v-chip v-if="warranty(e)" :color="warranty(e).color" size="x-small" variant="tonal">{{ warranty(e).text }}</v-chip>
              </div>
              <v-divider class="my-3" />
              <div v-for="m in planFor(e.id)" :key="m.id" class="d-flex align-center text-body-2 mb-1">
                <v-icon :icon="PLAN_STATUS[m.status].icon" :color="PLAN_STATUS[m.status].color" size="16" class="mr-2" />
                <span class="flex-grow-1">{{ m.name }}</span>
                <span class="text-caption text-medium-emphasis">{{ m.status === 'sin_registro' ? 'sin registro' : homeDueText(m) }}</span>
              </div>
              <div v-if="!planFor(e.id).length" class="text-caption text-medium-emphasis">Sin mantenimiento programado.</div>
            </v-card>
          </v-col>
          <v-col v-if="!h.equipment.length" cols="12">
            <v-card class="pa-8 text-center text-medium-emphasis">
              <v-icon icon="mdi-air-conditioner" size="48" class="mb-2" /><br>Agrega tus minisplits, boiler, refrigerador, lavadora, filtro de agua…
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>

      <!-- ========== LUZ / AGUA / GAS ========== -->
      <v-window-item v-for="u in utilities" :key="u" :value="u">
        <UtilityPanel :home="h" :utility="u" @add="openBill(u)" @edit="(b) => openBill(u, b)" @remove="(b) => removeRecord(`/home-bills/${b.id}`, 'el registro', b.transaction_id)" />
      </v-window-item>

      <!-- ========== PAGOS Y DOCUMENTOS ========== -->
      <v-window-item value="pagos">
        <div class="d-flex align-center mb-4">
          <div class="text-body-2 text-medium-emphasis">Predial (con su descuento de enero), agua anual, seguro, cuota de mantenimiento, escrituras y garantías.</div>
          <v-spacer />
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openDoc()">Agregar</v-btn>
        </div>
        <v-row>
          <v-col v-for="d in h.documents" :key="d.id" cols="12" md="6" xl="4">
            <v-card class="pa-4 h-100">
              <div class="d-flex align-start">
                <v-avatar :color="DOC_STATUS[d.status].color" variant="tonal" size="40" class="mr-3"><v-icon :icon="homeDocInfo(d.type).icon" /></v-avatar>
                <div class="flex-grow-1">
                  <div class="font-weight-medium">{{ d.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ [d.provider, d.number].filter(Boolean).join(' · ') || homeDocInfo(d.type).title }}</div>
                </div>
                <v-chip :color="DOC_STATUS[d.status].color" size="small" :variant="d.status === 'vencido' ? 'flat' : 'tonal'">{{ DOC_STATUS[d.status].label }}</v-chip>
              </div>
              <div class="d-flex mt-3 text-body-2">
                <div v-if="d.expiry_date">
                  {{ ['predial', 'agua_anual', 'mantenimiento'].includes(d.type) ? 'Límite' : 'Vence' }}: <strong>{{ date(d.expiry_date) }}</strong>
                  <span :class="d.days_left < 0 ? 'text-error' : d.status === 'proximo' ? 'text-warning' : 'text-medium-emphasis'">
                    ({{ d.days_left < 0 ? `hace ${-d.days_left} días` : d.days_left === 0 ? 'hoy' : `en ${d.days_left} días` }})
                  </span>
                </div>
                <v-spacer /><span v-if="d.cost" class="money">{{ money(d.cost) }}</span>
              </div>
              <div v-if="d.notes" class="text-caption text-medium-emphasis mt-2" style="white-space: pre-line">{{ d.notes }}</div>
              <div class="d-flex ga-2 mt-3">
                <v-btn v-if="d.expiry_date && d.status !== 'vigente'" size="small" variant="tonal" color="primary" prepend-icon="mdi-autorenew" @click="renewDoc(d)">
                  {{ ['predial', 'agua_anual', 'mantenimiento'].includes(d.type) ? 'Siguiente periodo' : 'Renovar' }}
                </v-btn>
                <v-btn v-if="d.file_name" size="small" variant="tonal" color="primary" :prepend-icon="d.file_mime === 'application/pdf' ? 'mdi-file-pdf-box' : 'mdi-file-image'" @click="viewDocFile(d)">Ver</v-btn>
                <v-btn size="small" variant="text" prepend-icon="mdi-pencil" @click="openDoc(d)">Editar</v-btn>
                <v-btn size="small" variant="text" prepend-icon="mdi-delete" @click="removeRecord(`/home-documents/${d.id}`, 'el registro', d.transaction_id)">Eliminar</v-btn>
              </div>
            </v-card>
          </v-col>
          <v-col v-if="!h.documents.length" cols="12">
            <v-card class="pa-8 text-center text-medium-emphasis">
              <v-icon icon="mdi-home-city-outline" size="48" class="mb-2" /><br>
              Agrega tu predial con la fecha límite del descuento para que te avise a tiempo.
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>

      <!-- ========== HISTORIAL ========== -->
      <v-window-item value="historial">
        <div class="d-flex flex-wrap align-center ga-3 mb-4">
          <div class="text-body-2 text-medium-emphasis">{{ h.services.length }} servicio(s) · {{ money(servicesTotal) }} en total</div>
          <v-spacer />
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openService()">Registrar servicio</v-btn>
        </div>
        <v-card v-if="!h.services.length" class="pa-8 text-center text-medium-emphasis">
          <v-icon icon="mdi-history" size="48" class="mb-2" /><br>Aquí quedan los servicios y trabajos hechos en tu casa, con quién los hizo y cuánto costaron.
        </v-card>
        <v-timeline v-else side="end" density="compact" truncate-line="both" align="start">
          <v-timeline-item v-for="sv in h.services" :key="sv.id" dot-color="primary" size="small" icon="mdi-wrench" fill-dot>
            <v-card class="pa-4">
              <div class="d-flex align-start flex-wrap ga-2">
                <div class="flex-grow-1">
                  <div class="font-weight-medium">{{ sv.description || sv.items.map((i) => i.description).slice(0, 2).join(', ') || 'Servicio' }}</div>
                  <div class="text-caption text-medium-emphasis">{{ date(sv.date) }}<span v-if="sv.provider"> · {{ sv.provider.name }}</span></div>
                </div>
                <div class="text-end">
                  <div class="money font-weight-medium">{{ money(sv.total) }}</div>
                  <div v-if="sv.transaction_id" class="text-caption text-success"><v-icon icon="mdi-link-variant" size="12" /> En Movimientos</div>
                </div>
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" size="small" variant="text" /></template>
                  <v-list density="compact">
                    <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="openService(sv)" />
                    <v-list-item prepend-icon="mdi-delete" title="Eliminar" base-color="error" @click="removeRecord(`/home-services/${sv.id}`, 'el servicio', sv.transaction_id)" />
                  </v-list>
                </v-menu>
              </div>
              <div v-if="sv.items.length" class="d-flex flex-wrap ga-1 mt-2">
                <v-chip v-for="it in sv.items" :key="it.id" size="small" variant="tonal" :color="it.maintenance_item_id ? 'primary' : undefined">
                  {{ it.description }}<span v-if="it.cost" class="ml-1 text-medium-emphasis">{{ money(it.cost) }}</span>
                </v-chip>
              </div>
              <div v-if="sv.warranty_until" class="text-caption mt-2" :class="daysUntil(sv.warranty_until) >= 0 ? 'text-success' : 'text-medium-emphasis'">
                <v-icon icon="mdi-shield-check-outline" size="14" /> Garantía {{ daysUntil(sv.warranty_until) >= 0 ? 'hasta' : 'venció el' }} {{ date(sv.warranty_until) }}
              </div>
              <div v-if="sv.notes" class="text-body-2 text-medium-emphasis mt-2" style="white-space: pre-line">{{ sv.notes }}</div>
            </v-card>
          </v-timeline-item>
        </v-timeline>
      </v-window-item>

      <!-- ========== PROVEEDORES ========== -->
      <!-- ========== PROYECTOS ========== -->
      <v-window-item value="proyectos">
        <ProjectsPanel :home="h" :providers="providers" @saved="onSaved" />
      </v-window-item>

      <!-- ========== PATRIMONIO ========== -->
      <v-window-item value="patrimonio">
        <WealthPanel :home="h" @saved="onSaved" />
      </v-window-item>

      <v-window-item value="proveedores">
        <div class="d-flex align-center mb-4">
          <div class="text-body-2 text-medium-emphasis">Tus técnicos de confianza, cuánto te han cobrado y cuándo vinieron por última vez.</div>
          <v-spacer />
          <v-btn color="primary" variant="flat" prepend-icon="mdi-account-plus" @click="openProvider()">Agregar proveedor</v-btn>
        </div>
        <v-row>
          <v-col v-for="p in providers" :key="p.id" cols="12" md="6" xl="4">
            <v-card class="pa-4 h-100">
              <div class="d-flex align-start">
                <v-avatar color="primary" variant="tonal" size="40" class="mr-3"><v-icon :icon="tradeInfo(p.trade).icon" /></v-avatar>
                <div class="flex-grow-1">
                  <div class="font-weight-medium">{{ p.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ tradeInfo(p.trade).title }}</div>
                  <v-rating v-if="p.rating" :model-value="p.rating" readonly density="compact" size="x-small" color="amber" />
                </div>
                <v-btn icon="mdi-pencil" size="small" variant="text" @click="openProvider(p)" />
              </div>
              <div class="d-flex ga-2 mt-2">
                <v-btn v-if="p.phone" size="small" variant="tonal" prepend-icon="mdi-phone" :href="`tel:${p.phone}`">{{ p.phone }}</v-btn>
                <v-btn v-if="p.phone" size="small" variant="tonal" color="success" prepend-icon="mdi-whatsapp" target="_blank"
                  :href="`https://wa.me/52${p.phone.replace(/\D/g, '').slice(-10)}`">WhatsApp</v-btn>
              </div>
              <div class="text-caption text-medium-emphasis mt-2">
                {{ p.jobs ? `${p.jobs} trabajo(s) · ${money(p.spent)} · último ${date(p.last_date)}` : 'Sin trabajos registrados' }}
              </div>
              <div v-if="p.notes" class="text-caption text-medium-emphasis mt-1" style="white-space: pre-line">{{ p.notes }}</div>
            </v-card>
          </v-col>
          <v-col v-if="!providers.length" cols="12">
            <v-card class="pa-8 text-center text-medium-emphasis">
              <v-icon icon="mdi-account-hard-hat" size="48" class="mb-2" /><br>Guarda a tu plomero, electricista, técnico de minisplits y gasero de confianza.
            </v-card>
          </v-col>
        </v-row>
      </v-window-item>
    </v-window>

    <!-- Diálogos -->
    <HomeDialog v-model="homeDialog" :home="h" @saved="onSaved" />
    <EquipmentDialog v-model="equipmentDialog" :home="h" :equipment="editing.equipment" @saved="onSaved" />
    <HomeItemDialog v-model="itemDialog" :home="h" :item="editing.item" @saved="onSaved" />
    <HomeServiceDialog v-model="serviceDialog" :home="h" :service="editing.service" :preselect="editing.preselect" :providers="providers"
      @saved="onSaved" @provider-added="loadProviders" />
    <BillDialog v-model="billDialog" :home="h" :utility="editing.utility" :bill="editing.bill" @saved="onSaved" />
    <HomeDocumentDialog v-model="docDialog" :home="h" :doc="editing.doc" :prefill="editing.docPrefill" @saved="onSaved" />
    <ProviderDialog v-model="providerDialog" :provider="editing.provider" @saved="loadProviders" @deleted="onProviderDeleted" />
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
import { AREAS, OWNERSHIP, equipmentInfo, homeDocInfo, homeDueText, monthsText, tradeInfo } from '@/utils/home';
import { DOC_STATUS, PLAN_STATUS } from '@/utils/vehicle';
import ChartView from '@/components/ChartView.vue';
import HomeDialog from '@/components/home/HomeDialog.vue';
import EquipmentDialog from '@/components/home/EquipmentDialog.vue';
import HomeItemDialog from '@/components/home/HomeItemDialog.vue';
import HomeServiceDialog from '@/components/home/HomeServiceDialog.vue';
import BillDialog from '@/components/home/BillDialog.vue';
import HomeDocumentDialog from '@/components/home/HomeDocumentDialog.vue';
import ProviderDialog from '@/components/home/ProviderDialog.vue';
import UtilityPanel from '@/components/home/UtilityPanel.vue';
import ProjectsPanel from '@/components/home/ProjectsPanel.vue';
import WealthPanel from '@/components/home/WealthPanel.vue';

const route = useRoute();
const router = useRouter();
const ui = useUiStore();
const catalogs = useCatalogStore();

const h = ref(null);
const providers = ref([]);
const tab = ref(route.query.tab || 'resumen');
const planFilter = ref('pending');
const year = new Date().getFullYear();

const homeDialog = ref(false);
const equipmentDialog = ref(false);
const itemDialog = ref(false);
const serviceDialog = ref(false);
const billDialog = ref(false);
const docDialog = ref(false);
const providerDialog = ref(false);
const editing = reactive({ equipment: null, item: null, service: null, preselect: [], utility: 'luz', bill: null, doc: null, docPrefill: null, provider: null });

const s = computed(() => h.value.summary);
const utilities = computed(() => (h.value.gas_type === 'ninguno' ? ['luz', 'agua'] : ['luz', 'agua', 'gas']));
const activeProjects = computed(() => h.value.projects.filter((p) => ['cotizando', 'en_curso'].includes(p.status)).length);
const docsAttention = computed(() => h.value.documents.filter((d) => ['vencido', 'proximo'].includes(d.status)).length);
const servicesTotal = computed(() => h.value.services.reduce((a, x) => a + x.total, 0));

const TYPE_META = {
  luz: { label: 'Luz', color: '#F59E0B', icon: 'mdi-flash' },
  agua: { label: 'Agua', color: '#0EA5E9', icon: 'mdi-water' },
  gas: { label: 'Gas', color: '#EF4444', icon: 'mdi-fire' },
  mantenimiento: { label: 'Mantenimiento y reparaciones', color: '#6366F1', icon: 'mdi-wrench' },
  pagos: { label: 'Predial, seguro y cuotas', color: '#64748B', icon: 'mdi-file-certificate-outline' },
};
const monthlyChart = computed(() => ({
  labels: s.value.monthly.map((m) => monthLabel(m.month)),
  datasets: Object.entries(TYPE_META).map(([k, t]) => ({ label: t.label, data: s.value.monthly.map((m) => m[k]), backgroundColor: t.color, borderRadius: 4, stack: 'a' })),
}));
const yearBreakdown = computed(() => {
  const total = Object.values(s.value.year_by_type).reduce((a, b) => a + b, 0);
  return Object.entries(TYPE_META).map(([k, t]) => ({ key: k, ...t, amount: s.value.year_by_type[k], pct: total ? Math.round((s.value.year_by_type[k] / total) * 100) : 0 }));
});

// Plan agrupado: primero la casa en general, luego cada equipo.
const STATUS_ORDER = { vencido: 0, proximo: 1, sin_registro: 2, ok: 3, inactivo: 4 };
const sortPlan = (a, b) => (STATUS_ORDER[a.status] - STATUS_ORDER[b.status]) || String(a.next_date || '9').localeCompare(String(b.next_date || '9'));
const planGroups = computed(() => {
  const visible = h.value.plan.filter((m) => planFilter.value === 'all' || ['vencido', 'proximo'].includes(m.status));
  const groups = [{ key: 'casa', title: 'La casa en general', icon: 'mdi-home-variant-outline', items: visible.filter((m) => !m.equipment_id).sort(sortPlan) }];
  for (const e of h.value.equipment) {
    groups.push({ key: `e${e.id}`, title: e.name, subtitle: e.location, icon: equipmentInfo(e.type).icon, items: visible.filter((m) => m.equipment_id === e.id).sort(sortPlan) });
  }
  return groups.filter((g) => g.items.length);
});
const planFor = (equipmentId) => h.value.plan.filter((m) => m.equipment_id === equipmentId && m.status !== 'inactivo').sort(sortPlan);

function warranty(e) {
  if (!e.warranty_until) return null;
  const n = daysUntil(e.warranty_until);
  return n < 0 ? { color: 'grey', text: 'Garantía vencida' } : { color: n <= 30 ? 'warning' : 'success', text: `Garantía ${date(e.warranty_until, { month: 'short', year: 'numeric' })}` };
}
const alertTab = (a) => ({ mantenimiento: 'mantenimiento', pagos: 'pagos', equipos: 'equipos', luz: 'luz', agua: 'agua', gas: 'gas' }[a.kind] || 'resumen');

// ---- Acciones ----
function openEquipment(equipment = null) { editing.equipment = equipment; equipmentDialog.value = true; }
function openItem(item = null) { editing.item = item; itemDialog.value = true; }
function openService(service = null, preselect = []) { Object.assign(editing, { service, preselect }); serviceDialog.value = true; }
function openBill(utility, bill = null) { Object.assign(editing, { utility, bill }); billDialog.value = true; }
function openDoc(doc = null) { Object.assign(editing, { doc, docPrefill: null }); docDialog.value = true; }
function openProvider(provider = null) { editing.provider = provider; providerDialog.value = true; }

/** Siguiente periodo: mismo documento un año después (predial del próximo año, renovación del seguro...). */
function renewDoc(d) {
  const shift = (s) => (s ? `${Number(s.slice(0, 4)) + 1}${s.slice(4)}` : null);
  const base = d.expiry_date && daysUntil(d.expiry_date) > 0 ? d.expiry_date : today();
  const name = d.name.replace(/\b(20\d{2})\b/, (y) => String(Number(y) + 1));
  Object.assign(editing, { doc: null, docPrefill: { ...d, name, issue_date: d.type === 'seguro' ? base : null, expiry_date: d.type === 'seguro' ? shift(base) : shift(d.expiry_date) } });
  docDialog.value = true;
}

function onSaved(data) {
  h.value = data;
  catalogs.refresh();
  ui.changed();
}
function onProviderDeleted() {
  loadProviders();
  load();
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

async function removeHome() {
  if (!(await ui.ask(`¿Eliminar “${h.value.name}”?`, 'Se borra todo su historial (equipos, mantenimiento, recibos, pagos). Los gastos ya registrados en Movimientos se conservan.'))) return;
  try {
    await api.delete(`/homes/${h.value.id}`);
    toast('Casa eliminada');
    ui.changed();
    router.push('/casa');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function loadProviders() {
  try { providers.value = (await api.get('/home-providers')).data; } catch { /* sin proveedores */ }
}
async function load() {
  try {
    h.value = (await api.get(`/homes/${route.params.id}`)).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
    router.push('/casa');
  }
}

watch(tab, (t) => router.replace({ query: { ...route.query, tab: t === 'resumen' ? undefined : t } }));
watch(() => route.params.id, (id) => id && load());
onMounted(() => {
  catalogs.load();
  load();
  loadProviders();
});

async function viewDocFile(d) {
  try { await openFile(`/home-documents/${d.id}/file`, d.file_name); } catch (e) { toast(errorMessage(e), 'error'); }
}
</script>
