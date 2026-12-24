<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Gasto o ingreso puntual agregado al plan de la quincena. Al pagarlo (o cobrarlo) se liga a su movimiento. */
class FortnightItem extends Model
{
    public const TYPES = ['gasto', 'ingreso'];

    protected $fillable = ['type', 'name', 'amount', 'date', 'category_id', 'account_id', 'credit_card_id', 'transaction_id', 'notes'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'amount' => 'float',
        'category_id' => 'integer',
        'account_id' => 'integer',
        'credit_card_id' => 'integer',
        'transaction_id' => 'integer',
    ];

    public function user() { return $this->belongsTo(User::class); }
}
