<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecurringPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RecurringPaymentController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->recurringPayments()
            ->with(['category:id,name,color,icon', 'account:id,name', 'creditCard:id,name,last_four'])
            ->orderBy('next_date')->get()
            ->map(fn (RecurringPayment $r) => $r->toArray() + ['monthly_equivalent' => $r->monthlyEquivalent()]);
    }

    public function store(Request $request)
    {
        return response()->json($request->user()->recurringPayments()->create($this->validated($request)), 201);
    }

    public function update(Request $request, RecurringPayment $recurringPayment)
    {
        $this->authorizeOwner($recurringPayment);
        $recurringPayment->update($this->validated($request));
        return $recurringPayment;
    }

    public function destroy(RecurringPayment $recurringPayment)
    {
        $this->authorizeOwner($recurringPayment);
        $recurringPayment->delete();
        return response()->noContent();
    }

    /** Registra el pago como gasto y mueve la próxima fecha según la frecuencia. */
    public function pay(Request $request, RecurringPayment $recurringPayment)
    {
        $this->authorizeOwner($recurringPayment);
        $data = $request->validate([
            'amount' => 'nullable|numeric|gt:0',
            'date' => 'nullable|date',
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'credit_card_id' => ['nullable', $this->ownedExists('credit_cards')],
            'update_amount' => 'boolean', // guarda el monto pagado como nuevo aproximado (pagos que varían, como la luz)
        ]);

        $accountId = $data['account_id'] ?? $recurringPayment->account_id;
        $cardId = $accountId ? null : ($data['credit_card_id'] ?? $recurringPayment->credit_card_id);
        abort_if(! $accountId && ! $cardId, 422, 'Indica la cuenta o tarjeta con la que se paga.');

        DB::transaction(function () use ($request, $recurringPayment, $data, $accountId, $cardId) {
            $request->user()->transactions()->create([
                'type' => 'gasto',
                'amount' => $data['amount'] ?? $recurringPayment->amount,
                'date' => $data['date'] ?? Carbon::today()->toDateString(),
                'description' => $recurringPayment->name,
                'category_id' => $recurringPayment->category_id,
                'account_id' => $accountId,
                'credit_card_id' => $cardId,
            ]);
            $recurringPayment->next_date = $recurringPayment->advance($recurringPayment->next_date);
            if (! empty($data['update_amount']) && isset($data['amount'])) {
                $recurringPayment->amount = $data['amount'];
            }
            $recurringPayment->save();
        });

        return $recurringPayment->fresh();
    }

    /** Omite el pago de este periodo (solo mueve la fecha). */
    public function skip(RecurringPayment $recurringPayment)
    {
        $this->authorizeOwner($recurringPayment);
        $recurringPayment->next_date = $recurringPayment->advance($recurringPayment->next_date);
        $recurringPayment->save();
        return $recurringPayment;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'amount' => 'required|numeric|gt:0',
            'category_id' => ['nullable', $this->ownedExists('categories')],
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'credit_card_id' => ['nullable', $this->ownedExists('credit_cards')],
            'frequency' => ['required', Rule::in(RecurringPayment::FREQUENCIES)],
            'next_date' => 'required|date',
            'is_active' => 'boolean',
            'remind_days' => 'sometimes|required|integer|min:0|max:60',
        ]);
    }
}
