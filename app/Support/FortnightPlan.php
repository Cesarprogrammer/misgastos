<?php

namespace App\Support;

use App\Http\Controllers\Api\SavingsGoalController;
use App\Models\CreditCard;
use App\Models\IncomeSource;
use App\Models\Installment;
use App\Models\RecurringPayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Plan de la quincena: lo que te entra, lo que ya tienes comprometido y lo que te queda libre,
 * para la quincena actual y las siguientes.
 *
 * Una quincena va de un día de pago al día anterior al siguiente pago (ej. del 15 al 29).
 * En la actual, "libre" = ingresos − lo que ya salió de tus cuentas − lo pendiente − súper − metas.
 */
class FortnightPlan
{
    private User $user;
    private Carbon $today;
    private Collection $sources;

    public function __construct(User $user, ?Carbon $today = null)
    {
        $this->user = $user;
        $this->today = ($today ?? Carbon::today())->copy()->startOfDay();
        $this->sources = $user->incomeSources()->where('is_active', true)->with('account:id,name')->get();
    }

    public static function build(User $user, int $count = 6, ?Carbon $today = null): array
    {
        return (new self($user, $today))->run($count);
    }

    // ---------------- Quincenas ----------------

    /** Días de pago [p1, p2] del mes: los del sueldo quincenal, o 15 y 30. */
    public function payDays(): array
    {
        $q = $this->sources->where('frequency', 'quincenal')->sortByDesc('amount')->first();
        if (! $q) {
            return [15, 30];
        }
        $d = $q->next_date->day;
        if ($d === $q->next_date->daysInMonth && $d >= 28) {
            $d = 30; // "fin de mes"
        }
        return $d <= 15 ? [$d, $d + 15] : [$d - 15, $d];
    }

