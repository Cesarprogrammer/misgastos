<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AnnualEvent;
use App\Models\AnnualEventSaving;
use App\Support\FortnightPlan;
use App\Support\InstallmentSpending;
use App\Support\LifeAgenda;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AnnualEventController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $plan = new FortnightPlan($user);
        $events = $user->annualEvents()->with(['savings', 'logs', 'category:id,name,color,icon'])->get()
            ->map(fn ($e) => $this->present($e, $plan))->sortBy([['is_active', 'desc'], ['next_date', 'asc']])->values();

        // Los próximos 12 meses, mes por mes (solo eventos activos).
        $today = Carbon::today();
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $today->copy()->startOfMonth()->addMonths($i);
            $key = $m->format('Y-m');
            $in = $events->where('is_active', true)->filter(fn ($e) => substr($e['next_date'], 0, 7) === $key);
            $months[] = ['month' => $key, 'gastos' => round($in->where('type', 'gasto')->sum('amount'), 2),
                'ingresos' => round($in->where('type', 'ingreso')->sum('amount'), 2), 'names' => $in->pluck('name')->values()];
        }
        $active = $events->where('is_active', true)->where('type', 'gasto');

        return [
            'events' => $events,
            'months' => $months,
            'totals' => [
                'year_expenses' => round($active->sum('amount'), 2),
                'saved' => round($active->sum('saved'), 2),
                'per_fortnight_now' => round($active->sum('per_fortnight'), 2),
                'year_income' => round($events->where('is_active', true)->where('type', 'ingreso')->sum('amount'), 2),
            ],
            'templates' => collect(AnnualEvent::TEMPLATES)->map(fn ($t) => [
                'key' => $t[0], 'name' => $t[1], 'type' => $t[2], 'next_date' => $t[3] ? $this->nextOccurrence($t[3], $t[4])->toDateString() : null,
                'icon' => $t[5], 'color' => $t[6], 'exists' => $events->contains(fn ($e) => mb_strtolower($e['name']) === mb_strtolower($t[1])),
            ])->values(),
        ];
    }

    public function present(AnnualEvent $e, FortnightPlan $plan): array
    {
        $s = $plan->eventSchedule($e);
        $today = Carbon::today();
        $last = $e->logs->first();
        $status = $e->type === 'ingreso' ? 'ingreso'
            : ($s['saved'] >= $e->amount ? 'listo' : ($s['index'] === 0 ? 'ahora' : 'juntando'));

        return $e->toArray() + [
            'saved' => $s['saved'],
            'remaining' => $e->type === 'gasto' ? $s['remaining'] : 0,
            'progress' => $e->type === 'gasto' && $e->amount > 0 ? min(100, round($s['saved'] / $e->amount * 100)) : 0,
            'fortnights_left' => $s['index'],
            'per_fortnight' => $e->type === 'gasto' && $e->is_active ? $s['per_now'] : 0,
            'pending_now' => $e->type === 'gasto' && $e->is_active ? $s['pending_now'] : 0,
            'saved_now' => $s['saved_now'],
            'days_left' => (int) $today->diffInDays($e->next_date, false),
            'status' => $e->is_active ? $status : 'inactivo',
            'last' => $last ? ['year' => $last->for_date->year, 'amount' => $last->amount, 'planned' => $last->planned] : null,
            'history' => $e->logs->take(5)->values(),
            'savings_now' => $e->savings->filter(fn ($x) => $x->for_date->toDateString() === $e->next_date->toDateString())->values(),
        ];
    }

    public function store(Request $request)
    {
        return response()->json($request->user()->annualEvents()->create($this->validated($request)), 201);
    }

    /** Crea varios eventos de la lista sugerida: [{key, amount, next_date}]. */
    public function fromTemplates(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:30',
            'items.*.key' => ['required', Rule::in(array_column(AnnualEvent::TEMPLATES, 0))],
            'items.*.amount' => 'required|numeric|gt:0',
            'items.*.next_date' => 'required|date',
            'items.*.name' => 'nullable|string|max:80',
        ]);
        $templates = collect(AnnualEvent::TEMPLATES)->keyBy(0);
        $cats = $request->user()->categories()->pluck('id', 'name');
        DB::transaction(function () use ($request, $data, $templates, $cats) {
            foreach ($data['items'] as $it) {
                $t = $templates[$it['key']];
                $request->user()->annualEvents()->create([
                    'name' => ($it['name'] ?? null) ?: $t[1], 'type' => $t[2], 'next_date' => $it['next_date'], 'amount' => $it['amount'],
                    'repeats' => 'anual', 'icon' => $t[5], 'color' => $t[6], 'category_id' => $cats[$t[7]] ?? null,
                ]);
            }
        });
        return response()->json(['created' => count($data['items'])], 201);
    }

    public function update(Request $request, AnnualEvent $event)
    {
        $this->authorizeOwner($event);
        $data = $this->validated($request);
        // Si cambias la fecha, lo apartado se pasa a la nueva fecha.
        if ($data['next_date'] !== $event->next_date->toDateString()) {
            $event->savings()->where('for_date', $event->next_date->toDateString())->update(['for_date' => $data['next_date']]);
        }
        $event->update($data);
        return $event;
    }

    public function destroy(AnnualEvent $event)
    {
        $this->authorizeOwner($event);
        $event->delete();
        return response()->noContent();
    }

    /** Apartar (o sacar, con monto negativo) dinero para la próxima vez. */
    public function save(Request $request, AnnualEvent $event)
    {
        $this->authorizeOwner($event);
        $data = $request->validate([
            'amount' => 'required|numeric|not_in:0',
            'date' => 'nullable|date',
            'note' => 'nullable|string|max:150',
        ]);
        abort_if($event->type !== 'gasto', 422, 'Solo se aparta dinero para gastos.');
        $saved = (float) $event->savings()->where('for_date', $event->next_date->toDateString())->sum('amount');
        if ($saved + $data['amount'] < -0.001) {
            throw ValidationException::withMessages(['amount' => 'No puedes sacar más de lo que tienes apartado ($'.number_format($saved, 2).').']);
        }
        $event->savings()->create(['for_date' => $event->next_date->toDateString(), 'date' => $data['date'] ?? Carbon::today()->toDateString()] + $data);
        return response()->json(['saved' => round($saved + $data['amount'], 2)], 201);
    }

    public function destroySaving(AnnualEventSaving $saving)
    {
        $this->authorizeOwner($saving->event);
        $saving->delete();
        return response()->noContent();
    }

    /** Ya pasó: registra cuánto fue (opcionalmente como movimiento) y lo programa para el año que sigue. */
    public function complete(Request $request, AnnualEvent $event)
    {
        $this->authorizeOwner($event);
        $data = $request->validate([
            'amount' => 'required|numeric|min:0',
            'date' => 'required|date',
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'credit_card_id' => ['nullable', $this->ownedExists('credit_cards')],
            'update_amount' => 'boolean', // usar lo real como estimado del próximo año
        ]);
        if ($event->type === 'ingreso' && empty($data['account_id']) && $data['amount'] > 0) {
            throw ValidationException::withMessages(['account_id' => 'Indica la cuenta donde te llegó.']);
        }
        if (! empty($data['account_id']) && ! empty($data['credit_card_id'])) {
            throw ValidationException::withMessages(['account_id' => 'Elige cuenta o tarjeta, no las dos.']);
        }

        $saved = 0;
        DB::transaction(function () use ($request, $event, $data, &$saved) {
            $for = $event->next_date->toDateString();
            $saved = round((float) $event->savings()->where('for_date', $for)->sum('amount'), 2);
            $tx = null;
            if ($data['amount'] > 0 && (! empty($data['account_id']) || ! empty($data['credit_card_id']))) {
                $tx = $request->user()->transactions()->create([
                    'type' => $event->type, 'amount' => $data['amount'], 'date' => $data['date'], 'description' => $event->name,
                    'category_id' => $event->category_id ?? ($event->type === 'ingreso' ? $request->user()->categories()->where('name', 'Salario')->value('id') : null),
                    'account_id' => $data['account_id'] ?? null, 'credit_card_id' => $event->type === 'gasto' ? ($data['credit_card_id'] ?? null) : null,
                ]);
            }
            $event->logs()->create(['for_date' => $for, 'date' => $data['date'], 'planned' => $event->amount, 'amount' => $data['amount'],
                'saved' => $saved, 'transaction_id' => $tx?->id]);

            if ($event->repeats === 'anual') {
                $next = $event->nextAfter($event->next_date);
                while ($next->lt(Carbon::today())) {
                    $next = $event->nextAfter($next);
                }
                $event->next_date = $next;
                if (! empty($data['update_amount']) && $data['amount'] > 0) {
                    $event->amount = $data['amount'];
                }
            } else {
                $event->is_active = false;
            }
            $event->save();
        });

        $left = $event->type === 'gasto' ? round($saved - $data['amount'], 2) : 0;
        return ['event' => $event->fresh(), 'saved' => $saved, 'left_over' => $left];
    }

    /**
     * Plan para un dinero extra (aguinaldo, PTU, bono): en qué conviene usarlo, en orden.
     * 1) tarjetas que generan intereses · 2) pagos atrasados · 3) fondo de emergencia (1 mes) ·
     * 4) lo que viene en los próximos 4 meses · 5) préstamos caros · 6) fondo de emergencia (3 meses) · 7) metas · 8) para ti.
     */
    public function windfall(Request $request)
    {
        $amount = (float) $request->validate(['amount' => 'required|numeric|gt:0|max:99999999'])['amount'];
        $user = $request->user();
        $today = Carbon::today();
        $left = $amount;
        $steps = [];
        $take = function (string $key, string $title, string $reason, float $need, string $icon, string $color, ?string $link = null) use (&$left, &$steps) {
            $need = round($need, 2);
            if ($need < 1 || $left < 1) return;
            $give = round(min($need, $left), 2);
            $left = round($left - $give, 2);
            $steps[] = compact('key', 'title', 'reason', 'icon', 'color', 'link') + ['amount' => $give, 'need' => $need, 'complete' => $give >= $need];
        };

        // 1) Tarjetas con saldo que genera intereses (la más cara primero)
        $cards = $user->creditCards()->get()->map(fn ($c) => ['c' => $c, 's' => $c->summary()])
            ->filter(fn ($x) => $x['s']['revolving_balance'] > 0 || $x['s']['no_interest_payment'] > 0)->sortByDesc(fn ($x) => $x['c']->annual_rate);
        foreach ($cards as ['c' => $c, 's' => $s]) {
            $revolving = $s['revolving_balance'] > 0;
            $take('tarjeta-'.$c->id, ($revolving ? 'Liquida' : 'Paga').(" tu tarjeta {$c->name}"), $revolving
                ? "Cobra {$c->annual_rate}% anual: ningún ahorro te da tanto como dejar de pagar esos intereses."
                : 'Cubre tu pago para no generar intereses (fecha límite: '.Carbon::parse($s['next_payment'])->locale('es')->isoFormat('D [de] MMMM').').',
                max($s['revolving_balance'], $s['no_interest_payment']), 'mdi-credit-card-off', $c->color ?? '#DC2626', "/tarjetas/{$c->id}");
        }

        // 2) Pagos de préstamos atrasados
        foreach ($user->loans()->with('payments')->get() as $l) {
            $late = $l->payments->whereNull('paid_at')->filter(fn ($p) => $p->due_date->lt($today))->sum('amount');
            $take('atraso-'.$l->id, "Ponte al corriente en {$l->name}", 'Los atrasos generan intereses moratorios y afectan tu historial en Buró.', $late, 'mdi-alert-circle', '#DC2626', "/prestamos/{$l->id}");
        }

        // Gasto mensual promedio (últimos 3 meses completos) para el fondo de emergencia
        $from = $today->copy()->subMonths(3)->startOfMonth()->toDateString();
        $to = $today->copy()->subMonth()->endOfMonth()->toDateString();
        $avgMonth = ((float) $user->transactions()->where('type', 'gasto')->whereBetween('date', [$from, $to])->sum('amount')
            + InstallmentSpending::total($user, $from, $to)) / 3;
        $fund = $user->savingsGoals()->where('is_emergency_fund', true)->with('contributions')->get();
        $fundSaved = (float) $fund->sum(fn ($g) => $g->contributions->sum('amount'));

        // 3) Fondo de emergencia: primero un mes
        if ($avgMonth > 0) {
            $take('fondo-1', 'Fondo de emergencia: tu primer mes', 'Un mes de gastos apartado evita que una emergencia termine en la tarjeta.',
                $avgMonth - $fundSaved, 'mdi-shield-check', '#0F9D8A', '/metas');
        }

        // 4) Lo que viene en los próximos 4 meses y aún no está cubierto
        $limit = $today->copy()->addMonths(4);
        $user->annualEvents()->where('is_active', true)->where('type', 'gasto')->where('next_date', '<=', $limit->toDateString())->with('savings')->orderBy('next_date')->get()
            ->each(fn ($e) => $take('evento-'.$e->id, "Aparta para {$e->name}", 'Llega el '.$e->next_date->locale('es')->isoFormat('D [de] MMMM').'; así no sale de la tarjeta.',
                $e->amount - $e->savedAmount(), $e->icon ?: 'mdi-calendar-star', $e->color ?? '#7C3AED', '/eventos'));
        LifeAgenda::items($user, $limit)->filter(fn ($x) => ($x['amount'] ?? 0) > 0)->sortBy('date')
            ->each(fn ($x) => $take('agenda-'.$x['type'].$x['id'].$x['date'], "Aparta para {$x['name']}", 'Toca el '.Carbon::parse($x['date'])->locale('es')->isoFormat('D [de] MMMM').'.',
                (float) $x['amount'], $x['icon'], $x['color'] ?? '#475569', $x['link']));

        // 5) Préstamos caros (30% anual o más): abono a capital
        foreach ($user->loans()->with('payments')->get()->filter(fn ($l) => $l->annual_rate >= 30)->sortByDesc('annual_rate') as $l) {
            $sum = $l->summary();
            if ($sum['status'] === 'activo') {
                $take('abono-'.$l->id, "Abona a capital de {$l->name}", "Tasa de {$l->annual_rate}% anual: cada peso que abones deja de cobrar intereses.",
                    $sum['remaining_principal'], 'mdi-cash-fast', $l->color ?? '#D97706', "/prestamos/{$l->id}");
            }
        }

        // 6) Fondo de emergencia hasta 3 meses
        if ($avgMonth > 0) {
            $take('fondo-3', 'Fondo de emergencia: completa 3 meses', 'Lo recomendable es tener de 3 a 6 meses de gastos.',
                $avgMonth * 3 - max($fundSaved, $avgMonth), 'mdi-shield-check', '#0F9D8A', '/metas');
        }

        // 7) Metas con fecha
        $user->savingsGoals()->where('is_emergency_fund', false)->with('contributions')->get()
            ->map(fn ($g) => SavingsGoalController::present($g))->filter(fn ($g) => $g['remaining'] > 0)->sortBy('target_date')
            ->each(fn ($g) => $take('meta-'.$g['id'], "Meta: {$g['name']}", $g['target_date'] ? 'Para '.Carbon::parse($g['target_date'])->locale('es')->isoFormat('MMMM YYYY').'.' : 'Adelanta tu meta.',
                $g['remaining'], $g['icon'] ?: 'mdi-piggy-bank', $g['color'] ?? '#1E4FD8', '/metas'));

        // 8) Lo que sobre: para ti (sin culpa) y ahorro/inversión
        if ($left >= 1) {
            $treat = round(min($left, $amount * 0.10), 2);
            $take('gusto', 'Para ti', 'Disfrutar una parte también es parte del plan.', $treat, 'mdi-gift', '#DB2777');
            $take('ahorro', 'Ahorro o inversión', 'Lo que queda, a trabajar: CETES, pagaré o tu Afore (aportación voluntaria, que además es deducible).', $left, 'mdi-chart-line', '#16A34A');
        }

        return ['amount' => $amount, 'steps' => $steps, 'left' => $left, 'avg_month_expenses' => round($avgMonth, 2), 'emergency_saved' => round($fundSaved, 2)];
    }

    private function nextOccurrence(int $month, int $day): Carbon
    {
        $today = Carbon::today();
        $d = Carbon::create($today->year, $month, 1);
        $d->day(min($day, $d->daysInMonth));
        return $d->lt($today) ? $d->addYearNoOverflow() : $d;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:80',
            'type' => ['required', Rule::in(AnnualEvent::TYPES)],
            'next_date' => 'required|date',
            'amount' => 'required|numeric|gt:0',
            'repeats' => ['required', Rule::in(AnnualEvent::REPEATS)],
            'category_id' => ['nullable', $this->ownedExists('categories')],
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ]);
    }
}
