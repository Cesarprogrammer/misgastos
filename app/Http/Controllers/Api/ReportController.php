<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        $user = $request->user();
        $from = Carbon::parse($data['from'])->toDateString();
        $to = Carbon::parse($data['to'])->toDateString();

        $base = fn () => $user->transactions()->whereBetween('date', [$from, $to]);

        $byCategory = fn (string $type) => $base()->where('transactions.type', $type)
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->groupBy('categories.id', 'categories.name', 'categories.color')
            ->selectRaw("categories.id, COALESCE(categories.name, 'Sin categoría') AS name, COALESCE(categories.color, '#9E9E9E') AS color,
                         SUM(transactions.amount) AS total, COUNT(*) AS count")
            ->orderByDesc('total')->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'color' => $r->color, 'total' => round((float) $r->total, 2), 'count' => (int) $r->count]);

        $monthly = $base()->whereIn('type', ['ingreso', 'gasto'])
            ->selectRaw("YEAR(date) AS y, MONTH(date) AS m,
                SUM(CASE WHEN type='ingreso' THEN amount ELSE 0 END) AS ingresos,
                SUM(CASE WHEN type='gasto' THEN amount ELSE 0 END) AS gastos")
            ->groupByRaw('YEAR(date), MONTH(date)')->orderByRaw('YEAR(date), MONTH(date)')->get()
            ->map(fn ($r) => [
                'month' => sprintf('%04d-%02d', $r->y, $r->m),
                'ingresos' => round((float) $r->ingresos, 2),
                'gastos' => round((float) $r->gastos, 2),
                'ahorro' => round((float) $r->ingresos - (float) $r->gastos, 2),
            ]);

        // Gasto por día de la semana (1 = domingo en SQL Server con DATEFIRST por defecto)
        $weekday = $base()->where('type', 'gasto')
            ->selectRaw('DATEPART(weekday, date) AS d, SUM(amount) AS total')
            ->groupByRaw('DATEPART(weekday, date)')->pluck('total', 'd');

        // Gasto por método de pago
        $byMethod = $base()->where('transactions.type', 'gasto')
            ->leftJoin('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->leftJoin('credit_cards', 'credit_cards.id', '=', 'transactions.credit_card_id')
            ->groupByRaw("COALESCE(accounts.name, credit_cards.name, 'N/A'), CASE WHEN transactions.credit_card_id IS NULL THEN 'cuenta' ELSE 'tarjeta' END")
            ->selectRaw("COALESCE(accounts.name, credit_cards.name, 'N/A') AS name,
                         CASE WHEN transactions.credit_card_id IS NULL THEN 'cuenta' ELSE 'tarjeta' END AS kind,
                         SUM(transactions.amount) AS total")
            ->orderByDesc('total')->get()
            ->map(fn ($r) => ['name' => $r->name, 'kind' => $r->kind, 'total' => round((float) $r->total, 2)]);

        $top = $base()->where('type', 'gasto')->with('category:id,name,color,icon')
            ->orderByDesc('amount')->limit(10)->get();

        $income = round($byCategory('ingreso')->sum('total'), 2);
        $expenses = $byCategory('gasto');
        $expenseTotal = round($expenses->sum('total'), 2);
        $days = max(1, Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1);

        return [
            'from' => $from,
            'to' => $to,
            'income' => $income,
            'expenses' => $expenseTotal,
            'balance' => round($income - $expenseTotal, 2),
            'savings_rate' => $income > 0 ? round(($income - $expenseTotal) / $income * 100, 1) : 0,
            'daily_average' => round($expenseTotal / $days, 2),
            'expenses_by_category' => $expenses,
            'income_by_category' => $byCategory('ingreso'),
            'monthly' => $monthly,
            'weekday' => collect(range(1, 7))->map(fn ($d) => round((float) ($weekday[$d] ?? 0), 2)),
            'by_method' => $byMethod,
            'top_expenses' => $top,
        ];
    }
}
