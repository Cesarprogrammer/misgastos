<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LinksExpense;
use App\Http\Controllers\Controller;
use App\Models\RetirementContribution;
use App\Models\RetirementProfile;
use App\Support\RetirementProjection;
use App\Support\TaxRules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Mi retiro (Ley 97): Afore, semanas, pensión estimada y aportaciones voluntarias. */
class RetirementController extends Controller
{
    use LinksExpense;

    public function index(Request $request)
    {
        $user = $request->user();
        $p = $user->retirementProfile;
        $contributions = $user->retirementContributions()->with('transaction:id,account_id,credit_card_id,category_id')->orderByDesc('date')->orderByDesc('id')->get();
        $snapshots = $user->retirementSnapshots()->orderBy('date')->get();

        if (! $p) {
            return ['profile' => null, 'contributions' => $contributions, 'snapshots' => $snapshots, 'kinds' => $this->kinds()];
        }

        $extra = (float) ($request->validate(['extra' => 'nullable|numeric|min:0|max:1000000'])['extra'] ?? 0);
        $proj = RetirementProjection::run($user, $p, $extra);

        // Deducción de aportaciones voluntarias: hasta 10% del ingreso anual, máximo 5 UMA
        $year = Carbon::today()->year;
        $income = $user->annual_gross_income ?: $p->monthly_salary * 12;
        $deductLimit = round(min($income * 0.10, TaxRules::umaAnnual($year) * 5), 2);
        $deductedYear = round((float) $contributions->filter(fn ($c) => $c->deductible && $c->date->year === $year)->sum('amount')
            + (float) $user->taxDeductions()->where('year', $year)->where('type', 'retiro')->sum('amount'), 2);

        return [
            'profile' => $p,
            'projection' => $proj,
            'contributions' => $contributions,
            'contributed_year' => round($contributions->filter(fn ($c) => $c->date->year === $year)->sum('amount'), 2),
            'snapshots' => $snapshots,
            'deduction' => ['limit' => $deductLimit, 'used' => $deductedYear, 'left' => max(0, round($deductLimit - $deductedYear, 2)),
                'rate' => TaxRules::marginalRate($income)],
            'tips' => $this->tips($p, $proj, $snapshots, $deductLimit, $deductedYear, $income),
            'kinds' => $this->kinds(),
        ];
    }

    private function kinds(): array
    {
        return collect(RetirementContribution::KINDS)->map(fn ($t, $v) => ['value' => $v, 'title' => $t])->values()->all();
    }

