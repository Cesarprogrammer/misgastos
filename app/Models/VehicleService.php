<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Visita al taller: puede cubrir varios conceptos del plan (aceite, filtros, alineación...). */
class VehicleService extends Model
{
    public const KINDS = ['mantenimiento', 'reparacion', 'revision', 'otro'];

    protected $fillable = ['user_id', 'date', 'odometer', 'kind', 'workshop', 'description', 'total', 'warranty_until', 'transaction_id', 'notes'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'odometer' => 'integer',
        'total' => 'float',
        'warranty_until' => 'date:Y-m-d',
    ];

    public function vehicle() { return $this->belongsTo(Vehicle::class); }
    public function items() { return $this->hasMany(VehicleServiceItem::class)->orderBy('id'); }
    public function transaction() { return $this->belongsTo(Transaction::class); }
}
