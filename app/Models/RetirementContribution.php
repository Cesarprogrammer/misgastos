<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetirementContribution extends Model
{
    public const KINDS = [
        'largo_plazo' => 'Voluntaria de largo plazo',
        'complementaria' => 'Complementaria de retiro',
        'corto_plazo' => 'Voluntaria de corto plazo',
    ];

    protected $fillable = ['date', 'amount', 'kind', 'deductible', 'note'];

    protected $casts = ['date' => 'date:Y-m-d', 'amount' => 'float', 'deductible' => 'boolean', 'transaction_id' => 'integer'];

    public function transaction() { return $this->belongsTo(Transaction::class); }
}
