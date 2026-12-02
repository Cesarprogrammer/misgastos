<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class RecurringPayment extends Model
{
    public const FREQUENCIES = ['semanal', 'quincenal', 'mensual', 'bimestral', 'anual'];

    protected $fillable = ['name', 'amount', 'category_id', 'account_id', 'credit_card_id', 'frequency', 'next_date', 'is_active', 'remind_days'];

    protected $casts = [
        'amount' => 'float',
        'next_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'remind_days' => 'integer',
    ];

    public function category() { return $this->belongsTo(Category::class); }
    public function account() { return $this->belongsTo(Account::class); }
    public function creditCard() { return $this->belongsTo(CreditCard::class); }

    public function advance(Carbon $date): Carbon
    {
        return match ($this->frequency) {
            'semanal' => $date->copy()->addWeek(),
            'quincenal' => $date->copy()->addDays(15),
            'bimestral' => $date->copy()->addMonthsNoOverflow(2),
            'anual' => $date->copy()->addYearNoOverflow(),
            default => $date->copy()->addMonthNoOverflow(),
        };
    }

    /** Equivalente mensual del pago. */
    public function monthlyEquivalent(): float
    {
        return round(match ($this->frequency) {
            'semanal' => $this->amount * 52 / 12,
            'quincenal' => $this->amount * 2,
            'bimestral' => $this->amount / 2,
            'anual' => $this->amount / 12,
            default => $this->amount,
        }, 2);
    }
}
