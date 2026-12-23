<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\IncomeSource;
use App\Support\FortnightPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FortnightController extends Controller
{
    public function index(Request $request)
    {
        $count = min(12, max(2, (int) $request->input('count', 6)));
        return FortnightPlan::build($request->user(), $count);
    }

    public function sources(Request $request)
    {
        return $request->user()->incomeSources()->with(['account:id,name', 'category:id,name,color,icon'])->orderByDesc('is_active')->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        return response()->json($request->user()->incomeSources()->create($this->validated($request)), 201);
    }

    public function update(Request $request, IncomeSource $incomeSource)
    {
        $this->authorizeOwner($incomeSource);
        $incomeSource->update($this->validated($request));
        return $incomeSource;
    }

    public function destroy(IncomeSource $incomeSource)
    {
        $this->authorizeOwner($incomeSource);
        $incomeSource->delete();
        return response()->noContent();
    }

    /** "Ya me pagaron": registra el ingreso y programa el siguiente. */
    public function received(Request $request, IncomeSource $incomeSource)
    {
        $this->authorizeOwner($incomeSource);
        $data = $request->validate([
            'amount' => 'nullable|numeric|gt:0',
            'date' => 'nullable|date',
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'update_amount' => 'boolean', // el sueldo cambió: guardar este monto para las siguientes
        ]);
        $accountId = $data['account_id'] ?? $incomeSource->account_id;
        if (! $accountId) {
            throw ValidationException::withMessages(['account_id' => 'Indica la cuenta donde te depositaron.']);
        }

        DB::transaction(function () use ($request, $incomeSource, $data, $accountId) {
            $request->user()->transactions()->create([
                'type' => 'ingreso',
                'amount' => $data['amount'] ?? $incomeSource->amount,
                'date' => $data['date'] ?? Carbon::today()->toDateString(),
                'description' => $incomeSource->name,
                'category_id' => $incomeSource->category_id ?? $request->user()->categories()->where('name', 'Salario')->value('id'),
                'account_id' => $accountId,
            ]);
            $incomeSource->next_date = $incomeSource->advance($incomeSource->next_date);
            if (! empty($data['update_amount']) && isset($data['amount'])) {
                $incomeSource->amount = $data['amount'];
            }
            $incomeSource->save();
        });

        return $incomeSource->fresh();
    }

    /** Este pago no llegó (o ya lo registraste aparte): solo mueve la fecha. */
    public function skip(IncomeSource $incomeSource)
    {
        $this->authorizeOwner($incomeSource);
        $incomeSource->next_date = $incomeSource->advance($incomeSource->next_date);
        $incomeSource->save();
        return $incomeSource;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:80',
            'amount' => 'required|numeric|gt:0',
            'frequency' => ['required', Rule::in(IncomeSource::FREQUENCIES)],
            'next_date' => 'required|date',
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'category_id' => ['nullable', $this->ownedExists('categories')],
            'is_active' => 'boolean',
        ]);
    }
}
