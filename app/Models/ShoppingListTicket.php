<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShoppingListTicket extends Model
{
    protected $fillable = ['store_id', 'total', 'transaction_id'];

    protected $casts = ['total' => 'float', 'store_id' => 'integer', 'transaction_id' => 'integer', 'shopping_list_id' => 'integer'];

    public function list() { return $this->belongsTo(ShoppingList::class, 'shopping_list_id'); }
    public function store() { return $this->belongsTo(Store::class); }
    public function transaction() { return $this->belongsTo(Transaction::class); }
}
