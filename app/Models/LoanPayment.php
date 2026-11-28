<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanPayment extends Model
{
    protected $fillable = ['kind', 'number', 'due_date', 'amount', 'principal', 'interest', 'balance', 'paid_at', 'transaction_id'];

    protected $casts = [
        'number' => 'integer',
        'amount' => 'float',
        'principal' => 'float',
        'interest' => 'float',
        'balance' => 'float',
        'due_date' => 'date:Y-m-d',
        'paid_at' => 'date:Y-m-d',
    ];

    public function loan() { return $this->belongsTo(Loan::class); }
    public function transaction() { return $this->belongsTo(Transaction::class); }
}
