<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Installment extends Model
{
    protected $fillable = ['number', 'due_date', 'amount', 'principal', 'interest', 'balance', 'paid_at'];

    protected $casts = [
        'amount' => 'float',
        'principal' => 'float',
        'interest' => 'float',
        'balance' => 'float',
        'due_date' => 'date:Y-m-d',
        'paid_at' => 'date:Y-m-d',
    ];

    public function plan() { return $this->belongsTo(InstallmentPlan::class, 'installment_plan_id'); }

    /**
     * Marca como pagadas las mensualidades cuya fecha de pago ya pasó.
     *
     * Una vez vencida, la mensualidad ya se cobró en el estado de cuenta: forma parte del saldo
     * normal de la tarjeta. Si no se pagó la tarjeta, ese saldo queda como deuda que genera
     * intereses (y así lo muestra el resumen), no como mensualidad pendiente.
     */
    public static function settlePast(array|int|null $planIds): void
    {
        $ids = (array) $planIds;
        if (! $ids) {
            return;
        }
        static::whereIn('installment_plan_id', $ids)
            ->whereNull('paid_at')
            ->where('due_date', '<', Carbon::today()->toDateString())
            ->update(['paid_at' => DB::raw('due_date')]);
    }

    public static function settlePastForUser(int $userId): void
    {
        static::settlePast(InstallmentPlan::where('user_id', $userId)->pluck('id')->all());
    }
}
