<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Support\InstallmentSpending;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BudgetController extends Controller
{
    /** Presupuestos con lo gastado en el mes indicado (?month=YYYY-MM). */
    public function index(Request $request)
    {
        return self::withSpending($request->user(), $request->input('month'));
    }

    public static function withSpending($user, ?string $month = null)
    {
        $start = $month ? Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth() : Carbon::today()->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $spent = $user->transactions()->where('type', 'gasto')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->selectRaw('category_id, SUM(amount) AS total')
            ->pluck('total', 'category_id');
        // Las mensualidades a meses también consumen el presupuesto de su categoría.
        foreach (InstallmentSpending::byCategory($user, $start->toDateString(), $end->toDateString()) as $id => $m) {
            if ($id !== '') {
                $spent[(int) $id] = (float) ($spent[(int) $id] ?? 0) + $m['total'];
            }
        }

        // Días transcurridos del mes, para proyectar el gasto.
        $today = Carbon::today();
        $daysInMonth = $start->daysInMonth;
        $elapsed = $today->lt($start) ? 0 : ($today->gt($end) ? $daysInMonth : $today->day);

        return $user->budgets()->with('category:id,name,color,icon,classification')->get()
            ->map(function (Budget $b) use ($spent, $elapsed, $daysInMonth) {
                $s = round((float) ($spent[$b->category_id] ?? 0), 2);
                $projected = $elapsed > 0 ? round($s / $elapsed * $daysInMonth, 2) : 0;
                return $b->toArray() + [
                    'spent' => $s,
                    'remaining' => round($b->amount - $s, 2),
                    'percent' => $b->amount > 0 ? round($s / $b->amount * 100, 1) : 0,
                    'projected' => $projected,
                ];
            })->sortByDesc('percent')->values();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'category_id' => [
                'required', $this->ownedExists('categories'),
                Rule::unique('budgets')->where('user_id', $request->user()->id),
            ],
            'amount' => 'required|numeric|gt:0',
        ], ['category_id.unique' => 'Ya existe un presupuesto para esta categoría.']);

        return response()->json($request->user()->budgets()->create($data), 201);
    }

    public function update(Request $request, Budget $budget)
    {
        $this->authorizeOwner($budget);
        $budget->update($request->validate(['amount' => 'required|numeric|gt:0']));
        return $budget;
    }

    public function destroy(Budget $budget)
    {
        $this->authorizeOwner($budget);
        $budget->delete();
        return response()->noContent();
    }
}
