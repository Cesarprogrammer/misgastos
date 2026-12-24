<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FortnightAdjustment;
use App\Models\FortnightItem;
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

    // ---------------- Ajustes a un renglón del plan ----------------

    /**
     * Cambia un renglón solo para una fecha: otro monto (amount), pasarlo a otra fecha (move) o no contemplarlo (skip).
     * El súper y el gasto del día a día aceptan date nula = para todas las quincenas.
     */
    public function adjust(Request $request)
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:120', 'regex:/^(super|usual|[a-z]+:[A-Za-z0-9:]+)$/'],
            'date' => 'nullable|date',
            'action' => ['required', Rule::in(FortnightAdjustment::ACTIONS)],
            'amount' => 'nullable|required_if:action,amount|numeric|min:0',
            'move_to' => 'nullable|required_if:action,move|date|after:date',
        ], [
            'amount.required_if' => 'Escribe el monto.',
            'move_to.required_if' => 'Indica la nueva fecha.',
            'move_to.after' => 'La nueva fecha debe ser después de la original.',
        ]);
        $general = in_array($data['key'], ['super', 'usual'], true);
        if ($general && $data['action'] !== 'amount') {
            throw ValidationException::withMessages(['action' => 'Al súper y al gasto del día a día solo se les cambia el monto.']);
        }
        if (! $general && empty($data['date'])) {
            throw ValidationException::withMessages(['date' => 'Falta la fecha del pago.']);
        }

        $adj = $this->findAdjustment($request, $data['key'], $data['date'] ?? null) ?? new FortnightAdjustment();
        $adj->fill([
            'item_key' => $data['key'],
            'date' => $data['date'] ?? null,
            'action' => $data['action'],
            'amount' => $data['action'] === 'skip' ? null : ($data['amount'] ?? null),
            'move_to' => $data['action'] === 'move' ? $data['move_to'] : null,
        ]);
        $adj->user_id = $request->user()->id;
        $adj->save();

        return FortnightPlan::build($request->user(), (int) $request->input('count', 6));
    }

    /** Deshace el cambio: el renglón vuelve a calcularse como siempre. */
    public function resetAdjustment(Request $request)
    {
        $data = $request->validate([
            'key' => 'required|string|max:120',
            'date' => 'nullable|date',
        ]);
        $this->findAdjustment($request, $data['key'], $data['date'] ?? null)?->delete();
        return FortnightPlan::build($request->user(), (int) $request->input('count', 6));
    }

    private function findAdjustment(Request $request, string $key, ?string $date): ?FortnightAdjustment
    {
        return $request->user()->fortnightAdjustments()->where('item_key', $key)
            ->when($date, fn ($q) => $q->whereDate('date', $date), fn ($q) => $q->whereNull('date'))->first();
    }

    // ---------------- Gastos e ingresos puntuales ----------------

    public function storeItem(Request $request)
    {
        $item = $request->user()->fortnightItems()->create($this->validatedItem($request));
        return response()->json($item, 201);
    }

    public function updateItem(Request $request, FortnightItem $item)
    {
        $this->authorizeOwner($item);
        abort_if($item->transaction_id, 422, 'Ya está registrado en Movimientos: edítalo ahí.');
        $item->update($this->validatedItem($request));
        return $item;
    }

    public function destroyItem(FortnightItem $item)
    {
        $this->authorizeOwner($item);
        $item->delete(); // si ya se pagó, el movimiento se conserva
        return response()->noContent();
    }

    /** "Ya lo pagué" / "Ya me pagaron" de un renglón puntual: lo registra en Movimientos. */
    public function completeItem(Request $request, FortnightItem $item)
    {
        $this->authorizeOwner($item);
        if ($item->transaction_id) {
            throw ValidationException::withMessages(['amount' => 'Ya está registrado.']);
        }
        $data = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'date' => 'required|date',
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'credit_card_id' => ['nullable', $this->ownedExists('credit_cards')],
        ]);
        if ($item->type === 'ingreso') {
            if (empty($data['account_id'])) {
                throw ValidationException::withMessages(['account_id' => 'Indica la cuenta donde te depositaron.']);
            }
            $data['credit_card_id'] = null;
        } elseif (empty($data['account_id']) === empty($data['credit_card_id'])) {
            throw ValidationException::withMessages(['account_id' => 'Indica si pagaste con una cuenta o con una tarjeta (solo una).']);
        }

        DB::transaction(function () use ($request, $item, $data) {
            $tx = $request->user()->transactions()->create([
                'type' => $item->type,
                'amount' => $data['amount'],
                'date' => $data['date'],
                'description' => $item->name,
                'notes' => $item->notes,
                'category_id' => $item->category_id && $request->user()->categories()->whereKey($item->category_id)->exists() ? $item->category_id : null,
                'account_id' => $data['account_id'] ?? null,
                'credit_card_id' => $data['credit_card_id'] ?? null,
            ]);
            $item->update(['transaction_id' => $tx->id, 'amount' => $data['amount'], 'date' => $data['date']]);
        });

        return $item->fresh();
    }

    private function validatedItem(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(FortnightItem::TYPES)],
            'name' => 'required|string|max:100',
            'amount' => 'required|numeric|gt:0',
            'date' => 'required|date',
            'category_id' => ['nullable', $this->ownedExists('categories')],
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'credit_card_id' => ['nullable', $this->ownedExists('credit_cards')],
            'notes' => 'nullable|string|max:500',
        ], ['name.required' => 'Ponle un nombre.', 'amount.gt' => 'El monto debe ser mayor a 0.']);
        if ($data['type'] === 'ingreso' || ! empty($data['account_id'])) {
            $data['credit_card_id'] = null;
        }
        return $data;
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
