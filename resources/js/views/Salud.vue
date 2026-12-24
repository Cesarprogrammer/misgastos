<template>
  <div>
    <div class="page-header">
      <h1>Mi salud</h1>
      <div class="d-flex align-center" style="gap: 8px">
        <v-select v-model="year" :items="years" label="Año" hide-details density="compact" style="max-width: 110px" />
        <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="editExpense()">Registrar gasto</v-btn>
      </div>
    </div>

    <div v-if="loading && !d" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <template v-if="d">
      <p class="text-body-2 text-medium-emphasis mb-4">
        Lo que te cuesta cuidarte a ti y a tu familia: consultas, dentista, estudios, medicinas, lentes y tu seguro.
        Lo deducible se marca solo para tu <router-link to="/deducibles">declaración anual</router-link>.
      </p>

      <v-row>
        <v-col v-for="k in kpis" :key="k.label" cols="6" lg="3">
          <v-card class="pa-4 h-100">
            <div class="stat-label mb-1">{{ k.label }}</div>
            <div class="text-h6 money">{{ money(k.value) }}</div>
            <div class="text-caption text-medium-emphasis">{{ k.hint }}</div>
          </v-card>
        </v-col>
      </v-row>

      <v-alert v-for="(t, i) in s.tips" :key="i" :type="t.type" :icon="t.icon" variant="tonal" density="compact" class="mt-3">{{ t.text }}</v-alert>

      <v-row class="mt-1">
        <v-col cols="12" lg="8">
          <v-card>
            <v-tabs v-model="tab" color="primary" show-arrows>
              <v-tab value="gastos" prepend-icon="mdi-receipt-text-outline">Gastos</v-tab>
              <v-tab value="chequeos" prepend-icon="mdi-calendar-heart">
                Chequeos
                <v-badge v-if="dueCheckups" :content="dueCheckups" color="warning" inline />
              </v-tab>
              <v-tab value="seguro" prepend-icon="mdi-shield-plus">Seguro</v-tab>
              <v-tab value="personas" prepend-icon="mdi-account-multiple">Personas</v-tab>
            </v-tabs>
            <v-divider />

            <!-- Gastos -->
            <div v-if="tab === 'gastos'">
              <div v-if="d.people.length" class="d-flex flex-wrap px-4 pt-3" style="gap: 6px">
                <v-chip :variant="personFilter === null ? 'flat' : 'outlined'" color="primary" size="small" @click="personFilter = null">Todos</v-chip>
                <v-chip v-for="p in d.people" :key="p.id" :variant="personFilter === p.id ? 'flat' : 'outlined'" :color="p.color || 'primary'" size="small"
                  @click="personFilter = p.id">{{ p.name }}</v-chip>
              </div>
              <v-list class="py-0" lines="two">
                <template v-for="(e, i) in filteredExpenses" :key="e.id">
                  <v-divider v-if="i" />
                  <v-list-item @click="editExpense(e)">
                    <template #prepend><v-avatar color="pink" variant="tonal" size="38"><v-icon :icon="kindOf(e.kind).icon" size="20" /></v-avatar></template>
                    <v-list-item-title class="text-body-2 font-weight-medium d-flex align-center flex-wrap" style="gap: 6px">
                      {{ e.concept }}
                      <v-chip v-if="e.person" size="x-small" :color="e.person.color || 'primary'" variant="tonal" label>{{ e.person.name }}</v-chip>
                    </v-list-item-title>
                    <v-list-item-subtitle>
                      {{ date(e.date) }} · {{ kindOf(e.kind).title }}<span v-if="e.provider"> · {{ e.provider }}</span>
                    </v-list-item-subtitle>
                    <template #append>
                      <div class="d-flex flex-column align-end">
                        <span class="money font-weight-medium">{{ money(e.amount) }}</span>
                        <span v-if="e.reimbursed" class="text-caption text-success">− {{ money(e.reimbursed) }} reembolso</span>
                        <div class="d-flex" style="gap: 4px">
                          <v-chip v-if="kindOf(e.kind).deductible && e.has_invoice" size="x-small" color="success" variant="tonal" label>Deducible</v-chip>
                          <v-chip v-else-if="kindOf(e.kind).deductible" size="x-small" color="warning" variant="tonal" label>Sin factura</v-chip>
                          <v-chip v-if="!e.transaction_id" size="x-small" variant="outlined" label>No está en Movimientos</v-chip>
                        </div>
                      </div>
                    </template>
                  </v-list-item>
                </template>
              </v-list>
              <div v-if="!filteredExpenses.length" class="pa-8 text-center text-medium-emphasis">
                <v-icon icon="mdi-heart-pulse" size="44" class="mb-2" /><br>
                Sin gastos de salud en {{ year }}.
              </div>
              <div v-if="s.other_salud" class="px-5 pb-4 text-caption text-medium-emphasis">
                Además tienes {{ money(s.other_salud) }} en la categoría Salud registrados directo en Movimientos (no se ven aquí por persona ni tipo).
              </div>
            </div>

            <!-- Chequeos -->
            <div v-if="tab === 'chequeos'" class="pa-4">
              <p class="text-body-2 text-medium-emphasis mb-3">
                Lo que se repite (dentista cada 6 meses, lentes cada año…). Te avisa cuándo toca, aparece en tu Plan de la quincena con lo que costó la última vez,
                y al registrar el gasto se programa el siguiente.
              </p>
              <v-row dense>
                <v-col v-for="c in d.checkups" :key="c.id" cols="12" md="6">
                  <v-card variant="outlined" class="pa-3 h-100" :class="{ 'opacity-50': !c.is_active }">
                    <div class="d-flex align-center">
                      <v-avatar :color="CHECK_STATUS[c.status].color" variant="tonal" size="36" class="mr-3"><v-icon :icon="c.icon" size="18" /></v-avatar>
                      <div class="flex-grow-1">
                        <div class="font-weight-medium text-body-2">{{ c.name }}<span v-if="c.person_name" class="text-medium-emphasis"> · {{ c.person_name }}</span></div>
                        <div class="text-caption text-medium-emphasis">Cada {{ every(c.interval_months) }}<span v-if="c.last_cost"> · ~{{ money(c.last_cost) }}</span></div>
                      </div>
                      <v-menu>
                        <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" size="small" /></template>
                        <v-list density="compact">
                          <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="editCheckup(c)" />
                          <v-list-item prepend-icon="mdi-delete" title="Eliminar" base-color="error" @click="removeCheckup(c)" />
                        </v-list>
                      </v-menu>
                    </div>
                    <div class="d-flex align-center mt-2">
                      <v-chip :color="CHECK_STATUS[c.status].color" size="x-small" label variant="flat">{{ CHECK_STATUS[c.status].label }}</v-chip>
                      <span class="text-caption ml-2">
                        <template v-if="c.next_date">Próximo: {{ date(c.next_date) }}</template>
                        <template v-else>Registra la última vez para calcular el siguiente</template>
                      </span>
                      <v-spacer />
                      <v-btn size="small" variant="tonal" color="primary" @click="registerCheckup(c)">Registrar</v-btn>
                    </div>
                  </v-card>
                </v-col>
              </v-row>
              <div class="d-flex flex-wrap align-center mt-3" style="gap: 6px">
                <span class="text-caption text-medium-emphasis">Agregar:</span>
                <v-chip v-for="sug in CHECK_SUGGESTIONS" :key="sug.name" size="small" variant="outlined" prepend-icon="mdi-plus" @click="editCheckup(null, sug)">{{ sug.name }}</v-chip>
                <v-chip size="small" variant="outlined" prepend-icon="mdi-plus" @click="editCheckup()">Otro</v-chip>
              </div>
            </div>

            <!-- Seguro -->
            <div v-if="tab === 'seguro'" class="pa-4">
              <v-card v-for="p in d.policies" :key="p.id" variant="outlined" class="pa-4 mb-3" :class="{ 'opacity-50': !p.is_active }">
                <div class="d-flex align-center">
                  <v-avatar color="pink" variant="tonal" class="mr-3"><v-icon icon="mdi-shield-plus" /></v-avatar>
                  <div class="flex-grow-1">
                    <div class="font-weight-medium">{{ p.insurer }} <span class="text-caption text-medium-emphasis">· {{ p.kind_label }}</span></div>
                    <div class="text-caption text-medium-emphasis">
                      {{ p.paid_by === 'empresa' ? 'Lo paga tu empresa' : `${money(p.premium)} al año · ${money(p.installment)} ${FREQ_LABEL[p.pay_frequency]}` }}
                      <span v-if="p.covers"> · Cubre: {{ p.covers }}</span>
                    </div>
                  </div>
                  <v-btn icon="mdi-pencil" variant="text" size="small" @click="editPolicy(p)" />
                </div>
                <v-row dense class="mt-2 text-body-2">
                  <v-col v-if="p.deductible !== null" cols="6" sm="3"><div class="stat-label">Deducible</div><span class="money">{{ money(p.deductible) }}</span></v-col>
                  <v-col v-if="p.coinsurance_pct !== null" cols="6" sm="3"><div class="stat-label">Coaseguro</div>{{ p.coinsurance_pct }}%<span v-if="p.coinsurance_cap !== null" class="text-caption"> (tope {{ money(p.coinsurance_cap) }})</span></v-col>
                  <v-col v-if="p.sum_insured" cols="6" sm="3"><div class="stat-label">Suma asegurada</div><span class="money">{{ moneyCompact(p.sum_insured) }}</span></v-col>
                  <v-col v-if="p.renewal_date && p.paid_by === 'yo'" cols="6" sm="3"><div class="stat-label">Próximo pago</div>{{ date(p.renewal_date) }}</v-col>
                </v-row>
                <v-alert v-if="p.max_out_of_pocket !== null" density="compact" variant="tonal" color="info" icon="mdi-hospital-building" class="mt-3 text-body-2">
                  En una hospitalización pagarías de tu bolsa hasta <strong class="money">{{ money(p.max_out_of_pocket) }}</strong> (deducible + coaseguro).
                  Tenlo en tu fondo de emergencia.
                </v-alert>
                <div v-if="p.paid_by === 'yo'" class="d-flex align-center mt-3">
                  <span class="text-caption text-medium-emphasis">Pagado este año: {{ money(p.paid_this_year) }} de {{ money(p.premium) }}</span><v-spacer />
                  <v-btn size="small" color="primary" variant="tonal" @click="payPolicy(p)">Registrar pago</v-btn>
                </div>
              </v-card>
              <div v-if="!d.policies.length" class="text-center text-medium-emphasis py-4">
                <v-icon icon="mdi-shield-outline" size="40" class="mb-2" /><br>
                Registra tu seguro de gastos médicos (o el de tu empresa) para saber cuánto pagarías en una emergencia.
              </div>
              <v-btn variant="tonal" color="primary" prepend-icon="mdi-plus" class="mt-2" @click="editPolicy()">Agregar seguro o membresía</v-btn>
            </div>

            <!-- Personas -->
            <div v-if="tab === 'personas'" class="pa-4">
              <p class="text-body-2 text-medium-emphasis mb-3">Para ver cuánto gasta cada quien. Los gastos de tu pareja, hijos y padres también son deducibles para ti.</p>
              <v-list class="py-0">
                <v-list-item v-for="p in d.people" :key="p.id" class="px-0" :class="{ 'opacity-50': !p.is_active }">
                  <template #prepend><v-avatar :color="p.color || 'primary'" variant="tonal"><span class="font-weight-bold">{{ p.name[0] }}</span></v-avatar></template>
                  <v-list-item-title>{{ p.name }}</v-list-item-title>
                  <v-list-item-subtitle>{{ relationLabel(p.relation) }} · {{ money(personTotal(p.id)) }} en {{ year }}</v-list-item-subtitle>
                  <template #append>
                    <v-btn icon="mdi-pencil" variant="text" size="small" @click="editPerson(p)" />
                    <v-btn icon="mdi-delete" variant="text" size="small" color="error" @click="removePerson(p)" />
                  </template>
                </v-list-item>
              </v-list>
              <v-btn variant="tonal" color="primary" prepend-icon="mdi-account-plus" class="mt-2" @click="editPerson()">Agregar persona</v-btn>
            </div>
          </v-card>
        </v-col>

        <v-col cols="12" lg="4">
          <v-card class="pa-5 mb-4">
            <div class="stat-label mb-3">En qué se va</div>
            <div v-for="k in s.by_kind" :key="k.kind" class="mb-3">
              <div class="d-flex text-body-2 align-center">
                <v-icon :icon="k.icon" size="16" class="mr-2" />{{ k.title }}<v-spacer /><span class="money">{{ money(k.total) }}</span>
              </div>
              <v-progress-linear :model-value="s.total ? k.total / s.total * 100 : 0" color="pink" height="6" rounded class="mt-1" />
            </div>
            <div v-if="!s.by_kind.length" class="text-medium-emphasis text-body-2">Sin datos aún.</div>
          </v-card>

          <v-card v-if="s.by_person.length > 1 || (s.by_person.length && s.by_person[0].person_id)" class="pa-5 mb-4">
            <div class="stat-label mb-3">Por persona</div>
            <div v-for="p in s.by_person" :key="p.person_id ?? 0" class="d-flex text-body-2 align-center mb-2">
              <v-icon icon="mdi-circle" :color="p.color" size="10" class="mr-2" />{{ p.name }}<v-spacer /><span class="money">{{ money(p.total) }}</span>
            </div>
          </v-card>

          <v-card class="pa-5">
            <div class="stat-label mb-3">Mes a mes</div>
            <ChartView type="bar" :data="monthChart" :height="200" :options="{ plugins: { legend: { display: false } } }" />
          </v-card>
        </v-col>
      </v-row>
    </template>

    <!-- Gasto -->
    <v-dialog v-model="expDialog" max-width="560" scrollable>
      <v-card>
        <v-card-title class="pt-4 px-6">{{ exp.id ? 'Editar gasto de salud' : 'Gasto de salud' }}</v-card-title>
        <v-card-text class="px-6">
          <v-row dense>
            <v-col cols="12" sm="6"><v-select v-model="exp.kind" :items="d?.kinds || []" label="Tipo" :error-messages="expErrors.kind">
              <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template></v-select></v-col>
            <v-col cols="12" sm="6"><v-select v-model="exp.person_id" :items="d?.people || []" item-title="name" item-value="id" label="¿Para quién?" clearable /></v-col>
            <v-col cols="12"><v-text-field v-model="exp.concept" label="Concepto" :placeholder="kindOf(exp.kind).title" :error-messages="expErrors.concept" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="exp.provider" label="Doctor, clínica o farmacia (opcional)" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="exp.amount" type="number" prefix="$" label="Monto" :error-messages="expErrors.amount" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model="exp.date" type="date" label="Fecha" :error-messages="expErrors.date" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model.number="exp.reimbursed" type="number" prefix="$" label="Te reembolsó el seguro (opcional)" :error-messages="expErrors.reimbursed" /></v-col>
            <v-col cols="12" sm="6">
              <v-select v-if="exp.kind === 'prima'" v-model="exp.policy_id" :items="d?.policies || []" item-title="insurer" item-value="id" label="Seguro" clearable />
              <v-select v-else v-model="exp.checkup_id" :items="d?.checkups || []" item-title="name" item-value="id" label="¿Es un chequeo que se repite?" clearable />
            </v-col>
          </v-row>
          <v-alert v-if="kindOf(exp.kind).deductible" density="compact" variant="tonal" color="success" icon="mdi-file-percent-outline" class="mb-2">
            Es deducible. <v-checkbox v-model="exp.has_invoice" color="success" hide-details density="compact" label="Tengo factura a mi RFC" class="d-inline-flex" />
          </v-alert>
          <v-alert v-else-if="exp.kind === 'medicinas'" density="compact" variant="tonal" color="info" class="mb-2 text-caption">
            Las medicinas de farmacia no son deducibles (solo si vienen en la factura del hospital).
          </v-alert>
          <PaymentFields v-model="pay" :default-category="exp.kind === 'prima' ? 'Seguros' : 'Salud'" :errors="expErrors" />
          <v-textarea v-model="exp.notes" label="Notas (opcional)" rows="2" class="mt-2" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn v-if="exp.id" color="error" variant="text" prepend-icon="mdi-delete" @click="removeExpense">Eliminar</v-btn>
          <v-spacer /><v-btn variant="text" @click="expDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveExpense">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Chequeo -->
    <v-dialog v-model="chkDialog" max-width="460">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ chk.id ? 'Editar chequeo' : 'Chequeo que se repite' }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="chk.name" label="Nombre" :error-messages="chkErrors.name" />
          <v-row dense>
            <v-col cols="6"><v-select v-model="chk.kind" :items="d?.kinds || []" label="Tipo" /></v-col>
            <v-col cols="6"><v-select v-model="chk.person_id" :items="d?.people || []" item-title="name" item-value="id" label="¿Para quién?" clearable /></v-col>
            <v-col cols="6"><v-select v-model="chk.interval_months" :items="INTERVALS" label="Cada cuándo" /></v-col>
            <v-col cols="6"><v-text-field v-model.number="chk.estimated_cost" type="number" prefix="$" label="Cuánto cuesta" /></v-col>
          </v-row>
          <v-text-field v-model="chk.base_date" type="date" label="La última vez (si no la registraste como gasto)" />
          <v-switch v-if="chk.id" v-model="chk.is_active" label="Activo" color="primary" hide-details />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="chkDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="saveCheckup">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Seguro -->
    <v-dialog v-model="polDialog" max-width="560" scrollable>
      <v-card>
        <v-card-title class="pt-4 px-6">{{ pol.id ? 'Editar seguro' : 'Seguro o membresía médica' }}</v-card-title>
        <v-card-text class="px-6">
          <v-row dense>
            <v-col cols="12" sm="6"><v-select v-model="pol.kind" :items="d?.policy_kinds || []" label="Tipo" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="pol.insurer" label="Aseguradora o clínica" placeholder="Ej. GNP, AXA, Metlife" :error-messages="polErrors.insurer" /></v-col>
            <v-col cols="12"><v-btn-toggle v-model="pol.paid_by" mandatory divided density="compact" color="primary" variant="outlined">
              <v-btn value="yo">Lo pago yo</v-btn><v-btn value="empresa">Me lo da mi empresa</v-btn></v-btn-toggle></v-col>
            <template v-if="pol.paid_by === 'yo'">
              <v-col cols="6" sm="4"><v-text-field v-model.number="pol.premium" type="number" prefix="$" label="Prima anual" :error-messages="polErrors.premium" /></v-col>
              <v-col cols="6" sm="4"><v-select v-model="pol.pay_frequency" :items="FREQ_ITEMS" label="Lo pagas" /></v-col>
              <v-col cols="12" sm="4"><v-text-field v-model="pol.renewal_date" type="date" label="Próximo pago" /></v-col>
            </template>
            <v-col cols="6" sm="4"><v-text-field v-model.number="pol.deductible" type="number" prefix="$" label="Deducible" hint="Lo primero que pagas tú" persistent-hint /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model.number="pol.coinsurance_pct" type="number" suffix="%" label="Coaseguro" /></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model.number="pol.coinsurance_cap" type="number" prefix="$" label="Tope de coaseguro" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model.number="pol.sum_insured" type="number" prefix="$" label="Suma asegurada (opcional)" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="pol.policy_number" label="Número de póliza (opcional)" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="pol.covers" label="A quiénes cubre" placeholder="Ej. Yo, Ana y Sofía" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="pol.phone" label="Teléfono de siniestros (opcional)" /></v-col>
          </v-row>
          <v-switch v-if="pol.id" v-model="pol.is_active" label="Vigente" color="primary" hide-details />
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-btn v-if="pol.id" color="error" variant="text" prepend-icon="mdi-delete" @click="removePolicy">Eliminar</v-btn>
          <v-spacer /><v-btn variant="text" @click="polDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="savePolicy">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Persona -->
    <v-dialog v-model="perDialog" max-width="420">
      <v-card>
        <v-card-title class="pt-4 px-6">{{ per.id ? 'Editar persona' : 'Agregar persona' }}</v-card-title>
        <v-card-text class="px-6">
          <v-text-field v-model="per.name" label="Nombre" :error-messages="perErrors.name" autofocus />
          <v-select v-model="per.relation" :items="d?.relations || []" label="Parentesco" />
          <ColorIconPicker v-model:color="per.color" :with-icon="false" />
        </v-card-text>
        <v-card-actions class="px-6 pb-4"><v-spacer />
          <v-btn variant="text" @click="perDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="savePerson">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import ChartView from '@/components/ChartView.vue';
