<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeProjectQuote extends Model
{
    protected $fillable = ['provider_id', 'provider_name', 'amount', 'includes', 'date', 'chosen'];

    protected $casts = ['home_project_id' => 'integer', 'provider_id' => 'integer', 'amount' => 'float', 'date' => 'date:Y-m-d', 'chosen' => 'boolean'];

    public function project() { return $this->belongsTo(HomeProject::class, 'home_project_id'); }
    public function provider() { return $this->belongsTo(HomeProvider::class); }
}
