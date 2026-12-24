<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Home;
use App\Models\HomeEquipment;
use App\Models\HomeMaintenanceItem;
use App\Models\HomeProvider;
use App\Models\HomeService;
use App\Models\HomeServiceItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->homes()->orderByDesc('is_active')->orderBy('name')->get()->map(function (Home $h) {
            $a = $h->loadEverything()->analysis();
            return $h->only(['id', 'name', 'address', 'ownership', 'gas_type', 'color', 'is_active'])
                + ['summary' => $a['summary'], 'dac' => $a['dac'], 'gas' => collect($a['gas'])->except('history')->all(),
                   'equipment_count' => $h->equipment->where('is_active', true)->count()];
        });
    }

    public function show(Home $home)
    {
        $this->authorizeOwner($home);
        return $this->detail($home);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $home = DB::transaction(function () use ($request, $data) {
            $home = $request->user()->homes()->create($data);
            if ($request->boolean('seed_plan', true)) $home->seedPlan();
            return $home;
        });
        return response()->json($this->detail($home), 201);
    }

    public function update(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        $home->update($this->validated($request));
        return $this->detail($home);
    }

    /** Elimina la casa y todo su historial. Los gastos ya registrados en Movimientos se conservan. */
    public function destroy(Home $home)
    {
        $this->authorizeOwner($home);
        DB::transaction(function () use ($home) {
            $home->services()->each(fn ($s) => $s->delete()); // sus conceptos se borran en cascada
            $home->bills()->delete();
            \App\Models\HomeDocument::deleteFilesOf($home->documents());
            $home->documents()->delete();
            HomeProjectController::deleteAllFor($home);
            HomeWealthController::deleteAllFor($home);
            $home->maintenanceItems()->delete();
            $home->equipment()->delete();
            $home->delete();
        });
        return response()->noContent();
    }

    // ---- Equipos ----

    public function storeEquipment(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        DB::transaction(function () use ($request, $home) {
            $eq = new HomeEquipment($this->validatedEquipment($request) + ['user_id' => $home->user_id]);
            $eq->home_id = $home->id;
            $eq->save();
            if ($request->boolean('seed_plan', true)) $eq->seedPlan();
        });
        return response()->json($this->detail($home), 201);
    }

    public function updateEquipment(Request $request, HomeEquipment $equipment)
    {
        $this->authorizeOwner($equipment);
        $equipment->update($this->validatedEquipment($request));
        return $this->detail($equipment->home);
    }

    public function destroyEquipment(HomeEquipment $equipment)
    {
        $this->authorizeOwner($equipment);
        $home = $equipment->home;
        DB::transaction(function () use ($equipment) {
            $items = HomeMaintenanceItem::where('equipment_id', $equipment->id)->pluck('id');
            HomeServiceItem::whereIn('maintenance_item_id', $items)->update(['maintenance_item_id' => null]); // el historial queda como texto
            HomeMaintenanceItem::whereIn('id', $items)->delete();
            $equipment->delete();
        });
        return $this->detail($home);
    }

    // ---- Plan de mantenimiento ----

    public function storeItem(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        $item = new HomeMaintenanceItem($this->validatedItem($request, $home) + ['user_id' => $home->user_id]);
        $item->home_id = $home->id;
        $item->equipment_id = $request->input('equipment_id');
        $item->save();
        return response()->json($this->detail($home), 201);
    }

    public function updateItem(Request $request, HomeMaintenanceItem $item)
    {
        $this->authorizeOwner($item);
        $item->fill($this->validatedItem($request, $item->home));
        $item->equipment_id = $request->input('equipment_id');
        $item->save();
        return $this->detail($item->home);
    }

    public function destroyItem(HomeMaintenanceItem $item)
    {
        $this->authorizeOwner($item);
        $home = $item->home;
        DB::transaction(function () use ($item) {
            HomeServiceItem::where('maintenance_item_id', $item->id)->update(['maintenance_item_id' => null]);
            $item->delete();
        });
        return $this->detail($home);
    }

    // ---- Proveedores (directorio del usuario, compartido entre sus casas) ----

    public function providers(Request $request)
    {
        $stats = HomeService::where('user_id', $request->user()->id)->whereNotNull('provider_id')
            ->groupBy('provider_id')->selectRaw('provider_id, COUNT(*) AS jobs, SUM(total) AS spent, MAX(date) AS last_date')->get()->keyBy('provider_id');
        return $request->user()->homeProviders()->orderBy('trade')->orderBy('name')->get()->map(fn (HomeProvider $p) => $p->toArray() + [
            'jobs' => (int) ($stats[$p->id]->jobs ?? 0),
            'spent' => round((float) ($stats[$p->id]->spent ?? 0), 2),
            'last_date' => isset($stats[$p->id]) ? substr((string) $stats[$p->id]->last_date, 0, 10) : null,
        ]);
    }

    public function storeProvider(Request $request)
    {
        return response()->json($request->user()->homeProviders()->create($this->validatedProvider($request)), 201);
    }

    public function updateProvider(Request $request, HomeProvider $provider)
    {
        $this->authorizeOwner($provider);
        $provider->update($this->validatedProvider($request));
        return $provider;
    }

    public function destroyProvider(HomeProvider $provider)
    {
        $this->authorizeOwner($provider);
        DB::transaction(function () use ($provider) {
            HomeService::where('provider_id', $provider->id)->update(['provider_id' => null]);
            foreach (['home_projects', 'home_project_quotes', 'home_project_expenses'] as $t) {
                DB::table($t)->where('provider_id', $provider->id)->update(['provider_id' => null]);
            }
            $provider->delete();
        });
        return response()->noContent();
    }

    // ---- Respuesta completa ----

    public function detail(Home $home): array
    {
        $home = $home->fresh()->loadEverything();
        $a = $home->analysis();
        $billsPer = ['luz' => $a['luz']['per_bill'], 'agua' => $a['agua']['per_bill'], 'gas' => $a['gas']['natural']['per_bill'] ?? []];

        return collect($home->toArray())->except(['equipment', 'maintenance_items', 'services', 'bills', 'documents', 'valuations', 'mortgages', 'projects'])->all() + [
            'summary' => $a['summary'],
            'dac' => $a['dac'],
            'luz' => collect($a['luz'])->except('per_bill')->all(),
            'agua' => collect($a['agua'])->except('per_bill')->all(),
            'gas' => collect($a['gas'])->except('natural')->all() + (isset($a['gas']['natural']) ? ['natural' => collect($a['gas']['natural'])->except('per_bill')->all()] : []),
            'plan' => $a['plan']->values(),
            'equipment' => $home->equipment->values(),
            'services' => $home->services->values(),
            'bills' => $home->bills->map(fn ($b) => $b->toArray() + ['stats' => $billsPer[$b->utility][$b->id] ?? null])->values(),
            'documents' => $home->documents->map(fn ($d) => $d->present())->values(),
            'wealth' => $home->wealth(),
            'projects' => $home->projects->map->present()->values(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'address' => 'nullable|string|max:255',
            'ownership' => ['required', Rule::in(Home::OWNERSHIP)],
            'gas_type' => ['required', Rule::in(Home::GAS_TYPES)],
            'gas_tank_liters' => 'nullable|numeric|min:10|max:10000',
            'cfe_tariff' => ['required', Rule::in(array_keys(Home::DAC_LIMITS))],
            'cfe_service_number' => 'nullable|string|max:30',
            'water_account' => 'nullable|string|max:40',
            'color' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['color'] ??= '#0F9D8A';
        return $data;
    }

    private function validatedEquipment(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'type' => ['required', Rule::in(array_keys(HomeEquipment::TYPES))],
            'brand' => 'nullable|string|max:50',
            'model' => 'nullable|string|max:50',
            'serial' => 'nullable|string|max:60',
            'location' => 'nullable|string|max:60',
            'capacity' => 'nullable|string|max:40',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'warranty_until' => 'nullable|date',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:2000',
        ]);
    }

    private function validatedItem(Request $request, Home $home): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'area' => ['required', Rule::in(Home::AREAS)],
            'interval_months' => 'required|integer|min:1|max:240',
            'equipment_id' => ['nullable', Rule::exists('home_equipment', 'id')->where('home_id', $home->id)],
            'base_date' => 'nullable|date',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:1000',
        ], ['interval_months.required' => 'Indica cada cuántos meses se hace.']);
    }

    private function validatedProvider(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'trade' => ['required', Rule::in(HomeProvider::TRADES)],
            'phone' => 'nullable|string|max:30',
            'rating' => 'nullable|integer|min:1|max:5',
            'notes' => 'nullable|string|max:2000',
        ]);
    }
}
