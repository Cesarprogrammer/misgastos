<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class AnnualEvent extends Model
{
    public const TYPES = ['gasto', 'ingreso'];
    public const REPEATS = ['anual', 'una_vez'];

    /**
     * Sugerencias para empezar: [clave, nombre, tipo, mes, día, ícono, color, categoría].
     * El predial, el seguro del auto, la tenencia y la verificación ya viven en Mi casa y Mi auto.
     */
    public const TEMPLATES = [
        ['aguinaldo', 'Aguinaldo', 'ingreso', 12, 20, 'mdi-gift', '#16A34A', 'Salario'],
        ['ptu', 'Reparto de utilidades (PTU)', 'ingreso', 5, 30, 'mdi-cash-multiple', '#0F9D8A', 'Salario'],
        ['reyes', 'Día de Reyes', 'gasto', 1, 6, 'mdi-crown', '#D97706', 'Otros gastos'],
        ['san_valentin', 'San Valentín', 'gasto', 2, 14, 'mdi-heart', '#DB2777', 'Entretenimiento'],
        ['semana_santa', 'Vacaciones de Semana Santa', 'gasto', 4, 1, 'mdi-beach', '#0891B2', 'Viajes'],
        ['dia_madres', 'Día de las Madres', 'gasto', 5, 10, 'mdi-flower', '#DB2777', 'Otros gastos'],
        ['dia_padre', 'Día del Padre', 'gasto', 6, 15, 'mdi-tie', '#4338CA', 'Otros gastos'],
        ['vacaciones', 'Vacaciones de verano', 'gasto', 7, 15, 'mdi-airplane', '#0891B2', 'Viajes'],
        ['regreso_clases', 'Regreso a clases', 'gasto', 8, 15, 'mdi-school', '#7C3AED', 'Educación'],
        ['inscripciones', 'Inscripciones escolares', 'gasto', 7, 1, 'mdi-clipboard-text', '#7C3AED', 'Educación'],
        ['buen_fin', 'Buen Fin', 'gasto', 11, 15, 'mdi-tag', '#DC2626', 'Otros gastos'],
        ['navidad', 'Navidad y regalos', 'gasto', 12, 15, 'mdi-pine-tree', '#16A34A', 'Otros gastos'],
        ['fin_de_anio', 'Cena de fin de año', 'gasto', 12, 31, 'mdi-party-popper', '#D97706', 'Restaurantes / Comida fuera'],
        ['cumpleanos', 'Cumpleaños', 'gasto', null, null, 'mdi-cake-variant', '#DB2777', 'Otros gastos'],
        ['anualidad_tarjeta', 'Anualidad de tarjeta', 'gasto', null, null, 'mdi-credit-card-clock', '#475569', 'Pago de deudas'],
        ['suscripcion_anual', 'Suscripción anual (Amazon Prime, antivirus…)', 'gasto', null, null, 'mdi-television-play', '#3949AB', 'Suscripciones'],
    ];

    protected $fillable = ['name', 'type', 'next_date', 'amount', 'repeats', 'category_id', 'icon', 'color', 'is_active', 'notes'];

    protected $casts = [
        'next_date' => 'date:Y-m-d',
        'amount' => 'float',
        'is_active' => 'boolean',
        'category_id' => 'integer',
    ];

    public function category() { return $this->belongsTo(Category::class); }
    public function savings() { return $this->hasMany(AnnualEventSaving::class)->orderByDesc('date')->orderByDesc('id'); }
    public function logs() { return $this->hasMany(AnnualEventLog::class)->orderByDesc('for_date'); }

    /** Lo apartado para la próxima vez. */
    public function savedAmount(): float
    {
        $for = $this->next_date->toDateString();
        return round($this->savings->filter(fn ($s) => $s->for_date->toDateString() === $for)->sum('amount'), 2);
    }

    public function nextAfter(Carbon $date): Carbon
    {
        return $date->copy()->addYearNoOverflow();
    }
}