    /** Las quincenas: la actual y las $count − 1 siguientes, como [from, to]. */
    public function periods(int $count): array
    {
        [$p1, $p2] = $this->payDays();
        $m = $this->today->copy()->startOfMonth();
        $a = CreditCard::dayInMonth($m, $p1);
        $b = CreditCard::dayInMonth($m, $p2);
        $start = $this->today->gte($b) ? $b : ($this->today->gte($a) ? $a : CreditCard::dayInMonth($m->copy()->subMonth(), $p2));

        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $next = RecurringPayment::nextFortnight($start);
            $out[] = [$start->copy(), $next->copy()->subDay()];
            $start = $next;
        }
        return $out;
    }

    // ---------------- Plan ----------------

    public function run(int $count): array
    {
        $periods = $this->periods($count);
        $limit = end($periods)[1];
        $first = $periods[0][0];

        $commitments = $this->commitments($first, $limit);
        $incomes = $this->incomes($first, $limit);
        $usual = $this->usualSpending($first);
        $superAvg = $this->superAverage($first);
        $openList = $this->user->shoppingLists()->where('status', '!=', 'cerrada')->latest('id')->first();
        $openListTotal = $openList ? $openList->load('items')->totals()['estimated'] : 0;
        $goals = $this->user->savingsGoals()->with('contributions')->get()
            ->map(fn ($g) => SavingsGoalController::present($g))->filter(fn ($g) => $g['monthly_needed'] > 0)->values();

        $out = [];
        foreach ($periods as $i => [$from, $to]) {
            $current = $i === 0;
            $days = $from->diffInDays($to) + 1;
            $inPeriod = fn ($date) => $date >= $from->toDateString() && $date <= $to->toDateString();

            // Ingresos
            $income = $incomes->filter(fn ($x) => $inPeriod($x['date']))->values();
            $received = $current ? $this->receivedIncome($from) : ['total' => 0, 'items' => collect()];
            if ($current) {
                $income = $this->dropAlreadyReceived($income, $received['items']);
            }
            $incomeTotal = round($received['total'] + $income->sum('amount'), 2);

            // Compromisos (lo vencido de antes cae en la quincena actual)
            $items = $commitments->filter(fn ($x) => $inPeriod($x['date']) || ($current && $x['date'] < $from->toDateString()))
                ->map(fn ($x) => $x + ['overdue' => $x['date'] < $this->today->toDateString()])
                ->sortBy('date')->values();
            $cashItems = $items->filter(fn ($x) => ! $x['via_card'] && $x['amount'] !== null);
            $committed = round($cashItems->sum('amount'), 2);

            // Súper
            $superExpected = $current && $openListTotal > 0 ? $openListTotal : round($superAvg * $days, 2);
            $superSpent = $current ? $this->spentInCategory('Supermercado', $from) : 0;
            $super = max(0, round($superExpected - $superSpent, 2));

            // Metas
            $goalRows = $goals->map(function ($g) use ($current, $from, $to) {
                $target = round($g['monthly_needed'] / 2, 2);
                $done = $current ? round(collect($g['contributions'])->filter(fn ($c) => $c['date'] >= $from->toDateString() && $c['date'] <= $to->toDateString())->sum('amount'), 2) : 0;
                return ['id' => $g['id'], 'name' => $g['name'], 'color' => $g['color'], 'icon' => $g['icon'], 'target' => $target, 'done' => $done, 'pending' => max(0, round($target - $done, 2))];
            })->values();
            $goalsPending = round($goalRows->sum('pending'), 2);

            // Lo que ya salió de tus cuentas (solo la actual) y gasto del día a día
            $spent = $current ? $this->cashOut($from) : 0;
            $usualTotal = round($usual * $days, 2);
            $variableSpent = $current ? $this->variableSpent($from) : 0;
            $variableLeft = max(0, round($usualTotal - $variableSpent, 2));

            $free = round($incomeTotal - $spent - $committed - $super - $goalsPending, 2);
            $freeAfterUsual = round($free - $variableLeft, 2);

            $out[] = [
                'index' => $i,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'days' => $days,
                'current' => $current,
                'income' => ['total' => $incomeTotal, 'received' => $received['total'], 'received_items' => $received['items']->values(), 'expected' => $income->values()],
                'items' => $items,
                'committed' => $committed,
                'via_card' => round($items->where('via_card', true)->sum('amount'), 2),
                'no_amount' => $items->whereNull('amount')->count(),
                'super' => ['expected' => $superExpected, 'spent' => $superSpent, 'pending' => $super,
                    'source' => $current && $openListTotal > 0 ? 'lista' : ($superAvg > 0 ? 'promedio' : 'sin_datos'), 'list_id' => $current ? $openList?->id : null],
                'goals' => ['rows' => $goalRows, 'pending' => $goalsPending],
                'spent' => $spent,
                'usual' => ['total' => $usualTotal, 'spent' => $variableSpent, 'left' => $variableLeft],
                'free' => $free,
                'free_after_usual' => $freeAfterUsual,
                'status' => $free < 0 ? 'deficit' : ($freeAfterUsual < 0 ? 'justa' : 'ok'),
            ];
        }

        $this->flagHeavy($out);

        return [
            'today' => $this->today->toDateString(),
            'pay_days' => $this->payDays(),
            'has_income' => $this->sources->isNotEmpty(),
            'sources' => $this->sources->map(fn (IncomeSource $s) => $s->toArray() + ['monthly' => $s->monthlyEquivalent()])->values(),
            'available_now' => $this->availableNow(),
            'usual_per_day' => round($usual, 2),
            'super_per_day' => round($superAvg, 2),
            'periods' => $out,
            'alerts' => $this->alerts($out),
        ];
    }

    // ---------------- Ingresos ----------------

    /** Pagos de tus ingresos fijos aún no registrados. */
    private function incomes(Carbon $from, Carbon $to): Collection
    {
        $out = collect();
        foreach ($this->sources as $s) {
            foreach ($s->occurrences($from, $to) as $d) {
                $out->push(['source_id' => $s->id, 'name' => $s->name, 'date' => $d->toDateString(), 'amount' => $s->amount,
                    'account' => $s->account?->name, 'late' => $d->lt($this->today)]);
            }
        }
        return $out->sortBy('date')->values();
    }

    private function receivedIncome(Carbon $from): array
    {
        $items = $this->user->transactions()->where('type', 'ingreso')
            ->whereBetween('date', [$from->toDateString(), $this->today->toDateString()])
            ->with('category:id,name,color,icon')->orderBy('date')->get()
            ->map(fn ($t) => ['id' => $t->id, 'date' => $t->date->toDateString(), 'description' => $t->description ?: ($t->category?->name ?? 'Ingreso'), 'amount' => (float) $t->amount]);
        return ['total' => round($items->sum('amount'), 2), 'items' => $items];
    }

    /**
     * Si ya registraste el sueldo como movimiento sin usar "Ya me pagaron", no se cuenta dos veces:
     * un ingreso desde 3 días antes de la fecha, por ±25% del monto, cubre ese pago.
     */
    private function dropAlreadyReceived(Collection $expected, Collection $received): Collection
    {
        $used = [];
        return $expected->reject(function ($e) use ($received, &$used) {
            if ($e['date'] > $this->today->toDateString()) {
                return false;
            }
            $from = Carbon::parse($e['date'])->subDays(3)->toDateString();
            $match = $received->first(fn ($r) => ! in_array($r['id'], $used, true) && $r['date'] >= $from
                && abs($r['amount'] - $e['amount']) <= $e['amount'] * 0.25);
            if ($match) {
                $used[] = $match['id'];
                return true;
            }
            return false;
        })->values();
    }

    // ---------------- Compromisos ----------------

    private function item(string $kind, string $name, string $date, ?float $amount, string $icon, ?string $color, ?string $link, array $extra = []): array
    {
        return $extra + ['kind' => $kind, 'name' => $name, 'date' => $date, 'amount' => $amount === null ? null : round($amount, 2), 'icon' => $icon,
            'color' => $color, 'link' => $link, 'via_card' => false, 'estimated' => false, 'note' => null];
    }

    private function commitments(Carbon $from, Carbon $limit): Collection
    {
        $out = collect();
        $lim = $limit->toDateString();

        // Pagos fijos (los que se cargan a tarjeta se pagan después, con la tarjeta)
        $recurring = $this->user->recurringPayments()->where('is_active', true)->with('creditCard:id,name')->get();
        $cardCharges = [];
        foreach ($recurring as $r) {
            for ($d = $r->next_date->copy(), $n = 0; $d->lte($limit) && $n < 120; $d = $r->advance($d), $n++) {
                if ($r->credit_card_id) {
                    $cardCharges[$r->credit_card_id][] = ['date' => $d->toDateString(), 'amount' => $r->amount];
                }
                $out->push($this->item('fijo', $r->name, $d->toDateString(), $r->amount, 'mdi-calendar-sync', '#5E35B1', '/pagos-fijos', [
                    'via_card' => (bool) $r->credit_card_id, 'ref_id' => $r->id, 'payable' => $n === 0,
                    'note' => $r->credit_card_id ? 'Se carga a '.$r->creditCard?->name : null,
                ]));
            }
        }

        // Tarjetas: el pago que viene (real) y los siguientes (estimados con meses sin intereses y cargos fijos)
        foreach ($this->user->creditCards()->get() as $c) {
            $s = $c->summary();
            if (! $c->is_active && $s['debt'] < 0.01) continue;
            $pay = Carbon::parse($s['next_payment']);
            if ($s['no_interest_payment'] > 0) {
                $out->push($this->item('tarjeta', "Pago tarjeta {$c->name}", $pay->toDateString(), $s['no_interest_payment'], 'mdi-credit-card', $c->color, "/tarjetas/{$c->id}",
                    ['note' => 'Para no generar intereses']));
            }
            $cut = Carbon::parse($s['statement_cut']);
            $prevPay = $pay;
            for ($k = 2; $k <= 4; $k++) {
                $prevCut = $cut;
                $cut = CreditCard::dayInMonth($cut->copy()->startOfMonth()->addMonth(), $c->cut_day);
                $payK = $c->paymentDateForCut($cut);
                if ($payK->gt($limit)) break;
                $msi = (float) Installment::whereHas('plan', fn ($q) => $q->where('credit_card_id', $c->id))->whereNull('paid_at')
                    ->where('due_date', '>', $prevPay->toDateString())->where('due_date', '<=', $payK->toDateString())->sum('amount');
                $fixed = collect($cardCharges[$c->id] ?? [])->filter(fn ($x) => $x['date'] > $prevCut->toDateString() && $x['date'] <= $cut->toDateString())->sum('amount');
                $amount = round($msi + $fixed + ($k === 2 ? $s['period_charges'] : 0), 2);
                if ($amount > 0) {
                    $parts = array_filter([$k === 2 && $s['period_charges'] > 0 ? 'compras ya hechas' : null, $msi > 0 ? 'meses sin intereses' : null, $fixed > 0 ? 'pagos fijos' : null]);
                    $out->push($this->item('tarjeta', "Pago tarjeta {$c->name}", $payK->toDateString(), $amount, 'mdi-credit-card', $c->color, "/tarjetas/{$c->id}",
                        ['estimated' => true, 'note' => 'Estimado: '.implode(', ', $parts).'. Súmale lo que compres con ella.']));
                }
                $prevPay = $payK;
            }
        }

        // Préstamos
        foreach ($this->user->loans()->with('payments')->get() as $l) {
            $l->payments->whereNull('paid_at')->filter(fn ($p) => $p->due_date->lte($limit))
                ->each(fn ($p) => $out->push($this->item('prestamo', "Préstamo {$l->name}".($p->number ? " ({$p->number})" : ''), $p->due_date->toDateString(),
                    $p->amount, 'mdi-hand-coin', $l->color, "/prestamos/{$l->id}", ['ref_id' => $p->id])));
        }

        // Crédito de la casa pagado directo (el de nómina ya viene descontado del sueldo)
        foreach ($this->user->homes()->with(['mortgages' => fn ($q) => $q->where('is_active', true)])->get() as $h) {
            foreach ($h->mortgages->where('payment_method', 'directo') as $m) {
                $day = $m->start_date?->day ?? 1;
                for ($mo = $from->copy()->startOfMonth(); $mo->lte($limit); $mo->addMonth()) {
                    $d = CreditCard::dayInMonth($mo, $day);
                    if ($d->gte($from) && $d->gte($this->today) && $d->lte($limit)) {
                        $out->push($this->item('casa', 'Crédito de la casa · '.$h->name, $d->toDateString(), $m->payment, 'mdi-home-percent', $h->color, "/casa/{$h->id}"));
                    }
                }
            }
        }

        // Mi auto y Mi casa
        LifeAgenda::items($this->user, $limit)->each(fn ($x) => $out->push($this->item($x['type'], $x['name'], $x['date'], $x['amount'] !== null ? (float) $x['amount'] : null,
            $x['icon'], $x['color'], ($x['type'] === 'vehiculo' ? '/autos/' : '/casa/').$x['id'], ['estimated' => $x['amount'] !== null, 'note' => $x['amount'] !== null ? 'Según lo que pagaste la última vez' : 'Sin monto: anota cuánto cuesta']))
        );

        return $out->filter(fn ($x) => $x['date'] <= $lim)->values();
    }

    // ---------------- Gastos ----------------

    /** Lo que ya salió de tus cuentas desde $from (gastos con cuenta y pagos de tarjeta). */
    private function cashOut(Carbon $from): float
    {
        return round((float) $this->user->transactions()
            ->whereBetween('date', [$from->toDateString(), $this->today->toDateString()])
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('type', 'gasto')->whereNotNull('account_id'))->orWhere('type', 'pago_tarjeta'))
            ->sum('amount'), 2);
    }

    private function spentInCategory(string $name, Carbon $from): float
    {
        $id = $this->user->categories()->where('name', $name)->value('id');
        if (! $id) return 0;
        return round((float) $this->user->transactions()->where('type', 'gasto')->where('category_id', $id)
            ->whereBetween('date', [$from->toDateString(), $this->today->toDateString()])->sum('amount'), 2);
    }

    /** Promedio diario en el súper (últimos 90 días). */
    private function superAverage(Carbon $before): float
    {
        $id = $this->user->categories()->where('name', 'Supermercado')->value('id');
        if (! $id) return 0;
        $start = $this->historyStart($before);
        if (! $start) return 0;
        $total = (float) $this->user->transactions()->where('type', 'gasto')->where('category_id', $id)
            ->whereBetween('date', [$start->toDateString(), $before->copy()->subDay()->toDateString()])->sum('amount');
        return $total / max(1, $start->diffInDays($before));
    }

    /**
     * Gasto del día a día: lo que no es pago fijo, súper, deuda, ahorro ni gasto de Mi auto / Mi casa ligado.
     * Promedio diario de los últimos 90 días (o desde tu primer movimiento, si llevas menos).
     */
    private function usualSpending(Carbon $before): float
    {
        $start = $this->historyStart($before);
        if (! $start) return 0;
        $total = (float) $this->variableQuery($start, $before->copy()->subDay())->sum('transactions.amount');
        return $total / max(1, $start->diffInDays($before));
    }

    private function variableSpent(Carbon $from): float
    {
        return round((float) $this->variableQuery($from, $this->today)->sum('transactions.amount'), 2);
    }

    /** Inicio del historial a promediar: 90 días antes, o el primer gasto si es más reciente (mínimo 14 días de datos). */
    private function historyStart(Carbon $before): ?Carbon
    {
        $first = $this->user->transactions()->where('type', 'gasto')->where('date', '<', $before->toDateString())->min('date');
        if (! $first) return null;
        $first = Carbon::parse($first);
        $start = $before->copy()->subDays(90);
        $start = $first->gt($start) ? $first : $start;
        return $start->diffInDays($before) >= 14 ? $start : null;
    }

    private function variableQuery(Carbon $from, Carbon $to)
    {
        $excludedCats = $this->user->categories()
            ->where(fn ($q) => $q->where('classification', 'ahorro')->orWhere('name', 'Supermercado'))->pluck('id');
        $fixed = $this->user->recurringPayments()->get(['name', 'category_id']);
        $linked = ['vehicle_services', 'vehicle_fuel_logs', 'vehicle_documents', 'home_services', 'home_utility_bills', 'home_documents', 'home_project_expenses', 'shopping_list_tickets'];

        return $this->user->transactions()->where('transactions.type', 'gasto')->whereNull('transactions.loan_id')
            ->whereBetween('transactions.date', [$from->toDateString(), $to->toDateString()])
            ->where(fn ($q) => $q->whereNull('transactions.category_id')->orWhereNotIn('transactions.category_id', $excludedCats))
            ->when($fixed->isNotEmpty(), fn ($q) => $q->where(function ($w) use ($fixed) {
                foreach ($fixed as $r) {
                    // NOT (descripción = nombre Y categoría = la del pago fijo), cuidando los NULL de SQL
                    $w->where(fn ($x) => $x->whereNull('transactions.description')->orWhere('transactions.description', '<>', $r->name)
                        ->when($r->category_id, fn ($y) => $y->orWhereNull('transactions.category_id')->orWhere('transactions.category_id', '<>', $r->category_id)));
                }
            }))
            ->where(function ($q) use ($linked) {
                foreach ($linked as $t) {
                    $q->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from($t)->whereColumn("$t.transaction_id", 'transactions.id'));
                }
            });
    }

    /** Dinero disponible hoy en efectivo y débito. */
    private function availableNow(): float
    {
        return round($this->user->accounts()->where('is_active', true)->whereIn('type', ['efectivo', 'debito'])->get()
            ->sum(fn ($a) => $a->currentBalance()), 2);
    }

    // ---------------- Avisos ----------------

    /** Quincena pesada: compromisos 30% arriba del promedio de las quincenas del plan. */
    private function flagHeavy(array &$periods): void
    {
        $avg = round(collect($periods)->avg('committed') ?? 0, 2);
        foreach ($periods as &$p) {
            $p['heavy'] = $avg > 0 && $p['committed'] > $avg * 1.3 && $p['committed'] - $avg >= 500;
            $p['avg_committed'] = $avg;
            $p['top_items'] = $p['heavy'] ? $p['items']->where('via_card', false)->whereNotNull('amount')->sortByDesc('amount')->take(3)->pluck('name')->values() : [];
        }
    }

    private function alerts(array $periods): array
    {
        $out = [];
        $label = fn ($p) => Carbon::parse($p['from'])->locale('es')->isoFormat('D MMM').' – '.Carbon::parse($p['to'])->locale('es')->isoFormat('D MMM');
        $cur = $periods[0];

        if (! $this->sources->count()) {
            // Sin sueldo registrado, los avisos de "no alcanza" no dicen nada útil.
            return [['type' => 'info', 'icon' => 'mdi-cash-plus', 'text' => 'Agrega tu sueldo (cuánto y cada cuándo te pagan) para calcular lo que te queda libre cada quincena.']];
        }
        $pendingNow = $cur['committed'] + $cur['super']['pending'];
        $comingIn = collect($cur['income']['expected'])->sum('amount');
        $available = $this->availableNow();
        if ($pendingNow > 0 && $available + $comingIn < $pendingNow) {
            $out[] = ['type' => 'error', 'icon' => 'mdi-cash-remove', 'text' => 'Antes de tu próximo pago necesitas $'.number_format($pendingNow, 2)
                .' y tienes $'.number_format($available + $comingIn, 2).' (en cuentas'.($comingIn > 0 ? ' más lo que te falta cobrar' : '').'). Te faltarían $'.number_format($pendingNow - $available - $comingIn, 2).'.'];
        }
        foreach ($periods as $p) {
            if ($p['status'] === 'deficit') {
                $out[] = ['type' => 'error', 'icon' => 'mdi-alert-octagon', 'text' => 'Quincena '.$label($p).': tus compromisos superan tus ingresos por $'.number_format(-$p['free'], 2).'.'];
            } elseif ($p['heavy']) {
                $out[] = ['type' => 'warning', 'icon' => 'mdi-weight', 'text' => 'Quincena '.$label($p).' viene pesada ($'.number_format($p['committed'], 2).' en pagos'
                    .(count($p['top_items']) ? ': '.implode(', ', $p['top_items']->all()) : '').'). Aparta desde antes.'];
            } elseif (! $p['current'] && $p['status'] === 'justa') {
                $out[] = ['type' => 'info', 'icon' => 'mdi-scale-unbalanced', 'text' => 'Quincena '.$label($p).': después de pagos y tu gasto normal no te alcanza; recorta gastos o aparta antes.'];
            }
        }
        return array_slice($out, 0, 6);
    }
}
