<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Store extends Model
{
    protected $fillable = ['name', 'color', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** Sugerencias al escribir el nombre de una tienda. */
    public const SUGGESTED = [
        'Walmart', 'Bodega Aurrera', 'Soriana', 'Chedraui', 'La Comer', 'HEB', 'Costco', "Sam's Club", 'City Club',
        'Mercado', 'Tianguis', 'Tiendas 3B', "Waldo's", 'Oxxo', 'Farmacia', 'Tienda de la esquina',
    ];
}
