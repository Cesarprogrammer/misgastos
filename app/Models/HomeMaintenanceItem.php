<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeMaintenanceItem extends Model
{
    protected $fillable = ['user_id', 'name', 'area', 'interval_months', 'base_date', 'is_active', 'notes'];

    protected $casts = [
        'interval_months' => 'integer',
        'equipment_id' => 'integer',
        'base_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    public function home() { return $this->belongsTo(Home::class); }
    public function equipment() { return $this->belongsTo(HomeEquipment::class, 'equipment_id'); }
}
