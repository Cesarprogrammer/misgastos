<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TaxDeduction;
use App\Models\Transaction;
use App\Support\TaxRules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeductionController extends Controller
{
    public function index(Request $request)
    {
        $year = (int) $request->input('year', Carbon::today()->year);
        abort_if($year < 2000 || $year > 2100, 422);
        return TaxRules::summary($request->user(), $year);
    }

    /** Ingreso bruto anual (para topes y devolución estimada). */
    public function income(Request $request)
    {
        $data = $request->validate(['annual_gross_income' => 'nullable|numeric|min:0|max:999999999']);
        $request->user()->update($data);
        return ['annual_gross_income' => $request->user()->annual_gross_income];
    }

    /** Marca (o desmarca) un movimiento como deducible. */
    public function mark(Request $request, Transaction $transaction)
    {
        $this->authorizeOwner($transaction);
        $data = $request->validate([
            'deductible_type' => ['nullable', Rule::in([...array_keys(TaxRules::TYPES), 'ninguno'])],
            'has_invoice' => 'boolean',
        ]);
        if ($transaction->type !== 'gasto' && ! empty($data['deductible_type'])) {
            throw ValidationException::withMessages(['deductible_type' => 'Solo los gastos pueden ser deducibles.']);
        }
        $transaction->update($data);
        return $transaction;
    }

    public function store(Request $request)
    {
        return response()->json($request->user()->taxDeductions()->create($this->validated($request)), 201);
    }

    public function update(Request $request, TaxDeduction $deduction)
    {
        $this->authorizeOwner($deduction);
        $deduction->update($this->validated($request));
        return $deduction;
    }

    public function destroy(TaxDeduction $deduction)
    {
        $this->authorizeOwner($deduction);
        $deduction->delete();
        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'year' => 'required|integer|min:2000|max:2100',
            'type' => ['required', Rule::in(array_keys(TaxRules::TYPES))],
            'amount' => 'required|numeric|gt:0',
            'date' => 'nullable|date',
            'description' => 'required|string|max:150',
            'has_invoice' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ]);
        if (! empty($data['date']) && (int) substr($data['date'], 0, 4) !== (int) $data['year']) {
            throw ValidationException::withMessages(['date' => 'La fecha debe ser del mismo año de la deducción.']);
        }
        return $data;
    }
}
