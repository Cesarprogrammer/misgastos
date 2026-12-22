<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleServiceItem extends Model
{
    protected $fillable = ['maintenance_item_id', 'description', 'cost'];

    protected $casts = ['cost' => 'float', 'maintenance_item_id' => 'integer'];

    public function service() { return $this->belongsTo(VehicleService::class, 'vehicle_service_id'); }
    public function maintenanceItem() { return $this->belongsTo(VehicleMaintenanceItem::class); }
}
