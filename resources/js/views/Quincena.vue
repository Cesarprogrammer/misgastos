<template>
  <div>
    <div class="page-header">
      <h1>Plan de la quincena</h1>
      <div class="d-flex ga-2">
        <v-btn v-if="plan?.periods.length" variant="tonal" color="success" prepend-icon="mdi-whatsapp" @click="shareDialog = true">Compartir</v-btn>
        <v-btn variant="tonal" color="primary" prepend-icon="mdi-cash-plus" @click="sourcesDialog = true">Mis ingresos</v-btn>
      </div>
    </div>

    <div v-if="loading && !plan" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <template v-if="plan">
      <!-- Cómo funciona -->
      <GuideSteps v-if="showGuide" title="Así funciona tu plan de la quincena" :steps="guide" @hide="setGuide(false)" />
      <div v-else class="d-flex mb-1">
        <v-spacer /><v-btn size="small" variant="text" prepend-icon="mdi-help-circle-outline" @click="setGuide(true)">¿Cómo funciona?</v-btn>
      </div>

      <v-alert v-for="(a, i) in plan.alerts" :key="i" :type="a.type" :icon="a.icon" variant="tonal" density="compact" class="mb-2">{{ a.text }}</v-alert>

      <!-- Quincenas -->
      <v-slide-group v-model="sel" mandatory show-arrows class="my-3">
        <v-slide-group-item v-for="p in plan.periods" :key="p.index" v-slot="{ isSelected, toggle }" :value="p.index">
          <v-card :variant="isSelected ? 'flat' : 'outlined'" :color="isSelected ? 'primary' : undefined" class="pa-3 mr-2 period-chip" @click="toggle">
            <div class="text-caption" :class="isSelected ? '' : 'text-medium-emphasis'">
              {{ p.current ? 'Esta quincena' : rangeLabel(p) }}
              <v-icon v-if="p.heavy" icon="mdi-weight" size="14" :color="isSelected ? undefined : 'warning'" />
            </div>
            <div class="text-caption" v-if="p.current" :class="isSelected ? '' : 'text-medium-emphasis'">{{ rangeLabel(p) }}</div>
            <div class="font-weight-bold money" :class="isSelected ? '' : `text-${statusInfo(p).color}`">{{ money(p.free_after_usual) }}</div>
          </v-card>
        </v-slide-group-item>
      </v-slide-group>

      <v-row v-if="p">
        <!-- Libre -->
        <v-col cols="12" md="5">
          <v-card class="pa-5 mb-4">
            <div class="d-flex align-center">
              <span class="stat-label">{{ p.current ? 'Te queda para esta quincena' : 'Te quedaría' }}</span>
              <v-spacer />
              <v-chip :color="statusInfo(p).color" size="small" variant="flat" label :prepend-icon="statusInfo(p).icon">{{ statusInfo(p).label }}</v-chip>
            </div>
            <div class="text-h4 font-weight-bold money my-2" :class="`text-${statusInfo(p).color}`">{{ money(p.free_after_usual) }}</div>
            <div class="text-body-2 mb-3">{{ verdict(p) }}</div>

            <!-- A dónde se va tu dinero -->
            <div v-if="bar.total > 0" class="mb-1">
              <div class="money-bar">
                <div v-for="b in bar.parts" :key="b.key" :style="{ width: b.pct + '%', background: b.color }" :title="`${b.label}: ${money(b.amount)}`" />
              </div>
              <div class="d-flex flex-wrap mt-2" style="column-gap: 14px; row-gap: 2px">
                <span v-for="b in bar.parts" :key="b.key" class="text-caption d-inline-flex align-center">
                  <span class="dot" :style="{ background: b.color }" />{{ b.label }} <span class="money ml-1 text-medium-emphasis">{{ money(b.amount) }}</span>
                </span>
              </div>
              <div v-if="p.free_after_usual < 0" class="text-caption text-error mt-1">
                Te faltan {{ money(-p.free_after_usual) }}: lo que tienes que pagar es más de lo que te entra.
              </div>
            </div>

            <v-btn variant="text" size="small" class="px-1 mt-2" :prepend-icon="showFlow ? 'mdi-chevron-up' : 'mdi-chevron-down'" @click="toggleFlow">
              {{ showFlow ? 'Ocultar' : 'Ver' }} cómo se calcula
            </v-btn>
            <v-expand-transition><div v-if="showFlow" class="mt-2">
            <div class="text-caption text-medium-emphasis mb-2">{{ rangeLabel(p, true) }}</div>

            <div class="flow">
              <div class="flow-row"><span><v-icon icon="mdi-cash-plus" size="16" color="success" class="mr-1" />Ingresos</span>
                <span class="money text-success">+ {{ money(p.income.total) }}</span></div>
              <div v-if="p.current && p.spent" class="flow-row"><span><v-icon icon="mdi-cash-minus" size="16" class="mr-1" />Ya salió de tus cuentas</span>
                <span class="money">− {{ money(p.spent) }}</span></div>
              <div class="flow-row"><span><v-icon icon="mdi-calendar-check" size="16" class="mr-1" />Pagos {{ p.current ? 'pendientes' : '' }}</span>
                <span class="money">− {{ money(p.committed) }}</span></div>
              <div class="flow-row"><span><v-icon icon="mdi-cart-outline" size="16" class="mr-1" />Súper
                <span class="text-caption text-medium-emphasis">({{ superSource(p) }})</span></span>
                <span class="d-flex align-center"><span class="money">− {{ money(p.super.pending) }}</span>
                  <v-btn icon="mdi-pencil" size="x-small" variant="text" class="ml-1" title="Cambiar" @click="openGeneral('super')" /></span></div>
              <div v-if="p.goals.pending" class="flow-row"><span><v-icon icon="mdi-piggy-bank-outline" size="16" class="mr-1" />Apartar para metas</span>
                <span class="money">− {{ money(p.goals.pending) }}</span></div>
              <div v-if="p.events.pending" class="flow-row"><span><v-icon icon="mdi-calendar-star" size="16" class="mr-1" />Apartar para eventos del año</span>
                <span class="money">− {{ money(p.events.pending) }}</span></div>
              <v-divider class="my-1" />
              <div class="flow-row font-weight-medium"><span>Después de pagos y apartados</span><span class="money" :class="p.free < 0 ? 'text-error' : ''">{{ money(p.free) }}</span></div>
              <div class="flow-row"><span><v-icon icon="mdi-coffee-outline" size="16" class="mr-1" />Gasto del día a día
                <span class="text-caption text-medium-emphasis">({{ p.usual.adjusted ? 'lo que tú pusiste' : p.current ? 'lo que falta' : 'tu promedio' }})</span></span>
                <span class="d-flex align-center"><span class="money">− {{ money(p.usual.left) }}</span>
                  <v-btn icon="mdi-pencil" size="x-small" variant="text" class="ml-1" title="Cambiar" @click="openGeneral('usual')" /></span></div>
              <v-divider class="my-1" />
              <div class="flow-row font-weight-bold"><span>{{ p.current ? 'Te queda' : 'Te quedaría' }}</span>
                <span class="money" :class="`text-${statusInfo(p).color}`">{{ money(p.free_after_usual) }}</span></div>
            </div>
            </div></v-expand-transition>

            <v-alert v-if="!plan.usual_per_day" density="compact" variant="tonal" color="info" icon="mdi-information-outline" class="mt-4 text-caption">
              Tu gasto normal del día a día (comida fuera, gasolina, antojos…) se calcula con al menos 2 semanas de movimientos. Mientras, no se descuenta.
            </v-alert>
          </v-card>

          <!-- Esta quincena: dinero de hoy y día a día -->
          <v-card v-if="p.current" class="pa-5 mb-4">
            <div class="stat-label mb-3">Hoy</div>
            <div class="d-flex text-body-2 mb-1"><span>En efectivo y débito</span><v-spacer /><span class="money font-weight-medium">{{ money(plan.available_now) }}</span></div>
            <div v-if="expectedTotal(p)" class="d-flex text-body-2 mb-1"><span>Te falta cobrar</span><v-spacer /><span class="money">{{ money(expectedTotal(p)) }}</span></div>
            <div class="d-flex text-body-2 mb-3"><span>Por pagar antes de tu próximo pago</span><v-spacer /><span class="money">{{ money(p.committed + p.super.pending) }}</span></div>
            <template v-if="p.usual.total">
              <div class="d-flex text-caption mb-1">
                <span>Día a día: llevas {{ money(p.usual.spent) }} de ~{{ money(p.usual.total) }}</span><v-spacer />
                <span :class="p.usual.spent > p.usual.total ? 'text-error' : 'text-medium-emphasis'">{{ Math.round(p.usual.spent / p.usual.total * 100) }}%</span>
              </div>
              <v-progress-linear :model-value="Math.min(100, p.usual.spent / p.usual.total * 100)" :color="p.usual.spent > p.usual.total ? 'error' : p.usual.spent > p.usual.total * 0.8 ? 'warning' : 'success'" height="8" rounded />
              <div class="text-caption text-medium-emphasis mt-2">
                Para no pasarte: unos <strong class="money">{{ money(dailyLeft(p)) }}</strong> al día hasta el {{ shortDate(p.to) }}.
              </div>
            </template>
          </v-card>

          <!-- Eventos del año -->
          <v-card v-if="p.events.rows.length" class="pa-5 mb-4">
            <div class="d-flex align-center mb-2"><span class="stat-label">Apartar para eventos</span><v-spacer /><v-btn size="small" variant="text" color="primary" to="/eventos">Ver eventos</v-btn></div>
            <div v-for="g in p.events.rows" :key="g.id" class="mb-3">
              <div class="d-flex text-body-2 align-center">
                <v-icon :icon="g.icon || 'mdi-calendar-star'" :color="g.color" size="16" class="mr-2" />{{ g.name }}
                <span class="text-caption text-medium-emphasis ml-1">({{ shortDate(g.date) }})</span><v-spacer />
                <span class="money">{{ p.current ? money(g.done) + ' / ' : '' }}{{ money(g.target) }}</span>
                <v-btn v-if="p.current && g.pending > 0" size="x-small" variant="tonal" color="primary" class="ml-2" :loading="savingEvent === g.id" @click="quickSave(g)">Apartar</v-btn>
                <v-icon v-else-if="p.current" icon="mdi-check-circle" color="success" size="18" class="ml-2" />
              </div>
              <v-progress-linear v-if="p.current" :model-value="g.target ? Math.min(100, g.done / g.target * 100) : 0" :color="g.color || 'primary'" height="6" rounded class="mt-1" />
            </div>
          </v-card>

          <!-- Metas -->
          <v-card v-if="p.goals.rows.length" class="pa-5">
            <div class="d-flex align-center mb-2"><span class="stat-label">Metas</span><v-spacer /><v-btn size="small" variant="text" color="primary" to="/metas">Ver metas</v-btn></div>
            <div v-for="g in p.goals.rows" :key="g.id" class="mb-3">
              <div class="d-flex text-body-2 align-center">
                <v-icon :icon="g.icon || 'mdi-piggy-bank'" :color="g.color" size="16" class="mr-2" />{{ g.name }}<v-spacer />
                <span class="money">{{ money(g.done) }} / {{ money(g.target) }}</span>
              </div>
              <v-progress-linear :model-value="g.target ? Math.min(100, g.done / g.target * 100) : 0" :color="g.color || 'primary'" height="6" rounded class="mt-1" />
            </div>
            <div class="text-caption text-medium-emphasis">Lo que toca apartar por quincena para llegar a tiempo.</div>
          </v-card>
        </v-col>

        <v-col cols="12" md="7">
          <!-- Ingresos -->
          <v-card class="mb-4">
            <div class="d-flex align-center px-5 pt-4 pb-2">
              <span class="stat-label">Ingresos</span>
              <v-btn size="small" variant="text" color="success" prepend-icon="mdi-plus" class="ml-2" @click="openExtra('ingreso')">Agregar</v-btn><v-spacer />
              <span class="money font-weight-medium text-success">{{ money(p.income.total) }}</span>
            </div>
            <v-list class="py-0" density="comfortable">
              <v-list-item v-for="r in p.income.received_items" :key="'r' + r.id" prepend-icon="mdi-check-circle" base-color="success">
                <v-list-item-title class="text-body-2">{{ r.description }}</v-list-item-title>
                <v-list-item-subtitle>Recibido el {{ shortDate(r.date) }}</v-list-item-subtitle>
                <template #append><span class="money">{{ money(r.amount) }}</span></template>
              </v-list-item>
              <v-list-item v-for="e in p.income.expected" :key="'e' + (e.source_id || (e.extra_id ? 'x' + e.extra_id : 'ev' + e.event_id)) + e.date"
                :prepend-icon="e.event_id ? 'mdi-gift-outline' : e.extra_id ? 'mdi-cash-plus' : 'mdi-clock-outline'">
                <v-list-item-title class="text-body-2">{{ e.name }}</v-list-item-title>
                <v-list-item-subtitle>
                  <span :class="e.late ? 'text-warning font-weight-medium' : ''">{{ e.late ? 'Debió llegar el' : 'Llega el' }} {{ shortDate(e.date) }}</span>
                  <span v-if="e.account"> · {{ e.account }}</span>
                  <span v-if="e.adjusted" class="text-info"> · Normalmente {{ money(e.original_amount) }}</span>
                </v-list-item-subtitle>
                <template #append>
                  <span class="money">{{ money(e.amount) }}</span>
                  <v-btn v-if="e.key || e.extra_id" icon="mdi-pencil" size="x-small" variant="text" class="mx-1" title="Cambiar" @click="editIncome(e)" />
                  <span v-else class="mr-2" />
                  <v-btn v-if="p.current || isFirstExpected(e)" size="small" color="success" variant="tonal" @click="openReceived(e)">Ya me pagaron</v-btn>
                </template>
              </v-list-item>
            </v-list>
            <div v-if="!p.income.received_items.length && !p.income.expected.length" class="px-5 pb-4 text-body-2 text-medium-emphasis">
              Sin ingresos en esta quincena. <a href="#" @click.prevent="editSource()">Agrega tu sueldo</a>.
            </div>
          </v-card>

          <!-- Pagos -->
          <v-card id="plan-pagos" class="mb-4">
            <div class="d-flex align-center px-5 pt-4 pb-2">
              <span class="stat-label">Pagos {{ p.current ? 'pendientes' : '' }}</span>
              <v-btn size="small" variant="text" color="primary" prepend-icon="mdi-plus" class="ml-2" @click="openExtra('gasto')">Agregar gasto</v-btn><v-spacer />
              <span class="money font-weight-medium">{{ money(p.committed) }}</span>
            </div>
            <v-list class="py-0" lines="two">
              <template v-for="(it, i) in p.items" :key="i">
              <v-list-subheader v-if="groupOf(it, i)" class="text-uppercase font-weight-bold" :class="groupOf(it, i).cls">{{ groupOf(it, i).title }}</v-list-subheader>
              <v-list-item :class="{ 'opacity-60': it.via_card || it.via_saved }" @click="openItem(it)">
                <template #prepend>
                  <v-avatar :color="it.color || 'primary'" variant="tonal" size="36"><v-icon :icon="it.icon" size="18" /></v-avatar>
                </template>
                <v-list-item-title class="text-body-2 font-weight-medium">{{ it.name }}</v-list-item-title>
                <v-list-item-subtitle>
                  <span :class="it.overdue ? 'text-error font-weight-medium' : ''">{{ it.overdue ? 'Venció el' : '' }} {{ shortDate(it.date) }}</span>
                  <span v-if="it.adjustment === 'move'" class="text-info"> · lo pasaste del {{ shortDate(it.orig_date) }}</span>
                  <span v-if="it.note"> · {{ it.note }}</span>
                </v-list-item-subtitle>
                <template #append>
                  <div class="d-flex flex-column align-end">
                    <span v-if="it.amount !== null" class="money" :class="{ 'text-decoration-line-through': it.via_card || it.via_saved }">{{ money(it.amount) }}</span>
                    <span v-else class="text-caption text-medium-emphasis">Sin monto</span>
                    <div class="d-flex" style="gap: 4px">
                      <v-chip v-if="it.overdue" size="x-small" color="error" label>Atrasado</v-chip>
                      <v-chip v-if="it.estimated" size="x-small" variant="tonal" label>Estimado</v-chip>
                      <v-chip v-if="it.adjustment === 'amount' || (it.adjustment === 'move' && it.original_amount !== undefined)" size="x-small" color="info" variant="tonal" label>Cambiado</v-chip>
                      <v-chip v-if="it.kind === 'extra'" size="x-small" color="cyan" variant="tonal" label>Puntual</v-chip>
                      <v-chip v-if="it.via_card" size="x-small" variant="tonal" label prepend-icon="mdi-credit-card">Con tarjeta</v-chip>
                      <v-chip v-if="it.via_saved" size="x-small" color="success" variant="tonal" label prepend-icon="mdi-piggy-bank-outline">Apartado</v-chip>
                    </div>
                  </div>
                  <v-btn v-if="canPay(it) && (p.current || it.overdue)" size="small" color="success" variant="tonal" class="ml-3" @click.stop="openPay(it)">Pagar</v-btn>
                  <v-icon v-else icon="mdi-chevron-right" class="ml-2 text-medium-emphasis" />
                </template>
              </v-list-item>
              </template>
            </v-list>
            <div v-if="!p.items.length" class="px-5 pb-4 text-body-2 text-medium-emphasis">
              <v-icon icon="mdi-check-decagram" color="success" class="mr-1" />Sin pagos en esta quincena.
            </div>
            <div v-if="p.skipped?.length" class="px-5 pb-3">
              <v-btn size="small" variant="text" :prepend-icon="showSkipped ? 'mdi-chevron-up' : 'mdi-chevron-down'" class="px-1" @click="showSkipped = !showSkipped">
                Quitaste {{ p.skipped.length }} {{ p.skipped.length === 1 ? 'pago' : 'pagos' }} de esta quincena
              </v-btn>
              <v-expand-transition>
                <div v-if="showSkipped">
                  <div v-for="(it, i) in p.skipped" :key="'s' + i" class="d-flex align-center text-body-2 py-1 text-medium-emphasis">
                    <v-icon :icon="it.icon" size="16" class="mr-2" /><span class="text-decoration-line-through">{{ it.name }}</span>
                    <span class="text-caption ml-1">({{ shortDate(it.orig_date) }})</span><v-spacer />
                    <span class="money text-decoration-line-through mr-2">{{ it.amount !== null ? money(it.amount) : '' }}</span>
                    <v-btn size="x-small" variant="tonal" color="primary" @click="resetAdj(it.key, it.orig_date)">Volver a contemplarlo</v-btn>
                  </div>
                </div>
              </v-expand-transition>
            </div>
            <div v-if="p.items.length" class="px-5 pb-2 text-caption text-medium-emphasis">
              <v-icon icon="mdi-gesture-tap" size="14" class="mr-1" />"Pagar" lo registra en Movimientos. Toca el pago para cambiar el monto, pasarlo a la siguiente quincena o quitarlo.
            </div>
            <div v-if="p.via_card || p.items.some((x) => x.via_saved)" class="px-5 pb-4 text-caption text-medium-emphasis">
              Lo tachado no se descuenta otra vez: lo de tarjeta lo pagas después con ella, y lo "Apartado" ya lo fuiste juntando.
            </div>
          </v-card>

          <!-- Súper -->
          <v-card class="pa-5">
            <div class="d-flex align-center mb-1">
              <v-icon icon="mdi-cart-outline" class="mr-2" /><span class="stat-label">Súper</span><v-spacer />
              <span class="money font-weight-medium">{{ money(p.super.pending) }}</span>
            </div>
            <div class="text-body-2 text-medium-emphasis">
              <template v-if="p.super.source === 'ajuste'">
                Lo que tú pusiste{{ p.super.adjusted_all ? ' para todas las quincenas' : ' para esta quincena' }}
                <span v-if="p.super.auto">(el cálculo automático daba {{ money(p.super.auto) }})</span>.
                <a href="#" @click.prevent="openGeneral('super')">Cambiar</a>
              </template>
              <template v-else-if="p.super.source === 'lista'">
                Según tu lista abierta ({{ money(p.super.expected) }}).
                <router-link v-if="p.super.list_id" :to="`/super/lista/${p.super.list_id}`">Ver lista</router-link>
              </template>
              <template v-else-if="p.super.source === 'promedio'">Según lo que sueles gastar en el súper ({{ money(p.super.expected) }} por quincena).</template>
              <template v-else>Aún no hay datos. Arma tu lista en <router-link to="/super">Súper</router-link> o <a href="#" @click.prevent="openGeneral('super')">pon cuánto gastas</a>.</template>
              <span v-if="p.super.spent"> Ya llevas {{ money(p.super.spent) }}.</span>
            </div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Siguientes quincenas -->
      <v-card class="pa-5 mt-2">
        <div class="stat-label mb-3">Tus próximas quincenas</div>
        <ChartView type="bar" :data="chart" :height="260" />
      </v-card>
    </template>

    <SharePlanDialog v-model="shareDialog" :periods="plan?.periods || []" :selected="sel" />

    <!-- Mis ingresos -->
    <v-dialog v-model="sourcesDialog" max-width="560" scrollable>
      <v-card>
        <v-card-title class="d-flex align-center pt-4 px-6">Mis ingresos fijos<v-spacer />
          <v-btn icon="mdi-close" variant="text" size="small" @click="sourcesDialog = false" /></v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-3">Tu sueldo y lo que cobras cada cierto tiempo. Si te pagan por quincena, el plan usa tus días de pago.</p>
          <v-list class="py-0">
            <v-list-item v-for="s in sources" :key="s.id" :class="{ 'opacity-50': !s.is_active }" class="px-0">
              <template #prepend><v-avatar color="success" variant="tonal"><v-icon icon="mdi-cash" /></v-avatar></template>
              <v-list-item-title class="font-weight-medium">{{ s.name }}</v-list-item-title>
              <v-list-item-subtitle>{{ freqLabel(s.frequency) }} · próximo {{ date(s.next_date) }}{{ s.account ? ' · ' + s.account.name : '' }}</v-list-item-subtitle>
              <template #append>
                <span class="money mr-2">{{ money(s.amount) }}</span>
                <v-btn icon="mdi-pencil" variant="text" size="small" @click="editSource(s)" />
                <v-btn icon="mdi-delete" variant="text" size="small" color="error" @click="removeSource(s)" />
              </template>
            </v-list-item>
          </v-list>
          <div v-if="!sources.length" class="text-center text-medium-emphasis py-4">Aún no tienes ingresos fijos.</div>
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="editSource()">Agregar ingreso</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="sourceDialog" max-width="480">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ sourceForm.id ? 'Editar ingreso' : 'Nuevo ingreso fijo' }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="sourceForm.name" label="Nombre" placeholder="Ej. Sueldo, Renta del local" :error-messages="sourceErrors.name" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="sourceForm.amount" type="number" label="Cuánto te llega" prefix="$"
              hint="Lo que te depositan (neto)" persistent-hint :error-messages="sourceErrors.amount" /></v-col>
            <v-col cols="6"><v-select v-model="sourceForm.frequency" :items="INCOME_FREQUENCIES" label="Cada cuándo" /></v-col>
          </v-row>
          <v-text-field v-model="sourceForm.next_date" type="date" label="Próximo pago" class="mt-2" :error-messages="sourceErrors.next_date"
            :hint="sourceForm.frequency === 'quincenal' ? 'Ej. el 15 o el 30: así se arman tus quincenas' : ''" persistent-hint />
          <v-select v-model="sourceForm.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id" label="Cuenta donde te depositan" clearable class="mt-2" />
          <v-autocomplete v-model="sourceForm.category_id" :items="catalogs.incomeCategories" item-title="name" item-value="id" label="Categoría" clearable />
          <v-switch v-if="sourceForm.id" v-model="sourceForm.is_active" label="Activo" color="primary" hide-details />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="sourceDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveSource">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Ya me pagaron -->
    <v-dialog v-model="receivedDialog" max-width="420">
      <v-card>
        <v-card-title class="pt-4 px-6">Ya me pagaron: {{ recForm.name }}</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-4">Se registra como ingreso y se programa el siguiente pago.</p>
          <v-text-field v-model.number="recForm.amount" type="number" label="Cuánto te llegó" prefix="$" autofocus
            :hint="`Monto guardado: ${money(recForm.saved)}`" persistent-hint :error-messages="recErrors.amount" />
          <v-text-field v-model="recForm.date" type="date" label="Fecha" class="mt-2" :error-messages="recErrors.date" />
          <v-select v-model="recForm.account_id" :items="catalogs.activeAccounts" item-title="name" item-value="id" label="Cuenta" :error-messages="recErrors.account_id" />
          <v-checkbox v-if="!recForm.extra_id && recForm.amount && recForm.amount !== recForm.saved" v-model="recForm.update_amount" color="primary" hide-details
            :label="recForm.event_id ? 'Usar este monto como estimado del próximo año' : 'Mi sueldo cambió: usar este monto de aquí en adelante'" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn v-if="!recForm.event_id && !recForm.extra_id" variant="text" color="warning" @click="skipReceived">No llegó / omitir</v-btn>
          <v-spacer /><v-btn variant="text" @click="receivedDialog = false">Cancelar</v-btn>
          <v-btn color="success" variant="flat" :loading="saving" @click="confirmReceived">Registrar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Detalle de un pago -->
    <v-dialog v-model="itemDialog" max-width="480">
      <v-card v-if="cur">
        <div class="d-flex align-center pa-5 pb-2">
          <v-avatar :color="cur.color || 'primary'" variant="tonal" size="44" class="mr-3"><v-icon :icon="cur.icon" /></v-avatar>
          <div class="flex-grow-1">
            <div class="text-subtitle-1 font-weight-medium">{{ cur.name }}</div>
            <div class="text-caption text-medium-emphasis">
              {{ cur.overdue ? 'Venció el' : 'Toca el' }} {{ date(cur.date) }}
              <span v-if="cur.adjustment === 'move'"> · lo pasaste del {{ shortDate(cur.orig_date) }}</span>
            </div>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="itemDialog = false" />
        </div>
        <v-card-text class="pt-2">
          <v-alert v-if="cur.note" density="compact" variant="tonal" color="info" class="text-caption mb-3">{{ cur.note }}</v-alert>

          <template v-if="cur.key && cur.kind !== 'extra'">
            <div class="d-flex align-center" style="gap: 8px">
              <v-text-field v-model.number="curAmount" type="number" prefix="$" label="Monto en esta quincena" hide-details density="comfortable" @keyup.enter="saveAmount" />
              <v-btn color="primary" variant="tonal" :disabled="curAmount === null || curAmount === '' || curAmount === cur.amount" :loading="busy === 'amount'" @click="saveAmount">Guardar</v-btn>
            </div>
            <div class="text-caption text-medium-emphasis mt-1 mb-2">
              <template v-if="cur.original_amount !== undefined">Normalmente {{ cur.original_amount !== null ? money(cur.original_amount) : 'sin monto' }}. </template>
              Solo cambia esta vez; los siguientes siguen igual.
            </div>
          </template>
          <div v-else class="text-h5 money font-weight-bold mb-2">{{ cur.amount !== null ? money(cur.amount) : 'Sin monto' }}</div>
        </v-card-text>
        <v-list class="pt-0" density="comfortable">
          <v-list-item v-if="canPay(cur)" prepend-icon="mdi-check-circle-outline" base-color="success" title="Ya lo pagué" subtitle="Se registra en Movimientos" @click="openPay(cur)" />
          <v-list-item v-if="cur.kind === 'extra'" prepend-icon="mdi-pencil" title="Editar" @click="openExtra('gasto', cur.extra)" />
          <v-list-item v-if="cur.key && nextPeriod" prepend-icon="mdi-calendar-arrow-right" title="Pasarlo a la siguiente quincena"
            :subtitle="'Al ' + date(nextPeriod.from) + ' (se quita de esta)'" :disabled="busy === 'move'" @click="moveNext" />
          <v-list-item v-if="nextPeriod && cur.amount" prepend-icon="mdi-content-copy" title="Copiarlo también a la siguiente quincena"
            :subtitle="'Se queda en esta y aparece otra vez el ' + date(copyDate(cur))" :disabled="busy === 'copy'" @click="copyNext" />
          <v-list-item v-if="cur.key && cur.kind !== 'extra'" prepend-icon="mdi-eye-off-outline" title="No contemplarlo en esta quincena"
            subtitle="Ya lo pagaste por otro lado o no toca esta vez" :disabled="busy === 'skip'" @click="skipItem" />
          <v-list-item v-if="cur.adjusted" prepend-icon="mdi-undo" base-color="info" title="Deshacer mis cambios" subtitle="Volver al monto y fecha normales" @click="resetAdj(cur.key, cur.orig_date, true)" />
          <v-list-item v-if="cur.link" prepend-icon="mdi-open-in-new" :title="'Ver en ' + placeLabel(cur)" :to="cur.link" />
          <v-list-item v-if="cur.kind === 'extra'" prepend-icon="mdi-delete-outline" base-color="error" title="Eliminar" @click="removeExtra(cur.extra)" />
        </v-list>
      </v-card>
    </v-dialog>

    <!-- Ya lo pagué -->
    <v-dialog v-model="payDialog" max-width="440">
      <v-card>
        <v-card-title class="pt-4 px-6">Ya lo pagué: {{ payForm.name }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model.number="payForm.amount" type="number" prefix="$" label="Cuánto pagaste" autofocus :error-messages="payErrors.amount" />
          <v-text-field v-model="payForm.date" type="date" label="Fecha" :error-messages="payErrors.date" />
          <v-select v-model="payForm.method" :items="payMethods" label="Con qué pagaste" :error-messages="payErrors.account_id || payErrors.credit_card_id"
            :clearable="payForm.kind === 'prestamo'" :hint="payForm.kind === 'prestamo' ? 'Opcional: si lo dejas vacío no se registra el gasto' : ''" persistent-hint />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="payDialog = false">Cancelar</v-btn>
          <v-btn color="success" variant="flat" :loading="saving" @click="confirmPay">Registrar pago</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Gasto o ingreso puntual -->
    <v-dialog v-model="extraDialog" max-width="480">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ extraForm.id ? 'Editar' : 'Agregar' }} {{ extraForm.type === 'ingreso' ? 'ingreso' : 'gasto' }} {{ extraForm.id ? '' : 'a la quincena' }}</v-card-title>
        <v-card-text class="px-6">
          <p v-if="!extraForm.id" class="text-body-2 text-medium-emphasis mb-3">
            {{ extraForm.type === 'ingreso' ? 'Un dinero extra que esperas: un bono, una venta, un préstamo que te pagan.' : 'Algo que sabes que vas a pagar: un regalo, una reparación, una inscripción.' }}
            Si se repite cada mes, mejor agrégalo en {{ extraForm.type === 'ingreso' ? 'Mis ingresos' : 'Pagos fijos' }}.
          </p>
          <v-text-field v-model="extraForm.name" label="Qué es" :placeholder="extraForm.type === 'ingreso' ? 'Ej. Bono, Venta de la bici' : 'Ej. Regalo de mamá, Dentista'" autofocus :error-messages="extraErrors.name" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="extraForm.amount" type="number" prefix="$" label="Cuánto" :error-messages="extraErrors.amount" /></v-col>
            <v-col cols="6"><v-text-field v-model="extraForm.date" type="date" label="Cuándo" :error-messages="extraErrors.date" /></v-col>
          </v-row>
          <v-autocomplete v-model="extraForm.category_id" :items="extraForm.type === 'ingreso' ? catalogs.incomeCategories : catalogs.expenseCategories" item-title="name" item-value="id" label="Categoría" clearable />
          <v-select v-model="extraForm.method" :items="extraForm.type === 'ingreso' ? accountItems : [...accountItems, ...cardItems]" :label="extraForm.type === 'ingreso' ? 'Cuenta donde te llega' : 'Con qué lo vas a pagar (opcional)'" clearable />
          <v-text-field v-model="extraForm.notes" label="Nota (opcional)" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn v-if="extraForm.id" color="error" variant="text" @click="removeExtra(extraForm)">Eliminar</v-btn>
          <v-spacer /><v-btn variant="text" @click="extraDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveExtra">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Cambiar un monto: súper, día a día o un ingreso -->
    <v-dialog v-model="amountDialog" max-width="440">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ amtForm.title }}</v-card-title>
        <v-card-text class="px-6">
          <p class="text-body-2 text-medium-emphasis mb-3">{{ amtForm.help }}</p>
          <v-text-field v-model.number="amtForm.amount" type="number" prefix="$" :label="amtForm.label" autofocus :error-messages="amtErrors.amount" @keyup.enter="saveAmountDialog" />
          <v-radio-group v-if="amtForm.general" v-model="amtForm.scope" hide-details density="compact">
            <v-radio value="period" :label="'Solo esta quincena (' + rangeLabel(p) + ')'" />
            <v-radio value="all" label="Todas las quincenas" />
          </v-radio-group>
          <div v-if="amtForm.auto !== null" class="text-caption text-medium-emphasis mt-2">El cálculo automático da {{ money(amtForm.auto) }}.</div>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn v-if="amtForm.adjusted" variant="text" color="info" prepend-icon="mdi-undo" @click="resetAmountDialog">Usar el automático</v-btn>
          <v-spacer /><v-btn variant="text" @click="amountDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveAmountDialog">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import ChartView from '@/components/ChartView.vue';
