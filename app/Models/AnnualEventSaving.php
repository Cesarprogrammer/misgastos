<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnualEventSaving extends Model
{
    protected $fillable = ['for_date', 'date', 'amount', 'note'];

    protected $casts = [
        'for_date' => 'date:Y-m-d',
        'date' => 'date:Y-m-d',
        'amount' => 'float',
        'annual_event_id' => 'integer',
    ];

    public function event() { return $this->belongsTo(AnnualEvent::class, 'annual_event_id'); }
}
