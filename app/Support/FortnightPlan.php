<?php

namespace App\Support;

use App\Http\Controllers\Api\SavingsGoalController;
use App\Models\AnnualEvent;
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
    /** Ajustes del usuario por "llave|fecha" (fecha "*" = para todas las quincenas). */
    private Collection $adjustments;

    public function __construct(User $user, ?Carbon $today = null)
    {
        $this->user = $user;
        $this->today = ($today ?? Carbon::today())->copy()->startOfDay();
        $this->sources = $user->incomeSources()->where('is_active', true)->with('account:id,name')->get();
        $this->adjustments = $user->fortnightAdjustments()->get()
            ->keyBy(fn ($a) => $a->item_key.'|'.($a->date?->toDateString() ?? '*'));
    }

    private function adjustment(string $key, ?string $date): ?\App\Models\FortnightAdjustment
    {
        return $this->adjustments->get($key.'|'.($date ?? '*'));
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
        $start = $this->currentStart();
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $next = RecurringPayment::nextFortnight($start);
            $out[] = [$start->copy(), $next->copy()->subDay()];
            $start = $next;
        }
        return $out;
    }

    /** Día de pago con el que empezó la quincena actual. */
    public function currentStart(): Carbon
    {
        [$p1, $p2] = $this->payDays();
        $m = $this->today->copy()->startOfMonth();
        $a = CreditCard::dayInMonth($m, $p1);
        $b = CreditCard::dayInMonth($m, $p2);
        return $this->today->gte($b) ? $b : ($this->today->gte($a) ? $a : CreditCard::dayInMonth($m->copy()->subMonth(), $p2));
    }

    /** En qué quincena cae una fecha: 0 = la actual (o antes), 1 = la siguiente... */
    public function periodIndex(Carbon $date): int
    {
        $start = $this->currentStart();
        $i = 0;
        while ($i < 200 && ($next = RecurringPayment::nextFortnight($start))->lte($date)) {
            $start = $next;
            $i++;
        }
        return $i;
    }

    /**
     * Cómo juntar el dinero de un gasto del año: lo que falta se reparte entre las quincenas
     * que quedan antes de la quincena del evento (en la actual: lo que toca menos lo que ya apartaste en ella).
     */
    public function eventSchedule(AnnualEvent $e): array
    {
        $start = $this->currentStart()->toDateString();
        $for = $e->next_date->toDateString();
        $rows = $e->savings->filter(fn ($s) => $s->for_date->toDateString() === $for);
        $saved = round($rows->sum('amount'), 2);
        $savedNow = round($rows->filter(fn ($s) => $s->date->toDateString() >= $start)->sum('amount'), 2);
        $k = $this->periodIndex($e->next_date);
        $remaining = max(0, round($e->amount - $saved, 2));
        $per = $k > 0 ? round(max(0, $e->amount - ($saved - $savedNow)) / $k, 2) : 0;
        $pendingNow = $k > 0 ? max(0, round($per - $savedNow, 2)) : 0;
        $perLater = $k > 1 ? round(max(0, $remaining - $pendingNow) / ($k - 1), 2) : 0;

        return ['index' => $k, 'saved' => $saved, 'saved_now' => $savedNow, 'remaining' => $remaining,
            'per_now' => $per, 'pending_now' => $pendingNow, 'per_later' => $perLater];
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
        $events = $this->user->annualEvents()->where('is_active', true)->with('savings')->get();
        $eventIncome = $events->where('type', 'ingreso')->filter(fn ($e) => $e->next_date->lte($limit))
            ->map(fn ($e) => ['event_id' => $e->id, 'source_id' => null, 'name' => $e->name, 'date' => $e->next_date->toDateString(),
                'amount' => $e->amount, 'account' => null, 'late' => $e->next_date->lt($this->today)]);
        $incomes = $incomes->concat($eventIncome)->sortBy('date')->values();
        $eventPlans = $events->where('type', 'gasto')->map(fn ($e) => ['event' => $e] + $this->eventSchedule($e))->values();
        $goals = $this->user->savingsGoals()->with('contributions')->get()
            ->map(fn ($g) => SavingsGoalController::present($g))->filter(fn ($g) => $g['monthly_needed'] > 0)->values();

        $out = [];
        foreach ($periods as $i => [$from, $to]) {
            $current = $i === 0;
            $days = $from->diffInDays($to) + 1;
            $inPeriod = fn ($date) => $date >= $from->toDateString() && $date <= $to->toDateString();

            // Ingresos
            $income = $incomes->filter(fn ($x) => $inPeriod($x['date']) || ($current && $x['date'] < $from->toDateString()))->values();
            $received = $current ? $this->receivedIncome($from) : ['total' => 0, 'items' => collect()];
            if ($current) {
                $income = $this->dropAlreadyReceived($income, $received['items']);
            }
            $incomeTotal = round($received['total'] + $income->sum('amount'), 2);

            // Compromisos (lo vencido de antes cae en la quincena actual)
            $inThis = $commitments->filter(fn ($x) => $inPeriod($x['date']) || ($current && $x['date'] < $from->toDateString()))
                ->map(fn ($x) => $x + ['overdue' => ! $x['skipped'] && $x['date'] < $this->today->toDateString()]);
            $skipped = $inThis->where('skipped', true)->sortBy('date')->values();
            $items = $inThis->where('skipped', false)->sortBy('date')->values();
            $eventRows = collect();
            foreach ($eventPlans as $ep) {
                $e = $ep['event'];
                if ($ep['index'] === $i) {
                    // Llega el gasto: lo apartado (y lo que se planea apartar) lo cubre; se paga solo lo que falte.
                    $covered = $i === 0 ? $ep['saved'] : min($e->amount, $ep['saved'] + $ep['pending_now'] + $ep['per_later'] * ($i - 1));
                    $uncovered = max(0, round($e->amount - $covered, 2));
                    $note = $uncovered <= 0 ? 'Cubierto con lo que apartas' : ($covered > 0 ? 'Ya tienes apartado $'.number_format($covered, 2) : null);
                    $items->push($this->item('evento', $e->name, $e->next_date->toDateString(), $uncovered > 0 ? $uncovered : $e->amount, $e->icon ?: 'mdi-calendar-star',
                        $e->color, '/eventos', ['via_saved' => $uncovered <= 0, 'ref_id' => $e->id, 'overdue' => $e->next_date->lt($this->today), 'note' => $note]));
                } elseif ($ep['index'] > $i) {
                    $target = $current ? $ep['per_now'] : $ep['per_later'];
                    $pending = $current ? $ep['pending_now'] : $ep['per_later'];
                    if ($target > 0 || $pending > 0) {
                        $eventRows->push(['id' => $e->id, 'name' => $e->name, 'icon' => $e->icon, 'color' => $e->color, 'date' => $e->next_date->toDateString(),
                            'target' => $target, 'done' => $current ? $ep['saved_now'] : 0, 'pending' => $pending]);
                    }
                }
            }
            $items = $items->sortBy('date')->values();
            $eventsPending = round($eventRows->sum('pending'), 2);
            $cashItems = $items->filter(fn ($x) => ! $x['via_card'] && empty($x['via_saved']) && $x['amount'] !== null);
            $committed = round($cashItems->sum('amount'), 2);

            // Súper
            $superAuto = $current && $openListTotal > 0 ? $openListTotal : round($superAvg * $days, 2);
            $superAdj = $this->adjustment('super', $from->toDateString()) ?? $this->adjustment('super', null);
            $superExpected = $superAdj ? round($superAdj->amount, 2) : $superAuto;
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
            $usualAuto = round($usual * $days, 2);
            $usualAdj = $this->adjustment('usual', $from->toDateString()) ?? $this->adjustment('usual', null);
            $usualTotal = $usualAdj ? round($usualAdj->amount, 2) : $usualAuto;
            $variableSpent = $current ? $this->variableSpent($from) : 0;
            $variableLeft = max(0, round($usualTotal - $variableSpent, 2));

            $free = round($incomeTotal - $spent - $committed - $super - $goalsPending - $eventsPending, 2);
            $freeAfterUsual = round($free - $variableLeft, 2);

            $out[] = [
                'index' => $i,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'days' => $days,
                'current' => $current,
                'income' => ['total' => $incomeTotal, 'received' => $received['total'], 'received_items' => $received['items']->values(), 'expected' => $income->values()],
                'items' => $items,
                'skipped' => $skipped,
                'committed' => $committed,
                'via_card' => round($items->where('via_card', true)->sum('amount'), 2),
                'no_amount' => $items->whereNull('amount')->count(),
                'super' => ['expected' => $superExpected, 'spent' => $superSpent, 'pending' => $super,
                    'source' => $superAdj ? 'ajuste' : ($current && $openListTotal > 0 ? 'lista' : ($superAvg > 0 ? 'promedio' : 'sin_datos')), 'list_id' => $current ? $openList?->id : null,
                    'auto' => $superAuto, 'adjusted' => (bool) $superAdj, 'adjusted_all' => $superAdj && ! $superAdj->date],
                'goals' => ['rows' => $goalRows, 'pending' => $goalsPending],
                'events' => ['rows' => $eventRows->values(), 'pending' => $eventsPending],
                'spent' => $spent,
                'usual' => ['total' => $usualTotal, 'spent' => $variableSpent, 'left' => $variableLeft, 'auto' => $usualAuto,
                    'adjusted' => (bool) $usualAdj, 'adjusted_all' => $usualAdj && ! $usualAdj->date],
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
                $adj = $this->adjustment("ingreso:{$s->id}", $d->toDateString());
                $amount = $adj && $adj->action === 'amount' ? round($adj->amount, 2) : $s->amount;
                $out->push(['source_id' => $s->id, 'name' => $s->name, 'date' => $d->toDateString(), 'amount' => $amount,
                    'account' => $s->account?->name, 'late' => $d->lt($this->today), 'key' => "ingreso:{$s->id}",
                    'adjusted' => $amount != $s->amount, 'original_amount' => $s->amount]);
            }
        }
        $accounts = $this->user->accounts()->pluck('name', 'id');
        $this->user->fortnightItems()->where('type', 'ingreso')->whereNull('transaction_id')->where('date', '<=', $to->toDateString())->get()
            ->each(fn ($x) => $out->push(['extra_id' => $x->id, 'source_id' => null, 'name' => $x->name, 'date' => $x->date->toDateString(), 'amount' => $x->amount,
                'account' => $accounts[$x->account_id] ?? null, 'late' => $x->date->lt($this->today), 'notes' => $x->notes,
                'extra' => $x->only(['id', 'name', 'amount', 'category_id', 'account_id', 'notes']) + ['date' => $x->date->toDateString()]]));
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
            if ($e['date'] > $this->today->toDateString() || ! empty($e['extra_id'])) {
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
                    'via_card' => (bool) $r->credit_card_id, 'ref_id' => $r->id, 'payable' => $n === 0, 'key' => "fijo:{$r->id}",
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
                    ['note' => 'Para no generar intereses', 'key' => "tarjeta:{$c->id}", 'ref_id' => $c->id, 'payable' => true]));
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
                        ['estimated' => true, 'note' => 'Estimado: '.implode(', ', $parts).'. Súmale lo que compres con ella.', 'key' => "tarjeta:{$c->id}", 'ref_id' => $c->id]));
                }
                $prevPay = $payK;
            }
        }

        // Préstamos
        foreach ($this->user->loans()->with('payments')->get() as $l) {
            $l->payments->whereNull('paid_at')->filter(fn ($p) => $p->due_date->lte($limit))
                ->each(fn ($p) => $out->push($this->item('prestamo', "Préstamo {$l->name}".($p->number ? " ({$p->number})" : ''), $p->due_date->toDateString(),
                    $p->amount, 'mdi-hand-coin', $l->color, "/prestamos/{$l->id}", ['ref_id' => $p->id, 'key' => "prestamo:{$p->id}", 'payable' => true])));
        }

        // Crédito de la casa pagado directo (el de nómina ya viene descontado del sueldo)
        foreach ($this->user->homes()->with(['mortgages' => fn ($q) => $q->where('is_active', true)])->get() as $h) {
            foreach ($h->mortgages->where('payment_method', 'directo') as $m) {
                $day = $m->start_date?->day ?? 1;
                for ($mo = $from->copy()->startOfMonth(); $mo->lte($limit); $mo->addMonth()) {
                    $d = CreditCard::dayInMonth($mo, $day);
                    if ($d->gte($from) && $d->gte($this->today) && $d->lte($limit)) {
                        $out->push($this->item('casa', 'Crédito de la casa · '.$h->name, $d->toDateString(), $m->payment, 'mdi-home-percent', $h->color, "/casa/{$h->id}", ['key' => "hipoteca:{$m->id}"]));
                    }
                }
            }
        }

        // Mi auto y Mi casa
        LifeAgenda::items($this->user, $limit)->each(fn ($x) => $out->push($this->item($x['type'], $x['name'], $x['date'], $x['amount'] !== null ? (float) $x['amount'] : null,
            $x['icon'], $x['color'], $x['link'], ['estimated' => $x['amount'] !== null, 'note' => $x['amount'] !== null ? 'Según lo que pagaste la última vez' : 'Sin monto: anota cuánto cuesta',
                'key' => $x['type'].':'.$x['id'].':'.substr(md5($x['name']), 0, 10)]))
        );

        // Gastos puntuales que agregaste al plan (los ya pagados viven en Movimientos)
        $cards = $this->user->creditCards()->pluck('name', 'id');
        $this->user->fortnightItems()->where('type', 'gasto')->whereNull('transaction_id')->where('date', '<=', $lim)->orderBy('date')->get()
            ->each(fn ($x) => $out->push($this->item('extra', $x->name, $x->date->toDateString(), $x->amount, 'mdi-cart-plus', '#0891B2', null, [
                'key' => "extra:{$x->id}", 'ref_id' => $x->id, 'payable' => true, 'extra' => $x->only(['id', 'name', 'amount', 'category_id', 'account_id', 'credit_card_id', 'notes']) + ['date' => $x->date->toDateString()],
                'via_card' => (bool) $x->credit_card_id,
                'note' => $x->credit_card_id ? 'Con tarjeta '.($cards[$x->credit_card_id] ?? '').': súmalo a su pago' : $x->notes,
            ])));

        return $out->map(fn ($x) => $this->applyAdjustment($x))->filter(fn ($x) => $x['date'] <= $lim)->values();
    }

    /** Aplica a un renglón lo que cambiaste para esa fecha: otro monto, otra quincena o no contemplarlo. */
    private function applyAdjustment(array $x): array
    {
        $x['orig_date'] = $x['date'];
        $x['adjusted'] = false;
        $x['skipped'] = false;
        $adj = empty($x['key']) ? null : $this->adjustment($x['key'], $x['date']);
        if (! $adj) return $x;
        $x['adjustment'] = $adj->action;
        if ($adj->action === 'amount') {
            $x['original_amount'] = $x['amount'];
            $x['amount'] = round($adj->amount, 2);
            $x['adjusted'] = true;
            $x['estimated'] = false;
        } elseif ($adj->action === 'move' && $adj->move_to) {
            $x['date'] = $adj->move_to->toDateString();
            $x['adjusted'] = true;
            if ($adj->amount !== null) {
                $x['original_amount'] = $x['amount'];
                $x['amount'] = round($adj->amount, 2);
            }
        } elseif ($adj->action === 'skip') {
            $x['skipped'] = true;
        }
        return $x;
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
        $linked = ['vehicle_services', 'vehicle_fuel_logs', 'vehicle_documents', 'home_services', 'home_utility_bills', 'home_documents', 'home_project_expenses', 'shopping_list_tickets', 'annual_event_logs'];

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
