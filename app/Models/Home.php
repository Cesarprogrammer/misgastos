<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Home extends Model
{
    public const OWNERSHIP = ['propia', 'rentada', 'prestada'];
    public const GAS_TYPES = ['estacionario', 'cilindro', 'natural', 'ninguno'];

    /** Límite de "alto consumo" (DAC) de CFE: promedio mensual de los últimos 12 meses, en kWh, según la tarifa de tu región. */
    public const DAC_LIMITS = ['1' => 250, '1A' => 300, '1B' => 400, '1C' => 850, '1D' => 1000, '1E' => 2000, '1F' => 2500];

    public const AREAS = ['clima', 'agua', 'gas', 'electrico', 'seguridad', 'plagas', 'estructura', 'limpieza', 'jardin', 'otro'];

    /** Mantenimiento general de la casa sugerido al registrarla: [concepto, área, cada meses]. */
    public const GENERAL_PLAN = [
        ['Fumigación', 'plagas', 12],
        ['Impermeabilización', 'estructura', 48],
        ['Limpieza de azotea, canaletas y bajantes (antes de lluvias)', 'estructura', 12],
        ['Pintura exterior', 'estructura', 60],
        ['Lavado y desinfección de tinaco', 'agua', 6],
        ['Lavado de cisterna', 'agua', 12],
        ['Revisión de fugas en instalación de gas', 'gas', 12],
        ['Revisión de instalación eléctrica y centro de carga', 'electrico', 36],
        ['Recarga de extintor', 'seguridad', 12],
        ['Pilas de detectores de humo / gas', 'seguridad', 12],
    ];

    protected $fillable = ['name', 'address', 'ownership', 'gas_type', 'gas_tank_liters', 'cfe_tariff', 'cfe_service_number',
        'water_account', 'color', 'is_active', 'notes'];

    protected $casts = [
        'gas_tank_liters' => 'float',
        'is_active' => 'boolean',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function equipment() { return $this->hasMany(HomeEquipment::class)->orderBy('id'); }
    public function maintenanceItems() { return $this->hasMany(HomeMaintenanceItem::class)->orderBy('id'); }
    public function services() { return $this->hasMany(HomeService::class)->orderByDesc('date')->orderByDesc('id'); }
    public function bills() { return $this->hasMany(HomeUtilityBill::class)->orderByDesc('date')->orderByDesc('id'); }
    public function documents() { return $this->hasMany(HomeDocument::class)->orderBy('expiry_date'); }
    public function valuations() { return $this->hasMany(HomeValuation::class)->orderByDesc('date')->orderByDesc('id'); }
    public function mortgages() { return $this->hasMany(HomeMortgage::class)->orderByDesc('is_active')->orderBy('id'); }
    public function projects() { return $this->hasMany(HomeProject::class)->orderByDesc('id'); }

    public function loadEverything(): static
    {
        $tx = 'transaction:id,account_id,credit_card_id,category_id';
        return $this->load(['equipment', 'maintenanceItems', 'services.items', 'services.provider:id,name,phone,trade', 'bills', 'documents',
            "services.$tx", "bills.$tx", "documents.$tx",
            'valuations', 'mortgages.statements', 'projects.expenses.transaction:id,account_id,credit_card_id,category_id', 'projects.quotes.provider:id,name,phone',
            'projects.tasks', 'projects.provider:id,name,phone']);
    }

    /**
     * Valor de la casa (con plusvalía y lo invertido en mejoras) y, por separado, sus créditos.
     * No se resta el crédito del valor: puede ser compartido o haber otros préstamos para la compra.
     * Usa las relaciones valuations, mortgages.statements y projects.expenses.
     */
    public function wealth(): array
    {
        $vals = $this->valuations;
        $latest = $vals->first();
        $purchase = $vals->where('kind', 'compra')->sortBy('date')->first() ?? ($vals->count() > 1 ? $vals->last() : null);
        $mortgages = $this->mortgages->map->present();
        $debt = round($mortgages->where('is_active', true)->sum(fn ($m) => $m['projection']['balance_today'] ?? 0), 2);
        $value = $latest?->value;

        $appreciation = null;
        if ($latest && $purchase && $purchase->id !== $latest->id && $purchase->value > 0) {
            $years = $purchase->date->diffInDays($latest->date) / 365.25;
            $appreciation = [
                'from' => $purchase->value, 'from_date' => $purchase->date->toDateString(),
                'pct' => round(($latest->value / $purchase->value - 1) * 100, 1),
                'annual_pct' => $years >= 1 ? round((pow($latest->value / $purchase->value, 1 / $years) - 1) * 100, 1) : null,
            ];
        }

        $projects = $this->projects;
        $improved = $projects->where('adds_value', true)->where('status', 'terminado');
        // Mejoras terminadas después del último valor: conviene actualizarlo.
        $stale = $latest && $improved->contains(fn ($p) => $p->end_date && $p->end_date->gt($latest->date));

        return [
            'value' => $value,
            'value_date' => $latest?->date->toDateString(),
            'value_age_months' => $latest ? (int) $latest->date->diffInMonths(Carbon::today()) : null,
            'debt' => $debt,
            'appreciation' => $appreciation,
            'invested_improvements' => round($improved->sum(fn ($p) => $p->expenses->sum('amount')), 2),
            'update_value_hint' => $stale,
            'valuations' => $vals->values(),
            'mortgages' => $mortgages->values(),
        ];
    }

    public function seedPlan(): void
    {
        foreach (self::GENERAL_PLAN as [$name, $area, $months]) {
            $this->maintenanceItems()->create(['user_id' => $this->user_id, 'name' => $name, 'area' => $area, 'interval_months' => $months]);
        }
        if ($this->gas_type === 'estacionario') {
            $tank = new HomeEquipment(['user_id' => $this->user_id, 'name' => 'Tanque de gas estacionario', 'type' => 'tanque_gas', 'location' => 'Azotea']);
            $tank->home_id = $this->id;
            $tank->save();
            $tank->seedPlan();
        }
    }

    // ---------------- Mantenimiento ----------------

    public function maintenancePlan(): Collection
    {
        $today = Carbon::today();
        $last = [];
        foreach ($this->services as $s) {
            foreach ($s->items as $it) {
                if (! $it->maintenance_item_id) continue;
                $prev = $last[$it->maintenance_item_id] ?? null;
                if (! $prev || $s->date->gt($prev['date'])) {
                    $last[$it->maintenance_item_id] = ['date' => $s->date, 'cost' => $it->cost, 'provider' => $s->provider?->name];
                }
            }
        }
        $equipment = $this->equipment->keyBy('id');

        return $this->maintenanceItems->map(function (HomeMaintenanceItem $m) use ($last, $today, $equipment) {
            $l = $last[$m->id] ?? null;
            $lastDate = $l['date'] ?? $m->base_date;
            if ($l && $m->base_date && $m->base_date->gt($l['date'])) $lastDate = $m->base_date;

            $next = $lastDate?->copy()->addMonthsNoOverflow($m->interval_months);
            $days = $next ? (int) round($today->diffInDays($next)) : null;
            $window = min(30, max(5, (int) round($m->interval_months * 30 * 0.15))); // aviso: 15% del intervalo (5 a 30 días)
            $status = ! $lastDate ? 'sin_registro' : ($days <= 0 ? 'vencido' : ($days <= $window ? 'proximo' : 'ok'));
            $progress = $lastDate ? $lastDate->diffInDays($today) / max(1, $lastDate->diffInDays($next)) : 0;
            $eq = $m->equipment_id ? $equipment->get($m->equipment_id) : null;

            return $m->toArray() + [
                'equipment_name' => $eq?->name,
                'last_date' => $lastDate?->toDateString(),
                'last_cost' => $l['cost'] ?? null,
                'last_provider' => $l['provider'] ?? null,
                'next_date' => $next?->toDateString(),
                'days_left' => $days,
                'progress' => (int) round(min(1.5, $progress) * 100),
                'status' => ($m->is_active && (! $eq || $eq->is_active)) ? $status : 'inactivo',
            ];
        });
    }

    // ---------------- Luz, agua y gas ----------------

    /** Recibos con periodo (luz, agua, gas natural): consumo diario, promedio mensual y cambios. */
    public function billStats(string $utility): array
    {
        $bills = $this->bills->where('utility', $utility)->sortBy('date')->values();
        $rows = [];
        $prevEnd = null;
        foreach ($bills as $b) {
            $end = $b->period_end ?? $b->date;
            $start = $b->period_start ?? $prevEnd ?? $end->copy()->subDays($utility === 'agua' ? 30 : 60);
            $days = max(1, (int) round($start->diffInDays($end)));
            $rows[] = [
                'id' => $b->id, 'end' => $end, 'days' => $days, 'consumption' => $b->consumption, 'amount' => $b->amount,
                'per_day' => $b->consumption !== null ? $b->consumption / $days : null,
                'unit_cost' => $b->consumption ? round($b->amount / $b->consumption, 2) : null,
            ];
            $prevEnd = $end;
        }
        $rows = collect($rows);
        $withC = $rows->filter(fn ($r) => $r['per_day'] !== null)->values();

        // Comparaciones del último recibo: contra el promedio de los anteriores y contra el mismo periodo del año pasado.
        $per = [];
        foreach ($withC as $i => $r) {
            $prev = $withC->slice(max(0, $i - 6), $i - max(0, $i - 6));
            $avgPrev = $prev->count() ? $prev->avg('per_day') : null;
            $ly = $withC->first(fn ($x) => abs($x['end']->diffInDays($r['end']->copy()->subYear())) <= 31);
            $per[$r['id']] = [
                'days' => $r['days'],
                'monthly' => round($r['per_day'] * 30.4, 1),
                'unit_cost' => $r['unit_cost'],
                'vs_prev' => $avgPrev ? (int) round(($r['per_day'] / $avgPrev - 1) * 100) : null,
                'vs_last_year' => $ly ? (int) round(($r['per_day'] / $ly['per_day'] - 1) * 100) : null,
                'prev_count' => $prev->count(),
            ];
        }

        $today = Carbon::today();
        $recent = $withC->filter(fn ($r) => $r['end']->gte($today->copy()->subYear()));
        $monthlyAvg = $recent->sum('days') > 0 ? round($recent->sum('consumption') / $recent->sum('days') * 30.4, 1) : null;
        $year = $bills->filter(fn ($b) => $b->date->year === $today->year);
        $last = $withC->last();

        return [
            'per_bill' => $per,
            'monthly_avg' => $monthlyAvg,
            'months_covered' => round($recent->sum('days') / 30.4, 1),
            'last' => $last ? $per[$last['id']] + ['consumption' => $last['consumption'], 'amount' => $last['amount'], 'end' => $last['end']->toDateString()] : null,
            'unit_cost' => $withC->sum('consumption') > 0 ? round($withC->take(-6)->sum('amount') / $withC->take(-6)->sum('consumption'), 2) : null,
            'year_amount' => round($year->sum('amount'), 2),
            'year_consumption' => round($year->sum('consumption'), 1),
            'history' => $withC->map(fn ($r) => ['date' => $r['end']->toDateString(), 'monthly' => round($r['per_day'] * 30.4, 1), 'amount' => $r['amount']])->values(),
        ];
    }

    /** Riesgo de tarifa DAC según el promedio mensual de kWh de los últimos 12 meses. */
    public function dacStatus(array $luz): array
    {
        $limit = self::DAC_LIMITS[$this->cfe_tariff] ?? 250;
        $avg = $luz['monthly_avg'];
        $pct = $avg ? (int) round($avg / $limit * 100) : null;
        return [
            'tariff' => $this->cfe_tariff,
            'limit' => $limit,
            'monthly_avg' => $avg,
            'pct' => $pct,
            'status' => $pct === null ? 'sin_datos' : ($pct >= 100 ? 'dac' : ($pct >= 85 ? 'riesgo' : 'ok')),
            'months_covered' => $luz['months_covered'],
        ];
    }

    /**
     * Gas estacionario o de cilindro, a partir de las cargas.
     * Capacidad: litros cargados ÷ (% después − % antes). Consumo: lo que bajó el tanque entre cargas ÷ días.
     */
    public function gasStats(): array
    {
        $loads = $this->bills->where('utility', 'gas')->sortBy('date')->values();

        $caps = $loads->filter(fn ($l) => $l->level_before !== null && $l->level_after !== null && $l->level_after - $l->level_before >= 10 && $l->consumption > 0)
            ->map(fn ($l) => $l->consumption / (($l->level_after - $l->level_before) / 100));
        $capEstimate = $caps->count() ? round($caps->avg() / 10) * 10 : null;
        $capacity = $this->gas_tank_liters ?: $capEstimate;

        $usedTotal = 0.0;
        $daysTotal = 0;
        $segments = [];
        for ($i = 1; $i < $loads->count(); $i++) {
            [$prev, $cur] = [$loads[$i - 1], $loads[$i]];
            $days = (int) round($prev->date->diffInDays($cur->date));
            if ($days <= 0) continue;
            $used = ($capacity && $prev->level_after !== null && $cur->level_before !== null)
                ? $capacity * ($prev->level_after - $cur->level_before) / 100
                : (float) $cur->consumption; // sin lecturas: se asume que se recarga al mismo nivel
            if ($used <= 0) continue;
            $segments[] = ['date' => $cur->date->toDateString(), 'days' => $days, 'used' => round($used, 1), 'per_day' => round($used / $days, 2)];
        }
        foreach (array_slice($segments, -6) as $s) {
            $usedTotal += $s['used'];
            $daysTotal += $s['days'];
        }
        $rate = $daysTotal > 0 ? $usedTotal / $daysTotal : null;

        $today = Carbon::today();
        $last = $loads->last();
        $levelNow = null;
        $nextDate = null;
        if ($last && $rate) {
            $since = (int) round($last->date->diffInDays($today));
            if ($capacity && $last->level_after !== null) {
                $litersNow = $capacity * $last->level_after / 100 - $rate * $since;
                $levelNow = (int) max(0, round($litersNow / $capacity * 100));
                $nextDate = $today->copy()->addDays((int) floor(($litersNow - $capacity * 0.2) / $rate)); // pedir al llegar a 20%
            } elseif ($last->consumption) {
                $nextDate = $last->date->copy()->addDays((int) floor($last->consumption / $rate));
            }
        }

        $year = $loads->filter(fn ($l) => $l->date->year === $today->year);
        $price = $last?->price_per_unit ?? ($last && $last->consumption ? $last->amount / $last->consumption : null);

        return [
            'unit' => $this->gas_type === 'cilindro' ? 'kg' : 'L',
            'capacity' => $capacity,
            'capacity_estimated' => ! $this->gas_tank_liters && $capEstimate !== null,
            'per_day' => $rate ? round($rate, 2) : null,
            'monthly' => $rate ? round($rate * 30.4, 1) : null,
            'monthly_cost' => $rate && $price ? round($rate * 30.4 * $price, 2) : null,
            'price' => $price ? round($price, 2) : null,
            'level_now' => $levelNow,
            'next_date' => $nextDate?->toDateString(),
            'days_to_next' => $nextDate ? (int) round($today->diffInDays($nextDate)) : null,
            'avg_days_between' => count($segments) ? (int) round(collect($segments)->avg('days')) : null,
            'year_amount' => round($year->sum('amount'), 2),
            'year_consumption' => round($year->sum('consumption'), 1),
            'history' => $segments,
        ];
    }

    // ---------------- Resumen ----------------

    public function costRows(): Collection
    {
        return collect()
            ->concat($this->services->map(fn ($s) => ['date' => $s->date, 'type' => 'mantenimiento', 'amount' => $s->total]))
            ->concat($this->bills->map(fn ($b) => ['date' => $b->date, 'type' => $b->utility, 'amount' => $b->amount]))
            ->concat($this->documents->filter(fn ($d) => $d->cost)->map(fn ($d) => ['date' => $d->issue_date ?? $d->created_at, 'type' => 'pagos', 'amount' => $d->cost]));
    }

    public function summary(Collection $plan, array $luz, array $agua, array $gas, array $dac): array
    {
        $today = Carbon::today();
        $rows = $this->costRows();
        $types = ['luz', 'agua', 'gas', 'mantenimiento', 'pagos'];
        $byType = fn (Collection $c) => collect($types)->mapWithKeys(fn ($t) => [$t => round($c->where('type', $t)->sum('amount'), 2)]);

        $months = [];
        for ($d = $today->copy()->startOfMonth()->subMonths(11); $d->lte($today); $d->addMonth()) {
            $k = $d->format('Y-m');
            $months[] = ['month' => $k] + $byType($rows->filter(fn ($r) => $r['date']->format('Y-m') === $k))->all();
        }
        $year = $rows->filter(fn ($r) => $r['date']->year === $today->year);

        $active = $plan->where('status', '!=', 'inactivo');
        $docs = $this->documents->map(fn ($d) => $d->present());
        $alerts = [];
        $add = function ($level, $kind, $icon, $text, $date = null) use (&$alerts) {
            $alerts[] = compact('level', 'kind', 'icon', 'text', 'date');
        };

        foreach ($active->whereIn('status', ['vencido', 'proximo']) as $m) {
            $when = $m['days_left'] < 0 ? 'vencido hace '.(-$m['days_left']).' días' : ($m['days_left'] === 0 ? 'toca hoy' : 'toca en '.$m['days_left'].' días');
            $add($m['status'] === 'vencido' ? 'error' : 'warning', 'mantenimiento', 'mdi-home-alert',
                $m['name'].($m['equipment_name'] ? " ({$m['equipment_name']})" : '').": $when", $m['next_date']);
        }
        foreach ($docs->whereIn('status', ['vencido', 'proximo']) as $d) {
            $when = $d['days_left'] < 0 ? 'venció hace '.(-$d['days_left']).' días' : ($d['days_left'] === 0 ? 'vence hoy' : 'vence en '.$d['days_left'].' días');
            $extra = $d['type'] === 'predial' && $d['days_left'] >= 0 ? ' (aprovecha el descuento por pronto pago)' : '';
            $add($d['status'] === 'vencido' ? 'error' : 'warning', 'pagos', 'mdi-file-alert', "{$d['name']} $when$extra", $d['expiry_date']);
        }
        foreach ($this->equipment->where('is_active', true) as $e) {
            if ($e->warranty_until && $e->warranty_until->gte($today) && $today->diffInDays($e->warranty_until) <= 30) {
                $add('info', 'equipos', 'mdi-shield-alert-outline', "La garantía de {$e->name} vence el {$e->warranty_until->format('d/m/Y')}: si tiene alguna falla, reclámala ya.", $e->warranty_until->toDateString());
            }
        }
        if ($dac['status'] === 'dac') {
            $add('error', 'luz', 'mdi-flash-alert', "Tu promedio es de {$dac['monthly_avg']} kWh al mes y el límite de tu tarifa {$dac['tariff']} es {$dac['limit']}: CFE puede pasarte a tarifa DAC (mucho más cara).");
        } elseif ($dac['status'] === 'riesgo') {
            $add('warning', 'luz', 'mdi-flash-alert-outline', "Vas en {$dac['pct']}% del límite DAC ({$dac['monthly_avg']} de {$dac['limit']} kWh al mes). Cuida el consumo de minisplits, boiler eléctrico y secadora.");
        }
        if (($luz['last']['vs_prev'] ?? null) !== null && $luz['last']['prev_count'] >= 2 && $luz['last']['vs_prev'] >= 30) {
            $add('warning', 'luz', 'mdi-trending-up', "Tu último recibo de luz consumió {$luz['last']['vs_prev']}% más por día que los anteriores.");
        }
        if (($agua['last']['vs_prev'] ?? null) !== null && $agua['last']['prev_count'] >= 2 && $agua['last']['vs_prev'] >= 40) {
            $add('warning', 'agua', 'mdi-water-alert', "El agua subió {$agua['last']['vs_prev']}% por día respecto a tus recibos anteriores: revisa posibles fugas (cierra todas las llaves y mira si el medidor sigue girando).");
        }
        if ($gas['days_to_next'] !== null && $gas['days_to_next'] < -14) {
            $add('info', 'gas', 'mdi-gas-cylinder', 'Según tu consumo el tanque ya estaría vacío: si ya cargaste gas, registra la carga para recalcular.');
        } elseif ($gas['days_to_next'] !== null && $gas['days_to_next'] <= 7) {
            $lvl = $gas['level_now'] !== null ? " (≈ {$gas['level_now']}%)" : '';
            $add($gas['days_to_next'] <= 0 ? 'error' : 'warning', 'gas', 'mdi-gas-cylinder',
                ($gas['days_to_next'] <= 0 ? 'Ya deberías pedir gas' : "Pide gas en los próximos {$gas['days_to_next']} días").$lvl.'.', $gas['next_date']);
        }
        $order = ['error' => 0, 'warning' => 1, 'info' => 2];
        usort($alerts, fn ($a, $b) => [$order[$a['level']], $a['date'] ?? '9999'] <=> [$order[$b['level']], $b['date'] ?? '9999']);

        return [
            'year_spent' => round($year->sum('amount'), 2),
            'year_by_type' => $byType($year),
            'monthly' => $months,
            'monthly_avg' => round(collect($months)->avg(fn ($m) => array_sum(array_intersect_key($m, array_flip($types)))), 2),
            'maintenance_overdue' => $active->where('status', 'vencido')->count(),
            'maintenance_soon' => $active->where('status', 'proximo')->count(),
            'maintenance_unknown' => $active->where('status', 'sin_registro')->count(),
            'alerts' => $alerts,
        ];
    }

    /** Todo calculado de una vez (detalle y lista). */
    public function analysis(): array
    {
        $plan = $this->maintenancePlan();
        $luz = $this->billStats('luz');
        $agua = $this->billStats('agua');
        $gas = $this->gas_type === 'natural' ? ['natural' => $this->billStats('gas')] + $this->emptyGas() : $this->gasStats();
        $dac = $this->dacStatus($luz);
        return compact('plan', 'luz', 'agua', 'gas', 'dac') + ['summary' => $this->summary($plan, $luz, $agua, $gas, $dac)];
    }

    private function emptyGas(): array
    {
        return ['unit' => 'm³', 'capacity' => null, 'capacity_estimated' => false, 'per_day' => null, 'monthly' => null, 'monthly_cost' => null,
            'price' => null, 'level_now' => null, 'next_date' => null, 'days_to_next' => null, 'avg_days_between' => null,
            'year_amount' => 0, 'year_consumption' => 0, 'history' => []];
    }
}
