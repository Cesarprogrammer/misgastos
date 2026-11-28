<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CreditCard;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CreditCardController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->creditCards()->orderBy('name')->get()
            ->map(fn (CreditCard $c) => $c->toArray() + ['summary' => $c->summary()]);
    }

    public function show(CreditCard $creditCard)
    {
        $this->authorizeOwner($creditCard);

        return $creditCard->toArray() + [
            'summary' => $creditCard->summary(),
            'plans' => $creditCard->installmentPlans()->with(['installments', 'category:id,name,color,icon'])
                ->orderByDesc('purchase_date')->get(),
            'recent_transactions' => $creditCard->transactions()->with('category:id,name,color,icon', 'account:id,name', 'creditCard:id,name')
                ->orderByDesc('date')->orderByDesc('id')->limit(50)->get(),
        ];
    }

    public function store(Request $request)
    {
        $card = $request->user()->creditCards()->create($this->validated($request));
        return response()->json($card->toArray() + ['summary' => $card->summary()], 201);
    }

    public function update(Request $request, CreditCard $creditCard)
    {
        $this->authorizeOwner($creditCard);
        $creditCard->update($this->validated($request));
        return $creditCard->toArray() + ['summary' => $creditCard->summary()];
    }

    public function destroy(CreditCard $creditCard)
    {
        $this->authorizeOwner($creditCard);

        if (Transaction::where('credit_card_id', $creditCard->id)->exists()) {
            return response()->json([
                'message' => 'La tarjeta tiene movimientos registrados. Desactívala en lugar de eliminarla.',
            ], 422);
        }

        DB::transaction(function () use ($creditCard) {
            $creditCard->installmentPlans()->get()->each->delete(); // las mensualidades se borran en cascada
            $creditCard->user->recurringPayments()->where('credit_card_id', $creditCard->id)->update(['credit_card_id' => null]);
            $creditCard->delete();
        });

        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'bank' => 'nullable|string|max:100',
            'last_four' => 'nullable|digits:4',
            'credit_limit' => 'required|numeric|min:0',
            'cut_day' => 'required|integer|between:1,31',
            'payment_day' => 'required|integer|between:1,31',
            'annual_rate' => 'required|numeric|between:0,300',
            'initial_balance' => 'nullable|numeric|min:0',
            'color' => 'nullable|string|max:20',
            'is_active' => 'boolean',
        ]);
        $data['initial_balance'] = $data['initial_balance'] ?? 0;
        return $data;
    }
}
