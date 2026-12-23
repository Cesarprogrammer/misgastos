<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShoppingListItem extends Model
{
    protected $fillable = ['product_id', 'store_id', 'name', 'brand', 'presentation', 'qty', 'estimated_price', 'real_price', 'checked'];

    protected $casts = [
        'qty' => 'float',
        'estimated_price' => 'float',
        'real_price' => 'float',
        'checked' => 'boolean',
        'product_id' => 'integer',
        'store_id' => 'integer',
        'shopping_list_id' => 'integer',
    ];

    public function list() { return $this->belongsTo(ShoppingList::class, 'shopping_list_id'); }
    public function product() { return $this->belongsTo(Product::class); }

    /** Precio unitario que cuenta: el real si se capturó, si no el estimado. */
    public function unitPrice(): float
    {
        return (float) ($this->real_price ?? $this->estimated_price ?? 0);
    }
}
