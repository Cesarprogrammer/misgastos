<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Recibo de luz o agua, o carga de gas (estacionario/cilindro) o recibo de gas natural. */
class HomeUtilityBill extends Model
{
    public const UTILITIES = ['luz', 'agua', 'gas'];

    protected $fillable = ['user_id', 'utility', 'date', 'period_start', 'period_end', 'consumption', 'amount', 'price_per_unit',
        'level_before', 'level_after', 'transaction_id', 'notes'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
        'consumption' => 'float',
        'amount' => 'float',
        'price_per_unit' => 'float',
        'level_before' => 'integer',
        'level_after' => 'integer',
    ];

    public function home() { return $this->belongsTo(Home::class); }
    public function transaction() { return $this->belongsTo(Transaction::class); }
}
