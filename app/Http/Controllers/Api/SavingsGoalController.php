<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GoalContribution;
use App\Models\SavingsGoal;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SavingsGoalController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->savingsGoals()->with('contributions')->orderBy('target_date')->get()
            ->map(fn (SavingsGoal $g) => self::present($g));
    }

    public static function present(SavingsGoal $g): array
    {
        $saved = round($g->contributions->sum('amount'), 2);
        $remaining = max(0, round($g->target_amount - $saved, 2));
        $monthsLeft = null;
        $monthlyNeeded = null;

        if ($g->target_date && $remaining > 0) {
            $monthsLeft = max(1, (int) ceil(Carbon::today()->diffInMonths($g->target_date, false)));
            $monthlyNeeded = round($remaining / $monthsLeft, 2);
        }

        return $g->toArray() + [
            'saved' => $saved,
            'remaining' => $remaining,
            'percent' => $g->target_amount > 0 ? min(100, round($saved / $g->target_amount * 100, 1)) : 0,
            'months_left' => $monthsLeft,
            'monthly_needed' => $monthlyNeeded,
        ];
    }

    public function store(Request $request)
    {
        $goal = $request->user()->savingsGoals()->create($this->validated($request));
        return response()->json(self::present($goal->load('contributions')), 201);
    }

    public function update(Request $request, SavingsGoal $savingsGoal)
    {
        $this->authorizeOwner($savingsGoal);
        $savingsGoal->update($this->validated($request));
        return self::present($savingsGoal->load('contributions'));
    }

    public function destroy(SavingsGoal $savingsGoal)
    {
        $this->authorizeOwner($savingsGoal);
        $savingsGoal->delete();
        return response()->noContent();
    }

    public function addContribution(Request $request, SavingsGoal $savingsGoal)
    {
        $this->authorizeOwner($savingsGoal);
        $data = $request->validate([
            'amount' => 'required|numeric|not_in:0',
            'date' => 'required|date',
            'note' => 'nullable|string|max:255',
        ]);
        $savingsGoal->contributions()->create($data);
        return self::present($savingsGoal->load('contributions'));
    }

    public function deleteContribution(GoalContribution $contribution)
    {
        $goal = $contribution->goal;
        $this->authorizeOwner($goal);
        $contribution->delete();
        return self::present($goal->load('contributions'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'target_amount' => 'required|numeric|gt:0',
            'target_date' => 'nullable|date',
            'color' => 'nullable|string|max:20',
            'icon' => 'nullable|string|max:50',
            'is_emergency_fund' => 'boolean',
        ]);
    }
}
