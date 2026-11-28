<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LoanController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->loans()->with('payments')->orderBy('start_date', 'desc')->get()
            ->map(fn (Loan $l) => $this->present($l, false));
    }

    public function show(Loan $loan)
    {
        $this->authorizeOwner($loan);
        return $this->present($loan->load('payments'), true);
    }

    /** Calcula la tabla sin guardar. Si mandas `payment` en lugar de la tasa, calcula la tasa implícita. */
    public function preview(Request $request)
    {
        $data = $this->validatedTerms($request);
        return $this->buildSchedule($data);
    }

    public function store(Request $request)
    {
        $data = $this->validatedTerms($request) + $request->validate([
            'name' => 'required|string|max:100',
            'lender' => 'nullable|string|max:100',
            'lender_type' => ['required', Rule::in(Loan::LENDER_TYPES)],
            'color' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:2000',
            'paid_payments' => 'nullable|integer|min:0',
            'deposit_account_id' => ['nullable', $this->ownedExists('accounts')],
        ]);
        $s = $this->buildSchedule($data);
        $paidBefore = min((int) ($data['paid_payments'] ?? 0), count($s['rows']));

        $loan = DB::transaction(function () use ($request, $data, $s, $paidBefore) {
            $loan = $request->user()->loans()->create([
                ...collect($data)->only(['name', 'lender', 'lender_type', 'principal', 'with_iva', 'opening_fee', 'term', 'frequency', 'start_date', 'first_payment_date', 'notes'])->all(),
                'annual_rate' => $s['annual_rate'],
                'payment' => $s['payment'],
                'first_payment_date' => $s['first_payment_date'],
                'color' => $data['color'] ?? '#0F9D8A',
            ]);
            $loan->payments()->createMany($s['rows']);

            // Pagos hechos antes de registrar el préstamo: se marcan pagados sin generar movimientos.
            if ($paidBefore > 0) {
                $loan->payments()->where('number', '<=', $paidBefore)->update(['paid_at' => DB::raw('due_date')]);
            }

            // El dinero que recibiste entra a una cuenta (no cuenta como ingreso: es deuda).
            if (! empty($data['deposit_account_id'])) {
                $request->user()->transactions()->create([
                    'type' => 'prestamo',
                    'amount' => round($loan->principal - $loan->opening_fee, 2),
                    'date' => $loan->start_date->toDateString(),
                    'description' => "Préstamo {$loan->name}",
                    'account_id' => $data['deposit_account_id'],
                    'loan_id' => $loan->id,
                ]);
            }
            return $loan;
        });

        return response()->json($this->present($loan->load('payments'), true), 201);
    }

    /** Solo se editan datos descriptivos; las condiciones financieras quedan fijas (bórralo y créalo de nuevo si te equivocaste). */
    public function update(Request $request, Loan $loan)
    {
        $this->authorizeOwner($loan);
        $meta = $request->validate([
            'name' => 'required|string|max:100',
            'lender' => 'nullable|string|max:100',
            'lender_type' => ['required', Rule::in(Loan::LENDER_TYPES)],
            'color' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:2000',
        ]);

        // Solo datos descriptivos
        if (! $request->has('principal')) {
            $loan->update($meta);
            return $this->present($loan->load('payments'), true);
        }

        // Cambio de condiciones: se recalcula la tabla conservando los pagos ya registrados.
        $data = $this->validatedTerms($request) + $request->validate([
            'paid_payments' => 'nullable|integer|min:0',
            'deposit_account_id' => ['nullable', $this->ownedExists('accounts')],
        ]);
        $loan->load('payments');
        if ($loan->payments->where('kind', 'abono')->isNotEmpty()) {
            throw ValidationException::withMessages(['principal' => 'Este préstamo ya tiene abonos a capital; sus condiciones no se pueden cambiar. Puedes editar nombre, prestamista, color y notas.']);
        }

        $s = $this->buildSchedule($data);
        $paidCount = min((int) ($data['paid_payments'] ?? 0), count($s['rows']));
        // Pagos con movimiento registrado, en orden: se reasignan a las primeras cuotas.
        $linked = $loan->payments->whereNotNull('paid_at')->sortBy('number')->values();
        $withTx = $linked->whereNotNull('transaction_id')->count();
        if ($paidCount < $withTx) {
            throw ValidationException::withMessages(['paid_payments' => "Ya registraste {$withTx} pago(s) con movimiento. Para marcar menos, deshaz primero esos pagos en la tabla."]);
        }

        DB::transaction(function () use ($request, $loan, $meta, $data, $s, $paidCount, $linked) {
            $loan->update($meta + [
                ...collect($data)->only(['principal', 'with_iva', 'opening_fee', 'term', 'frequency', 'start_date'])->all(),
                'annual_rate' => $s['annual_rate'],
                'payment' => $s['payment'],
                'first_payment_date' => $s['first_payment_date'],
            ]);

            $loan->payments()->delete();
            $rows = $s['rows'];
            for ($i = 0; $i < $paidCount; $i++) {
                $old = $linked[$i] ?? null;
                $rows[$i]['paid_at'] = $old?->paid_at?->toDateString() ?? $rows[$i]['due_date'];
                $rows[$i]['transaction_id'] = $old?->transaction_id;
            }
            $loan->payments()->createMany($rows);

            // Depósito inicial: actualizar, crear o quitar según la cuenta elegida.
            $deposit = Transaction::where('loan_id', $loan->id)->where('type', 'prestamo')->first();
            if (empty($data['deposit_account_id'])) {
                $deposit?->delete();
            } else {
                $values = [
                    'amount' => round($loan->principal - $loan->opening_fee, 2),
                    'date' => $loan->start_date->toDateString(),
                    'account_id' => $data['deposit_account_id'],
                    'description' => "Préstamo {$loan->name}",
                ];
                $deposit ? $deposit->update($values) : $request->user()->transactions()->create($values + ['type' => 'prestamo', 'loan_id' => $loan->id]);
            }
        });

        return $this->present($loan->fresh('payments'), true);
    }

    public function destroy(Loan $loan)
    {
        $this->authorizeOwner($loan);

        if (Transaction::where('loan_id', $loan->id)->where('type', '!=', 'prestamo')->exists()) {
            return response()->json([
                'message' => 'El préstamo ya tiene pagos registrados como movimientos. Elimina primero esos pagos o déjalo como historial.',
            ], 422);
        }

        DB::transaction(function () use ($loan) {
            $loan->payments()->update(['transaction_id' => null]);
            Transaction::where('loan_id', $loan->id)->delete(); // depósito del préstamo
            $loan->delete();
        });

        return response()->noContent();
    }

    /** Registra el pago de una cuota: genera un gasto en la cuenta elegida (categoría "Pago de deudas"). */
    public function pay(Request $request, LoanPayment $payment)
    {
        $loan = $payment->loan;
        $this->authorizeOwner($loan);
        $data = $request->validate([
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'date' => 'required|date',
            'amount' => 'nullable|numeric|gt:0',
        ]);
        if ($payment->paid_at) {
            throw ValidationException::withMessages(['payment' => 'Este pago ya está registrado.']);
        }

        DB::transaction(function () use ($request, $loan, $payment, $data) {
            $tx = empty($data['account_id']) ? null : $request->user()->transactions()->create([
                'type' => 'gasto',
                'amount' => $data['amount'] ?? $payment->amount,
                'date' => $data['date'],
                'description' => "Pago préstamo {$loan->name} ({$payment->number}/{$loan->payments()->where('kind', 'cuota')->count()})",
                'category_id' => $this->debtCategoryId($request),
                'account_id' => $data['account_id'],
                'loan_id' => $loan->id,
            ]);
            $payment->update(['paid_at' => $data['date'], 'transaction_id' => $tx?->id]);
        });

        return $this->present($loan->load('payments'), true);
    }

    /** Deshace el pago de una cuota y elimina su movimiento. */
    public function undo(LoanPayment $payment)
    {
        $loan = $payment->loan;
        $this->authorizeOwner($loan);
        if ($payment->kind === 'abono') {
            throw ValidationException::withMessages(['payment' => 'Un abono a capital ya recalculó la tabla y no se puede deshacer.']);
        }

        DB::transaction(function () use ($payment) {
            $txId = $payment->transaction_id;
            $payment->update(['paid_at' => null, 'transaction_id' => null]);
            if ($txId) Transaction::whereKey($txId)->delete();
        });

        return $this->present($loan->load('payments'), true);
    }

    /**
     * Abono a capital (o liquidación anticipada).
     * mode=plazo: mantienes el pago y terminas antes. mode=pago: mantienes el plazo y baja el pago.
     * Con preview=true solo devuelve la comparación (cuánto ahorras).
     */
    public function prepay(Request $request, Loan $loan)
    {
        $this->authorizeOwner($loan);
        $loan->load('payments');
        $remaining = $loan->summary()['remaining_principal'];

        $data = $request->validate([
            'amount' => "required|numeric|gt:0|max:{$remaining}",
            'mode' => 'required|in:plazo,pago',
            'date' => 'required|date',
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'preview' => 'boolean',
        ], ['amount.max' => 'El abono no puede ser mayor al saldo pendiente ('.number_format($remaining, 2).').']);

        $pending = $loan->payments->whereNull('paid_at')->where('kind', 'cuota')->values();
        if ($pending->isEmpty()) {
            throw ValidationException::withMessages(['amount' => 'El préstamo ya está liquidado.']);
        }

        $amount = round((float) $data['amount'], 2);
        $newBalance = round($remaining - $amount, 2);
        $startIndex = $pending->first()->number - 1;
        $newRows = $newBalance > 0
            ? Loan::buildRows($newBalance, $loan->rate(), $loan->first_payment_date, $loan->frequency,
                $data['mode'] === 'pago' ? $pending->count() : null,
                $data['mode'] === 'plazo' ? $loan->payment : null, $startIndex)
            : [];

        $before = [
            'payments_left' => $pending->count(),
            'payment' => $loan->payment,
            'interest_left' => round($pending->sum('interest'), 2),
            'end_date' => $pending->last()->due_date->toDateString(),
        ];
        $after = [
            'payments_left' => count($newRows),
            'payment' => $newRows[0]['amount'] ?? 0,
            'interest_left' => round(array_sum(array_column($newRows, 'interest')), 2),
            'end_date' => $newRows ? end($newRows)['due_date'] : $data['date'],
        ];
        $comparison = compact('before', 'after') + ['interest_saved' => round($before['interest_left'] - $after['interest_left'], 2)];

        if ($request->boolean('preview')) {
            return $comparison;
        }

        DB::transaction(function () use ($request, $loan, $data, $amount, $newBalance, $newRows, $pending) {
            $tx = empty($data['account_id']) ? null : $request->user()->transactions()->create([
                'type' => 'gasto',
                'amount' => $amount,
                'date' => $data['date'],
                'description' => ($newBalance > 0 ? 'Abono a capital ' : 'Liquidación préstamo ').$loan->name,
                'category_id' => $this->debtCategoryId($request),
                'account_id' => $data['account_id'],
                'loan_id' => $loan->id,
            ]);

            LoanPayment::whereIn('id', $pending->pluck('id'))->delete();
            $loan->payments()->create([
                'kind' => 'abono', 'number' => null, 'due_date' => $data['date'], 'amount' => $amount, 'principal' => $amount,
                'interest' => 0, 'balance' => $newBalance, 'paid_at' => $data['date'], 'transaction_id' => $tx?->id,
            ]);
            $loan->payments()->createMany($newRows);
            if ($newRows) {
                $loan->update(['payment' => $newRows[0]['amount']]);
            }
        });

        return $this->present($loan->fresh('payments'), true) + ['comparison' => $comparison];
    }

    // ------------------------------------------------------------------

    private function present(Loan $loan, bool $withPayments): array
    {
        $arr = $loan->toArray();
        if (! $withPayments) unset($arr['payments']);
        return $arr + [
            'summary' => $loan->summary(),
            'deposit_account_id' => ($dep = Transaction::where('loan_id', $loan->id)->where('type', 'prestamo')->value('account_id')) ? (int) $dep : null,
        ];
    }

    private function debtCategoryId(Request $request): ?int
    {
        return $request->user()->categories()->where('type', 'gasto')->where('name', 'Pago de deudas')->value('id');
    }

    private function validatedTerms(Request $request): array
    {
        $data = $request->validate([
            'principal' => 'required|numeric|gt:0',
            'term' => 'required|integer|between:1,600',
            'frequency' => ['required', Rule::in(array_keys(Loan::FREQUENCIES))],
            'annual_rate' => 'nullable|required_without:payment|numeric|between:0,1000',
            'payment' => 'nullable|required_without:annual_rate|numeric|gt:0',
            'with_iva' => 'boolean',
            'opening_fee' => 'nullable|numeric|min:0',
            'period_fee' => 'nullable|numeric|min:0', // seguro / comisión por periodo (solo para comparar)
            'start_date' => 'required|date',
            'first_payment_date' => 'nullable|date|after_or_equal:start_date',
        ]);
        $data['with_iva'] = $request->boolean('with_iva', true);
        $data['opening_fee'] = (float) ($data['opening_fee'] ?? 0);
        return $data;
    }

    private function buildSchedule(array $data): array
    {
        $first = ! empty($data['first_payment_date'])
            ? Carbon::parse($data['first_payment_date'])
            : Loan::dueDate(Carbon::parse($data['start_date']), 1, $data['frequency']); // un periodo después de recibirlo

        $byPayment = ! isset($data['annual_rate']) || $data['annual_rate'] === null;
        if ($byPayment && $data['payment'] * $data['term'] < $data['principal']) {
            throw ValidationException::withMessages([
                'payment' => 'Con ese pago no se cubre ni el monto prestado ('.$data['term'].' × $'.number_format($data['payment'], 2).' = $'.number_format($data['payment'] * $data['term'], 2).').',
            ]);
        }
        $rate = ! $byPayment
            ? (float) $data['annual_rate']
            : Loan::impliedRate((float) $data['principal'], (int) $data['term'], (float) $data['payment'], $data['frequency'], $data['with_iva']);

        $s = Loan::schedule((float) $data['principal'], (int) $data['term'], $rate, $data['frequency'], $first, $data['with_iva']);
        $fee = (float) $data['opening_fee'];
        $periodFee = (float) ($data['period_fee'] ?? 0);
        $n = count($s['rows']);
        $cashflows = array_map(fn ($r) => ['amount' => $r['amount'] + $periodFee], $s['rows']);
        $perYear = Loan::FREQUENCIES[$data['frequency']];

        return $s + [
            'annual_rate' => $rate,
            'first_payment_date' => $first->toDateString(),
            'period_fee' => $periodFee,
            'payment_with_fees' => round($s['payment'] + $periodFee, 2),
            'total_fees' => round($fee + $periodFee * $n, 2),
            'total_paid' => round($s['total'] + $periodFee * $n + $fee, 2),
            'total_cost' => round($s['total_interest'] + $fee + $periodFee * $n, 2),
            'net_received' => round($data['principal'] - $fee, 2),
            'monthly_equivalent' => round(($s['payment'] + $periodFee) * $perYear / 12, 2),
            'months' => round($n * 12 / $perYear, 1),
            'cat' => $this->approxCat($data['principal'] - $fee, $cashflows, $perYear),
        ];
    }

    /** Costo anual efectivo aproximado: TIR anualizada del dinero neto recibido vs. los pagos (incluye comisión e IVA). */
    private function approxCat(float $net, array $rows, int $periods): ?float
    {
        if ($net <= 0 || ! $rows) return null;
        $npv = function ($r) use ($net, $rows) {
            $v = -$net;
            foreach ($rows as $i => $row) $v += $row['amount'] / pow(1 + $r, $i + 1);
            return $v;
        };
        if ($npv(0) <= 0) return 0.0;
        [$lo, $hi] = [0.0, 1.0];
        for ($i = 0; $i < 100; $i++) {
            $mid = ($lo + $hi) / 2;
            if ($npv($mid) > 0) $lo = $mid; else $hi = $mid;
        }
        return round((pow(1 + $lo, $periods) - 1) * 100, 1);
    }
}