import ColorIconPicker from '@/components/ColorIconPicker.vue';
import PaymentFields from '@/components/PaymentFields.vue';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { date, money, moneyCompact, today } from '@/utils/format';
import { paymentFromRecord, paymentPayload } from '@/utils/vehicle';

const catalogs = useCatalogStore();
const ui = useUiStore();

const now = new Date();
const year = ref(now.getFullYear());
const years = [now.getFullYear(), now.getFullYear() - 1, now.getFullYear() - 2];
const d = ref(null);
const s = computed(() => d.value?.summary);
const loading = ref(false);
const saving = ref(false);
const tab = ref('gastos');
const personFilter = ref(null);

const CHECK_STATUS = {
  vencido: { color: 'error', label: 'Ya toca' },
  proximo: { color: 'warning', label: 'Pronto' },
  ok: { color: 'success', label: 'Al día' },
  sin_registro: { color: 'grey', label: 'Sin fecha' },
  inactivo: { color: 'grey', label: 'Inactivo' },
};
const CHECK_SUGGESTIONS = [
  { name: 'Limpieza dental', kind: 'dentista', interval_months: 6, estimated_cost: 700 },
  { name: 'Chequeo general', kind: 'consulta', interval_months: 12, estimated_cost: 1500 },
  { name: 'Examen de la vista', kind: 'lentes', interval_months: 12, estimated_cost: 500 },
  { name: 'Análisis de sangre', kind: 'estudios', interval_months: 12, estimated_cost: 900 },
  { name: 'Ginecólogo', kind: 'consulta', interval_months: 12, estimated_cost: 1000 },
  { name: 'Pediatra', kind: 'consulta', interval_months: 6, estimated_cost: 800 },
];
const INTERVALS = [1, 2, 3, 4, 6, 12, 18, 24, 36].map((m) => ({ value: m, title: every(m) }));
const FREQ_ITEMS = [{ value: 'anual', title: 'En un pago' }, { value: 'semestral', title: 'Cada 6 meses' }, { value: 'trimestral', title: 'Cada 3 meses' }, { value: 'mensual', title: 'Cada mes' }];
const FREQ_LABEL = { anual: 'al año', semestral: 'cada 6 meses', trimestral: 'cada 3 meses', mensual: 'al mes' };

