<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeProject extends Model
{
    public const CATEGORIES = ['remodelacion', 'ampliacion', 'mejora', 'reparacion', 'decoracion', 'jardin', 'otro'];
    public const STATUSES = ['idea', 'cotizando', 'en_curso', 'terminado', 'cancelado'];

    protected $fillable = ['user_id', 'name', 'category', 'status', 'budget', 'start_date', 'target_date', 'end_date', 'provider_id', 'adds_value', 'notes'];

    protected $casts = [
        'home_id' => 'integer',
        'provider_id' => 'integer',
        'budget' => 'float',
        'start_date' => 'date:Y-m-d',
        'target_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'adds_value' => 'boolean',
    ];

    public function home() { return $this->belongsTo(Home::class); }
    public function provider() { return $this->belongsTo(HomeProvider::class); }
    public function quotes() { return $this->hasMany(HomeProjectQuote::class)->orderBy('amount'); }
    public function expenses() { return $this->hasMany(HomeProjectExpense::class)->orderByDesc('date')->orderByDesc('id'); }
    public function tasks() { return $this->hasMany(HomeProjectTask::class)->orderBy('sort')->orderBy('id'); }

    /** Resumen: gastado vs presupuesto, avance por etapas y la cotización más barata. */
    public function present(): array
    {
        $spent = round($this->expenses->sum('amount'), 2);
        $tasks = $this->tasks;
        $chosen = $this->quotes->firstWhere('chosen', true);
        $budget = $this->budget ?? $chosen?->amount;
        return $this->toArray() + [
            'spent' => $spent,
            'budget_used' => $budget,
            'remaining' => $budget !== null ? round($budget - $spent, 2) : null,
            'over_pct' => $budget > 0 && $spent > $budget ? round(($spent / $budget - 1) * 100, 1) : null,
            'progress' => $tasks->count() ? round($tasks->where('done', true)->count() / $tasks->count() * 100) : null,
            'cheapest_quote' => $this->quotes->min('amount'),
        ];
    }
}
