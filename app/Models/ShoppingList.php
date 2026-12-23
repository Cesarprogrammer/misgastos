<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShoppingList extends Model
{
    protected $fillable = ['name', 'date', 'status', 'estimated_total', 'real_total', 'notes'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'estimated_total' => 'float',
        'real_total' => 'float',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(ShoppingListItem::class)->orderBy('id'); }
    public function tickets() { return $this->hasMany(ShoppingListTicket::class); }

    /** Estimado = lo planeado (todos los renglones); en carrito = lo palomeado, al precio real si ya se capturó. */
    public function totals(): array
    {
        $items = $this->items;
        $estimated = $items->sum(fn ($i) => $i->qty * (float) ($i->estimated_price ?? 0));
        $checked = $items->where('checked', true);
        $inCart = $checked->sum(fn ($i) => $i->qty * $i->unitPrice());
        $checkedEstimated = $checked->sum(fn ($i) => $i->qty * (float) ($i->estimated_price ?? 0));

        return [
            'estimated' => round($this->status === 'cerrada' ? $this->estimated_total : $estimated, 2),
            'in_cart' => round($inCart, 2),
            'in_cart_estimated' => round($checkedEstimated, 2),
            'real' => round($this->real_total, 2),
            'items' => $items->count(),
            'checked' => $checked->count(),
            'no_price' => $items->filter(fn ($i) => $i->estimated_price === null && $i->real_price === null)->count(),
        ];
    }

    /** Nombre sugerido por quincena: "Quincena 1–15 ene" / "Quincena 16–31 ene". */
    public static function suggestedName(\Carbon\Carbon $d): string
    {
        $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $m = $months[$d->month - 1];
        return $d->day <= 15 ? "Quincena 1–15 $m" : "Quincena 16–{$d->daysInMonth} $m";
    }
}
