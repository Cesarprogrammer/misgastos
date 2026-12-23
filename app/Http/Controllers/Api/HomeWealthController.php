<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Home;
use App\Models\HomeMortgage;
use App\Models\HomeMortgageStatement;
use App\Models\HomeValuation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Mi casa · Patrimonio: valor de la casa y crédito hipotecario (Infonavit, banco...). */
class HomeWealthController extends Controller
{
    private function detail(Home $home): array
    {
        return app(HomeController::class)->detail($home);
    }

    // ---- Valor de la casa ----

    public function storeValuation(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        $home->valuations()->create($this->validatedValuation($request) + ['user_id' => $request->user()->id]);
        return $this->detail($home);
    }

    public function updateValuation(Request $request, HomeValuation $valuation)
    {
        $this->authorizeOwner($valuation);
        $valuation->update($this->validatedValuation($request));
        return $this->detail($valuation->home);
    }

    public function destroyValuation(HomeValuation $valuation)
    {
        $this->authorizeOwner($valuation);
        $home = $valuation->home;
        $valuation->delete();
        return $this->detail($home);
    }

    // ---- Crédito ----

    public function storeMortgage(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        $data = $this->validatedMortgage($request);
        DB::transaction(function () use ($request, $home, $data) {
            $m = $home->mortgages()->create(collect($data)->except(['balance', 'balance_date'])->all() + ['user_id' => $request->user()->id]);
            if (! empty($data['balance'])) {
                $m->statements()->create(['user_id' => $request->user()->id, 'balance' => $data['balance'], 'date' => $data['balance_date'] ?? now()->toDateString()]);
            }
        });
        return response()->json($this->detail($home), 201);
    }

    public function updateMortgage(Request $request, HomeMortgage $mortgage)
    {
        $this->authorizeOwner($mortgage);
        $mortgage->update(collect($this->validatedMortgage($request))->except(['balance', 'balance_date'])->all());
        return $this->detail($mortgage->home);
    }

    public function destroyMortgage(HomeMortgage $mortgage)
    {
        $this->authorizeOwner($mortgage);
        $home = $mortgage->home;
        DB::transaction(function () use ($mortgage) {
            $mortgage->statements()->delete();
            $mortgage->delete();
        });
        return $this->detail($home);
    }

    /** Saldo del estado de cuenta (el real; la proyección parte de aquí). */
    public function storeStatement(Request $request, HomeMortgage $mortgage)
    {
        $this->authorizeOwner($mortgage);
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'balance' => 'required|numeric|min:0|max:99999999',
            'notes' => 'nullable|string|max:255',
        ], ['date.before_or_equal' => 'La fecha del estado de cuenta no puede ser futura.']);
        $mortgage->statements()->create($data + ['user_id' => $request->user()->id]);
        return $this->detail($mortgage->home);
    }

    public function destroyStatement(HomeMortgageStatement $statement)
    {
        $this->authorizeOwner($statement);
        $home = $statement->mortgage->home;
        $statement->delete();
        return $this->detail($home);
    }

    public static function deleteAllFor(Home $home): void
    {
        $ids = $home->mortgages()->pluck('id');
        HomeMortgageStatement::whereIn('home_mortgage_id', $ids)->delete();
        HomeMortgage::whereIn('id', $ids)->delete();
        $home->valuations()->delete();
    }

    private function validatedValuation(Request $request): array
    {
        return $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'value' => 'required|numeric|gt:0|max:999999999',
            'kind' => ['required', Rule::in(HomeValuation::KINDS)],
            'notes' => 'nullable|string|max:255',
        ], ['value.required' => 'Indica el valor.', 'date.before_or_equal' => 'La fecha no puede ser futura.']);
    }

    private function validatedMortgage(Request $request): array
    {
        $d = $request->validate([
            'lender' => ['required', Rule::in(array_keys(HomeMortgage::LENDERS))],
            'credit_number' => 'nullable|string|max:30',
            'currency' => ['required', Rule::in(['pesos', 'vsm'])],
            'original_amount' => 'nullable|numeric|min:0|max:99999999',
            'annual_rate' => 'required|numeric|min:0|max:60',
            'term_months' => 'nullable|integer|min:1|max:600',
            'start_date' => 'nullable|date',
            'payment' => 'required|numeric|min:0|max:9999999',
            'insurance' => 'nullable|numeric|min:0|max:9999999',
            'employer_contribution' => 'nullable|numeric|min:0|max:9999999',
            'payment_method' => ['required', Rule::in(['nomina', 'directo'])],
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:2000',
            'balance' => 'nullable|numeric|min:0|max:99999999',
            'balance_date' => 'nullable|date|before_or_equal:today',
        ], ['annual_rate.required' => 'Indica la tasa de interés anual (viene en tu estado de cuenta).', 'payment.required' => 'Indica cuánto te descuentan o pagas al mes.']);
        $d['insurance'] = (float) ($d['insurance'] ?? 0);
        $d['employer_contribution'] = (float) ($d['employer_contribution'] ?? 0);
        return $d;
    }
}
