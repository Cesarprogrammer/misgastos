<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleFuelLog;
use App\Models\VehicleService;
use App\Models\VehicleTire;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Registros del auto: servicios, cargas de gasolina, llantas y documentos.
 * Servicios, gasolina y documentos pueden registrarse también como gasto en Movimientos
 * ("expense": true + cuenta o tarjeta); el movimiento queda ligado y se actualiza o elimina junto con el registro.
 * Todas las respuestas devuelven el auto completo (misma forma que GET /vehicles/{id}).
 */
class VehicleLogController extends Controller
{
    // ---- Servicios ----

    public function storeService(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        return $this->saveService($request, $vehicle, new VehicleService());
    }

    public function updateService(Request $request, VehicleService $service)
    {
        $this->authorizeOwner($service);
        return $this->saveService($request, $service->vehicle, $service);
    }

    public function destroyService(VehicleService $service)
    {
        $this->authorizeOwner($service);
        return $this->destroyRecord($service);
    }

    private function saveService(Request $request, Vehicle $vehicle, VehicleService $service)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'odometer' => 'nullable|integer|min:0|max:3000000',
            'kind' => ['required', Rule::in(VehicleService::KINDS)],
            'workshop' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:255',
            'total' => 'required|numeric|min:0',
            'warranty_until' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'items' => 'array',
            'items.*.maintenance_item_id' => ['nullable', Rule::exists('vehicle_maintenance_items', 'id')->where('vehicle_id', $vehicle->id)],
            'items.*.description' => 'required|string|max:150',
            'items.*.cost' => 'nullable|numeric|min:0',
        ]);
        $pay = $this->validatedPayment($request);
        $items = $data['items'] ?? [];
        unset($data['items']);

        DB::transaction(function () use ($request, $vehicle, $service, $data, $items, $pay) {
            $service->fill($data + ['user_id' => $vehicle->user_id]);
            $service->vehicle_id = $vehicle->id;
            $service->save();
            $service->items()->delete();
            foreach ($items as $it) {
                $service->items()->create(['maintenance_item_id' => $it['maintenance_item_id'] ?? null, 'description' => $it['description'], 'cost' => $it['cost'] ?? 0]);
            }
            $concepts = collect($items)->pluck('description')->take(3)->implode(', ');
            $desc = (($data['description'] ?? null) ?: ($concepts ?: ucfirst($data['kind']))).' · '.$vehicle->name;
            $this->syncExpense($request, $service, $pay, (float) $data['total'], $data['date'], $desc);
        });

        return $this->vehicleDetail($vehicle);
    }

    // ---- Gasolina ----

    public function storeFuel(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        return $this->saveFuel($request, $vehicle, new VehicleFuelLog());
    }

    public function updateFuel(Request $request, VehicleFuelLog $log)
    {
        $this->authorizeOwner($log);
        return $this->saveFuel($request, $log->vehicle, $log);
    }

    public function destroyFuel(VehicleFuelLog $log)
    {
        $this->authorizeOwner($log);
        return $this->destroyRecord($log);
    }

    private function saveFuel(Request $request, Vehicle $vehicle, VehicleFuelLog $log)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'odometer' => 'required|integer|min:0|max:3000000',
            'liters' => 'required|numeric|gt:0|max:1000',
            'price_per_liter' => 'required|numeric|gt:0|max:1000',
            'total' => 'required|numeric|gt:0',
            'full_tank' => 'boolean',
            'fuel_type' => ['nullable', Rule::in(Vehicle::FUEL_TYPES)],
            'station' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);
        $pay = $this->validatedPayment($request);

        DB::transaction(function () use ($request, $vehicle, $log, $data, $pay) {
            $log->fill($data + ['user_id' => $vehicle->user_id]);
            $log->vehicle_id = $vehicle->id;
            $log->save();
            $desc = 'Gasolina '.number_format($data['liters'], 1).' L'.(! empty($data['station']) ? ' · '.$data['station'] : '').' · '.$vehicle->name;
            $this->syncExpense($request, $log, $pay, (float) $data['total'], $data['date'], $desc);
        });

        return $this->vehicleDetail($vehicle);
    }

    // ---- Documentos ----

    public function storeDocument(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        return $this->saveDocument($request, $vehicle, new VehicleDocument());
    }

    public function updateDocument(Request $request, VehicleDocument $document)
    {
        $this->authorizeOwner($document);
        return $this->saveDocument($request, $document->vehicle, $document);
    }

    public function destroyDocument(VehicleDocument $document)
    {
        $this->authorizeOwner($document);
        return $this->destroyRecord($document);
    }

    private function saveDocument(Request $request, Vehicle $vehicle, VehicleDocument $document)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(VehicleDocument::TYPES)],
            'name' => 'required|string|max:100',
            'provider' => 'nullable|string|max:100',
            'number' => 'nullable|string|max:60',
            'issue_date' => 'nullable|date',
            'expiry_date' => 'nullable|date|after_or_equal:issue_date',
            'cost' => 'nullable|numeric|min:0',
            'remind_days' => 'nullable|integer|min:0|max:180',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['remind_days'] ??= 30;
        $pay = $this->validatedPayment($request);

        DB::transaction(function () use ($request, $vehicle, $document, $data, $pay) {
            $document->fill($data + ['user_id' => $vehicle->user_id]);
            $document->vehicle_id = $vehicle->id;
            $document->save();
            $date = $data['issue_date'] ?? now()->toDateString();
            $this->syncExpense($request, $document, $pay, (float) ($data['cost'] ?? 0), $date, $data['name'].' · '.$vehicle->name);
        });

        return $this->vehicleDetail($vehicle);
    }

    // ---- Llantas ----

    public function storeTire(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        $tire = new VehicleTire($this->validatedTire($request) + ['user_id' => $vehicle->user_id]);
        $tire->vehicle_id = $vehicle->id;
        $tire->save();
        return $this->vehicleDetail($vehicle);
    }

    public function updateTire(Request $request, VehicleTire $tire)
    {
        $this->authorizeOwner($tire);
        $tire->update($this->validatedTire($request));
        return $this->vehicleDetail($tire->vehicle);
    }

    public function destroyTire(VehicleTire $tire)
    {
        $this->authorizeOwner($tire);
        $vehicle = $tire->vehicle;
        $tire->delete();
        return $this->vehicleDetail($vehicle);
    }

    /** Rotación: intercambia posiciones de las llantas montadas según el mapa {id: nueva_posición}. */
    public function rotateTires(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        $data = $request->validate([
            'positions' => 'required|array',
            'positions.*' => ['required', Rule::in(array_keys(VehicleTire::POSITIONS))],
        ]);
        DB::transaction(function () use ($vehicle, $data) {
            foreach ($data['positions'] as $id => $position) {
                $vehicle->tires()->whereKey($id)->whereNull('removed_date')->update(['position' => $position]);
            }
        });
        return $this->vehicleDetail($vehicle);
    }

    private function validatedTire(Request $request): array
    {
        return $request->validate([
            'position' => ['required', Rule::in(array_keys(VehicleTire::POSITIONS))],
            'brand' => 'required|string|max:50',
            'model' => 'nullable|string|max:50',
            'size' => 'nullable|string|max:30',
            'dot' => ['nullable', 'regex:/^(0[1-9]|[1-4]\d|5[0-3])\d{2}$/'],
            'installed_date' => 'required|date',
            'installed_km' => 'nullable|integer|min:0|max:3000000',
            'cost' => 'nullable|numeric|min:0',
            'expected_km' => 'nullable|integer|min:1000|max:300000',
            'tread_mm' => 'nullable|numeric|min:0|max:20',
            'tread_date' => 'nullable|date',
            'removed_date' => 'nullable|date|after_or_equal:installed_date',
            'removed_km' => 'nullable|integer|min:0|max:3000000',
            'notes' => 'nullable|string|max:1000',
        ], ['dot.regex' => 'El DOT son los 4 últimos dígitos: semana y año (ej. 2324).']);
    }

    // ---- Gasto ligado en Movimientos ----

    private function validatedPayment(Request $request): array
    {
        $pay = $request->validate([
            'expense' => 'boolean',
            'account_id' => ['nullable', $this->ownedExists('accounts')],
            'credit_card_id' => ['nullable', $this->ownedExists('credit_cards')],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('user_id', $request->user()->id)->where('type', 'gasto')],
        ]);
        if (! empty($pay['expense']) && empty($pay['account_id']) === empty($pay['credit_card_id'])) {
            throw ValidationException::withMessages(['account_id' => 'Indica si pagaste con una cuenta o con una tarjeta de crédito (solo una).']);
        }
        return $pay;
    }

    private function syncExpense(Request $request, Model $record, array $pay, float $amount, string $date, string $description): void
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
            'category_id' => $pay['category_id'] ?? $this->defaultCategory($request, $record),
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

    /** Seguros → "Seguros"; lo demás → "Transporte / Gasolina" (si el usuario aún las tiene). */
    private function defaultCategory(Request $request, Model $record): ?int
    {
        $name = $record instanceof VehicleDocument && $record->type === 'seguro' ? 'Seguros' : 'Transporte / Gasolina';
        return Category::where('user_id', $request->user()->id)->where('type', 'gasto')->where('name', $name)->value('id');
    }

    /** Borra el registro y su gasto ligado en Movimientos. */
    private function destroyRecord(Model $record)
    {
        $vehicle = $record->vehicle;
        DB::transaction(function () use ($record) {
            $txId = $record->transaction_id;
            $record->delete(); // los conceptos de un servicio se borran en cascada
            if ($txId) Transaction::whereKey($txId)->delete();
        });
        return $this->vehicleDetail($vehicle);
    }

    private function vehicleDetail(Vehicle $vehicle)
    {
        return app(VehicleController::class)->show($vehicle);
    }
}
