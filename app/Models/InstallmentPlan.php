<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class InstallmentPlan extends Model
{
    protected $fillable = [
        'credit_card_id', 'category_id', 'description', 'total_amount', 'months', 'annual_rate',
        'monthly_payment', 'total_with_interest', 'prepaid', 'prepaid_installments', 'purchase_date', 'first_payment_date', 'notes',
    ];

    protected $casts = [
        'total_amount' => 'float',
        'annual_rate' => 'float',
        'monthly_payment' => 'float',
        'total_with_interest' => 'float',
        'prepaid' => 'float',
        'prepaid_installments' => 'integer',
        'months' => 'integer',
        'purchase_date' => 'date:Y-m-d',
        'first_payment_date' => 'date:Y-m-d',
    ];

    public function creditCard() { return $this->belongsTo(CreditCard::class); }
    public function category() { return $this->belongsTo(Category::class); }
    public function installments() { return $this->hasMany(Installment::class)->orderBy('number'); }

    /**
     * Tabla de amortización (sistema francés, pagos fijos). Tasa anual 0 = meses sin intereses.
     * Al interés se le suma IVA (16%), como se cobra en México.
     */
    public static function schedule(float $amount, int $months, float $annualRate, Carbon $firstDate, bool $iva = true): array
    {
        $r = $annualRate / 100 / 12 * ($iva ? 1.16 : 1);
        $payment = round($r > 0 ? $amount * $r / (1 - pow(1 + $r, -$months)) : $amount / $months, 2);

        $rows = [];
        $balance = $amount;
        for ($n = 1; $n <= $months; $n++) {
            $interest = round($balance * $r, 2);
            $principal = $n === $months ? round($balance, 2) : round($payment - $interest, 2);
            $balance = round($balance - $principal, 2);
            $rows[] = [
                'number' => $n,
                'due_date' => CreditCard::dayInMonth($firstDate->copy()->startOfMonth()->addMonths($n - 1), $firstDate->day)->toDateString(),
                'amount' => round($principal + $interest, 2),
                'principal' => $principal,
                'interest' => $interest,
                'balance' => max(0, $balance),
            ];
        }

        return [
            'monthly_payment' => $payment,
            'total' => round(array_sum(array_column($rows, 'amount')), 2),
            'total_interest' => round(array_sum(array_column($rows, 'interest')), 2),
            'rows' => $rows,
        ];
    }
}
