<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Loan extends Model
{
    public const FREQUENCIES = ['mensual' => 12, 'quincenal' => 24, 'catorcenal' => 26, 'semanal' => 52];
    public const LENDER_TYPES = ['banco', 'financiera', 'nomina', 'familiar', 'otro'];

    protected $fillable = [
        'name', 'lender', 'lender_type', 'principal', 'annual_rate', 'with_iva', 'opening_fee', 'term',
        'frequency', 'payment', 'start_date', 'first_payment_date', 'color', 'notes',
    ];

    protected $casts = [
        'principal' => 'float',
        'annual_rate' => 'float',
        'with_iva' => 'boolean',
        'opening_fee' => 'float',
        'term' => 'integer',
        'payment' => 'float',
        'start_date' => 'date:Y-m-d',
        'first_payment_date' => 'date:Y-m-d',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function payments() { return $this->hasMany(LoanPayment::class)->orderBy('id'); }

    /** Tasa por periodo (incluye IVA sobre intereses si aplica). */
    public static function periodRate(float $annualRate, string $frequency, bool $iva): float
    {
        return $annualRate / 100 / self::FREQUENCIES[$frequency] * ($iva ? 1.16 : 1);
    }

    /** Fecha del pago con índice $k (0 = primer pago). */
    public static function dueDate(Carbon $first, int $k, string $frequency): Carbon
    {
        return match ($frequency) {
            'semanal' => $first->copy()->addDays(7 * $k),
            'catorcenal' => $first->copy()->addDays(14 * $k),
            'quincenal' => (function () use ($first, $k) {
                // Dos pagos al mes separados ~15 días (ej. 15 y 30, o 20 y 5).
                $month = $first->copy()->startOfMonth()->addMonths(intdiv($k, 2));
                if ($k % 2 === 0) return CreditCard::dayInMonth($month, $first->day);
                return $first->day <= 15
                    ? CreditCard::dayInMonth($month, $first->day + 15)
                    : CreditCard::dayInMonth($month->addMonth(), $first->day - 15);
            })(),
            default => CreditCard::dayInMonth($first->copy()->startOfMonth()->addMonths($k), $first->day),
        };
    }

    public static function paymentFor(float $amount, int $n, float $r): float
    {
        return round($r > 0 ? $amount * $r / (1 - pow(1 + $r, -$n)) : $amount / $n, 2);
    }

    /**
     * Tabla de amortización (sistema francés).
     * Con $n fija el número de pagos; con $payment fijo se calcula cuántos pagos hacen falta.
     * $startIndex es el índice de calendario del primer renglón (para recalcular después de un abono).
     */
    public static function buildRows(float $balance, float $r, Carbon $first, string $frequency, ?int $n, ?float $payment = null, int $startIndex = 0): array
    {
        $payment ??= self::paymentFor($balance, $n, $r);
        $rows = [];
        for ($k = $startIndex; $balance > 0.004; $k++) {
            $interest = round($balance * $r, 2);
            $last = $n !== null ? $k === $startIndex + $n - 1 : $payment - $interest >= $balance;
            if (! $last && $payment <= $interest) {
                break; // el pago no alcanza ni para los intereses (protección contra ciclos infinitos)
            }
            $principal = $last ? round($balance, 2) : round($payment - $interest, 2);
            $balance = round($balance - $principal, 2);
            $rows[] = [
                'kind' => 'cuota',
                'number' => $k + 1,
                'due_date' => self::dueDate($first, $k, $frequency)->toDateString(),
                'amount' => round($principal + $interest, 2),
                'principal' => $principal,
                'interest' => $interest,
                'balance' => max(0, $balance),
            ];
            if ($last || count($rows) > 1200) break;
        }
        return $rows;
    }

    public static function schedule(float $amount, int $n, float $annualRate, string $frequency, Carbon $first, bool $iva = true): array
    {
        $r = self::periodRate($annualRate, $frequency, $iva);
        $rows = self::buildRows($amount, $r, $first, $frequency, $n);
        return [
            'payment' => self::paymentFor($amount, $n, $r),
            'total' => round(array_sum(array_column($rows, 'amount')), 2),
            'total_interest' => round(array_sum(array_column($rows, 'interest')), 2),
            'rows' => $rows,
        ];
    }

    /** Tasa anual implícita cuando solo conoces el pago (bisección). */
    public static function impliedRate(float $amount, int $n, float $payment, string $frequency, bool $iva): float
    {
        if ($payment * $n <= $amount + 0.01) return 0;
        [$lo, $hi] = [0.0, 1000.0];
        for ($i = 0; $i < 100; $i++) {
            $mid = ($lo + $hi) / 2;
            $r = self::periodRate($mid, $frequency, $iva);
            $p = $amount * $r / (1 - pow(1 + $r, -$n));
            if ($p > $payment) $hi = $mid; else $lo = $mid;
        }
        return round(($lo + $hi) / 2, 2);
    }

    public function rate(): float
    {
        return self::periodRate($this->annual_rate, $this->frequency, $this->with_iva);
    }

    /** Equivalente mensual del pago periódico (para comparar con el ingreso). */
    public function monthlyEquivalent(): float
    {
        return round($this->payment * self::FREQUENCIES[$this->frequency] / 12, 2);
    }

    /** Resumen calculado a partir de la tabla de pagos (requiere relación payments cargada o la consulta). */
    public function summary(): array
    {
        $payments = $this->relationLoaded('payments') ? $this->payments : $this->payments()->get();
        $paid = $payments->whereNotNull('paid_at');
        $pending = $payments->whereNull('paid_at');
        $cuotas = $payments->where('kind', 'cuota');
        $next = $pending->sortBy('due_date')->first();
        $today = Carbon::today();

        $principalPaid = round($paid->sum('principal'), 2);
        $remaining = round(max(0, $this->principal - $principalPaid), 2);
        $interestPaid = round($paid->sum('interest'), 2);
        $interestPending = round($pending->sum('interest'), 2);

        return [
            'status' => $pending->isEmpty() ? 'liquidado' : 'activo',
            'remaining_principal' => $remaining,
            'pending_amount' => round($pending->sum('amount'), 2),
            'principal_paid' => $principalPaid,
            'progress' => $this->principal > 0 ? round($principalPaid / $this->principal * 100, 1) : 100,
            'paid_count' => $cuotas->whereNotNull('paid_at')->count(),
            'total_count' => $cuotas->count(),
            'interest_paid' => $interestPaid,
            'interest_pending' => $interestPending,
            'total_cost' => round($interestPaid + $interestPending + $this->opening_fee, 2),
            'extra_paid' => round($paid->where('kind', 'abono')->sum('amount'), 2),
            'next_payment' => $next ? ['id' => $next->id, 'number' => $next->number, 'due_date' => $next->due_date->toDateString(),
                'amount' => $next->amount, 'days' => (int) $today->diffInDays($next->due_date, false)] : null,
            'overdue_count' => $pending->filter(fn ($p) => $p->due_date->lt($today))->count(),
            'overdue_amount' => round($pending->filter(fn ($p) => $p->due_date->lt($today))->sum('amount'), 2),
            'end_date' => $payments->max('due_date')?->toDateString(),
            'monthly_equivalent' => $pending->isEmpty() ? 0 : $this->monthlyEquivalent(),
        ];
    }
}
