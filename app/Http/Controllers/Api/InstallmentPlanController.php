<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CreditCard;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InstallmentPlanController extends Controller
{
    /** Todas las compras a meses del usuario, con su avance. */
    public function index(Request $request)
    {
        Installment::settlePastForUser($request->user()->id);

        return $request->user()->installmentPlans()
            ->with(['installments', 'creditCard:id,name,last_four,color', 'category:id,name,color,icon'])
            ->orderByDesc('purchase_date')->get();
    }

    /** Calcula la tabla de amortización sin guardar (vista previa). */
    public function preview(Request $request)
    {
        $data = $this->validated($request);
        $card = CreditCard::findOrFail($data['credit_card_id']);

        return InstallmentPlan::schedule(
            (float) $data['total_amount'],
            (int) $data['months'],
            (float) $data['annual_rate'],
            $this->firstPaymentDate($card, $data),
        );
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $card = CreditCard::findOrFail($data['credit_card_id']);
        $first = $this->firstPaymentDate($card, $data);
        $schedule = InstallmentPlan::schedule((float) $data['total_amount'], (int) $data['months'], (float) $data['annual_rate'], $first);

        // Mensualidades que ya se pagaron antes de registrar la compra: no cuentan como deuda.
        $paid = (int) ($data['paid_installments'] ?? 0);
        $prepaid = round(array_sum(array_column(array_slice($schedule['rows'], 0, $paid), 'amount')), 2);

        $plan = DB::transaction(function () use ($request, $data, $first, $schedule, $paid, $prepaid) {
            $plan = $request->user()->installmentPlans()->create([
                ...$data,
                'first_payment_date' => $first->toDateString(),
                'monthly_payment' => $schedule['monthly_payment'],
                'total_with_interest' => $schedule['total'],
                'prepaid' => $prepaid,
                'prepaid_installments' => $paid,
            ]);
            $plan->installments()->createMany($schedule['rows']);

            if ($paid > 0) {
                $plan->installments()->where('number', '<=', $paid)->update(['paid_at' => DB::raw('due_date')]);
            }

            return $plan;
        });

        return response()->json($plan->load('installments'), 201);
    }

    public function update(Request $request, InstallmentPlan $installmentPlan)
    {
        $this->authorizeOwner($installmentPlan);
        $data = $request->validate([
            'description' => 'required|string|max:255',
            'category_id' => ['nullable', $this->ownedExists('categories')],
            'notes' => 'nullable|string|max:2000',
        ]);
        $installmentPlan->update($data);
        return $installmentPlan->load('installments');
    }

    public function destroy(InstallmentPlan $installmentPlan)
    {
        $this->authorizeOwner($installmentPlan);
        $installmentPlan->delete();
        return response()->noContent();
    }

    /** Marca / desmarca una mensualidad como pagada. */
    public function toggleInstallment(Installment $installment)
    {
        $this->authorizeOwner($installment->plan);
        if ($installment->due_date->lt(Carbon::today())) {
            return response()->json(['message' => 'Esta mensualidad ya venció: se considera cobrada en tu tarjeta. Si no pagaste la tarjeta, ese saldo aparece como deuda con intereses.'], 422);
        }
        $installment->paid_at = $installment->paid_at ? null : Carbon::today();
        $installment->save();
        return $installment;
    }

    /** Liquida (marca como pagadas) todas las mensualidades pendientes. */
    public function payOff(InstallmentPlan $installmentPlan)
    {
        $this->authorizeOwner($installmentPlan);
        $installmentPlan->installments()->whereNull('paid_at')->update(['paid_at' => Carbon::today()->toDateString()]);
        return $installmentPlan->load('installments');
    }

    private function firstPaymentDate(CreditCard $card, array $data): Carbon
    {
        if (! empty($data['first_payment_date'])) {
            return Carbon::parse($data['first_payment_date']);
        }
        // Primer pago = fecha límite del primer corte posterior a la compra.
        return $card->paymentDateForCut($card->nextCutDate(Carbon::parse($data['purchase_date'])));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'credit_card_id' => ['required', $this->ownedExists('credit_cards')],
            'category_id' => ['nullable', $this->ownedExists('categories')],
            'description' => 'required|string|max:255',
            'total_amount' => 'required|numeric|gt:0',
            'months' => 'required|integer|between:1,120',
            'annual_rate' => 'required|numeric|between:0,300',
            'purchase_date' => 'required|date',
            'first_payment_date' => 'nullable|date|after_or_equal:purchase_date',
            'paid_installments' => 'nullable|integer|min:0|lte:months',
            'notes' => 'nullable|string|max:2000',
        ]);
    }
}
