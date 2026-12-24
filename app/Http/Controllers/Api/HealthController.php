<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LinksExpense;
use App\Http\Controllers\Controller;
use App\Models\HealthCheckup;
use App\Models\HealthExpense;
use App\Models\HealthPerson;
use App\Models\HealthPolicy;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Mi salud: lo que cuesta cuidarte (gastos por persona y tipo, seguro, chequeos que se repiten). */
class HealthController extends Controller
{
    use LinksExpense;

    public function index(Request $request)
    {
        $user = $request->user();
        $year = (int) $request->input('year', Carbon::today()->year);
        abort_if($year < 2000 || $year > 2100, 422);

        $people = $user->healthPeople()->orderByDesc('is_active')->orderBy('id')->get();
        $expenses = $user->healthExpenses()->with(['person:id,name,color', 'transaction:id,account_id,credit_card_id,category_id'])
            ->whereBetween('date', ["$year-01-01", "$year-12-31"])->orderByDesc('date')->orderByDesc('id')->get();
        $policies = $user->healthPolicies()->orderByDesc('is_active')->orderBy('id')->get()->map(fn ($p) => $this->presentPolicy($p, $user));
        $checkups = self::checkups($user)->values();

        return [
            'year' => $year,
            'kinds' => collect(HealthExpense::KINDS)->map(fn ($k, $key) => ['value' => $key, 'title' => $k[0], 'icon' => $k[1], 'deductible' => $k[2]])->values(),
            'relations' => collect(HealthPerson::RELATIONS)->map(fn ($t, $v) => ['value' => $v, 'title' => $t])->values(),
            'policy_kinds' => collect(HealthPolicy::KINDS)->map(fn ($t, $v) => ['value' => $v, 'title' => $t])->values(),
            'people' => $people,
            'policies' => $policies,
            'checkups' => $checkups,
            'expenses' => $expenses,
            'summary' => $this->summary($user, $year, $expenses, $people, $policies),
        ];
    }

    // ---------------- Resumen ----------------

    private function summary(User $user, int $year, Collection $expenses, Collection $people, Collection $policies): array
    {
        $net = fn ($e) => max(0, $e->amount - $e->reimbursed);
        $total = round($expenses->sum($net), 2);

        // Gastos de Salud registrados directo en Movimientos (no desde aquí)
        $saludId = $user->categories()->where('name', 'Salud')->value('id');
        $other = $saludId ? round((float) $user->transactions()->where('type', 'gasto')->where('category_id', $saludId)
            ->whereBetween('date', ["$year-01-01", "$year-12-31"])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('health_expenses')->whereColumn('health_expenses.transaction_id', 'transactions.id'))
            ->sum('amount'), 2) : 0;

        $byKind = $expenses->groupBy('kind')->map(fn ($g, $k) => ['kind' => $k, 'title' => HealthExpense::KINDS[$k][0] ?? $k, 'icon' => HealthExpense::KINDS[$k][1] ?? 'mdi-medical-bag',
            'total' => round($g->sum($net), 2), 'count' => $g->count()])->sortByDesc('total')->values();
        $byPerson = $expenses->groupBy(fn ($e) => $e->person_id ?? 0)->map(function ($g, $id) use ($people, $net) {
            $p = $people->firstWhere('id', $id);
            return ['person_id' => $id ?: null, 'name' => $p?->name ?? 'Sin asignar', 'color' => $p?->color ?? '#9E9E9E', 'total' => round($g->sum($net), 2), 'count' => $g->count()];
        })->sortByDesc('total')->values();
        $byMonth = [];
        for ($m = 1; $m <= 12; $m++) {
            $byMonth[] = round($expenses->filter(fn ($e) => $e->date->month === $m)->sum($net), 2);
        }

        $deductible = $expenses->filter(fn ($e) => $e->deductibleType() !== null);
        $missingInvoice = $deductible->where('has_invoice', false);
        $medicines = round($expenses->where('kind', 'medicinas')->sum($net), 2);
        $prev = round($user->healthExpenses()->whereBetween('date', [($year - 1).'-01-01', ($year - 1).'-12-31'])->get()->sum($net), 2);
        $reimbursed = round($expenses->sum('reimbursed'), 2);

