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
            'quincenal' => self::nextFortnight($date),
            'bimestral' => $date->copy()->addMonthsNoOverflow(2),
            'anual' => $date->copy()->addYearNoOverflow(),
            default => $date->copy()->addMonthNoOverflow(),
        };
    }

    /**
     * Siguiente quincena con días fijos (ej. 15 y 30, o 5 y 20), para que no se recorra
     * como pasaría sumando 15 días. Del día d (1–15) pasa a d+15 del mismo mes (o fin de mes);
     * del día d (16+) pasa a d−15 del mes siguiente. El fin de febrero se toma como "día 30".
     */
    public static function nextFortnight(Carbon $date): Carbon
    {
        if ($date->day <= 15) {
            return CreditCard::dayInMonth($date, $date->day + 15);
        }
        $day = $date->month === 2 && $date->day === $date->daysInMonth ? 30 : $date->day;
        return CreditCard::dayInMonth($date->copy()->startOfMonth()->addMonth(), $day - 15);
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
