<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeServiceItem extends Model
{
    protected $fillable = ['maintenance_item_id', 'description', 'cost'];

    protected $casts = ['cost' => 'float', 'maintenance_item_id' => 'integer'];

    public function service() { return $this->belongsTo(HomeService::class, 'home_service_id'); }
}
