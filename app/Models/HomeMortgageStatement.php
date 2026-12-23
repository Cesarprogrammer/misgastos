<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeMortgageStatement extends Model
{
    protected $fillable = ['user_id', 'date', 'balance', 'notes'];

    protected $casts = ['date' => 'date:Y-m-d', 'balance' => 'float', 'home_mortgage_id' => 'integer'];

    public function mortgage() { return $this->belongsTo(HomeMortgage::class, 'home_mortgage_id'); }
}
