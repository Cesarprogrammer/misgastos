<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AnnualEvent;
use App\Models\Budget;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\IncomeSource;
use App\Models\RecurringPayment;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->categories()
            ->withCount('transactions')
            ->orderBy('type')->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        return response()->json($request->user()->categories()->create($this->validated($request)), 201);
    }

    public function update(Request $request, Category $category)
    {
        $this->authorizeOwner($category);
        $category->update($this->validated($request));
        return $category;
    }

    public function destroy(Category $category)
    {
        $this->authorizeOwner($category);

        // SQL Server no permite SET NULL en cascada múltiple: se limpia aquí.
        DB::transaction(function () use ($category) {
            Transaction::where('category_id', $category->id)->update(['category_id' => null]);
            InstallmentPlan::where('category_id', $category->id)->update(['category_id' => null]);
            RecurringPayment::where('category_id', $category->id)->update(['category_id' => null]);
            IncomeSource::where('category_id', $category->id)->update(['category_id' => null]);
            AnnualEvent::where('category_id', $category->id)->update(['category_id' => null]);
            \App\Models\FortnightItem::where('category_id', $category->id)->update(['category_id' => null]);
            Budget::where('category_id', $category->id)->delete();
            $category->delete();
        });

        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'type' => ['required', Rule::in(['ingreso', 'gasto'])],
            'classification' => ['nullable', Rule::in(['necesidad', 'deseo', 'ahorro'])],
            'color' => 'nullable|string|max:20',
            'icon' => 'nullable|string|max:50',
        ]);
    }
}
