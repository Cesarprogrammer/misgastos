<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    public const TYPES = ['ingreso', 'gasto', 'transferencia', 'pago_tarjeta', 'prestamo'];

    protected $fillable = [
        'type', 'amount', 'date', 'description', 'category_id',
        'account_id', 'to_account_id', 'credit_card_id', 'loan_id', 'notes', 'deductible_type', 'has_invoice',
    ];

    protected $casts = [
        'amount' => 'float',
        'date' => 'date:Y-m-d',
        'has_invoice' => 'boolean',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function category() { return $this->belongsTo(Category::class); }
    public function account() { return $this->belongsTo(Account::class); }
    public function toAccount() { return $this->belongsTo(Account::class, 'to_account_id'); }
    public function creditCard() { return $this->belongsTo(CreditCard::class); }
    public function loan() { return $this->belongsTo(Loan::class); }
}