    private function tips(RetirementProfile $p, array $proj, $snapshots, float $deductLimit, float $deducted, float $income): array
    {
        $tips = [];
        $money = fn ($v) => '$'.number_format($v, 2);
        if ($proj['weeks_at_retirement'] !== null && $proj['weeks_at_retirement'] < $proj['weeks_required']) {
            $tips[] = ['type' => 'error', 'icon' => 'mdi-calendar-alert', 'text' => "Llegarías a los {$p->retire_age} con ~{$proj['weeks_at_retirement']} semanas y se piden {$proj['weeks_required']}. Sin ellas no hay pensión: te devuelven tu saldo en una sola exhibición."];
        } elseif ($p->weeks === null) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-calendar-check', 'text' => 'Agrega tus semanas cotizadas (constancia en la app IMSS Digital) para revisar que alcances las 1,000 que se piden para pensionarte.'];
        }
        if ($proj['needed_extra'] > 0) {
            $tips[] = ['type' => 'warning', 'icon' => 'mdi-trending-up', 'text' => "Con lo obligatorio tu pensión sería el {$proj['replacement']}% de tu sueldo. Para llegar al {$p->target_replacement}% necesitas aportar ~".$money($proj['needed_extra']).' extra al mes.'];
        } else {
            $tips[] = ['type' => 'success', 'icon' => 'mdi-check-decagram', 'text' => "Vas para una pensión de ~{$proj['replacement']}% de tu sueldo, arriba de tu meta del {$p->target_replacement}%."];
        }
        if ($deductLimit - $deducted >= 100) {
            $rate = TaxRules::marginalRate($income);
            $tips[] = ['type' => 'info', 'icon' => 'mdi-file-percent-outline', 'text' => 'Este año aún puedes deducir '.$money($deductLimit - $deducted)
                .' en aportaciones voluntarias de largo plazo: con tu tasa (~'.$rate.'%) el SAT te regresaría hasta '.$money(($deductLimit - $deducted) * $rate / 100).'.'];
        }
        if ($p->monthly_salary <= 17500) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-hand-heart', 'text' => 'Si tu salario está por debajo del promedio del IMSS (~$17,000 al mes), al pensionarte podrías recibir el complemento del Fondo de Pensiones para el Bienestar. No está incluido en este cálculo.'];
        }
        if ($proj['has_infonavit']) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-home-percent', 'text' => 'Como tienes crédito Infonavit, la aportación de vivienda (5%) se va a tu crédito. Cuando lo termines vuelve a tu subcuenta, y lo que no uses te lo entregan al pensionarte.'];
        }
        if ($p->balance_date->diffInMonths(Carbon::today()) >= 4) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-update', 'text' => 'Tu saldo es del '.$p->balance_date->locale('es')->isoFormat('D [de] MMMM YYYY').'. Actualízalo con tu último estado de cuenta (llega cada 4 meses) o en la app AFORE Móvil.'];
        }
        if ($snapshots->count() >= 2) {
            [$a, $b] = [$snapshots[$snapshots->count() - 2], $snapshots->last()];
            $diff = ($b->balance_rcv + $b->balance_voluntary) - ($a->balance_rcv + $a->balance_voluntary);
            if ($diff < 0) {
                $tips[] = ['type' => 'info', 'icon' => 'mdi-chart-line-variant', 'text' => 'Tu Afore bajó '.$money(-$diff).' entre tus dos últimos registros. Es normal cuando caen los mercados; lo que cuenta es el largo plazo.'];
            }
        }
        return $tips;
    }

    public function saveProfile(Request $request)
    {
        $data = $request->validate([
            'birth_date' => 'required|date|before:-15 years|after:-90 years',
            'retire_age' => 'required|integer|min:60|max:75',
            'afore' => 'nullable|string|max:60',
            'monthly_salary' => 'required|numeric|gt:0',
            'balance_rcv' => 'required|numeric|min:0',
            'balance_voluntary' => 'nullable|numeric|min:0',
            'balance_housing' => 'nullable|numeric|min:0',
            'balance_date' => 'required|date|before_or_equal:today',
            'weeks' => 'nullable|integer|min:0|max:3000',
            'weeks_date' => 'nullable|date|before_or_equal:today',
            'real_return' => 'nullable|numeric|min:0|max:10',
            'salary_growth' => 'nullable|numeric|min:0|max:5',
            'years_in_retirement' => 'nullable|integer|min:5|max:40',
            'target_replacement' => 'nullable|integer|min:20|max:120',
            'monthly_contribution' => 'nullable|numeric|min:0',
            'include_bienestar' => 'boolean',
            'bienestar_bimonthly' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data = array_merge(['balance_voluntary' => 0, 'balance_housing' => 0, 'real_return' => 4, 'salary_growth' => 1, 'years_in_retirement' => 20,
            'target_replacement' => 70, 'bienestar_bimonthly' => 6200], array_filter($data, fn ($v) => $v !== null)) + ['weeks' => null, 'weeks_date' => null, 'monthly_contribution' => null];
        if ($data['weeks'] !== null && empty($data['weeks_date'])) {
            $data['weeks_date'] = Carbon::today()->toDateString();
        }

        $user = $request->user();
        DB::transaction(function () use ($user, $data) {
            $p = $user->retirementProfile;
            $changed = ! $p || $p->balance_date->toDateString() !== $data['balance_date']
                || abs($p->balance_rcv - $data['balance_rcv']) > 0.01 || abs($p->balance_voluntary - $data['balance_voluntary']) > 0.01
                || abs($p->balance_housing - $data['balance_housing']) > 0.01;
            $p ? $p->update($data) : $user->retirementProfile()->create($data);
            if ($changed) {
                $this->snapshot($user, $data);
            }
        });
        return $user->retirementProfile()->first();
    }

    /** Actualizar solo el saldo con un estado de cuenta nuevo. */
    public function updateBalance(Request $request)
    {
        $user = $request->user();
        $p = $user->retirementProfile;
        abort_if(! $p, 404);
        $data = $request->validate([
            'balance_date' => 'required|date|before_or_equal:today',
            'balance_rcv' => 'required|numeric|min:0',
            'balance_voluntary' => 'nullable|numeric|min:0',
            'balance_housing' => 'nullable|numeric|min:0',
            'weeks' => 'nullable|integer|min:0|max:3000',
        ]);
        $data['balance_voluntary'] = $data['balance_voluntary'] ?? 0;
        $data['balance_housing'] = $data['balance_housing'] ?? 0;
        if (isset($data['weeks'])) {
            $data['weeks_date'] = $data['balance_date'];
        } else {
            unset($data['weeks']);
        }
        DB::transaction(function () use ($user, $p, $data) {
            $p->update($data);
            $this->snapshot($user, $data);
        });
        return $p->fresh();
    }

    private function snapshot($user, array $d): void
    {
        $user->retirementSnapshots()->updateOrCreate(['date' => $d['balance_date']],
            ['balance_rcv' => $d['balance_rcv'], 'balance_voluntary' => $d['balance_voluntary'] ?? 0, 'balance_housing' => $d['balance_housing'] ?? 0]);
    }

    public function destroySnapshot(Request $request, int $id)
    {
        $request->user()->retirementSnapshots()->whereKey($id)->firstOrFail()->delete();
        return response()->noContent();
    }

    // ---------------- Aportaciones voluntarias ----------------

    public function storeContribution(Request $request)
    {
        $data = $this->validatedContribution($request);
        $pay = $this->validatedPayment($request);
        $c = DB::transaction(function () use ($request, $data, $pay) {
            $c = $request->user()->retirementContributions()->create($data);
            $this->syncExpense($request, $c, $pay, $c->amount, $c->date->toDateString(), 'Aportación voluntaria Afore', 'Ahorro / Inversión');
            return $c;
        });
        return response()->json($c->load('transaction'), 201);
    }

    public function updateContribution(Request $request, RetirementContribution $contribution)
    {
        $this->authorizeOwner($contribution);
        $data = $this->validatedContribution($request);
        $pay = $this->validatedPayment($request);
        DB::transaction(function () use ($request, $contribution, $data, $pay) {
            $contribution->update($data);
            $this->syncExpense($request, $contribution, $pay, $contribution->amount, $contribution->date->toDateString(), 'Aportación voluntaria Afore', 'Ahorro / Inversión');
        });
        return $contribution->load('transaction');
    }

    public function destroyContribution(RetirementContribution $contribution)
    {
        $this->authorizeOwner($contribution);
        $this->deleteWithExpense($contribution);
        return response()->noContent();
    }

    private function validatedContribution(Request $request): array
    {
        $data = $request->validate([
            'date' => 'required|date',
            'amount' => 'required|numeric|gt:0',
            'kind' => ['required', Rule::in(array_keys(RetirementContribution::KINDS))],
            'deductible' => 'boolean',
            'note' => 'nullable|string|max:150',
        ]);
        // Las de corto plazo no son deducibles (se pueden retirar en cualquier momento).
        $data['deductible'] = $data['kind'] !== 'corto_plazo' && (bool) ($data['deductible'] ?? false);
        return $data;
    }
}
