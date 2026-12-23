<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeValuation extends Model
{
    public const KINDS = ['compra', 'avaluo', 'estimado'];

    protected $fillable = ['user_id', 'date', 'value', 'kind', 'notes'];

    protected $casts = ['date' => 'date:Y-m-d', 'value' => 'float', 'home_id' => 'integer'];

    public function home() { return $this->belongsTo(Home::class); }
}
