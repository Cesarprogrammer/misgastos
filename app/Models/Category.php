<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $fillable = ['name', 'type', 'classification', 'color', 'icon'];

    public function user() { return $this->belongsTo(User::class); }
    public function transactions() { return $this->hasMany(Transaction::class); }
    public function budget() { return $this->hasOne(Budget::class); }

    /** Categorías iniciales que se crean al registrarse: [nombre, tipo, clasificación, color, icono]. */
    public static function defaults(): array
    {
        return [
            ['Salario', 'ingreso', null, '#43A047', 'mdi-cash-multiple'],
            ['Negocio / Freelance', 'ingreso', null, '#00897B', 'mdi-briefcase'],
            ['Inversiones', 'ingreso', null, '#7CB342', 'mdi-chart-line'],
            ['Otros ingresos', 'ingreso', null, '#9E9D24', 'mdi-plus-circle'],
            ['Vivienda / Renta', 'gasto', 'necesidad', '#E53935', 'mdi-home'],
            ['Supermercado', 'gasto', 'necesidad', '#FB8C00', 'mdi-cart'],
            ['Servicios (luz, agua, gas, internet)', 'gasto', 'necesidad', '#F4511E', 'mdi-flash'],
            ['Transporte / Gasolina', 'gasto', 'necesidad', '#6D4C41', 'mdi-car'],
            ['Salud', 'gasto', 'necesidad', '#D81B60', 'mdi-hospital-box'],
            ['Educación', 'gasto', 'necesidad', '#5E35B1', 'mdi-school'],
            ['Seguros', 'gasto', 'necesidad', '#546E7A', 'mdi-shield-check'],
            ['Restaurantes / Comida fuera', 'gasto', 'deseo', '#FFB300', 'mdi-silverware-fork-knife'],
            ['Entretenimiento', 'gasto', 'deseo', '#8E24AA', 'mdi-movie-open'],
            ['Suscripciones', 'gasto', 'deseo', '#3949AB', 'mdi-television-play'],
            ['Ropa y calzado', 'gasto', 'deseo', '#EC407A', 'mdi-tshirt-crew'],
            ['Viajes', 'gasto', 'deseo', '#039BE5', 'mdi-airplane'],
            ['Ahorro / Inversión', 'gasto', 'ahorro', '#2E7D32', 'mdi-piggy-bank'],
            ['Pago de deudas', 'gasto', 'ahorro', '#C62828', 'mdi-credit-card-off'],
            ['Otros gastos', 'gasto', 'deseo', '#757575', 'mdi-dots-horizontal-circle'],
        ];
    }
}
