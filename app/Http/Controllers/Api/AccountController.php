<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->accounts()->orderBy('name')->get()
            ->map(fn (Account $a) => $a->present());
    }

    public function store(Request $request)
    {
        $account = $request->user()->accounts()->create($this->validated($request));
        return response()->json($account->present(), 201);
    }

    public function update(Request $request, Account $account)
    {
        $this->authorizeOwner($account);
        $account->update($this->validated($request));
        return $account->present();
    }

    public function destroy(Account $account)
    {
        $this->authorizeOwner($account);

        $used = Transaction::where('account_id', $account->id)->orWhere('to_account_id', $account->id)->exists();
        if ($used) {
            return response()->json([
                'message' => 'La cuenta tiene movimientos registrados. Desactívala en lugar de eliminarla.',
            ], 422);
        }

        $account->user->recurringPayments()->where('account_id', $account->id)->update(['account_id' => null]);
        $account->user->incomeSources()->where('account_id', $account->id)->update(['account_id' => null]);
        $account->user->fortnightItems()->where('account_id', $account->id)->update(['account_id' => null]);
        $account->checks()->delete();
        $account->delete();
        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'type' => ['required', Rule::in(Account::TYPES)],
            'initial_balance' => 'required|numeric',
            'color' => 'nullable|string|max:20',
            'icon' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);
    }
}
