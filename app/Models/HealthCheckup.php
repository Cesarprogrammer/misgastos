<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HealthCheckup extends Model
{
    protected $fillable = ['person_id', 'name', 'kind', 'interval_months', 'base_date', 'estimated_cost', 'is_active'];

    protected $casts = [
        'person_id' => 'integer',
        'interval_months' => 'integer',
        'base_date' => 'date:Y-m-d',
        'estimated_cost' => 'float',
        'is_active' => 'boolean',
    ];

    public function person() { return $this->belongsTo(HealthPerson::class, 'person_id'); }
}
