<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Crédito hipotecario. El saldo real viene del estado de cuenta; entre estados de cuenta se estima mes a mes:
 * interés = saldo × tasa/12; abono a capital = pago − seguros/cuota + aportación patronal − interés.
 */
class HomeMortgage extends Model
{
    public const LENDERS = ['infonavit' => 'Infonavit', 'fovissste' => 'Fovissste', 'cofinavit' => 'Cofinavit (Infonavit + banco)', 'banco' => 'Banco', 'otro' => 'Otro'];
    public const MAX_MONTHS = 600;

    protected $fillable = ['user_id', 'lender', 'credit_number', 'currency', 'original_amount', 'annual_rate', 'term_months', 'start_date',
        'payment', 'insurance', 'employer_contribution', 'payment_method', 'is_active', 'notes'];

    protected $casts = [
        'home_id' => 'integer',
        'original_amount' => 'float',
        'annual_rate' => 'float',
        'term_months' => 'integer',
        'start_date' => 'date:Y-m-d',
        'payment' => 'float',
        'insurance' => 'float',
        'employer_contribution' => 'float',
        'is_active' => 'boolean',
    ];

    public function home() { return $this->belongsTo(Home::class); }
    public function statements() { return $this->hasMany(HomeMortgageStatement::class)->orderByDesc('date')->orderByDesc('id'); }

    /** Lo que se abona cada mes antes de intereses (tu pago sin seguros + la aportación de tu patrón). */
    public function monthlyToCredit(float $extra = 0): float
    {
        return max(0, $this->payment - $this->insurance) + $this->employer_contribution + $extra;
    }

    /** Último saldo conocido: el del estado de cuenta más reciente o, si no hay, el monto original. */
    public function anchor(): ?array
    {
        $s = $this->relationLoaded('statements') ? $this->statements->first() : $this->statements()->first();
        if ($s) return ['date' => $s->date->copy(), 'balance' => $s->balance, 'from' => 'estado'];
        if ($this->original_amount && $this->start_date) return ['date' => $this->start_date->copy(), 'balance' => $this->original_amount, 'from' => 'original'];
        return null;
    }

    /**
     * Proyección mes a mes desde el último saldo conocido. Devuelve saldo estimado hoy, fecha en que se termina,
     * intereses que faltan y lo que falta pagar de tu bolsa. $extra: pago adicional al mes (para simular).
     */
    public function projection(float $extra = 0, ?Carbon $today = null): ?array
    {
        $anchor = $this->anchor();
        if (! $anchor) return null;
        $today ??= Carbon::today();
        $r = $this->annual_rate / 100 / 12;
        $toCredit = $this->monthlyToCredit($extra);

        $balance = $anchor['balance'];
        $date = $anchor['date']->copy()->startOfMonth();
        $todayBalance = null;
        $interest = 0;
        $yourPayments = 0;
        $series = [];
        $months = 0;
        $grows = $balance * $r >= $toCredit;
        if ($anchor['date']->gte($today->copy()->startOfMonth())) {
            $todayBalance = $balance; // el estado de cuenta es de este mes
        }

        while ($balance > 0.005 && $months < self::MAX_MONTHS && ! $grows) {
            $date->addMonth();
            $months++;
            $i = $balance * $r;
            $capital = min($balance, $toCredit - $i);
            if ($date->gt($today)) {
                $interest += $i;
                $yourPayments += min($this->payment + $extra, $capital + $i + $this->insurance);
            }
            $balance = max(0, $balance - $capital);
            if ($todayBalance === null && $date->gte($today->copy()->startOfMonth())) {
                $todayBalance = $balance;
            }
            if ($date->month === 1 || $balance <= 0.005) {
                $series[] = ['date' => $date->toDateString(), 'balance' => round($balance, 2)];
            }
        }

        return [
            'anchor' => ['date' => $anchor['date']->toDateString(), 'balance' => $anchor['balance'], 'from' => $anchor['from']],
            'balance_today' => round($todayBalance ?? ($anchor['date']->gte($today) ? $anchor['balance'] : $balance), 2),
            'grows' => $grows, // el pago no alcanza ni para los intereses
            'payoff_date' => $grows || $balance > 0.005 ? null : $date->toDateString(),
            'months_left' => $grows || $balance > 0.005 ? null : max(0, $today->copy()->startOfMonth()->diffInMonths($date->copy()->startOfMonth())),
            'interest_left' => round($interest, 2),
            'your_payments_left' => round($yourPayments, 2),
            'series' => $series,
        ];
    }

    public function present(): array
    {
        $p = $this->projection();
        $now = Carbon::today();
        return $this->toArray() + [
            'lender_label' => self::LENDERS[$this->lender] ?? $this->lender,
            'projection' => $p,
            // Cuánto de lo que pagas al mes es intereses hoy (lo demás baja tu deuda).
            'interest_now' => $p ? round($p['balance_today'] * $this->annual_rate / 100 / 12, 2) : null,
            'paid_pct' => $p && $this->original_amount > 0 ? round(max(0, min(100, (1 - $p['balance_today'] / $this->original_amount) * 100)), 1) : null,
            'statement_age_months' => ($s = $this->statements->first()) ? (int) $s->date->diffInMonths($now) : null,
        ];
    }
}