function every(m) {
  if (m % 12 === 0) return m === 12 ? 'año' : `${m / 12} años`;
  return m === 1 ? 'mes' : `${m} meses`;
}
const kindOf = (k) => d.value?.kinds.find((x) => x.value === k) || { title: k, icon: 'mdi-medical-bag', deductible: null };
const relationLabel = (r) => d.value?.relations.find((x) => x.value === r)?.title || r;
const personTotal = (id) => s.value.by_person.find((p) => p.person_id === id)?.total || 0;
const filteredExpenses = computed(() => (d.value?.expenses || []).filter((e) => personFilter.value === null || e.person_id === personFilter.value));
const dueCheckups = computed(() => (d.value?.checkups || []).filter((c) => ['vencido', 'proximo'].includes(c.status)).length);

const kpis = computed(() => [
  { label: `Gastado en ${year.value}`, value: s.value.total + s.value.other_salud, hint: s.value.previous_year ? `${money(s.value.previous_year)} en ${year.value - 1}` : 'Gastos de salud del año' },
  { label: 'Promedio al mes', value: s.value.monthly_avg, hint: 'Para tu presupuesto' },
  { label: 'Seguro', value: s.value.premiums, hint: s.value.premiums ? 'Prima anual que pagas tú' : 'Sin seguro propio registrado' },
  { label: 'Deducible', value: s.value.deductible_total, hint: s.value.missing_invoice ? `${s.value.missing_invoice} sin factura` : 'Todo con factura' },
]);

