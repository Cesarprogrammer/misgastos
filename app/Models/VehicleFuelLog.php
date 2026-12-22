<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleFuelLog extends Model
{
    protected $fillable = ['user_id', 'date', 'odometer', 'liters', 'price_per_liter', 'total', 'full_tank', 'fuel_type', 'station', 'transaction_id', 'notes'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'odometer' => 'integer',
        'liters' => 'float',
        'price_per_liter' => 'float',
        'total' => 'float',
        'full_tank' => 'boolean',
    ];

    public function vehicle() { return $this->belongsTo(Vehicle::class); }
    public function transaction() { return $this->belongsTo(Transaction::class); }
}
