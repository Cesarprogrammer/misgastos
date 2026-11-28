<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavingsGoal extends Model
{
    protected $fillable = ['name', 'target_amount', 'target_date', 'color', 'icon', 'is_emergency_fund'];

    protected $casts = [
        'target_amount' => 'float',
        'target_date' => 'date:Y-m-d',
        'is_emergency_fund' => 'boolean',
    ];

    public function contributions() { return $this->hasMany(GoalContribution::class)->orderByDesc('date'); }
}
