<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Installment extends Model
{
    protected $fillable = ['number', 'due_date', 'amount', 'principal', 'interest', 'balance', 'paid_at'];

    protected $casts = [
        'amount' => 'float',
        'principal' => 'float',
        'interest' => 'float',
        'balance' => 'float',
        'due_date' => 'date:Y-m-d',
        'paid_at' => 'date:Y-m-d',
    ];

    public function plan() { return $this->belongsTo(InstallmentPlan::class, 'installment_plan_id'); }
}
