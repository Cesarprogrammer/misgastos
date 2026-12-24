<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\User;
use App\Support\ProductGuide;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Súper: tiendas, catálogo de productos y su historial de precios. */
class ProductController extends Controller
{
    // ---- Tiendas ----

    public function stores(Request $request)
    {
        $user = $request->user();
        $used = ProductPrice::where('user_id', $user->id)->whereNotNull('store_id')
            ->groupBy('store_id')->selectRaw('store_id, COUNT(*) AS n, MAX(date) AS last_date')->get()->keyBy('store_id');

        return [
            'stores' => $user->stores()->orderBy('name')->get()->map(fn (Store $s) => $s->toArray() + [
                'prices' => (int) ($used[$s->id]->n ?? 0),
                'last_date' => isset($used[$s->id]) ? Carbon::parse($used[$s->id]->last_date)->toDateString() : null,
            ]),
            'suggested' => Store::SUGGESTED,
        ];
    }

    public function storeStore(Request $request)
    {
        // Si ya existe (aunque esté desactivada), se reactiva en lugar de duplicarla.
        $existing = $request->user()->stores()->where('name', trim((string) $request->input('name')))->first();
        if ($existing) {
            $existing->update(['is_active' => true]);
            return response()->json($existing, 200);
        }
        return response()->json($request->user()->stores()->create($this->validatedStore($request)), 201);
    }

    public function updateStore(Request $request, Store $store)
    {
        $this->authorizeOwner($store);
        $store->update($this->validatedStore($request, $store));
        return $store;
    }

    /** Una tienda con historial se desactiva (sus precios siguen sirviendo para comparar); sin historial se borra. */
    public function destroyStore(Store $store)
    {
        $this->authorizeOwner($store);
        $used = ProductPrice::where('store_id', $store->id)->exists()
            || DB::table('shopping_list_tickets')->where('store_id', $store->id)->exists();
        if ($used) {
            $store->update(['is_active' => false]);
            return response()->json(['deactivated' => true]);
        }
        DB::table('shopping_list_items')->where('store_id', $store->id)->update(['store_id' => null]);
        $store->delete();
        return response()->json(['deleted' => true]);
    }

    // ---- Productos ----

    public function index(Request $request)
    {
        return self::catalog($request->user());
    }

    /** Catálogo con el resumen de precios de cada producto. */
    public static function catalog(User $user, ?array $ids = null)
    {
        $products = $user->products()->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get();
        $prices = ProductPrice::where('user_id', $user->id)->when($ids, fn ($q) => $q->whereIn('product_id', $ids))
            ->orderByDesc('date')->orderByDesc('id')->get()->groupBy('product_id');

        return $products->map(fn (Product $p) => self::present($p, $prices[$p->id] ?? collect()));
    }

    public static function present(Product $p, $prices): array
    {
        $guide = ProductGuide::for($p->name);
        return $p->toArray() + ['price' => Product::priceInfo($prices, null, $p), 'guide' => $guide, 'health' => ProductGuide::levelFor($p->name, $p->brand)];
    }

    public function show(Product $product)
    {
        $this->authorizeOwner($product);
        $prices = $product->prices()->with('store:id,name,color')->get();
        return self::present($product, $prices) + ['history' => $prices];
    }

    /**
     * Cuántas personas viven en casa. Con rescale, las cantidades de los productos sugeridos
     * (comida e higiene) se recalculan para ese tamaño de familia.
     */
    public function household(Request $request)
    {
        $data = $request->validate(['size' => 'required|integer|min:1|max:12', 'rescale' => 'boolean']);
        $user = $request->user();
        $user->forceFill(['household_size' => $data['size']])->save();
        $changed = 0;
        if (! empty($data['rescale'])) {
            $base = collect(Product::SUGGESTED)->keyBy(fn ($s) => mb_strtolower($s[0]));
            foreach ($user->products()->get() as $p) {
                $s = $base[mb_strtolower($p->name)] ?? null;
                if (! $s) continue;
                $qty = Product::scaledQty($s[4], $p->area, $p->unit, $data['size']);
                if ((float) $p->default_qty !== (float) $qty) {
                    $p->update(['default_qty' => $qty]);
                    $changed++;
                }
            }
        }
        return ['household_size' => $data['size'], 'changed' => $changed, 'products' => self::catalog($user)];
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $price = $this->validatedPrice($request, false);
        $product = DB::transaction(function () use ($request, $data, $price) {
            $product = $request->user()->products()->create($data);
            if (! empty($price['price'])) {
                $this->addPrice($request->user(), $product, $price);
            }
            return $product;
        });
        return response()->json(self::catalog($request->user(), [$product->id])->first(), 201);
    }

