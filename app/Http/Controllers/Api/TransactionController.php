<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\CreditCard;
use App\Models\LoanPayment;
use App\Models\Transaction;
use App\Support\TaxRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->filtered($request)
            ->with(['category:id,name,color,icon', 'account:id,name', 'toAccount:id,name', 'creditCard:id,name,last_four', 'loan:id,name'])
            ->orderByDesc('date')->orderByDesc('id');

        $totals = (clone $this->filtered($request))->selectRaw("
            SUM(CASE WHEN type = 'ingreso' THEN amount ELSE 0 END) AS ingresos,
            SUM(CASE WHEN type = 'gasto' THEN amount ELSE 0 END) AS gastos
        ")->first();

        $page = $query->paginate(min((int) $request->input('per_page', 25), 200));

        return response()->json($page->toArray() + [
            'totals' => [
                'ingresos' => (float) $totals->ingresos,
                'gastos' => (float) $totals->gastos,
            ],
        ]);
    }

    /** Exporta los movimientos filtrados a CSV (abre en Excel). */
    public function export(Request $request)
    {
        $rows = $this->filtered($request)
            ->with(['category:id,name', 'account:id,name', 'toAccount:id,name', 'creditCard:id,name'])
            ->orderBy('date')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para acentos en Excel
            fputcsv($out, ['Fecha', 'Tipo', 'Descripción', 'Categoría', 'Cuenta', 'Cuenta destino', 'Tarjeta', 'Monto', 'Notas']);
            foreach ($rows as $t) {
                fputcsv($out, [
                    $t->date->format('Y-m-d'), $t->type, $t->description, $t->category?->name,
                    $t->account?->name, $t->toAccount?->name, $t->creditCard?->name, $t->amount, $t->notes,
                ]);
            }
            fclose($out);
        }, 'movimientos.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request)
    {
        $tx = $request->user()->transactions()->create($this->validated($request));
        return response()->json($tx->load(['category', 'account', 'toAccount', 'creditCard']), 201);
    }

    public function update(Request $request, Transaction $transaction)
    {
        $this->authorizeOwner($transaction);
        $data = $this->validated($request, $transaction);

        // Los movimientos generados por un préstamo están amarrados a su tabla de amortización:
        // aquí solo se puede cambiar fecha, descripción, notas y categoría. Lo demás se cambia desde Préstamos.
        if ($transaction->loan_id) {
            $locked = ['type', 'amount', 'account_id', 'to_account_id', 'credit_card_id'];
            foreach ($locked as $field) {
                $old = $transaction->{$field};
                $new = $data[$field] ?? null;
                $changed = $field === 'amount' ? round((float) $old, 2) !== round((float) $new, 2) : (string) $old !== (string) $new;
                if ($changed) {
                    throw ValidationException::withMessages([
                        $field === 'type' ? 'type' : ($field === 'amount' ? 'amount' : 'account_id') =>
                            'Este movimiento pertenece a un préstamo: el tipo, monto y cuenta se cambian desde Préstamos (deshaciendo el pago o editando el préstamo).',
                    ]);
                }
            }
        }

        $transaction->update($data);
        return $transaction->load(['category', 'account', 'toAccount', 'creditCard']);
    }

    public function destroy(Transaction $transaction)
    {
        $this->authorizeOwner($transaction);

        // Si es el pago de un préstamo, la cuota vuelve a quedar pendiente.
        $loanPayment = LoanPayment::where('transaction_id', $transaction->id)->first();
        if ($loanPayment?->kind === 'abono') {
            return response()->json(['message' => 'Este movimiento es un abono a capital que ya recalculó la tabla del préstamo; no se puede eliminar.'], 422);
        }
        DB::transaction(function () use ($transaction, $loanPayment) {
            $loanPayment?->update(['paid_at' => null, 'transaction_id' => null]);
            // Si venía de Mi auto, Mi casa o el Súper, el registro se conserva sin el gasto ligado.
            foreach (['vehicle_services', 'vehicle_fuel_logs', 'vehicle_documents', 'home_services', 'home_utility_bills', 'home_documents', 'home_project_expenses', 'shopping_list_tickets', 'annual_event_logs', 'health_expenses', 'retirement_contributions', 'fortnight_items'] as $table) {
                DB::table($table)->where('transaction_id', $transaction->id)->update(['transaction_id' => null]);
            }
            $transaction->delete();
        });
        return response()->noContent();
    }

    private function filtered(Request $request)
    {
        return $request->user()->transactions()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('from'), fn ($q) => $q->where('date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->where('date', '<=', $request->to))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->filled('credit_card_id'), fn ($q) => $q->where('credit_card_id', $request->credit_card_id))
            ->when($request->filled('account_id'), fn ($q) => $q->where(fn ($w) => $w
                ->where('account_id', $request->account_id)->orWhere('to_account_id', $request->account_id)))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('description', 'like', '%'.$request->search.'%')
                ->orWhere('notes', 'like', '%'.$request->search.'%')));
    }

    private function validated(Request $request, ?Transaction $current = null): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Transaction::TYPES)],
            'amount' => 'required|numeric|gt:0',
            'date' => 'required|date',
            'description' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'category_id' => ['nullable', $this->ownedExists('categories')],
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'to_account_id' => ['nullable', 'different:account_id', $this->ownedExists('accounts')],
            'credit_card_id' => ['nullable', $this->ownedExists('credit_cards')],
            'deductible_type' => ['nullable', Rule::in([...array_keys(TaxRules::TYPES), 'ninguno'])],
            'has_invoice' => 'boolean',
        ]);
        if ($data['type'] !== 'gasto') {
            if (array_key_exists('deductible_type', $data)) $data['deductible_type'] = null;
            if (array_key_exists('has_invoice', $data)) $data['has_invoice'] = false;
        }

        // Reglas según el tipo de movimiento; se limpian los campos que no aplican.
        $errors = [];
        switch ($data['type']) {
            case 'ingreso':
                if (empty($data['account_id'])) $errors['account_id'] = 'Selecciona la cuenta que recibe el ingreso.';
                $data['to_account_id'] = $data['credit_card_id'] = null;
                break;
            case 'gasto':
                if (empty($data['account_id']) === empty($data['credit_card_id'])) {
                    $errors['account_id'] = 'Indica si pagaste con una cuenta o con una tarjeta de crédito (solo una).';
                }
                $data['to_account_id'] = null;
                break;
            case 'transferencia':
                if (empty($data['account_id']) || empty($data['to_account_id'])) {
                    $errors['to_account_id'] = 'Selecciona la cuenta origen y la cuenta destino.';
                }
                $data['credit_card_id'] = $data['category_id'] = null;
                break;
            case 'prestamo': // dinero recibido de un préstamo (no es ingreso)
                if (empty($data['account_id'])) $errors['account_id'] = 'Selecciona la cuenta donde recibiste el préstamo.';
                $data['to_account_id'] = $data['credit_card_id'] = $data['category_id'] = null;
                break;
            case 'pago_tarjeta':
                if (empty($data['account_id']) || empty($data['credit_card_id'])) {
                    $errors['credit_card_id'] = 'Selecciona la cuenta de donde pagas y la tarjeta.';
                }
                $data['to_account_id'] = $data['category_id'] = null;
                break;
        }

        // No se pueden registrar movimientos nuevos en cuentas o tarjetas desactivadas
        // (al editar, se permite conservar la que ya tenía).
        $inactive = fn (string $model, ?int $id, ?int $was) => $id && $id !== $was && ! $model::whereKey($id)->value('is_active');
        foreach (['account_id', 'to_account_id'] as $field) {
            if (! isset($errors[$field]) && $inactive(Account::class, $data[$field] ?? null, $current?->{$field})) {
                $errors[$field] = 'La cuenta seleccionada está desactivada. Actívala en Cuentas para usarla.';
            }
        }
        if ($inactive(CreditCard::class, $data['credit_card_id'] ?? null, $current?->credit_card_id)) {
            $errors['credit_card_id'] = 'La tarjeta seleccionada está desactivada. Actívala en Tarjetas para usarla.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }
}
