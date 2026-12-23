<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductPrice extends Model
{
    protected $fillable = ['user_id', 'product_id', 'store_id', 'brand', 'presentation', 'shopping_list_id', 'price', 'date', 'is_reference'];

    protected $casts = [
        'price' => 'float',
        'date' => 'date:Y-m-d',
        'is_reference' => 'boolean',
        'product_id' => 'integer',
        'store_id' => 'integer',
        'shopping_list_id' => 'integer',
    ];

    public function product() { return $this->belongsTo(Product::class); }
    public function store() { return $this->belongsTo(Store::class); }
}
