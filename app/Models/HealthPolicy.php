<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class HealthPolicy extends Model
{
    public const KINDS = ['gmm' => 'Gastos médicos mayores', 'dental' => 'Plan dental', 'membresia' => 'Membresía de clínica u hospital', 'otro' => 'Otro'];
    public const FREQUENCIES = ['anual' => 12, 'semestral' => 6, 'trimestral' => 3, 'mensual' => 1];

    protected $fillable = ['kind', 'insurer', 'policy_number', 'paid_by', 'premium', 'pay_frequency', 'renewal_date', 'deductible',
        'coinsurance_pct', 'coinsurance_cap', 'sum_insured', 'covers', 'phone', 'is_active', 'notes'];

    protected $casts = [
        'premium' => 'float',
        'renewal_date' => 'date:Y-m-d',
        'deductible' => 'float',
        'coinsurance_pct' => 'float',
        'coinsurance_cap' => 'float',
        'sum_insured' => 'float',
        'is_active' => 'boolean',
    ];

    /** Lo que pagas cada vez (prima anual entre el número de pagos). */
    public function installment(): float
    {
        return round($this->premium / (12 / (self::FREQUENCIES[$this->pay_frequency] ?? 12)), 2);
    }

    public function advance(Carbon $date): Carbon
    {
        return $date->copy()->addMonthsNoOverflow(self::FREQUENCIES[$this->pay_frequency] ?? 12);
    }

    /** Lo más que pagarías de tu bolsa en un evento grande: deducible + coaseguro (hasta su tope). */
    public function maxOutOfPocket(): ?float
    {
        if ($this->deductible === null) return null;
        return $this->coinsurance_cap !== null ? round($this->deductible + $this->coinsurance_cap, 2) : null;
    }
}
