<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountCheck;
use Illuminate\Http\Request;

/** Historial de cuadres de una cuenta: saldo real anotado vs. registros. Nunca crea ni modifica movimientos. */
class AccountCheckController extends Controller
{
    public function index(Account $account)
    {
        $this->authorizeOwner($account);
        return $account->checks()->orderByDesc('date')->orderByDesc('id')->get()
            ->map(fn (AccountCheck $c) => $c->present($account));
    }

    /** Anota un cuadre. Si ya hay uno en esa fecha, lo actualiza (un cuadre por día). */
    public function store(Request $request, Account $account)
    {
        $this->authorizeOwner($account);
        $data = $this->validated($request);

        $check = $account->checks()->firstOrNew(['date' => $data['date']]);
        $check->fill($data + ['system_balance' => $account->currentBalance($data['date'])]);
        $check->user_id = $request->user()->id;
        $check->save();

        return response()->json($check->present($account), $check->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, AccountCheck $check)
    {
        $this->authorizeOwner($check);
        $data = $this->validated($request);

        $clash = $check->account->checks()->where('date', $data['date'])->where('id', '!=', $check->id)->exists();
        abort_if($clash, 422, 'Ya hay un cuadre en esa fecha. Edita ese o elige otra fecha.');

        $check->update($data + ['system_balance' => $check->account->currentBalance($data['date'])]);
        return $check->present();
    }

    public function destroy(AccountCheck $check)
    {
        $this->authorizeOwner($check);
        $check->delete();
        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'real_balance' => 'required|numeric',
            'date' => 'required|date|before_or_equal:today',
            'notes' => 'nullable|string|max:500',
        ], ['date.before_or_equal' => 'La fecha no puede ser futura.']);
    }
}
