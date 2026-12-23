<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Registros (servicio del auto, carga de gasolina, recibo de luz...) que pueden registrarse también como gasto en Movimientos.
 * La petición trae "expense": true + account_id o credit_card_id (+ category_id opcional). El registro guarda transaction_id;
 * el movimiento se actualiza o se elimina junto con él.
 */
trait LinksExpense
{
    protected function validatedPayment(Request $request): array
    {
        $pay = $request->validate([
            'expense' => 'boolean',
            'account_id' => ['nullable', Rule::exists('accounts', 'id')->where('user_id', $request->user()->id)],
            'credit_card_id' => ['nullable', Rule::exists('credit_cards', 'id')->where('user_id', $request->user()->id)],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('user_id', $request->user()->id)->where('type', 'gasto')],
        ]);
        if (! empty($pay['expense']) && empty($pay['account_id']) === empty($pay['credit_card_id'])) {
            throw ValidationException::withMessages(['account_id' => 'Indica si pagaste con una cuenta o con una tarjeta de crédito (solo una).']);
        }
        return $pay;
    }

    /** Crea, actualiza o quita el gasto ligado. $defaultCategory: nombre de la categoría si no se eligió una. */
    protected function syncExpense(Request $request, Model $record, array $pay, float $amount, string $date, string $description, string $defaultCategory): void
    {
        $tx = $record->transaction_id ? Transaction::find($record->transaction_id) : null;

        if (empty($pay['expense']) || $amount <= 0) {
            if ($record->transaction_id) {
                $record->transaction_id = null;
                $record->save();
                $tx?->delete();
            }
            return;
        }

        $values = [
            'type' => 'gasto',
            'amount' => round($amount, 2),
            'date' => $date,
            'description' => mb_substr($description, 0, 255),
            'category_id' => $pay['category_id']
                ?? Category::where('user_id', $request->user()->id)->where('type', 'gasto')->where('name', $defaultCategory)->value('id'),
            'account_id' => $pay['account_id'] ?? null,
            'credit_card_id' => $pay['credit_card_id'] ?? null,
            'to_account_id' => null,
        ];

        if ($tx) {
            $tx->update($values);
        } else {
            $record->transaction_id = $request->user()->transactions()->create($values)->id;
            $record->save();
        }
    }

    /** Borra el registro y su gasto ligado (en ese orden, por la llave foránea). */
    protected function deleteWithExpense(Model $record): void
    {
        $txId = $record->transaction_id;
        $record->delete();
        if ($txId) Transaction::whereKey($txId)->delete();
    }
}