import GuideSteps from '@/components/GuideSteps.vue';
import SharePlanDialog from '@/components/SharePlanDialog.vue';
import { useRouter } from 'vue-router';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { date, daysUntil, money, parseDate, shortDate, today } from '@/utils/format';
import { INCOME_FREQUENCIES } from '@/utils/tax';

const catalogs = useCatalogStore();
const ui = useUiStore();

const plan = ref(null);
const loading = ref(false);
const sel = ref(0);
const sources = ref([]);
const saving = ref(false);

const p = computed(() => plan.value?.periods[sel.value]);

async function load() {
  loading.value = true;
  try {
    const [a, b] = await Promise.all([api.get('/fortnight'), api.get('/income-sources')]);
    plan.value = a.data;
    sources.value = b.data;
    if (sel.value >= plan.value.periods.length) sel.value = 0;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

// ---- Presentación ----
const fmtDay = (s, opts) => parseDate(s).toLocaleDateString('es-MX', opts);
function rangeLabel(per, long = false) {
  const a = parseDate(per.from);
  const b = parseDate(per.to);
  if (a.getMonth() === b.getMonth()) return `${a.getDate()}–${b.getDate()} ${fmtDay(per.to, { month: long ? 'long' : 'short' })}`;
  return `${fmtDay(per.from, { day: 'numeric', month: 'short' })} – ${fmtDay(per.to, { day: 'numeric', month: 'short' })}`;
}
function statusInfo(per) {
  if (per.status === 'deficit') return { color: 'error', icon: 'mdi-alert-octagon', label: 'No alcanza' };
  if (per.status === 'justa') return { color: 'warning', icon: 'mdi-scale-unbalanced', label: 'Justa' };
  if (per.heavy) return { color: 'warning', icon: 'mdi-weight', label: 'Pesada' };
  return { color: 'success', icon: 'mdi-check-circle', label: 'Bien' };
}
const shareDialog = ref(false);

// ---- Guía de pasos ----
const router = useRouter();
const current = computed(() => plan.value?.periods.find((x) => x.current) || null);
const guide = computed(() => {
  const pl = plan.value;
  if (!pl) return [];
  const active = sources.value.filter((x) => x.is_active).length;
  const hasPayments = pl.periods.some((x) => x.items.length || x.skipped?.length);
  const received = !!current.value?.income.received_items.length;
  const deficit = pl.periods.findIndex((x) => x.status === 'deficit');
  return [
    { title: 'Tus ingresos', text: 'Cuánto te depositan y cada cuándo. Con eso se arman tus quincenas.',
      done: pl.has_income, status: active ? `${active} ingreso${active === 1 ? '' : 's'} fijo${active === 1 ? '' : 's'}` : '',
      action: () => editSource(), actionLabel: 'Agregar mi sueldo' },
    { title: 'Lo que pagas', text: 'Pagos fijos (renta, luz, internet), tarjetas y préstamos: caen solos en la quincena que les toca.',
      done: hasPayments, status: hasPayments ? 'Ya aparecen en tu plan' : '',
      action: () => router.push('/pagos-fijos'), actionLabel: 'Agregar pagos fijos' },
    { title: 'Durante la quincena', text: 'Toca "Pagar" cuando pagues algo y "Ya me pagaron" cuando te llegue tu sueldo. Así el número es real.',
      done: received, status: received ? 'Ya registraste un ingreso' : '',
      action: () => { sel.value = current.value?.index ?? 0; document.getElementById('plan-pagos')?.scrollIntoView({ behavior: 'smooth' }); }, actionLabel: 'Ver mis pagos' },
    { title: 'Revisa las que vienen', text: 'Si una quincena sale en rojo, pasa un pago a otra o ajusta el súper antes de que llegue.',
      done: pl.has_income && deficit === -1, status: deficit === -1 ? (pl.has_income ? 'Todas tus quincenas alcanzan' : '') : 'Hay una quincena que no alcanza',
      action: deficit >= 0 ? () => { sel.value = pl.periods[deficit].index; } : null, actionLabel: 'Ver la que no alcanza' },
  ];
});
const guidePref = ref(localStorage.getItem('plan-guide'));
const showGuide = computed(() => (plan.value && !plan.value.has_income) || (guidePref.value === null ? guide.value.slice(0, 3).some((g) => !g.done) : guidePref.value === '1'));
function setGuide(v) {
  guidePref.value = v ? '1' : '0';
  localStorage.setItem('plan-guide', guidePref.value);
}

// "Cómo se calcula": se recuerda abierto o cerrado.
const showFlow = ref(localStorage.getItem('plan-flow') === '1');
function toggleFlow() {
  showFlow.value = !showFlow.value;
  localStorage.setItem('plan-flow', showFlow.value ? '1' : '0');
}
/** Frase corta que explica el número grande. */
function verdict(per) {
  const days = Math.max(1, daysUntil(per.to) + 1);
  if (per.free_after_usual < 0) return `No alcanza: te faltan ${money(-per.free_after_usual)}. Pasa algún pago a la siguiente quincena o quita algo.`;
  if (per.current) return `Es lo que puedes gastar libremente hasta el ${shortDate(per.to)} (unos ${money(per.free_after_usual / days)} al día), ya con tus pagos, súper y gasto diario cubiertos.`;
  return `Lo que te quedaría libre del ${shortDate(per.from)} al ${shortDate(per.to)}, ya con tus pagos, súper y gasto diario cubiertos.`;
}
/** Barra de a dónde se va tu dinero en la quincena. */
const bar = computed(() => {
  const per = p.value;
  if (!per) return { total: 0, parts: [] };
  const parts = [
    { key: 'spent', label: 'Ya gastado', amount: per.current ? per.spent || 0 : 0, color: '#94A3B8' },
    { key: 'pagos', label: 'Pagos', amount: per.committed, color: '#1E4FD8' },
    { key: 'super', label: 'Súper', amount: per.super.pending, color: '#FB8C00' },
    { key: 'apartar', label: 'Apartar', amount: (per.goals.pending || 0) + (per.events.pending || 0), color: '#8E24AA' },
    { key: 'usual', label: 'Día a día', amount: per.usual.left || 0, color: '#00897B' },
    { key: 'free', label: 'Te queda', amount: Math.max(0, per.free_after_usual), color: '#43A047' },
  ].filter((x) => x.amount > 0);
  const total = parts.reduce((a, x) => a + x.amount, 0);
  return { total, parts: parts.map((x) => ({ ...x, pct: total ? (x.amount / total) * 100 : 0 })) };
});
/** Encabezados de la lista de pagos: atrasados, esta semana, más adelante. */
function bucketOf(it) {
  if (it.overdue) return { key: 'late', title: 'Atrasados', cls: 'text-error' };
  const d = daysUntil(it.date);
  if (p.value.current && d <= 7) return { key: 'week', title: d <= 0 ? 'Hoy' : 'Esta semana', cls: 'text-warning' };
  return { key: 'later', title: p.value.current ? 'Más adelante' : 'En esta quincena', cls: 'text-medium-emphasis' };
}
function groupOf(it, i) {
  const b = bucketOf(it);
  if (i > 0 && bucketOf(p.value.items[i - 1]).key === b.key) return null;
  // En quincenas futuras sin atrasados no hace falta encabezado.
  if (!p.value.current && b.key === 'later') return null;
  return b;
}
const superSource = (per) => ({ lista: 'tu lista', promedio: 'tu promedio', sin_datos: 'sin datos' }[per.super.source]);
const expectedTotal = (per) => per.income.expected.reduce((s, e) => s + e.amount, 0);
const freqLabel = (f) => INCOME_FREQUENCIES.find((x) => x.value === f)?.title || f;
function dailyLeft(per) {
  const days = Math.max(1, daysUntil(per.to) + 1);
  return Math.max(0, per.usual.total - per.usual.spent) / days;
}
// En quincenas futuras solo se puede confirmar el primer pago pendiente de cada ingreso.
function isFirstExpected(e) {
  if (e.event_id || e.extra_id) return true;
  const src = sources.value.find((s) => s.id === e.source_id);
  return src && src.next_date === e.date;
}

const chart = computed(() => {
  const ps = plan.value?.periods || [];
  return {
    labels: ps.map((x) => (x.current ? 'Esta' : rangeLabel(x))),
    datasets: [
      { label: 'Ingresos', data: ps.map((x) => x.income.total), backgroundColor: '#16A34A' },
      { label: 'Pagos', data: ps.map((x) => x.committed), backgroundColor: ps.map((x) => (x.heavy ? '#D97706' : '#DC2626')) },
      { label: 'Súper, metas y eventos', data: ps.map((x) => x.super.pending + x.goals.pending + x.events.pending), backgroundColor: '#F59E0B' },
      { label: 'Te sobraría', data: ps.map((x) => x.free_after_usual), backgroundColor: '#1E4FD8' },
    ],
  };
});

// ---- Ingresos fijos ----
const sourcesDialog = ref(false);
const sourceDialog = ref(false);
const sourceForm = ref({});
const sourceErrors = ref({});

function editSource(s = null) {
  sourceErrors.value = {};
  sourceForm.value = s
    ? { ...s }
    : { name: 'Sueldo', amount: null, frequency: 'quincenal', next_date: nextPayday(), account_id: catalogs.activeAccounts.find((a) => a.type === 'debito')?.id ?? null,
        category_id: catalogs.incomeCategories.find((c) => c.name === 'Salario')?.id ?? null, is_active: true };
  sourceDialog.value = true;
}
function nextPayday() {
  const d = parseDate(today());
  const last = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate();
  const day = d.getDate() <= 15 ? 15 : Math.min(30, last);
  const t = new Date(d.getFullYear(), d.getMonth(), day);
  return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-${String(t.getDate()).padStart(2, '0')}`;
}
async function saveSource() {
  saving.value = true;
  sourceErrors.value = {};
  try {
    const f = sourceForm.value;
    if (f.id) await api.put(`/income-sources/${f.id}`, f);
    else await api.post('/income-sources', f);
    toast('Ingreso guardado');
    sourceDialog.value = false;
    await load();
  } catch (e) {
    sourceErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeSource(s) {
  if (!(await ui.ask(`¿Eliminar "${s.name}"?`, 'Los ingresos que ya registraste se conservan.'))) return;
  try {
    await api.delete(`/income-sources/${s.id}`);
    toast('Ingreso eliminado');
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Apartar para un evento desde el plan ----
const savingEvent = ref(null);
async function quickSave(g) {
  savingEvent.value = g.id;
  try {
    await api.post(`/events/${g.id}/savings`, { amount: g.pending });
    toast(`Apartaste ${money(g.pending)} para ${g.name}`);
    ui.changed();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    savingEvent.value = null;
  }
}

// ---- Ya me pagaron ----
const receivedDialog = ref(false);
const recForm = ref({});
const recErrors = ref({});
function openReceived(e) {
  const src = sources.value.find((s) => s.id === e.source_id);
  recErrors.value = {};
  recForm.value = { id: e.source_id, event_id: e.event_id || null, extra_id: e.extra_id || null, name: e.name, amount: e.amount, saved: e.amount,
    date: e.date > today() ? today() : e.date, account_id: e.extra?.account_id ?? src?.account_id ?? catalogs.activeAccounts[0]?.id, update_amount: false };
  receivedDialog.value = true;
}
async function confirmReceived() {
  saving.value = true;
  recErrors.value = {};
  try {
    const f = recForm.value;
    if (f.extra_id) await api.post(`/fortnight-items/${f.extra_id}/complete`, { amount: f.amount, date: f.date, account_id: f.account_id });
    else if (f.event_id) await api.post(`/events/${f.event_id}/complete`, { amount: f.amount, date: f.date, account_id: f.account_id, update_amount: f.update_amount });
    else await api.post(`/income-sources/${f.id}/received`, f);
    toast('Ingreso registrado');
    receivedDialog.value = false;
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    recErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function skipReceived() {
  if (!(await ui.ask('¿Omitir este pago?', 'No se registra ningún ingreso; solo se pasa al siguiente.', 'warning'))) return;
  try {
    await api.post(`/income-sources/${recForm.value.id}/skip`);
    receivedDialog.value = false;
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Editar el plan ----
const showSkipped = ref(false);
const busy = ref(null);
const nextPeriod = computed(() => plan.value?.periods[sel.value + 1] || null);
const accountItems = computed(() => catalogs.activeAccounts.map((a) => ({ title: a.name, value: 'a' + a.id })));
const cardItems = computed(() => catalogs.activeCards.map((c) => ({ title: 'Tarjeta ' + c.name, value: 'c' + c.id })));
const splitMethod = (m) => ({ account_id: m?.startsWith('a') ? Number(m.slice(1)) : null, credit_card_id: m?.startsWith('c') ? Number(m.slice(1)) : null });
const joinMethod = (r) => (r?.account_id ? 'a' + r.account_id : r?.credit_card_id ? 'c' + r.credit_card_id : null);
const defaultAccount = () => accountItems.value.find((a) => catalogs.activeAccounts.find((x) => 'a' + x.id === a.value)?.type === 'debito')?.value ?? accountItems.value[0]?.value ?? null;
const PLACES = { fijo: 'Pagos fijos', tarjeta: 'Tarjetas', prestamo: 'Préstamos', evento: 'Eventos del año', vehiculo: 'Mi auto', casa: 'Mi casa', salud: 'Mi salud' };
const placeLabel = (it) => PLACES[it.kind] || 'su pantalla';
const canPay = (it) => it.payable && ['fijo', 'tarjeta', 'prestamo', 'extra'].includes(it.kind);

/** Aplica un cambio al plan y lo vuelve a pintar con la respuesta. */
async function adjust(body) {
  const { data } = await api.post('/fortnight/adjustments', body);
  plan.value = data;
}
async function resetAdj(key, date, close = false) {
  try {
    const { data } = await api.post('/fortnight/adjustments/reset', { key, date });
    plan.value = data;
    toast('Listo, volvió a como estaba');
    if (close) itemDialog.value = false;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// Detalle de un pago
const itemDialog = ref(false);
const cur = ref(null);
const curAmount = ref(null);
function openItem(it) {
  cur.value = it;
  curAmount.value = it.amount;
  itemDialog.value = true;
}
async function saveAmount() {
  if (curAmount.value === null || curAmount.value === '' || curAmount.value < 0) return;
  busy.value = 'amount';
  try {
    await adjust({ key: cur.value.key, date: cur.value.orig_date, action: 'amount', amount: curAmount.value });
    toast('Monto cambiado solo para esta vez');
    itemDialog.value = false;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    busy.value = null;
  }
}
/** Misma posición dentro de la siguiente quincena (ej. del día 20 al 5 → del 5 al 20 queda en su lugar), sin salirse de ella. */
function copyDate(it) {
  const np = nextPeriod.value;
  const offset = Math.round((parseDate(it.date) - parseDate(p.value.from)) / 86400000);
  const d = parseDate(np.from);
  d.setDate(d.getDate() + Math.max(0, offset));
  const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  return iso > np.to ? np.to : iso;
}
/** Crea una copia como gasto puntual en la siguiente quincena; el original no se toca. */
async function copyNext() {
  busy.value = 'copy';
  try {
    const it = cur.value;
    const when = copyDate(it);
    await api.post('/fortnight-items', {
      type: 'gasto', name: it.name, amount: it.amount, date: when,
      category_id: it.extra?.category_id ?? null, account_id: it.extra?.account_id ?? null, credit_card_id: it.extra?.credit_card_id ?? null,
      notes: `Copia de la quincena del ${shortDate(p.value.from)}`,
    });
    await load();
    toast(`Listo: también aparece en la quincena del ${shortDate(nextPeriod.value?.from || when)}`);
    itemDialog.value = false;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    busy.value = null;
  }
}
async function moveNext() {
  busy.value = 'move';
  try {
    const it = cur.value;
    if (it.kind === 'extra') {
      await api.put(`/fortnight-items/${it.ref_id}`, { ...it.extra, type: 'gasto', date: nextPeriod.value.from });
      await load();
    } else {
      const changed = it.original_amount !== undefined ? { amount: it.amount } : {};
      await adjust({ key: it.key, date: it.orig_date, action: 'move', move_to: nextPeriod.value.from, ...changed });
    }
    toast(`Lo pasaste a la quincena del ${shortDate(nextPeriod.value.from)}`);
    itemDialog.value = false;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    busy.value = null;
  }
}
async function skipItem() {
  busy.value = 'skip';
  try {
    await adjust({ key: cur.value.key, date: cur.value.orig_date, action: 'skip' });
    toast('Ya no se contempla en esta quincena');
    itemDialog.value = false;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    busy.value = null;
  }
}

// Ya lo pagué
const payDialog = ref(false);
const payForm = ref({});
const payErrors = ref({});
const payMethods = computed(() => (['tarjeta', 'prestamo'].includes(payForm.value.kind) ? accountItems.value : [...accountItems.value, ...cardItems.value]));
function openPay(it) {
  payErrors.value = {};
  const preset = it.kind === 'extra' ? joinMethod(it.extra) : null;
  payForm.value = { kind: it.kind, ref_id: it.ref_id, name: it.name, amount: it.amount, date: it.date > today() ? today() : it.date,
    method: preset && !(it.kind !== 'extra' && preset.startsWith('c')) ? preset : defaultAccount() };
  payDialog.value = true;
}
async function confirmPay() {
  saving.value = true;
  payErrors.value = {};
  const f = payForm.value;
  const m = splitMethod(f.method);
  try {
    if (!f.amount || f.amount <= 0) throw { response: { data: { message: 'Escribe cuánto pagaste.', errors: { amount: ['Escribe cuánto pagaste.'] } } } };
    if (f.kind === 'fijo') {
      if (!f.method) throw { response: { data: { message: 'Elige con qué pagaste.', errors: { account_id: ['Elige con qué pagaste.'] } } } };
      await api.post(`/recurring-payments/${f.ref_id}/pay`, { amount: f.amount, date: f.date, ...m });
    } else if (f.kind === 'prestamo') {
      await api.post(`/loan-payments/${f.ref_id}/pay`, { amount: f.amount, date: f.date, account_id: m.account_id });
    } else if (f.kind === 'tarjeta') {
      if (!m.account_id) throw { response: { data: { message: 'Elige la cuenta de donde pagaste.', errors: { account_id: ['Elige la cuenta de donde pagaste.'] } } } };
      await api.post('/transactions', { type: 'pago_tarjeta', amount: f.amount, date: f.date, account_id: m.account_id, credit_card_id: f.ref_id, description: f.name });
    } else {
      await api.post(`/fortnight-items/${f.ref_id}/complete`, { amount: f.amount, date: f.date, ...m });
    }
    toast('Pago registrado');
    payDialog.value = false;
    itemDialog.value = false;
    await catalogs.refresh();
    ui.changed();
  } catch (e) {
    payErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

// Gasto o ingreso puntual
const extraDialog = ref(false);
const extraForm = ref({});
const extraErrors = ref({});
function periodDefaultDate() {
  const per = p.value;
  if (!per) return today();
  return per.current ? today() : per.from;
}
function openExtra(type, rec = null) {
  extraErrors.value = {};
  extraForm.value = rec
    ? { ...rec, type, method: joinMethod(rec) }
    : { type, name: '', amount: null, date: periodDefaultDate(), category_id: null, notes: '', method: type === 'ingreso' ? defaultAccount() : null };
  itemDialog.value = false;
  extraDialog.value = true;
}
async function saveExtra() {
  saving.value = true;
  extraErrors.value = {};
  try {
    const f = extraForm.value;
    const body = { type: f.type, name: f.name, amount: f.amount, date: f.date, category_id: f.category_id, notes: f.notes, ...splitMethod(f.method) };
    if (f.id) await api.put(`/fortnight-items/${f.id}`, body);
    else await api.post('/fortnight-items', body);
    toast(f.type === 'ingreso' ? 'Ingreso agregado al plan' : 'Gasto agregado al plan');
    extraDialog.value = false;
    await load();
  } catch (e) {
    extraErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeExtra(rec) {
  if (!(await ui.ask(`¿Quitar "${rec.name}" del plan?`, 'Si ya lo registraste como pagado, el movimiento se conserva.'))) return;
  try {
    await api.delete(`/fortnight-items/${rec.id}`);
    toast('Quitado del plan');
    extraDialog.value = false;
    itemDialog.value = false;
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// Montos: súper, día a día e ingresos
const amountDialog = ref(false);
const amtForm = ref({});
const amtErrors = ref({});
function openGeneral(which) {
  const per = p.value;
  const isSuper = which === 'super';
  const block = isSuper ? per.super : per.usual;
  amtErrors.value = {};
  amtForm.value = {
    key: which, general: true, adjusted: block.adjusted, adjustedAll: block.adjusted_all,
    scope: block.adjusted_all ? 'all' : 'period',
    title: isSuper ? 'Súper de la quincena' : 'Gasto del día a día',
    label: isSuper ? 'Cuánto gastas en el súper' : 'Cuánto gastas en el día a día',
    help: isSuper ? 'Lo que sueles gastar en el súper en una quincena.' : 'Comida fuera, gasolina, antojos, transporte… todo lo que no es un pago fijo.',
    amount: block.adjusted ? (isSuper ? block.expected : block.total) : Math.round(isSuper ? block.expected : block.total),
    auto: block.auto ?? null,
  };
  amountDialog.value = true;
}
function editIncome(e) {
  if (e.extra_id) return openExtra('ingreso', e.extra);
  amtErrors.value = {};
  amtForm.value = { key: e.key, date: e.date, general: false, adjusted: e.adjusted, title: `${e.name} del ${shortDate(e.date)}`,
    label: 'Cuánto te va a llegar esta vez', help: 'Solo cambia este pago (por ejemplo, si te descuentan algo o te llega con bono). Los siguientes siguen igual.',
    amount: e.amount, auto: e.adjusted ? e.original_amount : null };
  amountDialog.value = true;
}
async function saveAmountDialog() {
  const f = amtForm.value;
  if (f.amount === null || f.amount === '' || f.amount < 0) {
    amtErrors.value = { amount: 'Escribe el monto.' };
    return;
  }
  saving.value = true;
  amtErrors.value = {};
  try {
    const date = f.general ? (f.scope === 'all' ? null : p.value.from) : f.date;
    if (f.general && f.scope === 'all' && f.adjusted && !f.adjustedAll) {
      await api.post('/fortnight/adjustments/reset', { key: f.key, date: p.value.from }); // que mande el de todas
    }
    await adjust({ key: f.key, date, action: 'amount', amount: f.amount });
    toast('Monto actualizado');
    amountDialog.value = false;
  } catch (e) {
    amtErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function resetAmountDialog() {
  const f = amtForm.value;
  const date = f.general ? (f.adjustedAll ? null : p.value.from) : f.date;
  await resetAdj(f.key, date);
  amountDialog.value = false;
}

watch(() => ui.version, load);
onMounted(async () => {
  await catalogs.load();
  await load();
});
</script>

<style scoped>
.period-chip { min-width: 128px; cursor: pointer; }
.money-bar { display: flex; height: 14px; border-radius: 7px; overflow: hidden; background: rgba(var(--v-theme-on-surface), 0.08); }
.money-bar > div { height: 100%; }
.dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; margin-right: 5px; }
.flow-row { display: flex; justify-content: space-between; align-items: center; padding: 4px 0; font-size: 0.9rem; }
</style>
