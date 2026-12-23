<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxDeduction extends Model
{
    protected $fillable = ['year', 'type', 'amount', 'date', 'description', 'has_invoice', 'notes'];

    protected $casts = [
        'year' => 'integer',
        'amount' => 'float',
        'date' => 'date:Y-m-d',
        'has_invoice' => 'boolean',
    ];
}
