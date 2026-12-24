<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LinksExpense;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Models\Store;
use App\Models\User;
use App\Support\ProductGuide;
use App\Support\Size;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Súper: listas de compra con estimado vs real, cierre con un ticket por tienda y análisis de precios. */
class ShoppingListController extends Controller
{
    use LinksExpense;

    public function index(Request $request)
    {
        $user = $request->user();
        $lists = $user->shoppingLists()->with(['items', 'tickets'])->orderByDesc('date')->orderByDesc('id')->limit(60)->get();
        $stores = $user->stores()->pluck('name', 'id');

        return [
            'lists' => $lists->map(fn (ShoppingList $l) => collect($l->toArray())->except(['items', 'tickets'])->all() + [
                'totals' => $l->totals(),
                'stores' => $l->items->pluck('store_id')->merge($l->tickets->pluck('store_id'))->filter()->unique()
                    ->map(fn ($id) => $stores[$id] ?? null)->filter()->values(),
            ]),
            'suggested_name' => ShoppingList::suggestedName(Carbon::today()),
            'budget' => self::budget($user),
        ];
    }

    public function show(ShoppingList $shoppingList)
    {
        $this->authorizeOwner($shoppingList);
        return $this->detail($shoppingList);
    }

    /** Nueva lista: con "mis básicos" y/o copiando los productos de otra lista. */
    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'date' => 'required|date',
            'notes' => 'nullable|string|max:2000',
            'include_basics' => 'boolean',
            'auto' => 'boolean', // armarla sola: básicos + lo que ya te toca según cada cuánto lo compras
            'copy_from_id' => ['nullable', $this->ownedExists('shopping_lists')],
        ]);

        $list = DB::transaction(function () use ($user, $data) {
            $list = $user->shoppingLists()->create(['name' => $data['name'], 'date' => $data['date'], 'notes' => $data['notes'] ?? null]);
            $prices = $this->pricesByProduct($user);
            $added = [];

            if (! empty($data['copy_from_id'])) {
                foreach (ShoppingList::find($data['copy_from_id'])->items as $it) {
                    $product = $it->product_id ? Product::find($it->product_id) : null;
                    if ($product && ! $product->is_active) {
                        continue;
                    }
                    $estimate = $product ? Product::estimate($prices[$product->id] ?? collect(), $product, $it->store_id, $it->brand, $it->presentation)
                        : ($it->real_price ?? $it->estimated_price);
                    $list->items()->create(['product_id' => $it->product_id, 'store_id' => $it->store_id, 'name' => $it->name, 'brand' => $it->brand,
                        'presentation' => $it->presentation, 'qty' => $it->qty, 'estimated_price' => $estimate]);
                    if ($it->product_id) {
                        $added[$it->product_id] = true;
                    }
                }
            }
            if (! empty($data['auto'])) {
                foreach (self::suggestions($user, Carbon::parse($data['date'])->startOfDay())['due'] as $s) {
                    if (isset($added[$s['product_id']])) {
                        continue;
                    }
                    $list->items()->create(['product_id' => $s['product_id'], 'store_id' => $s['store_id'], 'name' => $s['name'], 'brand' => $s['brand'],
                        'presentation' => $s['presentation'], 'qty' => $s['qty'], 'estimated_price' => $s['estimated_price']]);
                    $added[$s['product_id']] = true;
                }
            }
            if (! empty($data['include_basics']) && empty($data['auto'])) {
                foreach ($user->products()->where('is_basic', true)->where('is_active', true)->orderBy('name')->get() as $p) {
                    if (isset($added[$p->id])) {
                        continue;
                    }
                    $pp = $prices[$p->id] ?? collect();
                    $storeId = $pp->firstWhere('is_reference', false)?->store_id;
                    $list->items()->create(['product_id' => $p->id, 'store_id' => $storeId, 'name' => self::label($p), 'brand' => $p->brand,
                        'presentation' => $p->presentation, 'qty' => $p->default_qty,
                        'estimated_price' => Product::estimate($pp, $p, $storeId, $p->brand, $p->presentation)]);
                }
            }
            return $list;
        });

        return response()->json($this->detail($list), 201);
    }

    public function update(Request $request, ShoppingList $shoppingList)
    {
        $this->authorizeOwner($shoppingList);
        $shoppingList->update($request->validate([
            'name' => 'required|string|max:100',
            'date' => 'required|date',
            'notes' => 'nullable|string|max:2000',
        ]));
        return $this->detail($shoppingList);
    }

    /** Borra la lista, los precios que registró y sus gastos ligados. */
    public function destroy(ShoppingList $shoppingList)
    {
        $this->authorizeOwner($shoppingList);
        DB::transaction(function () use ($shoppingList) {
            $this->undoClose($shoppingList);
            $shoppingList->delete();
        });
        return response()->noContent();
    }

    // ---- Renglones ----

    public function addItem(Request $request, ShoppingList $shoppingList)
    {
        $this->authorizeOwner($shoppingList);
        $this->ensureOpen($shoppingList);
        $user = $request->user();
        $data = $request->validate([
            'product_id' => ['nullable', $this->ownedExists('products')],
            'name' => 'required_without:product_id|nullable|string|max:100',
            'qty' => 'nullable|numeric|gt:0|max:9999',
            'store_id' => ['nullable', $this->ownedExists('stores')],
            'brand' => 'nullable|string|max:80',
            'presentation' => 'nullable|string|max:40',
            'estimated_price' => 'nullable|numeric|min:0|max:999999',
        ]);

        $product = ! empty($data['product_id']) ? Product::find($data['product_id']) : null;
        if (! $product && ! empty($data['name'])) {
            // Si escribió el nombre de un producto que ya existe, se usa ese.
            $product = $user->products()->where('name', trim($data['name']))->first();
        }

        $brand = array_key_exists('brand', $data) ? (trim((string) $data['brand']) ?: null) : $product?->brand;
        if ($product && $brand && $brand !== $product->brand) {
            $product->update(['brand' => $brand]); // la marca que eliges queda como tu preferida
        }
        $presentation = array_key_exists('presentation', $data) ? (trim((string) $data['presentation']) ?: null) : $product?->presentation;
        if ($product && $presentation && $presentation !== $product->presentation) {
            $product->update(['presentation' => $presentation]); // y también el tamaño
        }

        // Si ya está en la lista (mismo producto, marca, tamaño y tienda), solo se suma la cantidad.
        if ($product) {
            $existing = $shoppingList->items()->where('product_id', $product->id)->where('checked', false)
                ->when(! empty($data['store_id']), fn ($q) => $q->where('store_id', $data['store_id']))
                ->where(fn ($q) => $brand === null ? $q->whereNull('brand') : $q->where('brand', $brand))
                ->where(fn ($q) => $presentation === null ? $q->whereNull('presentation') : $q->where('presentation', $presentation))->first();
            if ($existing) {
                $existing->update(['qty' => $existing->qty + ($data['qty'] ?? $product->default_qty)]);
                return $this->detail($shoppingList);
            }
        }

        $prices = $product ? $product->prices()->get() : collect();
        $storeId = ! empty($data['store_id']) ? (int) $data['store_id'] : $prices->firstWhere('is_reference', false)?->store_id;
        $shoppingList->items()->create([
            'product_id' => $product?->id,
            'store_id' => $storeId,
            'name' => $product ? self::label($product, $presentation) : trim($data['name']),
            'brand' => $brand,
            'presentation' => $presentation,
            'qty' => $data['qty'] ?? $product?->default_qty ?? 1,
            'estimated_price' => $data['estimated_price'] ?? ($product ? Product::estimate($prices, $product, $storeId, $brand, $presentation) : null),
        ]);

        return $this->detail($shoppingList);
    }

    public function updateItem(Request $request, ShoppingListItem $item)
    {
        $list = $item->list;
        $this->authorizeOwner($list);
        $this->ensureOpen($list);
        $data = $request->validate([
            'qty' => 'sometimes|numeric|gt:0|max:9999',
            'store_id' => ['sometimes', 'nullable', $this->ownedExists('stores')],
            'estimated_price' => 'sometimes|nullable|numeric|min:0|max:999999',
            'real_price' => 'sometimes|nullable|numeric|min:0|max:999999',
            'brand' => 'sometimes|nullable|string|max:80',
            'presentation' => 'sometimes|nullable|string|max:40',
            'checked' => 'sometimes|boolean',
        ]);
        $product = $item->product_id ? Product::find($item->product_id) : null;
        if (array_key_exists('brand', $data)) {
            $data['brand'] = trim((string) $data['brand']) ?: null;
            // La última marca que eliges queda como tu preferida para las siguientes listas.
            $product?->update(['brand' => $data['brand']]);
        }
        if (array_key_exists('presentation', $data)) {
            $data['presentation'] = trim((string) $data['presentation']) ?: null;
            if ($product) {
                $data['name'] = self::label($product, $data['presentation']);
                if ($data['presentation']) {
                    $product->update(['presentation' => $data['presentation']]);
                }
            }
        }

        // Al cambiar de tienda, marca o tamaño, el estimado se recalcula con el precio que más se parezca (si se conoce).
        $changed = collect(['store_id', 'brand', 'presentation'])->contains(fn ($k) => array_key_exists($k, $data) && $data[$k] != $item->{$k});
        if ($changed && $product && ! array_key_exists('estimated_price', $data)) {
            $merged = array_merge($item->only(['store_id', 'brand', 'presentation']), $data);
            $data['estimated_price'] = Product::estimate($product->prices()->get(), $product, $merged['store_id'] ? (int) $merged['store_id'] : null,
                $merged['brand'], $merged['presentation']) ?? $item->estimated_price;
        }
        $item->update($data);

        return $this->detail($list);
    }

    public function destroyItem(ShoppingListItem $item)
    {
        $list = $item->list;
        $this->authorizeOwner($list);
        $this->ensureOpen($list);
        $item->delete();
        return $this->detail($list);
    }

    // ---- Cerrar / reabrir ----

    /**
     * Cierra la compra: guarda el precio pagado de cada producto palomeado (así el catálogo queda con el precio actual),
     * da de alta en el catálogo lo que se escribió a mano, y registra un ticket por tienda (opcionalmente como gasto).
     */
    public function close(Request $request, ShoppingList $shoppingList)
    {
        $this->authorizeOwner($shoppingList);
        $this->ensureOpen($shoppingList);
        $user = $request->user();
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'tickets' => 'required|array|min:1',
            'tickets.*.store_id' => ['nullable', $this->ownedExists('stores')],
            'tickets.*.total' => 'required|numeric|min:0|max:9999999',
            'tickets.*.expense' => 'boolean',
            'tickets.*.account_id' => ['nullable', Rule::exists('accounts', 'id')->where('user_id', $user->id)],
            'tickets.*.credit_card_id' => ['nullable', Rule::exists('credit_cards', 'id')->where('user_id', $user->id)],
            'tickets.*.category_id' => ['nullable', Rule::exists('categories', 'id')->where('user_id', $user->id)->where('type', 'gasto')],
        ], [
            'date.before_or_equal' => 'La fecha de la compra no puede ser futura.',
            'tickets.required' => 'No hay nada que cerrar: palomea lo que compraste.',
        ]);
        foreach ($data['tickets'] as $i => $t) {
            if (! empty($t['expense']) && empty($t['account_id']) === empty($t['credit_card_id'])) {
                throw ValidationException::withMessages(["tickets.$i.account_id" => 'Indica si pagaste con una cuenta o con una tarjeta de crédito.']);
            }
        }
        $storeNames = $user->stores()->pluck('name', 'id');

        DB::transaction(function () use ($request, $user, $shoppingList, $data, $storeNames) {
            $estimated = $shoppingList->items->sum(fn ($i) => $i->qty * (float) ($i->estimated_price ?? 0));

            foreach ($shoppingList->items->where('checked', true) as $it) {
                if (! $it->product_id) {
                    $product = $user->products()->where('name', $it->name)->first()
                        ?? $user->products()->create(['name' => $it->name, 'area' => 'otros', 'unit' => 'pza', 'default_qty' => $it->qty]);
                    $it->update(['product_id' => $product->id]);
                }
                $price = $it->unitPrice();
                if ($price > 0) {
                    ProductPrice::create(['user_id' => $user->id, 'product_id' => $it->product_id, 'store_id' => $it->store_id, 'brand' => $it->brand,
                        'presentation' => $it->presentation, 'shopping_list_id' => $shoppingList->id, 'price' => $price, 'date' => $data['date']]);
                }
            }

            $real = 0;
            foreach ($data['tickets'] as $t) {
                $ticket = $shoppingList->tickets()->create(['store_id' => $t['store_id'] ?? null, 'total' => $t['total']]);
                $real += $t['total'];
                $store = $t['store_id'] ? ($storeNames[$t['store_id']] ?? 'Súper') : 'Súper';
                $this->syncExpense($request, $ticket, $t, (float) $t['total'], $data['date'], "Súper · $store · {$shoppingList->name}", 'Supermercado');
            }

            $shoppingList->update(['status' => 'cerrada', 'date' => $data['date'], 'estimated_total' => round($estimated, 2), 'real_total' => round($real, 2)]);
        });

        return $this->detail($shoppingList->fresh());
    }

    /** Reabre una compra cerrada: quita sus tickets (y gastos ligados) y los precios que registró. */
    public function reopen(ShoppingList $shoppingList)
    {
        $this->authorizeOwner($shoppingList);
        DB::transaction(function () use ($shoppingList) {
            $this->undoClose($shoppingList);
            $shoppingList->update(['status' => 'abierta', 'estimated_total' => 0, 'real_total' => 0]);
        });
        return $this->detail($shoppingList->fresh());
    }

    private function undoClose(ShoppingList $list): void
    {
        foreach ($list->tickets()->get() as $ticket) {
            $this->deleteWithExpense($ticket);
        }
        ProductPrice::where('shopping_list_id', $list->id)->delete();
    }

    // ---- Análisis ----

    public function analysis(Request $request)
    {
        $user = $request->user();
        $today = Carbon::today();
        $stores = $user->stores()->get()->keyBy('id');
        $products = $user->products()->get()->keyBy('id');
        $prices = ProductPrice::where('user_id', $user->id)->orderByDesc('date')->orderByDesc('id')->get()->groupBy('product_id');
        $infos = $prices->map(fn ($p, $pid) => Product::priceInfo($p, $today, $products[$pid] ?? null));

        // Estimado vs real de las últimas compras cerradas.
        $closed = $user->shoppingLists()->where('status', 'cerrada')->orderByDesc('date')->limit(12)->get()->reverse()->values();
        $accuracy = $closed->filter(fn ($l) => $l->estimated_total > 0)
            ->map(fn ($l) => abs($l->real_total / $l->estimated_total - 1) * 100);

        // Gasto por mes (últimos 6) de las compras cerradas.
        $from = $today->copy()->subMonths(5)->startOfMonth();
        $byMonth = $user->shoppingLists()->where('status', 'cerrada')->where('date', '>=', $from->toDateString())->get()
            ->groupBy(fn ($l) => $l->date->format('Y-m'))->map->sum('real_total');
        $months = [];
        for ($d = $from->copy(); $d->lte($today); $d->addMonth()) {
            $months[] = ['month' => $d->format('Y-m'), 'total' => round((float) ($byMonth[$d->format('Y-m')] ?? 0), 2)];
        }

        // Tu inflación: cuánto cambió el precio de lo que compras, ponderado por lo que compras de cada cosa.
        $changes = collect();
        foreach ($infos as $pid => $info) {
            $p = $products[$pid] ?? null;
            if ($p && $info['change'] && Carbon::parse($info['change']['from_date'])->diffInDays(Carbon::parse($info['last']['date'])) >= 28) {
                $changes->push(['product_id' => $pid, 'name' => self::label($p), 'area' => $p->area, 'from' => $info['change']['from'],
                    'from_date' => $info['change']['from_date'], 'to' => $info['last']['price'], 'to_date' => $info['last']['date'],
                    'pct' => $info['change']['pct'], 'weight' => $p->default_qty * $info['change']['from']]);
            }
        }
        $w = $changes->sum('weight');
        $inflation = $w > 0 ? round(($changes->sum(fn ($c) => $c['weight'] * $c['to'] / $c['from']) / $w - 1) * 100, 1) : null;

        // Dónde conviene comprar cada cosa (último precio por tienda, últimos 120 días).
        $compare = collect();
        foreach ($infos as $pid => $info) {
            $p = $products[$pid] ?? null;
            if (! $p || ! $info['cheapest'] || ! $p->is_active) {
                continue;
            }
            $key = $info['cheapest']['by_unit'] ? 'unit_price' : 'price';
            $recent = collect($info['by_store'])->filter(fn ($s) => $s['store_id'] && Carbon::parse($s['date'])->diffInDays($today) <= Product::COMPARE_DAYS)->sortBy($key)->values();
            $max = $recent->max($key);
            $lastPrice = $info['last']['price'];
            // El más barato llevado al tamaño que compraste la última vez (por litro/kilo si son distintos).
            $cheapAtLast = Size::scale($info['cheapest']['price'], $info['cheapest']['presentation'], $info['last']['presentation']) ?? $info['cheapest']['price'];
            $compare->push([
                'product_id' => $pid, 'name' => self::label($p), 'default_qty' => $p->default_qty,
                'stores' => $recent->map(fn ($s) => $s + ['store' => $stores[$s['store_id']]->name ?? '—'])->all(),
                'cheapest_store_id' => $info['cheapest']['store_id'],
                'cheapest_store' => $stores[$info['cheapest']['store_id']]->name ?? '—',
                'cheapest_price' => $info['cheapest']['price'],
                'cheapest_presentation' => $info['cheapest']['presentation'],
                'cheapest_unit_price' => $info['cheapest']['unit_price'],
                'by_unit' => $info['cheapest']['by_unit'],
                'spread_pct' => $info['cheapest'][$key] > 0 ? round(($max / $info['cheapest'][$key] - 1) * 100, 1) : 0,
                // Ahorro por quincena si lo compras donde está más barato en vez de donde lo compraste la última vez.
                'saving' => round(max(0, $lastPrice - $cheapAtLast) * $p->default_qty, 2),
            ]);
        }
        $winsByStore = $compare->groupBy('cheapest_store_id')->map(fn ($g, $sid) => ['store_id' => (int) $sid, 'store' => $stores[$sid]->name ?? '—',
            'color' => $stores[$sid]->color ?? '#64748B', 'cheapest_in' => $g->count()])->sortByDesc('cheapest_in')->values();

        // Gasto por área (últimos 90 días), con lo que se pagó en las compras cerradas.
        $byArea = DB::table('product_prices as pp')
            ->join('shopping_list_items as it', fn ($j) => $j->on('it.shopping_list_id', '=', 'pp.shopping_list_id')->on('it.product_id', '=', 'pp.product_id'))
            ->join('products as p', 'p.id', '=', 'pp.product_id')
            ->where('pp.user_id', $user->id)->where('it.checked', true)
            ->where('pp.date', '>=', $today->copy()->subDays(90)->toDateString())
            ->groupBy('p.area')->selectRaw('p.area, SUM(it.qty * pp.price) AS total')
            ->orderByDesc('total')->get()->map(fn ($r) => ['area' => $r->area, 'total' => round((float) $r->total, 2)]);

        return [
            'lists' => $closed->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'date' => $l->date->toDateString(),
                'estimated' => $l->estimated_total, 'real' => $l->real_total,
                'diff_pct' => $l->estimated_total > 0 ? round(($l->real_total / $l->estimated_total - 1) * 100, 1) : null]),
            'avg_list' => $closed->count() ? round($closed->avg('real_total'), 2) : 0,
            'avg_accuracy' => $accuracy->count() ? round($accuracy->avg(), 1) : null,
            'months' => $months,
            'inflation' => $inflation,
            'inflation_products' => $changes->count(),
            'increases' => $changes->sortByDesc('pct')->take(8)->values(),
            'decreases' => $changes->where('pct', '<', 0)->sortBy('pct')->take(5)->values(),
            'compare' => $compare->sortByDesc('saving')->values(),
            'saving_total' => round($compare->sum('saving'), 2),
            'wins_by_store' => $winsByStore,
            'by_area' => $byArea,
        ];
    }

    // ---- Apoyo ----

    private function detail(ShoppingList $list): array
    {
        $list->load(['items', 'tickets.store:id,name,color', 'tickets.transaction:id,account_id,credit_card_id,category_id']);
        $user = $list->user;
        $ids = $list->items->pluck('product_id')->filter()->unique()->values()->all();
        $catalog = $ids ? ProductController::catalog($user, $ids)->keyBy('id') : collect();

        return collect($list->toArray())->except('items')->all() + [
            'items' => $list->items->map(fn ($i) => $i->toArray() + [
                'area' => $catalog[$i->product_id]['area'] ?? 'otros',
                'unit' => $catalog[$i->product_id]['unit'] ?? 'pza',
                'price' => $catalog[$i->product_id]['price'] ?? null,
                'guide' => $catalog[$i->product_id]['guide'] ?? null,
                'health' => isset($catalog[$i->product_id]) ? ProductGuide::levelFor($catalog[$i->product_id]['name'], $i->brand) : null,
            ])->values(),
            'totals' => $list->totals(),
            'budget' => self::budget($user, $list->date),
        ];
    }

    /** Presupuesto de "Supermercado" del mes (si lo tienes): cuánto llevas y cuánto te queda. */
    public static function budget(User $user, ?Carbon $date = null): ?array
    {
        $b = BudgetController::withSpending($user, ($date ?? Carbon::today())->format('Y-m'))
            ->first(fn ($b) => ($b['category']['name'] ?? null) === 'Supermercado');
        return $b ? ['amount' => $b['amount'], 'spent' => $b['spent'], 'remaining' => $b['remaining'], 'month' => ($date ?? Carbon::today())->format('Y-m')] : null;
    }

    /** Lo que la lista automática metería hoy, y lo que aún no toca. */
    public function suggest(Request $request)
    {
        $request->validate(['date' => 'nullable|date']);

        return self::suggestions($request->user(), $request->filled('date') ? Carbon::parse($request->date)->startOfDay() : null);
    }

    /**
     * Qué toca comprar: tus básicos y lo que compras seguido, según cada cuánto lo compras.
     * La frecuencia se aprende de tus compras cerradas (con 3 o más), o se usa la que tiene el producto.
     */
    public static function suggestions(User $user, ?Carbon $today = null): array
    {
        $today ??= Carbon::today();
        $prices = ProductPrice::where('user_id', $user->id)->orderByDesc('date')->orderByDesc('id')->get()->groupBy('product_id');
        $bought = DB::table('shopping_list_items as i')->join('shopping_lists as l', 'l.id', '=', 'i.shopping_list_id')
            ->where('l.user_id', $user->id)->where('l.status', 'cerrada')->where('i.checked', true)->whereNotNull('i.product_id')
            ->select('i.product_id', 'l.date')->get()
            ->groupBy('product_id')->map(fn ($rows) => $rows->pluck('date')->map(fn ($d) => Carbon::parse($d)->startOfDay())->unique()->sort()->values());
        $label = fn (int $every) => [1 => 'cada quincena', 2 => 'cada mes', 3 => 'cada mes y medio', 4 => 'cada 2 meses', 6 => 'cada 3 meses', 8 => 'cada 4 meses'][$every] ?? "cada {$every} quincenas";

        $due = [];
        $later = [];
        foreach ($user->products()->where('is_active', true)->orderBy('name')->get() as $p) {
            $dates = $bought[$p->id] ?? collect();
            if (! $p->is_basic && $dates->count() < 2) {
                continue; // solo tus básicos y lo que ya compras seguido
            }
            $learned = null;
            if ($dates->count() >= 3) {
                $gaps = [];
                $recent = $dates->slice(-6)->values();
                for ($k = 1; $k < $recent->count(); $k++) {
                    $gaps[] = $recent[$k - 1]->diffInDays($recent[$k]);
                }
                $learned = (int) round(min(180, max(7, array_sum($gaps) / count($gaps))));
            }
            $interval = $learned ?? (int) round(($p->every_fortnights ?: 1) * 15.2);
            $last = $dates->last();
            $since = $last ? (int) $last->diffInDays($today) : null;
            $isDue = $since === null || $since >= $interval - 4;

            if ($since === null) {
                $why = ($p->every_fortnights ?: 1) === 1 ? 'De tus básicos · '.$label(1) : 'De tus básicos · '.$label($p->every_fortnights).' (aún no lo compras aquí)';
            } elseif ($isDue) {
                $why = "Ya te toca: lo compraste hace {$since} días (".($learned ? "sueles comprarlo cada ~{$learned} días" : $label($p->every_fortnights)).')';
            } else {
                $why = 'Lo compraste hace '.$since.' días; te toca en ~'.max(1, $interval - $since).' días';
            }

            $pp = $prices[$p->id] ?? collect();
            $storeId = $pp->firstWhere('is_reference', false)?->store_id;
            $row = [
                'product_id' => $p->id, 'name' => self::label($p), 'brand' => $p->brand, 'presentation' => $p->presentation,
                'area' => $p->area, 'unit' => $p->unit, 'qty' => (float) $p->default_qty, 'store_id' => $storeId,
                'estimated_price' => Product::estimate($pp, $p, $storeId, $p->brand, $p->presentation),
                'every_fortnights' => $p->every_fortnights ?: 1, 'learned_days' => $learned, 'last_bought' => $last?->toDateString(),
                'due_in' => $isDue ? 0 : max(1, $interval - $since), 'reason' => $why, 'is_basic' => $p->is_basic,
            ];
            if ($isDue) $due[] = $row; else $later[] = $row;
        }
        usort($later, fn ($a, $b) => $a['due_in'] <=> $b['due_in']);
        $total = round(collect($due)->sum(fn ($r) => $r['qty'] * ($r['estimated_price'] ?? 0)), 2);

        return ['household_size' => $user->household_size, 'due' => $due, 'later' => $later, 'total' => $total,
            'no_price' => collect($due)->whereNull('estimated_price')->count()];
    }

    private function pricesByProduct(User $user)
    {
        return ProductPrice::where('user_id', $user->id)->orderByDesc('date')->orderByDesc('id')->get()->groupBy('product_id');
    }

    private function ensureOpen(ShoppingList $list): void
    {
        if ($list->status !== 'abierta') {
            throw ValidationException::withMessages(['status' => 'Esta compra ya está cerrada. Reábrela para modificarla.']);
        }
    }

    /** Nombre del renglón: producto + tamaño ("Cloro 3.75 L"). */
    public static function label(Product $p, ?string $presentation = null): string
    {
        $pres = func_num_args() > 1 ? $presentation : $p->presentation;
        return mb_substr($pres ? "{$p->name} {$pres}" : $p->name, 0, 100);
    }
}
