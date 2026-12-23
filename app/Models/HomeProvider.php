<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Directorio de proveedores de confianza (plomero, electricista, técnico de minisplits...). */
class HomeProvider extends Model
{
    public const TRADES = ['plomero', 'electricista', 'minisplit', 'gas', 'cerrajero', 'fumigador', 'impermeabilizador',
        'albanil', 'pintor', 'jardinero', 'herrero', 'carpintero', 'electrodomesticos', 'limpieza', 'otro'];

    protected $fillable = ['name', 'trade', 'phone', 'rating', 'notes'];

    protected $casts = ['rating' => 'integer'];

    public function services() { return $this->hasMany(HomeService::class, 'provider_id'); }
}
