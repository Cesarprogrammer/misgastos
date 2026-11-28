<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un cuadre: el saldo real que el usuario contó en una fecha, para compararlo con sus registros. */
class AccountCheck extends Model
{
    protected $fillable = ['account_id', 'date', 'real_balance', 'system_balance', 'notes'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'real_balance' => 'float',
        'system_balance' => 'float',
    ];

    public function account() { return $this->belongsTo(Account::class); }

    /**
     * Compara contra el saldo del sistema a la fecha del cuadre, recalculado ahora:
     * si después se registra un gasto olvidado con fecha anterior, el déficit baja.
     * difference < 0 = déficit, > 0 = sobrante. original_difference = lo que marcaba al anotarlo.
     */
    public function present(?Account $account = null): array
    {
        $account ??= $this->account;
        $system = $account->currentBalance($this->date->toDateString());

        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'date' => $this->date->toDateString(),
            'real_balance' => $this->real_balance,
            'notes' => $this->notes,
            'system_balance' => $system,
            'difference' => round($this->real_balance - $system, 2),
            'original_difference' => round($this->real_balance - $this->system_balance, 2),
            'created_at' => $this->created_at,
        ];
    }
}
