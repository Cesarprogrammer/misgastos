<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeProjectExpense extends Model
{
    protected $fillable = ['date', 'concept', 'amount', 'provider_id', 'transaction_id'];

    protected $casts = ['home_project_id' => 'integer', 'provider_id' => 'integer', 'transaction_id' => 'integer', 'amount' => 'float', 'date' => 'date:Y-m-d'];

    public function project() { return $this->belongsTo(HomeProject::class, 'home_project_id'); }
    public function provider() { return $this->belongsTo(HomeProvider::class); }
    public function transaction() { return $this->belongsTo(Transaction::class); }
}
