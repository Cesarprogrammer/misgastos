<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetirementProfile extends Model
{
    protected $fillable = ['birth_date', 'retire_age', 'afore', 'monthly_salary', 'balance_rcv', 'balance_voluntary', 'balance_housing', 'balance_date',
        'weeks', 'weeks_date', 'real_return', 'salary_growth', 'years_in_retirement', 'target_replacement', 'monthly_contribution',
        'include_bienestar', 'bienestar_bimonthly', 'notes'];

    protected $casts = [
        'birth_date' => 'date:Y-m-d',
        'balance_date' => 'date:Y-m-d',
        'weeks_date' => 'date:Y-m-d',
        'retire_age' => 'integer',
        'weeks' => 'integer',
        'years_in_retirement' => 'integer',
        'target_replacement' => 'integer',
        'monthly_salary' => 'float',
        'balance_rcv' => 'float',
        'balance_voluntary' => 'float',
        'balance_housing' => 'float',
        'real_return' => 'float',
        'salary_growth' => 'float',
        'monthly_contribution' => 'float',
        'include_bienestar' => 'boolean',
        'bienestar_bimonthly' => 'float',
    ];
}
