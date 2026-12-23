<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Las compras a meses cuentan como gasto mes a mes: cada mensualidad (con sus intereses)
 * es gasto en la fecha en que se paga, en la categoría de la compra.
 *
 * - Fecha del gasto: su fecha de pago; si se adelantó (liquidar o marcar antes), el día que se pagó.
 * - No cuentan las mensualidades que ya estaban pagadas al registrar la compra.
 *
 * Las compras a meses no generan movimientos (la deuda de la tarjeta las suma aparte),
 * así que no hay doble conteo con los gastos normales.
 */
class InstallmentSpending
{
    /** Expresión SQL de la fecha en que la mensualidad cuenta como gasto. */
    public const DATE = 'CASE WHEN i.paid_at IS NOT NULL AND i.paid_at < i.due_date THEN i.paid_at ELSE i.due_date END';

    public static function query(User $user, string $from, string $to): Builder
    {
        return DB::table('installments as i')
            ->join('installment_plans as p', 'p.id', '=', 'i.installment_plan_id')
            ->where('p.user_id', $user->id)
            ->whereColumn('i.number', '>', 'p.prepaid_installments')
            ->whereRaw('('.self::DATE.') BETWEEN ? AND ?', [$from, $to]);
    }

    public static function total(User $user, string $from, string $to): float
    {
        return round((float) self::query($user, $from, $to)->sum('i.amount'), 2);
    }

    /** [category_id|null => ['total' => x, 'count' => n]] */
    public static function byCategory(User $user, string $from, string $to): array
    {
        return self::query($user, $from, $to)
            ->groupBy('p.category_id')
            ->selectRaw('p.category_id, SUM(i.amount) AS total, COUNT(*) AS cnt')
            ->get()
            ->mapWithKeys(fn ($r) => [(string) ($r->category_id ?? '') => ['total' => (float) $r->total, 'count' => (int) $r->cnt]])
            ->all();
    }

    /** ['YYYY-MM' => total] */
    public static function byMonth(User $user, string $from, string $to): array
    {
        $d = self::DATE;
        return self::query($user, $from, $to)
            ->selectRaw("YEAR($d) AS y, MONTH($d) AS m, SUM(i.amount) AS total")
            ->groupByRaw("YEAR($d), MONTH($d)")
            ->get()
            ->mapWithKeys(fn ($r) => [sprintf('%04d-%02d', $r->y, $r->m) => (float) $r->total])
            ->all();
    }

    /** [credit_card_id => total] */
    public static function byCard(User $user, string $from, string $to): array
    {
        return self::query($user, $from, $to)
            ->groupBy('p.credit_card_id')
            ->selectRaw('p.credit_card_id, SUM(i.amount) AS total')
            ->pluck('total', 'p.credit_card_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }
}
