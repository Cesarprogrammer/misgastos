<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoalContribution extends Model
{
    protected $fillable = ['amount', 'date', 'note'];

    protected $casts = [
        'amount' => 'float',
        'date' => 'date:Y-m-d',
    ];

    public function goal() { return $this->belongsTo(SavingsGoal::class, 'savings_goal_id'); }
}
