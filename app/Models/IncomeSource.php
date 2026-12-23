<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class IncomeSource extends Model
{
    public const FREQUENCIES = ['semanal', 'quincenal', 'mensual'];

    protected $fillable = ['name', 'amount', 'frequency', 'next_date', 'account_id', 'category_id', 'is_active'];

    protected $casts = [
        'amount' => 'float',
        'next_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'account_id' => 'integer',
        'category_id' => 'integer',
    ];

    public function account() { return $this->belongsTo(Account::class); }
    public function category() { return $this->belongsTo(Category::class); }

    public function advance(Carbon $date): Carbon
    {
        return match ($this->frequency) {
            'semanal' => $date->copy()->addWeek(),
            'quincenal' => RecurringPayment::nextFortnight($date),
            default => $date->copy()->addMonthNoOverflow(),
        };
    }

    /** Fechas de pago pendientes (desde next_date) dentro del rango. */
    public function occurrences(Carbon $from, Carbon $to): array
    {
        $out = [];
        for ($d = $this->next_date->copy(), $i = 0; $d->lte($to) && $i < 200; $d = $this->advance($d), $i++) {
            if ($d->gte($from)) {
                $out[] = $d->copy();
            }
        }
        return $out;
    }

    public function monthlyEquivalent(): float
    {
        return round(match ($this->frequency) {
            'semanal' => $this->amount * 52 / 12,
            'quincenal' => $this->amount * 2,
            default => $this->amount,
        }, 2);
    }
}
