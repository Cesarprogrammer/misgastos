<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Account extends Model
{
    public const TYPES = ['efectivo', 'debito', 'ahorro', 'inversion'];

    protected $fillable = ['name', 'type', 'initial_balance', 'color', 'icon', 'is_active'];

    protected $casts = [
        'initial_balance' => 'float',
        'is_active' => 'boolean',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function checks() { return $this->hasMany(AccountCheck::class); }

    /** El cuadre más reciente (por fecha); es el que se muestra en la tarjeta y en el panel. */
    public function latestCheck(): ?AccountCheck
    {
        return $this->checks()->orderByDesc('date')->orderByDesc('id')->first();
    }

    /**
     * Saldo = inicial + ingresos + préstamos recibidos - gastos - transferencias salientes - pagos a tarjeta + transferencias entrantes.
     */
    public function currentBalance(?string $asOf = null): float
    {
        $row = DB::table('transactions')
            ->selectRaw("
                SUM(CASE WHEN type IN ('ingreso','prestamo') AND account_id = ? THEN amount ELSE 0 END) AS ingresos,
                SUM(CASE WHEN type = 'gasto' AND account_id = ? THEN amount ELSE 0 END) AS gastos,
                SUM(CASE WHEN type IN ('transferencia','pago_tarjeta') AND account_id = ? THEN amount ELSE 0 END) AS salidas,
                SUM(CASE WHEN type = 'transferencia' AND to_account_id = ? THEN amount ELSE 0 END) AS entradas
            ", [$this->id, $this->id, $this->id, $this->id])
            ->where(fn ($q) => $q->where('account_id', $this->id)->orWhere('to_account_id', $this->id))
            ->when($asOf, fn ($q) => $q->where('date', '<=', $asOf))
            ->first();

        return round($this->initial_balance + (float) $row->ingresos - (float) $row->gastos
            - (float) $row->salidas + (float) $row->entradas, 2);
    }

    /** Estado del último cuadre (null si nunca se ha cuadrado). Ver AccountCheck::present(). */
    public function reconciliation(): ?array
    {
        return $this->latestCheck()?->present($this);
    }

    /** Datos para la API: la cuenta + saldo actual + último cuadre + cuántos hay en el historial. */
    public function present(): array
    {
        return $this->toArray() + [
            'balance' => $this->currentBalance(),
            'reconciliation' => $this->reconciliation(),
            'checks_count' => $this->checks()->count(),
        ];
    }
}
