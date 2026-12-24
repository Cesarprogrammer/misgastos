<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\HasAttachment;
use App\Http\Controllers\Concerns\LinksExpense;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleFuelLog;
use App\Models\VehicleMaintenanceItem;
use App\Models\VehicleService;
use App\Models\VehicleTire;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Registros del auto: servicios, cargas de gasolina, llantas y documentos.
 * Servicios, gasolina y documentos pueden registrarse también como gasto en Movimientos
 * ("expense": true + cuenta o tarjeta); el movimiento queda ligado y se actualiza o elimina junto con el registro.
 * Todas las respuestas devuelven el auto completo (misma forma que GET /vehicles/{id}).
 */
class VehicleLogController extends Controller
{
    use HasAttachment, LinksExpense;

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

    /**
     * "¿Cuándo es el próximo?" de un concepto: si es del plan, actualiza su intervalo; si es libre y trae intervalo,
     * lo da de alta en el plan para que avise (ej. "Servicio general" cada año). Devuelve el id del concepto del plan.
     */
    private function applyNext(Vehicle $vehicle, array $it): ?int
    {
        $planId = $it['maintenance_item_id'] ?? null;
        $hasNext = array_key_exists('next_months', $it) || array_key_exists('next_km', $it);
        if (! $hasNext) {
            return $planId;
        }
        $months = $it['next_months'] ?? null;
        $km = $it['next_km'] ?? null;
        if ($planId) {
            if ($months || $km) {
                VehicleMaintenanceItem::whereKey($planId)->update(['interval_months' => $months, 'interval_km' => $km]);
            }
            return $planId;
        }
        if (! $months && ! $km) {
            return null;
        }
        // Si ya existe en el plan con el mismo nombre, se usa ese.
        $existing = $vehicle->maintenanceItems()->where('name', trim($it['description']))->first();
        if ($existing) {
            $existing->update(['interval_months' => $months, 'interval_km' => $km, 'is_active' => true]);
            return $existing->id;
        }
        $name = mb_strtolower($it['description']);
        $system = match (true) {
            str_contains($name, 'clima') || str_contains($name, 'aire acond') || str_contains($name, 'a/c') => 'clima',
            str_contains($name, 'freno') || str_contains($name, 'balata') => 'frenos',
            str_contains($name, 'llanta') || str_contains($name, 'alineaci') || str_contains($name, 'balanceo') => 'llantas',
            str_contains($name, 'aceite') || str_contains($name, 'afinaci') || str_contains($name, 'servicio') => 'motor',
            str_contains($name, 'bater') => 'electrico',
            default => 'otro',
        };
        return $vehicle->maintenanceItems()->create(['user_id' => $vehicle->user_id, 'name' => mb_substr(trim($it['description']), 0, 100),
            'system' => $system, 'interval_months' => $months, 'interval_km' => $km])->id;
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
            // Cuándo toca el siguiente: ajusta el intervalo del plan (o crea el concepto en el plan si era libre).
            'items.*.next_months' => 'nullable|integer|min:1|max:240',
            'items.*.next_km' => 'nullable|integer|min:100|max:500000',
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
                $planId = $this->applyNext($vehicle, $it);
                $service->items()->create(['maintenance_item_id' => $planId, 'description' => $it['description'], 'cost' => $it['cost'] ?? 0]);
            }
            $concepts = collect($items)->pluck('description')->take(3)->implode(', ');
            $desc = (($data['description'] ?? null) ?: ($concepts ?: ucfirst($data['kind']))).' · '.$vehicle->name;
            $this->syncVehicleExpense($request, $service, $pay, (float) $data['total'], $data['date'], $desc);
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
            $this->syncVehicleExpense($request, $log, $pay, (float) $data['total'], $data['date'], $desc);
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
            $this->syncVehicleExpense($request, $document, $pay, (float) ($data['cost'] ?? 0), $date, $data['name'].' · '.$vehicle->name);
        });

        return $this->vehicleDetail($vehicle) + ['saved_id' => $document->id];
    }

    // ---- Archivo del documento ----

    public function uploadDocumentFile(Request $request, VehicleDocument $document)
    {
        $this->authorizeOwner($document);
        $this->attachFile($request, $document, 'documentos/auto');
        return $this->vehicleDetail($document->vehicle);
    }

    public function documentFile(VehicleDocument $document)
    {
        $this->authorizeOwner($document);
        return $this->attachmentResponse($document);
    }

    public function destroyDocumentFile(VehicleDocument $document)
    {
        $this->authorizeOwner($document);
        $this->detachFile($document);
        return $this->vehicleDetail($document->vehicle);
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

    // ---- Gasto ligado en Movimientos (ver LinksExpense) ----

    /** Seguros → "Seguros"; lo demás → "Transporte / Gasolina". */
    private function syncVehicleExpense(Request $request, Model $record, array $pay, float $amount, string $date, string $description): void
    {
        $category = $record instanceof VehicleDocument && $record->type === 'seguro' ? 'Seguros' : 'Transporte / Gasolina';
        $this->syncExpense($request, $record, $pay, $amount, $date, $description, $category);
    }

    /** Borra el registro y su gasto ligado en Movimientos. */
    private function destroyRecord(Model $record)
    {
        $vehicle = $record->vehicle;
        DB::transaction(fn () => $this->deleteWithExpense($record)); // los conceptos de un servicio se borran en cascada
        return $this->vehicleDetail($vehicle);
    }

    private function vehicleDetail(Vehicle $vehicle)
    {
        return app(VehicleController::class)->show($vehicle);
    }
}
