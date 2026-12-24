<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\HasAttachment;
use App\Http\Controllers\Concerns\LinksExpense;
use App\Http\Controllers\Controller;
use App\Models\Home;
use App\Models\HomeDocument;
use App\Models\HomeService;
use App\Models\HomeUtilityBill;
use App\Models\RecurringPayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Registros de la casa: servicios (técnicos y trabajos), recibos de luz/agua, cargas de gas y pagos/documentos.
 * Pueden registrarse también como gasto en Movimientos (ver LinksExpense). Todas las respuestas devuelven la casa completa.
 */
class HomeLogController extends Controller
{
    use HasAttachment, LinksExpense;

    // ---- Servicios ----

    public function storeService(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        return $this->saveService($request, $home, new HomeService());
    }

    public function updateService(Request $request, HomeService $service)
    {
        $this->authorizeOwner($service);
        return $this->saveService($request, $service->home, $service);
    }

    public function destroyService(HomeService $service)
    {
        $this->authorizeOwner($service);
        return $this->destroyRecord($service);
    }

    private function saveService(Request $request, Home $home, HomeService $service)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'provider_id' => ['nullable', Rule::exists('home_providers', 'id')->where('user_id', $request->user()->id)],
            'description' => 'nullable|string|max:255',
            'total' => 'required|numeric|min:0',
            'warranty_until' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'items' => 'array',
            'items.*.maintenance_item_id' => ['nullable', Rule::exists('home_maintenance_items', 'id')->where('home_id', $home->id)],
            'items.*.description' => 'required|string|max:150',
            'items.*.cost' => 'nullable|numeric|min:0',
        ]);
        $pay = $this->validatedPayment($request);
        $items = $data['items'] ?? [];
        unset($data['items']);

        DB::transaction(function () use ($request, $home, $service, $data, $items, $pay) {
            $service->fill($data + ['user_id' => $home->user_id]);
            $service->home_id = $home->id;
            $service->save();
            $service->items()->delete();
            foreach ($items as $it) {
                $service->items()->create(['maintenance_item_id' => $it['maintenance_item_id'] ?? null, 'description' => $it['description'], 'cost' => $it['cost'] ?? 0]);
            }
            $concepts = collect($items)->pluck('description')->take(3)->implode(', ');
            $desc = (($data['description'] ?? null) ?: ($concepts ?: 'Mantenimiento')).' · '.$home->name;
            $this->syncExpense($request, $service, $pay, (float) $data['total'], $data['date'], $desc, 'Vivienda / Renta');
        });

        return $this->homeDetail($home);
    }

    // ---- Recibos de luz/agua y cargas de gas ----

    public function storeBill(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        return $this->saveBill($request, $home, new HomeUtilityBill());
    }

    public function updateBill(Request $request, HomeUtilityBill $bill)
    {
        $this->authorizeOwner($bill);
        return $this->saveBill($request, $bill->home, $bill);
    }

    public function destroyBill(HomeUtilityBill $bill)
    {
        $this->authorizeOwner($bill);
        return $this->destroyRecord($bill);
    }

    private function saveBill(Request $request, Home $home, HomeUtilityBill $bill)
    {
        $data = $request->validate([
            'utility' => ['required', Rule::in(HomeUtilityBill::UTILITIES)],
            'date' => 'required|date',
            'period_start' => 'nullable|date',
            'period_end' => 'nullable|date|after:period_start',
            'consumption' => 'nullable|numeric|min:0|max:1000000',
            'amount' => 'required|numeric|gt:0',
            'price_per_unit' => 'nullable|numeric|min:0',
            'level_before' => 'nullable|integer|min:0|max:100',
            'level_after' => 'nullable|integer|min:0|max:100|gte:level_before',
            'notes' => 'nullable|string|max:1000',
            // Si este recibo corresponde a un pago fijo (ej. "Luz CFE"), se marca como pagado y se programa el siguiente.
            'recurring_payment_id' => ['nullable', Rule::exists('recurring_payments', 'id')->where('user_id', $request->user()->id)],
        ], ['level_after.gte' => 'El % después de cargar debe ser mayor que el de antes.']);
        $pay = $this->validatedPayment($request);
        $recurringId = $data['recurring_payment_id'] ?? null;
        unset($data['recurring_payment_id']);
        if (empty($data['price_per_unit']) && ! empty($data['consumption']) && $data['utility'] === 'gas') {
            $data['price_per_unit'] = round($data['amount'] / $data['consumption'], 4);
        }

        DB::transaction(function () use ($request, $home, $bill, $data, $pay, $recurringId) {
            $isNew = ! $bill->exists;
            $bill->fill($data + ['user_id' => $home->user_id]);
            $bill->home_id = $home->id;
            $bill->save();

            $unit = ['luz' => 'kWh', 'agua' => 'm³', 'gas' => $home->gas_type === 'cilindro' ? 'kg' : ($home->gas_type === 'natural' ? 'm³' : 'L')][$data['utility']];
            $label = ['luz' => 'Luz (CFE)', 'agua' => 'Agua', 'gas' => 'Gas'][$data['utility']];
            $desc = $label.(! empty($data['consumption']) ? ' '.rtrim(rtrim(number_format($data['consumption'], 1), '0'), '.')." $unit" : '').' · '.$home->name;
            $this->syncExpense($request, $bill, $pay, (float) $data['amount'], $data['date'], $desc, 'Servicios (luz, agua, gas, internet)');

            if ($isNew && $recurringId) {
                $rp = RecurringPayment::find($recurringId);
                $rp->next_date = $rp->advance($rp->next_date);
                $rp->amount = $data['amount']; // el último monto como aproximado del siguiente
                $rp->save();
            }
        });

        return $this->homeDetail($home);
    }

    // ---- Pagos y documentos ----

    public function storeDocument(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        return $this->saveDocument($request, $home, new HomeDocument());
    }

    public function updateDocument(Request $request, HomeDocument $document)
    {
        $this->authorizeOwner($document);
        return $this->saveDocument($request, $document->home, $document);
    }

    public function destroyDocument(HomeDocument $document)
    {
        $this->authorizeOwner($document);
        return $this->destroyRecord($document);
    }

    private function saveDocument(Request $request, Home $home, HomeDocument $document)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(HomeDocument::TYPES)],
            'name' => 'required|string|max:100',
            'provider' => 'nullable|string|max:100',
            'number' => 'nullable|string|max:60',
            'issue_date' => 'nullable|date',
            'expiry_date' => 'nullable|date',
            'cost' => 'nullable|numeric|min:0',
            'remind_days' => 'nullable|integer|min:0|max:180',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['remind_days'] ??= 30;
        $pay = $this->validatedPayment($request);

        DB::transaction(function () use ($request, $home, $document, $data, $pay) {
            $document->fill($data + ['user_id' => $home->user_id]);
            $document->home_id = $home->id;
            $document->save();
            $category = $data['type'] === 'seguro' ? 'Seguros' : 'Vivienda / Renta';
            $this->syncExpense($request, $document, $pay, (float) ($data['cost'] ?? 0), $data['issue_date'] ?? now()->toDateString(),
                $data['name'].' · '.$home->name, $category);
        });

        return $this->homeDetail($home) + ['saved_id' => $document->id];
    }

    // ---- Archivo del documento ----

    public function uploadDocumentFile(Request $request, HomeDocument $document)
    {
        $this->authorizeOwner($document);
        $this->attachFile($request, $document, 'documentos/casa');
        return $this->homeDetail($document->home);
    }

    public function documentFile(HomeDocument $document)
    {
        $this->authorizeOwner($document);
        return $this->attachmentResponse($document);
    }

    public function destroyDocumentFile(HomeDocument $document)
    {
        $this->authorizeOwner($document);
        $this->detachFile($document);
        return $this->homeDetail($document->home);
    }

    private function destroyRecord(Model $record)
    {
        $home = $record->home;
        DB::transaction(fn () => $this->deleteWithExpense($record));
        return $this->homeDetail($home);
    }

    private function homeDetail(Home $home)
    {
        return app(HomeController::class)->detail($home);
    }
}
