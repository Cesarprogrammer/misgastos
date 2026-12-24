<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetirementSnapshot extends Model
{
    protected $fillable = ['date', 'balance_rcv', 'balance_voluntary', 'balance_housing'];

    protected $casts = ['date' => 'date:Y-m-d', 'balance_rcv' => 'float', 'balance_voluntary' => 'float', 'balance_housing' => 'float'];
}
