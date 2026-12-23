<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreditCard extends Model
{
    protected $fillable = [
        'name', 'bank', 'last_four', 'credit_limit', 'cut_day', 'payment_day',
        'annual_rate', 'initial_balance', 'color', 'is_active',
    ];

    protected $casts = [
        'credit_limit' => 'float',
        'annual_rate' => 'float',
        'initial_balance' => 'float',
        'cut_day' => 'integer',
        'payment_day' => 'integer',
        'is_active' => 'boolean',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function installmentPlans() { return $this->hasMany(InstallmentPlan::class); }
    public function transactions() { return $this->hasMany(Transaction::class); }

    /** Fecha con el día solicitado dentro del mes, ajustada al último día si no existe (ej. 31 en febrero). */
    public static function dayInMonth(Carbon $month, int $day): Carbon
    {
        $m = $month->copy()->startOfMonth();
        return $m->day(min($day, $m->daysInMonth));
    }

    /** Próxima fecha de corte en o después de $from. */
    public function nextCutDate(?Carbon $from = null): Carbon
    {
        $from = ($from ?? Carbon::today())->copy()->startOfDay();
        $cut = self::dayInMonth($from, $this->cut_day);
        return $cut->lt($from) ? self::dayInMonth($from->copy()->startOfMonth()->addMonth(), $this->cut_day) : $cut;
    }

    /** Corte anterior (inicio del periodo actual). */
    public function previousCutDate(?Carbon $from = null): Carbon
    {
        $next = $this->nextCutDate($from);
        return self::dayInMonth($next->copy()->startOfMonth()->subMonth(), $this->cut_day);
    }

    /** Fecha límite de pago correspondiente a un corte. */
    public function paymentDateForCut(Carbon $cut): Carbon
    {
        $month = $this->payment_day > $this->cut_day ? $cut->copy() : $cut->copy()->startOfMonth()->addMonth();
        return self::dayInMonth($month, $this->payment_day);
    }

    /** Próxima fecha límite de pago pendiente (la del último corte si aún no vence). */
    public function nextPaymentDate(?Carbon $from = null): Carbon
    {
        $from = ($from ?? Carbon::today())->copy()->startOfDay();
        $payPrev = $this->paymentDateForCut($this->previousCutDate($from));
        return $payPrev->gte($from) ? $payPrev : $this->paymentDateForCut($this->nextCutDate($from));
    }

    /** Deuda total = inicial + compras + compras a meses (con intereses) - pagos. */
    public function currentDebt(): float
    {
        $tx = DB::table('transactions')
            ->where('credit_card_id', $this->id)
            ->selectRaw("
                SUM(CASE WHEN type = 'gasto' THEN amount ELSE 0 END) AS cargos,
                SUM(CASE WHEN type = 'pago_tarjeta' THEN amount ELSE 0 END) AS pagos
            ")->first();

        $plans = (float) DB::table('installment_plans')->where('credit_card_id', $this->id)
            ->sum(DB::raw('total_with_interest - prepaid'));

        return round($this->initial_balance + (float) $tx->cargos + $plans - (float) $tx->pagos, 2);
    }

    /** Resumen financiero de la tarjeta. */
    public function summary(): array
    {
        $today = Carbon::today();
        $debt = $this->currentDebt();
        $prevCut = $this->previousCutDate($today);
        $nextCut = $this->nextCutDate($today);
        $nextPayment = $this->nextPaymentDate($today);

        Installment::settlePast($this->installmentPlans()->pluck('id')->all());
        $plans = $this->installmentPlans()->with('installments')->get();
        $pending = $plans->flatMap->installments->whereNull('paid_at');
        $msiPending = round($pending->sum('amount'), 2);
        $activePlans = $plans->filter(fn ($p) => $p->installments->whereNull('paid_at')->isNotEmpty());

        // Corte del estado de cuenta que se paga en $nextPayment.
        $statementCut = $this->paymentDateForCut($prevCut)->eq($nextPayment) ? $prevCut : $nextCut;

        // Mensualidades que vencen a más tardar en el próximo pago y las futuras.
        $installmentsDue = round($pending->filter(fn ($i) => $i->due_date->lte($nextPayment))->sum('amount'), 2);
        $futureInstallments = round($msiPending - $installmentsDue, 2);

        // Compras hechas después del corte: se cobran hasta el siguiente estado de cuenta.
        $periodCharges = (float) $this->transactions()->where('type', 'gasto')
            ->where('date', '>', $statementCut->toDateString())->sum('amount');

        // Pago para no generar intereses = deuda - mensualidades futuras - compras posteriores al corte.
        $noInterestPayment = max(0, round($debt - $futureInstallments - $periodCharges, 2));

        // Saldo revolvente: deuda que no corresponde a mensualidades pendientes.
        $revolving = max(0, round($debt - $msiPending, 2));
        $monthlyInterest = round($revolving * ($this->annual_rate / 100 / 12) * 1.16, 2); // incluye IVA

        return [
            'debt' => $debt,
            'available' => round($this->credit_limit - $debt, 2),
            'utilization' => $this->credit_limit > 0 ? round($debt / $this->credit_limit * 100, 1) : 0,
            'previous_cut' => $prevCut->toDateString(),
            'next_cut' => $nextCut->toDateString(),
            'next_payment' => $nextPayment->toDateString(),
            'days_to_payment' => (int) $today->diffInDays($nextPayment),
            'best_purchase_day' => $nextCut->copy()->addDay()->toDateString(),
            'installments_pending' => $msiPending,
            'monthly_installments' => round($activePlans->sum('monthly_payment'), 2),
            'installments_due_next_payment' => $installmentsDue,
            'statement_cut' => $statementCut->toDateString(),
            'period_charges' => round($periodCharges, 2),
            'no_interest_payment' => $noInterestPayment,
            'revolving_balance' => $revolving,
            'monthly_interest_estimate' => $monthlyInterest,
            'active_plans' => $activePlans->count(),
        ];
    }
}