    public function update(Request $request, Product $product)
    {
        $this->authorizeOwner($product);
        $product->update($this->validated($request, $product));
        return self::catalog($request->user(), [$product->id])->first();
    }

    public function destroy(Product $product)
    {
        $this->authorizeOwner($product);
        DB::transaction(function () use ($product) {
            DB::table('shopping_list_items')->where('product_id', $product->id)->update(['product_id' => null]);
            ProductPrice::where('product_id', $product->id)->delete();
            $product->delete();
        });
        return response()->noContent();
    }

    /** Agrega los productos sugeridos que aún no tenga (por nombre). */
    /**
     * Agrega los productos sugeridos que aún no tenga (por nombre), con su precio aproximado de referencia.
     * A los sugeridos que ya tenía sin ningún precio también les pone la referencia.
     */
    public function seed(Request $request)
    {
        $user = $request->user();
        $size = $request->validate(['household_size' => 'nullable|integer|min:1|max:12'])['household_size'] ?? null;
        if ($size) {
            $user->forceFill(['household_size' => $size])->save();
        }
        $size ??= $user->household_size;
        $have = $user->products()->get()->keyBy(fn ($p) => mb_strtolower($p->name));
        $withPrices = ProductPrice::where('user_id', $user->id)->distinct()->pluck('product_id')->flip();
        $added = 0;
        $today = Carbon::today()->toDateString();

        DB::transaction(function () use ($user, $have, $withPrices, $today, $size, &$added) {
            foreach (Product::SUGGESTED as [$name, $presentation, $area, $unit, $qty, $basic, $price]) {
                $product = $have[mb_strtolower($name)] ?? null;
                if (! $product) {
                    $product = $user->products()->create(['name' => $name, 'presentation' => $presentation, 'area' => $area, 'unit' => $unit,
                        'default_qty' => Product::scaledQty($qty, $area, $unit, $size), 'is_basic' => $basic, 'every_fortnights' => Product::EVERY[$name] ?? 1]);
                    $added++;
                } elseif (isset($withPrices[$product->id])) {
                    continue;
                }
                ProductPrice::create(['user_id' => $user->id, 'product_id' => $product->id, 'presentation' => $presentation, 'price' => $price, 'date' => $today, 'is_reference' => true]);
            }
        });

        return ['added' => $added, 'products' => self::catalog($user)];
    }

    /** Registrar un precio visto o pagado fuera de una lista (ej. lo viste en el anaquel). */
    public function addPriceRecord(Request $request, Product $product)
    {
        $this->authorizeOwner($product);
        $this->addPrice($request->user(), $product, $this->validatedPrice($request, true));
        return $this->show($product);
    }

    public function destroyPrice(ProductPrice $price)
    {
        $this->authorizeOwner($price);
        $product = $price->product;
        $price->delete();
        return $this->show($product);
    }

    private function addPrice(User $user, Product $product, array $price): void
    {
        ProductPrice::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'store_id' => $price['store_id'] ?? null,
            'brand' => trim((string) ($price['brand'] ?? '')) ?: null,
            'presentation' => trim((string) ($price['presentation'] ?? '')) ?: $product->presentation,
            'price' => $price['price'],
            'date' => $price['date'] ?? Carbon::today()->toDateString(),
        ]);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('products')->where('user_id', $request->user()->id)->where('presentation', $request->input('presentation'))->ignore($product?->id)],
            'presentation' => 'nullable|string|max:40',
            'brand' => 'nullable|string|max:80',
            'area' => ['required', Rule::in(Product::AREAS)],
            'unit' => ['required', Rule::in(Product::UNITS)],
            'default_qty' => 'nullable|numeric|gt:0|max:9999',
            'every_fortnights' => ['nullable', Rule::in(Product::FREQUENCIES)],
            'is_basic' => 'boolean',
            'is_active' => 'boolean',
            'notes' => 'nullable|string|max:1000',
        ], ['name.unique' => 'Ya tienes ese producto con la misma presentación.']);
        $data['default_qty'] ??= 1;
        $data['every_fortnights'] ??= $product?->every_fortnights ?? 1;
        return $data;
    }

    private function validatedPrice(Request $request, bool $required): array
    {
        return $request->validate([
            'price' => [$required ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:999999'],
            'presentation' => 'nullable|string|max:40',
            'brand' => 'nullable|string|max:80',
            'store_id' => ['nullable', $this->ownedExists('stores')],
            'date' => 'nullable|date|before_or_equal:today',
        ]);
    }

    private function validatedStore(Request $request, ?Store $store = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('stores')->where('user_id', $request->user()->id)->ignore($store?->id)],
            'color' => 'nullable|string|max:20',
            'is_active' => 'boolean',
        ], ['name.unique' => 'Ya tienes una tienda con ese nombre.']);
    }
}
