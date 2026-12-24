<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cambio a un renglón del plan para una fecha: otro monto, moverlo o no contemplarlo. */
class FortnightAdjustment extends Model
{
    public const ACTIONS = ['amount', 'skip', 'move'];

    protected $fillable = ['item_key', 'date', 'action', 'amount', 'move_to'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'move_to' => 'date:Y-m-d',
        'amount' => 'float',
    ];

    public function user() { return $this->belongsTo(User::class); }
}