        // ¿Cuánto tener a la mano para una emergencia médica?
        $gmm = $policies->where('is_active', true)->where('kind', 'gmm')->sortBy('max_out_of_pocket')->first();
        $fund = (float) $user->savingsGoals()->where('is_emergency_fund', true)->with('contributions')->get()->sum(fn ($g) => $g->contributions->sum('amount'));

        $tips = [];
        if ($missingInvoice->count()) {
            $tips[] = ['type' => 'warning', 'icon' => 'mdi-file-document-alert', 'text' => "Pide factura de {$missingInvoice->count()} gasto(s) por $"
                .number_format($missingInvoice->sum('amount'), 2).': son deducibles y sin factura no cuentan.'];
        }
        if ($total > 0 && $medicines / $total > 0.3) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-pill', 'text' => 'Las medicinas son el '.round($medicines / $total * 100).'% de tu gasto en salud y no son deducibles. Pregunta por genéricos (mismo componente, más baratos) y compara farmacias.'];
        }
        if (! $gmm) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-shield-alert', 'text' => 'Sin seguro de gastos médicos, una hospitalización la pagarías completa. Revisa si tienes IMSS/ISSSTE vigente, si tu empresa da seguro, o cotiza uno: la prima es deducible.'];
        } elseif ($gmm['max_out_of_pocket'] !== null && $fund < $gmm['max_out_of_pocket']) {
            $tips[] = ['type' => 'warning', 'icon' => 'mdi-shield-half-full', 'text' => 'Con tu seguro, en una hospitalización pagarías hasta $'.number_format($gmm['max_out_of_pocket'], 2)
                .' (deducible + coaseguro). Tu fondo de emergencia tiene $'.number_format($fund, 2).'.'];
        }
        if ($prev > 0 && $total > $prev * 1.25 && Carbon::today()->year === $year) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-trending-up', 'text' => 'Este año llevas $'.number_format($total, 2).' en salud, más que todo '.($year - 1).' ($'.number_format($prev, 2).').'];
        }

        return [
            'total' => $total,
            'other_salud' => $other,
            'premiums' => round($policies->where('is_active', true)->where('paid_by', 'yo')->sum('premium'), 2),
            'reimbursed' => $reimbursed,
            'previous_year' => $prev,
            'monthly_avg' => round(($total + $other) / (Carbon::today()->year === $year ? max(1, Carbon::today()->month) : 12), 2),
            'by_kind' => $byKind,
            'by_person' => $byPerson,
            'by_month' => $byMonth,
            'deductible_total' => round($deductible->sum('amount'), 2),
            'missing_invoice' => $missingInvoice->count(),
            'medicines' => $medicines,
            'emergency' => ['max_out_of_pocket' => $gmm['max_out_of_pocket'] ?? null, 'policy' => $gmm['insurer'] ?? null, 'fund' => round($fund, 2)],
            'tips' => $tips,
        ];
    }

    private function presentPolicy(HealthPolicy $p, User $user): array
    {
        $today = Carbon::today();
        return $p->toArray() + [
            'kind_label' => HealthPolicy::KINDS[$p->kind] ?? $p->kind,
            'installment' => $p->installment(),
            'monthly' => round($p->premium / 12, 2),
            'max_out_of_pocket' => $p->maxOutOfPocket(),
            'days_to_payment' => $p->renewal_date ? (int) $today->diffInDays($p->renewal_date, false) : null,
            'paid_this_year' => round((float) $user->healthExpenses()->where('policy_id', $p->id)->whereYear('date', $today->year)->sum('amount'), 2),
        ];
    }

    /** Chequeos con su última vez, cuándo toca el siguiente y cuánto costó. También lo usa la agenda. */
    public static function checkups(User $user): Collection
    {
        $today = Carbon::today();
        $people = $user->healthPeople()->pluck('name', 'id');
        $last = $user->healthExpenses()->whereNotNull('checkup_id')->orderByDesc('date')->orderByDesc('id')->get()->groupBy('checkup_id')->map->first();

        return $user->healthCheckups()->orderByDesc('is_active')->orderBy('name')->get()->map(function (HealthCheckup $c) use ($last, $today, $people) {
            $l = $last->get($c->id);
            $lastDate = $l?->date ?? $c->base_date;
            if ($l && $c->base_date && $c->base_date->gt($l->date)) $lastDate = $c->base_date;
            $next = $lastDate?->copy()->addMonthsNoOverflow($c->interval_months);
            $days = $next ? (int) $today->diffInDays($next, false) : null;
            $status = ! $lastDate ? 'sin_registro' : ($days <= 0 ? 'vencido' : ($days <= 30 ? 'proximo' : 'ok'));

            return $c->toArray() + [
                'person_name' => $c->person_id ? ($people[$c->person_id] ?? null) : null,
                'kind_label' => HealthExpense::KINDS[$c->kind][0] ?? $c->kind,
                'icon' => HealthExpense::KINDS[$c->kind][1] ?? 'mdi-calendar-heart',
                'last_date' => $lastDate?->toDateString(),
                'last_cost' => $l?->amount ?? $c->estimated_cost,
                'next_date' => $next?->toDateString(),
                'days_left' => $days,
                'status' => $c->is_active ? $status : 'inactivo',
            ];
        });
    }

    // ---------------- Gastos ----------------

    public function storeExpense(Request $request)
    {
        $data = $this->validatedExpense($request);
        $pay = $this->validatedPayment($request);
        $e = DB::transaction(function () use ($request, $data, $pay) {
            $e = $request->user()->healthExpenses()->create($data);
            $this->afterSave($request, $e, $pay, true);
            return $e;
        });
        return response()->json($e->load('transaction'), 201);
    }

    public function updateExpense(Request $request, HealthExpense $expense)
    {
        $this->authorizeOwner($expense);
        $data = $this->validatedExpense($request);
        $pay = $this->validatedPayment($request);
        DB::transaction(function () use ($request, $expense, $data, $pay) {
            $expense->update($data);
            $this->afterSave($request, $expense, $pay, false);
        });
        return $expense->load('transaction');
    }

    public function destroyExpense(HealthExpense $expense)
    {
        $this->authorizeOwner($expense);
        $this->deleteWithExpense($expense);
        return response()->noContent();
    }

    /** Gasto ligado en Movimientos (marcado deducible si aplica) y, si es el pago del seguro, mueve su próximo pago. */
    private function afterSave(Request $request, HealthExpense $e, array $pay, bool $created): void
    {
        $who = $e->person_id ? ' · '.HealthPerson::find($e->person_id)?->name : '';
        $this->syncExpense($request, $e, $pay, $e->amount, $e->date->toDateString(), $e->concept.$who, $e->kind === 'prima' ? 'Seguros' : 'Salud');
        if ($e->transaction_id) {
            Transaction::whereKey($e->transaction_id)->update(['deductible_type' => $e->deductibleType() ?? 'ninguno', 'has_invoice' => (bool) $e->has_invoice]);
        }
        if ($created && $e->kind === 'prima' && $e->policy_id) {
            $p = HealthPolicy::find($e->policy_id);
            if ($p && $p->renewal_date && $p->renewal_date->lte($e->date->copy()->addDays(45))) {
                $p->update(['renewal_date' => $p->advance($p->renewal_date)]);
            }
        }
    }

    private function validatedExpense(Request $request): array
    {
        $uid = $request->user()->id;
        $data = $request->validate([
            'person_id' => ['nullable', Rule::exists('health_people', 'id')->where('user_id', $uid)],
            'checkup_id' => ['nullable', Rule::exists('health_checkups', 'id')->where('user_id', $uid)],
            'policy_id' => ['nullable', Rule::exists('health_policies', 'id')->where('user_id', $uid)],
            'date' => 'required|date',
            'kind' => ['required', Rule::in(array_keys(HealthExpense::KINDS))],
            'concept' => 'required|string|max:150',
            'provider' => 'nullable|string|max:100',
            'amount' => 'required|numeric|gt:0',
            'reimbursed' => 'nullable|numeric|min:0|lte:amount',
            'has_invoice' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['reimbursed'] = $data['reimbursed'] ?? 0;
        $data['has_invoice'] = (bool) ($data['has_invoice'] ?? false);
        return $data;
    }

    // ---------------- Personas ----------------

    public function storePerson(Request $request)
    {
        return response()->json($request->user()->healthPeople()->create($this->validatedPerson($request)), 201);
    }

    public function updatePerson(Request $request, HealthPerson $person)
    {
        $this->authorizeOwner($person);
        $person->update($this->validatedPerson($request));
        return $person;
    }

    public function destroyPerson(HealthPerson $person)
    {
        $this->authorizeOwner($person);
        DB::transaction(function () use ($person) {
            HealthExpense::where('person_id', $person->id)->update(['person_id' => null]);
            HealthCheckup::where('person_id', $person->id)->update(['person_id' => null]);
            $person->delete();
        });
        return response()->noContent();
    }

    private function validatedPerson(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:60',
            'relation' => ['required', Rule::in(array_keys(HealthPerson::RELATIONS))],
            'color' => 'nullable|string|max:20',
            'is_active' => 'boolean',
        ]);
    }

    // ---------------- Seguros ----------------

    public function storePolicy(Request $request)
    {
        return response()->json($request->user()->healthPolicies()->create($this->validatedPolicy($request)), 201);
    }

    public function updatePolicy(Request $request, HealthPolicy $policy)
    {
        $this->authorizeOwner($policy);
        $policy->update($this->validatedPolicy($request));
        return $policy;
    }

    public function destroyPolicy(HealthPolicy $policy)
    {
        $this->authorizeOwner($policy);
        DB::transaction(function () use ($policy) {
            HealthExpense::where('policy_id', $policy->id)->update(['policy_id' => null]);
            $policy->delete();
        });
        return response()->noContent();
    }

    private function validatedPolicy(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', Rule::in(array_keys(HealthPolicy::KINDS))],
            'insurer' => 'required|string|max:80',
            'policy_number' => 'nullable|string|max:40',
            'paid_by' => ['required', Rule::in(['yo', 'empresa'])],
            'premium' => 'required|numeric|min:0',
            'pay_frequency' => ['required', Rule::in(array_keys(HealthPolicy::FREQUENCIES))],
            'renewal_date' => 'nullable|date',
            'deductible' => 'nullable|numeric|min:0',
            'coinsurance_pct' => 'nullable|numeric|min:0|max:100',
            'coinsurance_cap' => 'nullable|numeric|min:0',
            'sum_insured' => 'nullable|numeric|min:0',
            'covers' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:40',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ]);
    }

    // ---------------- Chequeos ----------------

    public function storeCheckup(Request $request)
    {
        return response()->json($request->user()->healthCheckups()->create($this->validatedCheckup($request)), 201);
    }

    public function updateCheckup(Request $request, HealthCheckup $checkup)
    {
        $this->authorizeOwner($checkup);
        $checkup->update($this->validatedCheckup($request));
        return $checkup;
    }

    public function destroyCheckup(HealthCheckup $checkup)
    {
        $this->authorizeOwner($checkup);
        DB::transaction(function () use ($checkup) {
            HealthExpense::where('checkup_id', $checkup->id)->update(['checkup_id' => null]);
            $checkup->delete();
        });
        return response()->noContent();
    }

    private function validatedCheckup(Request $request): array
    {
        return $request->validate([
            'person_id' => ['nullable', Rule::exists('health_people', 'id')->where('user_id', $request->user()->id)],
            'name' => 'required|string|max:80',
            'kind' => ['required', Rule::in(array_keys(HealthExpense::KINDS))],
            'interval_months' => 'required|integer|min:1|max:120',
            'base_date' => 'nullable|date',
            'estimated_cost' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
        ]);
    }
}
