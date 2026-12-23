<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Visita de un técnico o trabajo hecho en la casa (puede cubrir varios conceptos del plan). */
class HomeService extends Model
{
    protected $fillable = ['user_id', 'provider_id', 'date', 'description', 'total', 'warranty_until', 'transaction_id', 'notes'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'total' => 'float',
        'warranty_until' => 'date:Y-m-d',
        'provider_id' => 'integer',
    ];

    public function home() { return $this->belongsTo(Home::class); }
    public function items() { return $this->hasMany(HomeServiceItem::class)->orderBy('id'); }
    public function provider() { return $this->belongsTo(HomeProvider::class); }
    public function transaction() { return $this->belongsTo(Transaction::class); }
}
