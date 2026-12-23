<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CreditCard;
use App\Models\Installment;
use App\Support\InstallmentSpending;
use App\Support\LifeAgenda;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $today = Carbon::today();
        $start = $request->filled('month')
            ? Carbon::createFromFormat('Y-m-d', $request->month.'-01')->startOfMonth()
            : $today->copy()->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $prevStart = $start->copy()->subMonth()->startOfMonth();
        $prevEnd = $prevStart->copy()->endOfMonth();

        // ---- Patrimonio ----
        // Las cuentas/tarjetas desactivadas siguen contando mientras tengan saldo o deuda;
        // si no, el patrimonio "mejoraría" solo por desactivarlas.
        $accounts = $user->accounts()->get()
            ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'type' => $a->type, 'color' => $a->color, 'icon' => $a->icon,
                'is_active' => (bool) $a->is_active, 'balance' => $a->currentBalance()])
            ->filter(fn ($a) => $a['is_active'] || abs($a['balance']) >= 0.01)->values();
        $cardSummaries = $user->creditCards()->get()
            ->map(fn (CreditCard $c) => ['card' => $c, 'summary' => $c->summary()])
            ->filter(fn ($x) => $x['card']->is_active || abs($x['summary']['debt']) >= 0.01)->values();
        $cards = $cardSummaries->pluck('card');
        $goals = $user->savingsGoals()->with('contributions')->get()->map(fn ($g) => SavingsGoalController::present($g));

        $balance = round($accounts->sum('balance'), 2);
        $cardDebt = round($cardSummaries->sum(fn ($x) => $x['summary']['debt']), 2);
        $goalsSaved = round($goals->sum('saved'), 2);
        $totalLimit = round($cards->sum('credit_limit'), 2);

        // Préstamos activos
        $loans = $user->loans()->with('payments')->get()
            ->map(fn ($l) => ['loan' => $l, 'summary' => $l->summary()])
            ->filter(fn ($x) => $x['summary']['status'] === 'activo')->values();
        $loanDebt = round($loans->sum(fn ($x) => $x['summary']['remaining_principal']), 2);

        // ---- Mes actual vs anterior ----
        $month = $this->incomeExpense($user, $start, $end);
        $prev = $this->incomeExpense($user, $prevStart, $prevEnd);
        $savingsRate = $month['ingresos'] > 0 ? round(($month['ingresos'] - $month['gastos']) / $month['ingresos'] * 100, 1) : 0;

        // Gastos por categoría del mes
        $byCategory = $user->transactions()->where('transactions.type', 'gasto')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->groupBy('categories.id', 'categories.name', 'categories.color', 'categories.icon', 'categories.classification')
            ->selectRaw("categories.id, COALESCE(categories.name, 'Sin categoría') AS name, COALESCE(categories.color, '#9E9E9E') AS color,
                         categories.icon, categories.classification, SUM(transactions.amount) AS total")
            ->orderByDesc('total')->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'color' => $r->color, 'icon' => $r->icon, 'classification' => $r->classification, 'total' => round((float) $r->total, 2)]);
        $byCategory = $this->withInstallments($user, $byCategory, $start, $end);

        // Regla 50/30/20 (sobre ingresos del mes). Las mensualidades a meses cuentan en la clasificación de su categoría.
        $rule = ['necesidad' => 0, 'deseo' => 0, 'ahorro' => 0];
        foreach ($byCategory as $c) {
            $rule[$c['classification'] ?? 'deseo'] += $c['total'];
        }
        $rule = array_map(fn ($v) => round($v, 2), $rule);

        // ---- Tendencia últimos 6 meses ----
        $trendStart = $start->copy()->subMonths(5)->startOfMonth();
        $rows = $user->transactions()->whereIn('type', ['ingreso', 'gasto'])
            ->whereBetween('date', [$trendStart->toDateString(), $end->toDateString()])
            ->selectRaw("YEAR(date) AS y, MONTH(date) AS m,
                SUM(CASE WHEN type='ingreso' THEN amount ELSE 0 END) AS ingresos,
                SUM(CASE WHEN type='gasto' THEN amount ELSE 0 END) AS gastos")
            ->groupByRaw('YEAR(date), MONTH(date)')->get()
            ->keyBy(fn ($r) => sprintf('%04d-%02d', $r->y, $r->m));
        $msiTrend = InstallmentSpending::byMonth($user, $trendStart->toDateString(), $end->toDateString());
        $trend = [];
        for ($d = $trendStart->copy(); $d->lte($start); $d->addMonth()) {
            $k = $d->format('Y-m');
            $trend[] = ['month' => $k, 'ingresos' => round((float) ($rows[$k]->ingresos ?? 0), 2), 'gastos' => round((float) ($rows[$k]->gastos ?? 0) + ($msiTrend[$k] ?? 0), 2)];
        }

        // ---- Fondo de emergencia ----
        $last3 = $user->transactions()->where('type', 'gasto')
            ->whereBetween('date', [$today->copy()->subMonths(3)->startOfMonth()->toDateString(), $today->copy()->subMonth()->endOfMonth()->toDateString()])
            ->sum('amount');
        $last3 += InstallmentSpending::total($user, $today->copy()->subMonths(3)->startOfMonth()->toDateString(), $today->copy()->subMonth()->endOfMonth()->toDateString());
        $avgMonthlyExpense = round((float) $last3 / 3, 2);
        if ($avgMonthlyExpense <= 0) {
            $avgMonthlyExpense = $month['gastos'];
        }
        $emergencySaved = round($goals->where('is_emergency_fund', true)->sum('saved'), 2);
        $emergencyMonths = $avgMonthlyExpense > 0 ? round($emergencySaved / $avgMonthlyExpense, 1) : 0;

        // ---- Próximos pagos (30 días) ----
        $limit = $today->copy()->addDays(30);
        $upcoming = collect();
        foreach ($cardSummaries as ['card' => $c, 'summary' => $s]) {
            if ($s['debt'] > 0 && Carbon::parse($s['next_payment'])->lte($limit)) {
                $upcoming->push(['type' => 'tarjeta', 'name' => "Pago tarjeta {$c->name}", 'date' => $s['next_payment'],
                    'amount' => $s['no_interest_payment'], 'color' => $c->color, 'icon' => 'mdi-credit-card', 'id' => $c->id]);
            }
        }
        $user->recurringPayments()->where('is_active', true)->where('next_date', '<=', $limit->toDateString())->get()
            ->each(fn ($r) => $upcoming->push(['type' => 'recurrente', 'name' => $r->name, 'date' => $r->next_date->toDateString(),
                'amount' => $r->amount, 'color' => '#5E35B1', 'icon' => 'mdi-calendar-sync', 'id' => $r->id, 'remind_days' => $r->remind_days]));
        foreach ($loans as ['loan' => $l]) {
            $l->payments->whereNull('paid_at')->filter(fn ($p) => $p->due_date->lte($limit))
                ->each(fn ($p) => $upcoming->push(['type' => 'prestamo', 'name' => "Préstamo {$l->name}".($p->number ? " ({$p->number})" : ''),
                    'date' => $p->due_date->toDateString(), 'amount' => $p->amount, 'color' => $l->color, 'icon' => 'mdi-hand-coin', 'id' => $l->id]));
        }
        // Mi auto y Mi casa: documentos por vencer, mantenimientos que tocan y cuándo pedir gas.
        LifeAgenda::items($user, $limit)->each(fn ($i) => $upcoming->push($i));
        $upcoming = $upcoming->sortBy('date')->values();

        $installmentsThisMonth = Installment::whereHas('plan', fn ($q) => $q->where('user_id', $user->id))
            ->whereNull('paid_at')->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])->sum('amount');

        // ---- Presupuestos ----
        $budgets = BudgetController::withSpending($user, $start->format('Y-m'));

        // ---- Indicadores y consejos ----
        $utilization = $totalLimit > 0 ? round($cardDebt / $totalLimit * 100, 1) : 0;
        $monthlyDebtPayments = round($cardSummaries->sum(fn ($x) => $x['summary']['monthly_installments'])
            + $loans->sum(fn ($x) => $x['summary']['monthly_equivalent']), 2);
        $debtToIncome = $month['ingresos'] > 0 ? round($monthlyDebtPayments / $month['ingresos'] * 100, 1) : null;

        $tips = $this->tips($savingsRate, $utilization, $emergencyMonths, $budgets, $cardSummaries, $month, $prev, $rule, $debtToIncome, $loans);

        // Descuadres entre el saldo real anotado y el sistema: van primero para que se vean.
        $mismatch = [];
        foreach ($user->accounts()->where('is_active', true)->has('checks')->get() as $a) {
            $r = $a->reconciliation();
            if ($r['difference'] <= -0.01) {
                $mismatch[] = ['type' => 'error', 'icon' => 'mdi-scale-unbalanced', 'text' => "Déficit de $".number_format(-$r['difference'], 2)
                    ." en {$a->name}: tu saldo real es menor que tus registros. Revisa si te faltó anotar algún gasto."];
            } elseif ($r['difference'] >= 0.01) {
                $mismatch[] = ['type' => 'warning', 'icon' => 'mdi-scale-unbalanced', 'text' => "Sobrante de $".number_format($r['difference'], 2)
                    ." en {$a->name}: tu saldo real es mayor que tus registros. Revisa si falta un ingreso o hay un gasto duplicado."];
            }
        }
        $tips = array_slice(array_merge($mismatch, $tips), 0, 8 + count($mismatch));
        $score = $this->healthScore($savingsRate, $utilization, $emergencyMonths, $budgets, $debtToIncome, $month['ingresos'] > 0);

        return [
            'month' => $start->format('Y-m'),
            'net_worth' => round($balance - $cardDebt - $loanDebt, 2), // las metas son dinero apartado dentro de tus cuentas: ya está en $balance
            'balance' => $balance,
            'card_debt' => $cardDebt,
            'loan_debt' => $loanDebt,
            'loans' => $loans->map(fn ($x) => ['id' => $x['loan']->id, 'name' => $x['loan']->name, 'color' => $x['loan']->color] + $x['summary'])->values(),
            'credit_limit' => $totalLimit,
            'utilization' => $utilization,
            'goals_saved' => $goalsSaved,
            'income' => $month['ingresos'],
            'expenses' => $month['gastos'],
            'prev_income' => $prev['ingresos'],
            'prev_expenses' => $prev['gastos'],
            'savings_rate' => $savingsRate,
            'installments_this_month' => round((float) $installmentsThisMonth, 2),
            'monthly_debt_payments' => $monthlyDebtPayments,
            'debt_to_income' => $debtToIncome,
            'accounts' => $accounts->values(),
            'cards' => $cardSummaries->map(fn ($x) => ['id' => $x['card']->id, 'name' => $x['card']->name, 'color' => $x['card']->color,
                'last_four' => $x['card']->last_four, 'credit_limit' => $x['card']->credit_limit] + $x['summary'])->values(),
            'by_category' => $byCategory->values(),
            'rule_50_30_20' => $rule,
            'trend' => $trend,
            'emergency' => ['avg_monthly_expense' => $avgMonthlyExpense, 'saved' => $emergencySaved, 'months' => $emergencyMonths],
            'upcoming' => $upcoming,
            'budgets' => $budgets,
            'goals' => $goals->values(),
            'recent' => $user->transactions()->with('category:id,name,color,icon', 'account:id,name', 'creditCard:id,name', 'toAccount:id,name')
                ->orderByDesc('date')->orderByDesc('id')->limit(8)->get(),
            'tips' => $tips,
            'health_score' => $score,
        ];
    }

    private function incomeExpense($user, Carbon $from, Carbon $to): array
    {
        $r = $user->transactions()->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("SUM(CASE WHEN type='ingreso' THEN amount ELSE 0 END) AS ingresos,
                         SUM(CASE WHEN type='gasto' THEN amount ELSE 0 END) AS gastos")->first();
        return ['ingresos' => round((float) $r->ingresos, 2),
            'gastos' => round((float) $r->gastos + InstallmentSpending::total($user, $from->toDateString(), $to->toDateString()), 2)];
    }

    /** Suma a los gastos por categoría las mensualidades a meses del periodo. */
    private function withInstallments($user, $byCategory, Carbon $from, Carbon $to)
    {
        $msi = InstallmentSpending::byCategory($user, $from->toDateString(), $to->toDateString());
        if (! $msi) {
            return $byCategory;
        }
        $rows = $byCategory->keyBy(fn ($c) => (string) ($c['id'] ?? ''))->all();
        $cats = $user->categories()->whereIn('id', array_filter(array_keys($msi)))->get()->keyBy('id');
        foreach ($msi as $id => $m) {
            if (isset($rows[$id])) {
                $rows[$id]['total'] = round($rows[$id]['total'] + $m['total'], 2);
                continue;
            }
            $c = $id !== '' ? $cats->get((int) $id) : null;
            $rows[$id] = ['id' => $c?->id, 'name' => $c?->name ?? 'Sin categoría', 'color' => $c?->color ?? '#9E9E9E',
                'icon' => $c?->icon, 'classification' => $c?->classification, 'total' => round($m['total'], 2)];
        }

        return collect($rows)->sortByDesc('total')->values();
    }

    /** Puntaje de salud financiera 0-100. */
    private function healthScore($savingsRate, $utilization, $emergencyMonths, $budgets, $dti, bool $hasIncome): array
    {
        $parts = [];
        $parts['ahorro'] = $hasIncome ? min(25, max(0, $savingsRate) / 20 * 25) : 0;               // 20% o más = 25 pts
        $parts['credito'] = $utilization <= 10 ? 25 : max(0, 25 - ($utilization - 10) * 25 / 60); // 70%+ = 0
        $parts['emergencia'] = min(25, $emergencyMonths / 6 * 25);                                 // 6 meses = 25 pts
        if ($budgets->isEmpty()) {
            $parts['presupuesto'] = 10;
        } else {
            $ok = $budgets->filter(fn ($b) => $b['percent'] <= 100)->count();
            $parts['presupuesto'] = $ok / $budgets->count() * 25;
        }
        if ($dti !== null && $dti > 36) {
            $parts['credito'] = max(0, $parts['credito'] - 10);
        }
        $parts = array_map(fn ($v) => round($v, 1), $parts);
        $total = (int) round(array_sum($parts));

        $label = match (true) {
            $total >= 80 => 'Excelente',
            $total >= 60 => 'Buena',
            $total >= 40 => 'Regular',
            default => 'Necesita atención',
        };

        return ['score' => $total, 'label' => $label, 'parts' => $parts];
    }

    private function tips($savingsRate, $utilization, $emergencyMonths, $budgets, $cards, $month, $prev, $rule, $dti, $loans): array
    {
        $tips = [];
        $add = function ($type, $icon, $text) use (&$tips) {
            $tips[] = compact('type', 'icon', 'text');
        };

        if ($month['ingresos'] == 0 && $month['gastos'] == 0) {
            $add('info', 'mdi-lightbulb-on', 'Empieza registrando tus ingresos y gastos del mes. Lo que no se mide no se puede mejorar.');
        }
        if ($month['ingresos'] > 0 && $month['gastos'] > $month['ingresos']) {
            $add('error', 'mdi-alert-octagon', 'Este mes estás gastando más de lo que ganas. Revisa tus gastos de categoría "deseo" primero.');
        } elseif ($month['ingresos'] > 0 && $savingsRate < 10) {
            $add('warning', 'mdi-piggy-bank-outline', "Tu tasa de ahorro es de {$savingsRate}%. Intenta llegar al menos al 10–20% de tus ingresos.");
        } elseif ($savingsRate >= 20) {
            $add('success', 'mdi-trophy', "¡Excelente! Estás ahorrando el {$savingsRate}% de tus ingresos.");
        }

        if ($utilization > 30) {
            $add('warning', 'mdi-credit-card-clock', "Usas el {$utilization}% de tu línea de crédito. Mantenerlo debajo del 30% mejora tu historial crediticio.");
        }
        foreach ($cards as ['card' => $c, 'summary' => $s]) {
            if ($s['days_to_payment'] <= 5 && $s['debt'] > 0) {
                $add('error', 'mdi-calendar-alert', "Tu fecha límite de pago de {$c->name} es en {$s['days_to_payment']} día(s). Paga a tiempo para evitar intereses y comisiones.");
            }
            if ($s['revolving_balance'] > 0 && $s['monthly_interest_estimate'] > 0) {
                $add('warning', 'mdi-cash-remove', "En {$c->name} podrías pagar ~$".number_format($s['monthly_interest_estimate'], 2)." de intereses al mes si no liquidas el saldo. Paga el total para no generar intereses.");
            }
        }

        foreach ($loans as ['loan' => $l, 'summary' => $s]) {
            if ($s['overdue_count'] > 0) {
                $add('error', 'mdi-hand-coin', "Tienes {$s['overdue_count']} pago(s) atrasado(s) del préstamo {$l->name} por $".number_format($s['overdue_amount'], 2).'. Los atrasos generan intereses moratorios y afectan tu historial en Buró de Crédito.');
            } elseif ($s['next_payment'] && $s['next_payment']['days'] <= 3) {
                $add('warning', 'mdi-calendar-alert', "El pago de tu préstamo {$l->name} vence en {$s['next_payment']['days']} día(s).");
            }
            if ($l->annual_rate >= 40 && $s['interest_pending'] > 0) {
                $add('info', 'mdi-cash-fast', "Tu préstamo {$l->name} tiene una tasa de {$l->annual_rate}% anual y aún te faltan ~$".number_format($s['interest_pending'], 2).' de intereses. Los abonos a capital reducen ese costo; prueba el simulador en Préstamos.');
            }
        }

        if ($emergencyMonths < 3) {
            $add('info', 'mdi-shield-alert', "Tu fondo de emergencia cubre {$emergencyMonths} meses de gastos. Lo recomendable es 3 a 6 meses. Crea una meta marcada como fondo de emergencia.");
        }

        foreach ($budgets as $b) {
            if ($b['percent'] > 100) {
                $add('error', 'mdi-alert', "Te pasaste del presupuesto de {$b['category']['name']} ({$b['percent']}%).");
            } elseif ($b['percent'] >= 80) {
                $add('warning', 'mdi-gauge', "Llevas {$b['percent']}% del presupuesto de {$b['category']['name']}.");
            } elseif ($b['projected'] > $b['amount']) {
                $add('info', 'mdi-trending-up', "Al ritmo actual gastarás ~$".number_format($b['projected'], 2)." en {$b['category']['name']}, más que tu presupuesto.");
            }
        }

        if ($prev['gastos'] > 0 && $month['gastos'] > $prev['gastos'] * 1.2) {
            $pct = round(($month['gastos'] / $prev['gastos'] - 1) * 100);
            $add('warning', 'mdi-chart-line-variant', "Tus gastos van {$pct}% arriba respecto al mes pasado.");
        }

        if ($month['ingresos'] > 0 && $rule['deseo'] > $month['ingresos'] * 0.3) {
            $add('info', 'mdi-scale-balance', 'Tus gastos en "deseos" superan el 30% de tus ingresos (regla 50/30/20).');
        }
        if ($dti !== null && $dti > 36) {
            $add('error', 'mdi-weight', "Tus mensualidades representan el {$dti}% de tus ingresos. Arriba del 36% es riesgoso; evita nuevas compras a meses.");
        }

        return array_slice($tips, 0, 8);
    }
}
