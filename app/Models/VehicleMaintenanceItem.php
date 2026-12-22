<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Concepto del plan de mantenimiento de un auto (ej. "Cambio de aceite" cada 10,000 km o 6 meses). */
class VehicleMaintenanceItem extends Model
{
    protected $fillable = ['user_id', 'name', 'system', 'interval_km', 'interval_months', 'base_km', 'base_date', 'is_active', 'notes'];

    protected $casts = [
        'interval_km' => 'integer',
        'interval_months' => 'integer',
        'base_km' => 'integer',
        'base_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    public function vehicle() { return $this->belongsTo(Vehicle::class); }
}
