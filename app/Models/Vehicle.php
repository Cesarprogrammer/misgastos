<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Vehicle extends Model
{
    public const FUEL_TYPES = ['magna', 'premium', 'diesel', 'hibrido', 'electrico', 'gas'];

    public const SYSTEMS = ['motor', 'frenos', 'llantas', 'suspension', 'clima', 'electrico', 'transmision', 'enfriamiento', 'carroceria', 'otro'];

    /**
     * Plan de mantenimiento sugerido al registrar un auto: [concepto, sistema, cada km, cada meses].
     * Son intervalos típicos para autos a gasolina en México; se ajustan según el manual de cada auto.
     */
    public const DEFAULT_PLAN = [
        ['Cambio de aceite y filtro de aceite', 'motor', 10000, 6],
        ['Filtro de aire del motor', 'motor', 20000, 12],
        ['Afinación (bujías, inyectores, cuerpo de aceleración)', 'motor', 40000, 24],
        ['Filtro de gasolina', 'motor', 40000, 24],
        ['Banda de distribución / accesorios', 'motor', 80000, 60],
        ['Anticongelante (refrigerante)', 'enfriamiento', 40000, 24],
        ['Revisión del clima (A/C)', 'clima', null, 12],
        ['Recarga de gas del clima (A/C)', 'clima', null, 24],
        ['Filtro de cabina (aire del clima)', 'clima', 15000, 12],
        ['Rotación de llantas', 'llantas', 10000, 6],
        ['Alineación y balanceo', 'llantas', 10000, 6],
        ['Cambio de llantas', 'llantas', 50000, 48],
        ['Balatas / pastillas de freno delanteras', 'frenos', 30000, 24],
        ['Balatas / zapatas de freno traseras', 'frenos', 50000, 36],
        ['Líquido de frenos', 'frenos', 40000, 24],
        ['Amortiguadores', 'suspension', 60000, 48],
        ['Aceite de transmisión', 'transmision', 60000, 48],
        ['Batería', 'electrico', null, 36],
        ['Plumas limpiaparabrisas', 'carroceria', null, 12],
    ];

    protected $fillable = [
        'name', 'brand', 'model', 'version', 'year', 'plate', 'vin', 'fuel_type', 'tank_liters', 'initial_odometer',
        'odometer', 'odometer_date', 'purchase_date', 'purchase_price', 'tire_size', 'tire_pressure', 'oil_type',
        'color', 'is_active', 'notes',
    ];

    protected $casts = [
        'year' => 'integer',
        'tank_liters' => 'float',
        'initial_odometer' => 'integer',
        'odometer' => 'integer',
        'odometer_date' => 'date:Y-m-d',
        'purchase_date' => 'date:Y-m-d',
        'purchase_price' => 'float',
        'is_active' => 'boolean',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function maintenanceItems() { return $this->hasMany(VehicleMaintenanceItem::class)->orderBy('id'); }
    public function services() { return $this->hasMany(VehicleService::class)->orderByDesc('date')->orderByDesc('id'); }
    public function fuelLogs() { return $this->hasMany(VehicleFuelLog::class)->orderByDesc('date')->orderByDesc('odometer'); }
    public function tires() { return $this->hasMany(VehicleTire::class)->orderBy('id'); }
    public function documents() { return $this->hasMany(VehicleDocument::class)->orderBy('expiry_date'); }

    /** Carga todo lo que usan los cálculos de un golpe (evita consultas repetidas). */
    public function loadEverything(): static
    {
        return $this->load([
            'maintenanceItems', 'services.items', 'fuelLogs', 'tires', 'documents',
            'services.transaction:id,account_id,credit_card_id,category_id',
            'fuelLogs.transaction:id,account_id,credit_card_id,category_id',
            'documents.transaction:id,account_id,credit_card_id,category_id',
        ]);
    }

    public function seedPlan(): void
    {
        foreach (self::DEFAULT_PLAN as [$name, $system, $km, $months]) {
            $this->maintenanceItems()->create([
                'user_id' => $this->user_id, 'name' => $name, 'system' => $system, 'interval_km' => $km, 'interval_months' => $months,
            ]);
        }
    }

    /** Lecturas conocidas del odómetro (fecha, km): alta del auto, lectura manual, servicios y cargas de gasolina. */
    public function readings(): Collection
    {
        $list = collect([['date' => ($this->created_at ?? now())->toDateString(), 'km' => $this->initial_odometer]]);
        if ($this->odometer_date) {
            $list->push(['date' => $this->odometer_date->toDateString(), 'km' => $this->odometer]);
        }
        foreach ($this->services as $s) {
            if ($s->odometer) $list->push(['date' => $s->date->toDateString(), 'km' => $s->odometer]);
        }
        foreach ($this->fuelLogs as $f) {
            $list->push(['date' => $f->date->toDateString(), 'km' => $f->odometer]);
        }
        return $list->filter(fn ($r) => $r['km'] > 0)->sortBy('date')->values();
    }

    public function currentKm(): int
    {
        return (int) max($this->initial_odometer, $this->readings()->max('km') ?? 0);
    }

    /** Promedio de km recorridos por día (null si aún no hay suficiente historia: menos de 2 semanas). */
    public function kmPerDay(): ?float
    {
        $r = $this->readings();
        if ($r->count() < 2) return null;
        $first = $r->first();
        $top = $r->sortBy([['km', 'desc'], ['date', 'desc']])->first();
        $days = Carbon::parse($first['date'])->diffInDays(Carbon::parse($top['date']));
        if ($days < 14 || $top['km'] <= $first['km']) return null;
        return round(($top['km'] - $first['km']) / $days, 2);
    }

    /**
     * Rendimiento por el método de tanque lleno: entre dos cargas a tanque lleno,
     * km recorridos ÷ litros cargados después de la primera (incluye cargas parciales intermedias).
     */
    public function fuelStats(): array
    {
        $logs = $this->fuelLogs->sortBy([['odometer', 'asc'], ['date', 'asc']])->values();
        $perLog = [];
        $segments = [];
        $lastFull = null;
        $liters = 0.0;
        $cost = 0.0;
        foreach ($logs as $l) {
            $perLog[$l->id] = null;
            $liters += $l->liters;
            $cost += $l->total;
            if (! $l->full_tank) continue;
            if ($lastFull && $l->odometer > $lastFull->odometer && $liters > 0) {
                $dist = $l->odometer - $lastFull->odometer;
                $segments[] = ['date' => $l->date->toDateString(), 'km' => $dist, 'liters' => $liters, 'cost' => $cost, 'kml' => round($dist / $liters, 2)];
                $perLog[$l->id] = ['km' => $dist, 'kml' => round($dist / $liters, 2), 'cost_km' => round($cost / $dist, 2)];
            }
            $lastFull = $l;
            $liters = 0.0;
            $cost = 0.0;
        }

        $seg = collect($segments);
        $km = $seg->sum('km');
        $avg = $km > 0 ? round($km / $seg->sum('liters'), 2) : null;
        $last = $seg->last();
        // Caída de rendimiento: la última medición queda 15% por debajo del promedio (con al menos 3 mediciones).
        $drop = $avg && $seg->count() >= 3 && $last['kml'] < $avg * 0.85;

        $year = Carbon::today()->year;
        $thisYear = $this->fuelLogs->filter(fn ($l) => $l->date->year === $year);

        return [
            'per_log' => $perLog,
            'avg_kml' => $avg,
            'last_kml' => $last['kml'] ?? null,
            'best_kml' => $seg->max('kml'),
            'worst_kml' => $seg->min('kml'),
            'cost_per_km' => $km > 0 ? round($seg->sum('cost') / $km, 2) : null,
            'efficiency_drop' => (bool) $drop,
            'history' => $seg->values(),
            'year_liters' => round($thisYear->sum('liters'), 2),
            'year_spent' => round($thisYear->sum('total'), 2),
            'avg_price' => $this->fuelLogs->count() ? round($this->fuelLogs->take(5)->avg('price_per_liter'), 2) : null,
        ];
    }

    /** Estado de cada concepto del plan: cuándo se hizo, cuándo toca (por km o por tiempo, lo que llegue primero). */
    public function maintenancePlan(): Collection
    {
        $kmNow = $this->currentKm();
        $rate = $this->kmPerDay();
        $today = Carbon::today();

        // Última vez que se hizo cada concepto según los servicios registrados.
        $last = [];
        foreach ($this->services as $s) {
            foreach ($s->items as $it) {
                if (! $it->maintenance_item_id) continue;
                $prev = $last[$it->maintenance_item_id] ?? null;
                if (! $prev || $s->date->gt($prev['date'])) {
                    $last[$it->maintenance_item_id] = ['date' => $s->date, 'km' => $s->odometer, 'service_id' => $s->id, 'cost' => $it->cost, 'workshop' => $s->workshop];
                }
            }
        }

        return $this->maintenanceItems->map(function (VehicleMaintenanceItem $m) use ($last, $kmNow, $rate, $today) {
            $l = $last[$m->id] ?? null;
            $lastDate = $l['date'] ?? $m->base_date;
            $lastKm = $l['km'] ?? $m->base_km;
            if ($l && $m->base_date && $m->base_date->gt($l['date'])) {
                [$lastDate, $lastKm] = [$m->base_date, $m->base_km];
            }

            $nextKm = $m->interval_km && $lastKm !== null ? $lastKm + $m->interval_km : null;
            $nextDate = $m->interval_months && $lastDate ? $lastDate->copy()->addMonthsNoOverflow($m->interval_months) : null;
            $kmLeft = $nextKm !== null ? $nextKm - $kmNow : null;
            $daysLeft = $nextDate ? (int) round($today->diffInDays($nextDate)) : null;

            // Fecha estimada: la más próxima entre la fecha por tiempo y la que da tu ritmo de manejo.
            $due = $nextDate;
            if ($kmLeft !== null && $rate) {
                $byKm = $today->copy()->addDays((int) floor($kmLeft / $rate));
                $due = $due ? ($byKm->lt($due) ? $byKm : $due) : $byKm;
            }

            $usedKm = $nextKm !== null ? ($kmNow - $lastKm) / $m->interval_km : null;
            $usedTime = $nextDate ? $lastDate->diffInDays($today) / max(1, $lastDate->diffInDays($nextDate)) : null;
            $progress = max($usedKm ?? 0, $usedTime ?? 0);

            if ($lastDate === null && $lastKm === null) {
                $status = 'sin_registro';
            } elseif (($kmLeft !== null && $kmLeft <= 0) || ($daysLeft !== null && $daysLeft <= 0)) {
                $status = 'vencido';
            } elseif (($kmLeft !== null && $kmLeft <= max(500, $m->interval_km * 0.1)) || ($daysLeft !== null && $daysLeft <= 30)) {
                $status = 'proximo';
            } else {
                $status = 'ok';
            }

            return $m->toArray() + [
                'last_date' => $lastDate?->toDateString(),
                'last_km' => $lastKm,
                'last_cost' => $l['cost'] ?? null,
                'last_workshop' => $l['workshop'] ?? null,
                'next_km' => $nextKm,
                'next_date' => $nextDate?->toDateString(),
                'km_left' => $kmLeft,
                'days_left' => $daysLeft,
                'due_date' => $due?->toDateString(),
                'progress' => (int) round(min(1.5, $progress) * 100),
                'status' => $m->is_active ? $status : 'inactivo',
            ];
        });
    }

    /** Todos los gastos del auto como renglones (fecha, tipo, monto). */
    public function costRows(): Collection
    {
        return collect()
            ->concat($this->services->map(fn ($s) => ['date' => $s->date, 'type' => 'servicios', 'amount' => $s->total]))
            ->concat($this->fuelLogs->map(fn ($f) => ['date' => $f->date, 'type' => 'gasolina', 'amount' => $f->total]))
            ->concat($this->documents->filter(fn ($d) => $d->cost)->map(fn ($d) => ['date' => $d->issue_date ?? $d->created_at, 'type' => 'documentos', 'amount' => $d->cost]))
            ->concat($this->tires->filter(fn ($t) => $t->cost)->map(fn ($t) => ['date' => $t->installed_date, 'type' => 'llantas', 'amount' => $t->cost]));
    }

    public function summary(?Collection $plan = null, ?array $fuel = null): array
    {
        $plan ??= $this->maintenancePlan();
        $fuel ??= $this->fuelStats();
        $kmNow = $this->currentKm();
        $rate = $this->kmPerDay();
        $today = Carbon::today();
        $rows = $this->costRows();

        $year = $rows->filter(fn ($r) => $r['date']->year === $today->year);
        $byType = fn (Collection $c) => collect(['gasolina', 'servicios', 'llantas', 'documentos'])
            ->mapWithKeys(fn ($t) => [$t => round($c->where('type', $t)->sum('amount'), 2)]);

        // Gasto mensual de los últimos 12 meses, por tipo.
        $months = [];
        for ($d = $today->copy()->startOfMonth()->subMonths(11); $d->lte($today); $d->addMonth()) {
            $k = $d->format('Y-m');
            $in = $rows->filter(fn ($r) => $r['date']->format('Y-m') === $k);
            $months[] = ['month' => $k] + $byType($in)->all();
        }

        $firstKm = $this->readings()->min('km') ?? $this->initial_odometer;
        $driven = max(0, $kmNow - $firstKm);
        $total = round($rows->sum('amount'), 2);

        $active = $plan->where('is_active', true);
        $docs = $this->documents->map(fn ($d) => $d->present());
        $tires = $this->tires->whereNull('removed_date')->map(fn ($t) => $t->present($kmNow));

        $alerts = [];
        foreach ($active->whereIn('status', ['vencido', 'proximo']) as $m) {
            $alerts[] = [
                'level' => $m['status'] === 'vencido' ? 'error' : 'warning', 'kind' => 'mantenimiento', 'icon' => 'mdi-wrench-clock',
                'text' => $m['name'].': '.self::dueText($m), 'date' => $m['due_date'],
            ];
        }
        foreach ($docs->whereIn('status', ['vencido', 'proximo']) as $d) {
            $alerts[] = [
                'level' => $d['status'] === 'vencido' ? 'error' : 'warning', 'kind' => 'documento', 'icon' => 'mdi-file-alert',
                'text' => $d['name'].($d['days_left'] < 0 ? ' venció hace '.(-$d['days_left']).' días' : ($d['days_left'] === 0 ? ' vence hoy' : ' vence en '.$d['days_left'].' días')),
                'date' => $d['expiry_date'],
            ];
        }
        foreach ($tires->where('status', '!=', 'ok') as $t) {
            $alerts[] = ['level' => $t['status'] === 'cambiar' ? 'error' : 'warning', 'kind' => 'llanta', 'icon' => 'mdi-tire', 'text' => ($t['status'] === 'cambiar' ? 'Cambia' : 'Revisa').' la llanta '.mb_strtolower($t['position_label']).': '.implode(', ', $t['reasons']), 'date' => null];
        }
        if ($fuel['efficiency_drop']) {
            $alerts[] = ['level' => 'warning', 'kind' => 'gasolina', 'icon' => 'mdi-gas-station-off',
                'text' => "Tu rendimiento bajó a {$fuel['last_kml']} km/l (promedio {$fuel['avg_kml']}). Revisa presión de llantas, filtro de aire y bujías.", 'date' => null];
        }
        usort($alerts, fn ($a, $b) => [$a['level'] === 'error' ? 0 : 1, $a['date'] ?? '9999'] <=> [$b['level'] === 'error' ? 0 : 1, $b['date'] ?? '9999']);

        $next = $active->whereIn('status', ['ok', 'proximo', 'vencido'])->filter(fn ($m) => $m['due_date'])->sortBy('due_date')->first();

        return [
            'km' => $kmNow,
            'km_per_day' => $rate,
            'km_per_month' => $rate ? (int) round($rate * 30.4) : null,
            'km_driven' => $driven,
            'total_spent' => $total,
            'cost_per_km' => $driven > 0 ? round($total / $driven, 2) : null,
            'year_spent' => round($year->sum('amount'), 2),
            'year_by_type' => $byType($year),
            'monthly' => $months,
            'monthly_avg' => round(collect($months)->avg(fn ($m) => $m['gasolina'] + $m['servicios'] + $m['llantas'] + $m['documentos']), 2),
            'fuel' => collect($fuel)->except(['per_log', 'history'])->all(),
            'maintenance_overdue' => $active->where('status', 'vencido')->count(),
            'maintenance_soon' => $active->where('status', 'proximo')->count(),
            'maintenance_unknown' => $active->where('status', 'sin_registro')->count(),
            'next_maintenance' => $next ? ['name' => $next['name'], 'due_date' => $next['due_date'], 'km_left' => $next['km_left'], 'status' => $next['status']] : null,
            'alerts' => $alerts,
        ];
    }

    public static function dueText(array $m): string
    {
        $parts = [];
        if ($m['km_left'] !== null) {
            $parts[] = $m['km_left'] < 0 ? 'pasado por '.number_format(-$m['km_left']).' km' : 'faltan '.number_format($m['km_left']).' km';
        }
        if ($m['days_left'] !== null) {
            $parts[] = $m['days_left'] < 0 ? 'vencido hace '.(-$m['days_left']).' días' : ($m['days_left'] === 0 ? 'vence hoy' : 'en '.$m['days_left'].' días');
        }
        return implode(' · ', $parts);
    }
}