const monthChart = computed(() => ({
  labels: ['E', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'],
  datasets: [{ label: 'Salud', data: s.value?.by_month || [], backgroundColor: '#D81B60' }],
}));

async function load() {
  loading.value = true;
  try {
    d.value = (await api.get('/health', { params: { year: year.value } })).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

// ---- Gastos ----
const expDialog = ref(false);
const exp = ref({});
const expErrors = ref({});
const pay = ref({ expense: true, method: null, category_id: null });

function editExpense(e = null, defaults = {}) {
  expErrors.value = {};
  exp.value = e ? { ...e } : { kind: 'consulta', concept: '', provider: '', amount: null, date: today(), reimbursed: null, has_invoice: false,
    person_id: d.value?.people.find((p) => p.relation === 'yo')?.id ?? null, checkup_id: null, policy_id: null, notes: '', ...defaults };
  pay.value = e ? paymentFromRecord(e) : { expense: true, method: null, category_id: null };
  expDialog.value = true;
}
function registerCheckup(c) {
  editExpense(null, { kind: c.kind, concept: c.name, amount: c.last_cost, person_id: c.person_id, checkup_id: c.id });
}
function payPolicy(p) {
  editExpense(null, { kind: 'prima', concept: `Pago seguro ${p.insurer}`, amount: p.installment, policy_id: p.id, has_invoice: true, person_id: null });
}
async function saveExpense() {
  saving.value = true;
  expErrors.value = {};
  try {
    const body = { ...exp.value, ...paymentPayload(pay.value) };
    if (body.id) await api.put(`/health/expenses/${body.id}`, body);
    else await api.post('/health/expenses', body);
    toast('Gasto guardado');
    expDialog.value = false;
    ui.changed();
  } catch (e) {
    expErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeExpense() {
  if (!(await ui.ask('¿Eliminar este gasto?', 'También se borra de Movimientos, si estaba registrado.'))) return;
  try {
    await api.delete(`/health/expenses/${exp.value.id}`);
    expDialog.value = false;
    ui.changed();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

// ---- Chequeos ----
const chkDialog = ref(false);
const chk = ref({});
const chkErrors = ref({});
function editCheckup(c = null, sug = null) {
  chkErrors.value = {};
  chk.value = c ? { ...c } : { name: '', kind: 'consulta', interval_months: 12, estimated_cost: null, base_date: null, person_id: null, is_active: true, ...(sug || {}) };
  chkDialog.value = true;
}
async function saveCheckup() {
  saving.value = true;
  chkErrors.value = {};
  try {
    const f = chk.value;
    if (f.id) await api.put(`/health/checkups/${f.id}`, f);
    else await api.post('/health/checkups', f);
    chkDialog.value = false;
    await load();
  } catch (e) {
    chkErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removeCheckup(c) {
  if (!(await ui.ask(`¿Eliminar "${c.name}"?`, 'Los gastos que registraste se conservan.'))) return;
  await api.delete(`/health/checkups/${c.id}`).catch((e) => toast(errorMessage(e), 'error'));
  await load();
}

// ---- Seguro ----
const polDialog = ref(false);
const pol = ref({});
const polErrors = ref({});
function editPolicy(p = null) {
  polErrors.value = {};
  pol.value = p ? { ...p } : { kind: 'gmm', insurer: '', paid_by: 'yo', premium: null, pay_frequency: 'anual', renewal_date: null, deductible: null,
    coinsurance_pct: 10, coinsurance_cap: null, sum_insured: null, policy_number: '', covers: '', phone: '', is_active: true, notes: '' };
  polDialog.value = true;
}
async function savePolicy() {
  saving.value = true;
  polErrors.value = {};
  try {
    const f = { ...pol.value, premium: pol.value.paid_by === 'empresa' ? 0 : pol.value.premium || 0 };
    if (f.id) await api.put(`/health/policies/${f.id}`, f);
    else await api.post('/health/policies', f);
    polDialog.value = false;
    ui.changed();
  } catch (e) {
    polErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removePolicy() {
  if (!(await ui.ask('¿Eliminar este seguro?', 'Los pagos que registraste se conservan.'))) return;
  await api.delete(`/health/policies/${pol.value.id}`).catch((e) => toast(errorMessage(e), 'error'));
  polDialog.value = false;
  ui.changed();
}

// ---- Personas ----
const perDialog = ref(false);
const per = ref({});
const perErrors = ref({});
function editPerson(p = null) {
  perErrors.value = {};
  per.value = p ? { ...p } : { name: d.value.people.length ? '' : 'Yo', relation: d.value.people.length ? 'hijo' : 'yo', color: '#1E4FD8', is_active: true };
  perDialog.value = true;
}
async function savePerson() {
  saving.value = true;
  perErrors.value = {};
  try {
    const f = per.value;
    if (f.id) await api.put(`/health/people/${f.id}`, f);
    else await api.post('/health/people', f);
    perDialog.value = false;
    await load();
  } catch (e) {
    perErrors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
async function removePerson(p) {
  if (!(await ui.ask(`¿Eliminar a ${p.name}?`, 'Sus gastos se conservan, sin persona asignada.'))) return;
  await api.delete(`/health/people/${p.id}`).catch((e) => toast(errorMessage(e), 'error'));
  await load();
}

watch(year, load);
watch(() => ui.version, load);
onMounted(async () => {
  await catalogs.load();
  await load();
});
</script>
