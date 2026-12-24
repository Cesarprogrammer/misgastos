<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnualEventLog extends Model
{
    protected $fillable = ['for_date', 'date', 'planned', 'amount', 'saved', 'transaction_id'];

    protected $casts = [
        'for_date' => 'date:Y-m-d',
        'date' => 'date:Y-m-d',
        'planned' => 'float',
        'amount' => 'float',
        'saved' => 'float',
        'annual_event_id' => 'integer',
        'transaction_id' => 'integer',
    ];

    public function event() { return $this->belongsTo(AnnualEvent::class, 'annual_event_id'); }
}
