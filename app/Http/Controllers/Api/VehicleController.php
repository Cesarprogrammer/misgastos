<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceItem;
use App\Models\VehicleServiceItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->vehicles()->orderByDesc('is_active')->orderBy('name')->get()
            ->map(fn (Vehicle $v) => $v->loadEverything()->toArray() + ['summary' => $v->summary()])
            ->map(fn ($v) => collect($v)->except(['maintenance_items', 'services', 'fuel_logs', 'tires', 'documents'])->all());
    }

    public function show(Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        return $this->detail($vehicle);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $vehicle = DB::transaction(function () use ($request, $data) {
            $vehicle = $request->user()->vehicles()->create($data + ['odometer' => $data['initial_odometer'] ?? 0, 'odometer_date' => Carbon::today()]);
            if ($request->boolean('seed_plan', true)) {
                $vehicle->seedPlan();
            }
            return $vehicle;
        });
        return response()->json($this->detail($vehicle), 201);
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        $vehicle->update($this->validated($request));
        return $this->detail($vehicle);
    }

    /** Elimina el auto y todo su historial. Los gastos ya registrados en Movimientos se conservan. */
    public function destroy(Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        DB::transaction(function () use ($vehicle) {
            $vehicle->services()->each(fn ($s) => $s->delete()); // sus conceptos se borran en cascada
            $vehicle->fuelLogs()->delete();
            $vehicle->tires()->delete();
            \App\Models\VehicleDocument::deleteFilesOf($vehicle->documents());
            $vehicle->documents()->delete();
            $vehicle->maintenanceItems()->delete();
            $vehicle->delete();
        });
        return response()->noContent();
    }

    /** Anota el kilometraje actual (lectura manual del tablero). */
    public function odometer(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        $data = $request->validate([
            'odometer' => 'required|integer|min:0|max:3000000',
            'date' => 'nullable|date',
        ]);
        $vehicle->update(['odometer' => $data['odometer'], 'odometer_date' => $data['date'] ?? Carbon::today()]);
        return $this->detail($vehicle);
    }

    // ---- Plan de mantenimiento ----

    public function storeItem(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($vehicle);
        $vehicle->maintenanceItems()->create($this->validatedItem($request) + ['user_id' => $vehicle->user_id]);
        return response()->json($this->detail($vehicle), 201);
    }

    public function updateItem(Request $request, VehicleMaintenanceItem $item)
    {
        $this->authorizeOwner($item);
        $item->update($this->validatedItem($request));
        return $this->detail($item->vehicle);
    }

    public function destroyItem(VehicleMaintenanceItem $item)
    {
        $this->authorizeOwner($item);
        $vehicle = $item->vehicle;
        DB::transaction(function () use ($item) {
            // Los servicios ya registrados conservan el concepto como texto.
            VehicleServiceItem::where('maintenance_item_id', $item->id)->update(['maintenance_item_id' => null]);
            $item->delete();
        });
        return $this->detail($vehicle);
    }

    /** Todo lo que necesita la pantalla del auto en una sola respuesta. */
    private function detail(Vehicle $vehicle): array
    {
        $vehicle = $vehicle->fresh()->loadEverything();
        $plan = $vehicle->maintenancePlan();
        $fuel = $vehicle->fuelStats();
        $km = $vehicle->currentKm();

        return collect($vehicle->toArray())->except(['maintenance_items', 'services', 'fuel_logs', 'tires', 'documents'])->all() + [
            'summary' => $vehicle->summary($plan, $fuel),
            'plan' => $plan->values(),
            'services' => $vehicle->services->values(),
            'fuel_logs' => $vehicle->fuelLogs->map(fn ($f) => $f->toArray() + ['efficiency' => $fuel['per_log'][$f->id] ?? null])->values(),
            'fuel_history' => $fuel['history'],
            'tires' => $vehicle->tires->map(fn ($t) => $t->present($km))->sortBy(fn ($t) => [$t['removed_date'] ? 1 : 0, array_search($t['position'], array_keys(\App\Models\VehicleTire::POSITIONS))])->values(),
            'documents' => $vehicle->documents->map(fn ($d) => $d->present())->values(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'brand' => 'nullable|string|max:50',
            'model' => 'nullable|string|max:50',
            'version' => 'nullable|string|max:50',
            'year' => 'nullable|integer|min:1950|max:'.(date('Y') + 2),
            'plate' => 'nullable|string|max:20',
            'vin' => 'nullable|string|max:30',
            'fuel_type' => ['required', Rule::in(Vehicle::FUEL_TYPES)],
            'tank_liters' => 'nullable|numeric|min:0|max:500',
            'initial_odometer' => 'nullable|integer|min:0|max:3000000',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'tire_size' => 'nullable|string|max:30',
            'tire_pressure' => 'nullable|string|max:30',
            'oil_type' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['initial_odometer'] = (int) ($data['initial_odometer'] ?? 0); // la columna no admite vacío
        $data['color'] ??= '#1E4FD8';
        return $data;
    }

    private function validatedItem(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'system' => ['required', Rule::in(Vehicle::SYSTEMS)],
            'interval_km' => 'nullable|integer|min:100|max:500000',
            'interval_months' => 'nullable|integer|min:1|max:240',
            'base_km' => 'nullable|integer|min:0|max:3000000',
            'base_date' => 'nullable|date',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:1000',
        ]);
        abort_if(empty($data['interval_km']) && empty($data['interval_months']), 422, 'Indica cada cuántos km o cada cuántos meses se hace.');
        return $data;
    }
}
