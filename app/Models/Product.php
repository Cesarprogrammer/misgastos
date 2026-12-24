<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use App\Support\Size;
use Illuminate\Support\Collection;

class Product extends Model
{
    protected $fillable = ['name', 'presentation', 'brand', 'area', 'unit', 'default_qty', 'every_fortnights', 'is_basic', 'is_active', 'notes'];

    protected $casts = [
        'default_qty' => 'float',
        'is_basic' => 'boolean',
        'every_fortnights' => 'integer',
        'is_active' => 'boolean',
    ];

    public const AREAS = ['despensa', 'frutas', 'carnes', 'lacteos', 'panaderia', 'bebidas', 'lavanderia', 'limpieza', 'higiene', 'bebe', 'mascotas', 'otros'];
    public const UNITS = ['pza', 'kg', 'L'];

    /** Precios que valen para comparar tiendas (más viejos ya no dicen mucho). */
    public const COMPARE_DAYS = 120;

    /**
     * Catálogo sugerido: canasta básica, lavandería, limpieza e higiene.
     * [nombre, presentación, área, unidad, cantidad por quincena, básico, precio aproximado en MXN]
     * Los precios son una referencia aproximada para el primer estimado; se reemplazan con tu precio real al cerrar una compra.
     */
    public const SUGGESTED = [
        ['Tortillas', '1 kg', 'panaderia', 'kg', 3, true, 25],
        ['Pan de caja', 'grande', 'panaderia', 'pza', 2, true, 56],
        ['Tostadas', 'paquete grande', 'panaderia', 'pza', 1, false, 32],
        ['Huevo', '30 piezas', 'despensa', 'pza', 1, true, 85],
        ['Arroz', '1 kg', 'despensa', 'pza', 1, true, 32],
        ['Frijol', '1 kg', 'despensa', 'pza', 1, true, 42],
        ['Aceite', '1 L', 'despensa', 'pza', 1, true, 40],
        ['Azúcar', '1 kg', 'despensa', 'pza', 1, true, 34],
        ['Sal', '1 kg', 'despensa', 'pza', 1, false, 14],
        ['Pasta para sopa', '200 g', 'despensa', 'pza', 4, true, 11],
        ['Atún', 'lata 140 g', 'despensa', 'pza', 4, false, 22],
        ['Café', '200 g', 'despensa', 'pza', 1, false, 120],
        ['Avena', '1 kg', 'despensa', 'pza', 1, false, 38],
        ['Cereal', '500 g', 'despensa', 'pza', 1, false, 65],
        ['Puré de tomate', '210 g', 'despensa', 'pza', 3, false, 12],
        ['Consomé de pollo', '225 g', 'despensa', 'pza', 1, false, 40],
        ['Mayonesa', '390 g', 'despensa', 'pza', 1, false, 42],
        ['Chiles en lata', '220 g', 'despensa', 'pza', 2, false, 18],
        ['Galletas', 'paquete familiar', 'despensa', 'pza', 2, false, 25],
        ['Leche', '1 L', 'lacteos', 'pza', 8, true, 29],
        ['Queso', '400 g', 'lacteos', 'pza', 1, false, 85],
        ['Crema', '450 ml', 'lacteos', 'pza', 1, false, 40],
        ['Yogurt', '1 kg', 'lacteos', 'pza', 1, false, 42],
        ['Mantequilla', '90 g', 'lacteos', 'pza', 1, false, 28],
        ['Jamón', '250 g', 'carnes', 'pza', 1, false, 45],
        ['Salchicha', '500 g', 'carnes', 'pza', 1, false, 45],
        ['Pollo', 'kg', 'carnes', 'kg', 2, true, 85],
        ['Carne de res', 'kg', 'carnes', 'kg', 1, false, 200],
        ['Carne de cerdo', 'kg', 'carnes', 'kg', 1, false, 140],
        ['Jitomate', 'kg', 'frutas', 'kg', 2, true, 60],
        ['Cebolla', 'kg', 'frutas', 'kg', 1, true, 30],
        ['Papa', 'kg', 'frutas', 'kg', 1, true, 32],
        ['Chile', 'kg', 'frutas', 'kg', 0.25, false, 45],
        ['Limón', 'kg', 'frutas', 'kg', 1, true, 40],
        ['Plátano', 'kg', 'frutas', 'kg', 1, true, 24],
        ['Manzana', 'kg', 'frutas', 'kg', 1, false, 50],
        ['Aguacate', 'kg', 'frutas', 'kg', 0.5, false, 75],
        ['Zanahoria', 'kg', 'frutas', 'kg', 0.5, false, 20],
        ['Agua purificada', 'garrafón 20 L', 'bebidas', 'pza', 4, false, 40],
        ['Refresco', '3 L', 'bebidas', 'pza', 1, false, 45],
        ['Detergente en polvo', '3 kg', 'lavanderia', 'pza', 1, true, 140],
        ['Detergente líquido', '2.8 L', 'lavanderia', 'pza', 1, false, 165],
        ['Detergente en cápsulas', '26 cápsulas', 'lavanderia', 'pza', 1, false, 210],
        ['Detergente para ropa delicada', '1.5 L', 'lavanderia', 'pza', 1, false, 75],
        ['Suavizante de telas', '2.8 L', 'lavanderia', 'pza', 1, true, 95],
        ['Quitamanchas', '900 g', 'lavanderia', 'pza', 1, false, 95],
        ['Blanqueador para ropa de color', '1 L', 'lavanderia', 'pza', 1, false, 45],
        ['Cloro', '1 L', 'lavanderia', 'pza', 1, true, 20],
        ['Jabón de barra para ropa', '400 g', 'lavanderia', 'pza', 1, false, 25],
        ['Aromatizante para ropa', '285 g', 'lavanderia', 'pza', 1, false, 120],
        ['Almidón para planchar', '400 ml', 'lavanderia', 'pza', 1, false, 50],
        ['Lavatrastes', '750 ml', 'limpieza', 'pza', 1, true, 40],
        ['Limpiador multiusos', '1 L', 'limpieza', 'pza', 1, false, 30],
        ['Desengrasante', '650 ml', 'limpieza', 'pza', 1, false, 55],
        ['Esponjas / fibras', '3 piezas', 'limpieza', 'pza', 1, false, 30],
        ['Bolsas para basura', '20 bolsas', 'limpieza', 'pza', 1, true, 35],
        ['Papel higiénico', '12 rollos', 'higiene', 'pza', 1, true, 95],
        ['Servilletas', '250 piezas', 'higiene', 'pza', 1, false, 30],
        ['Jabón de tocador', '3 piezas', 'higiene', 'pza', 1, false, 45],
        ['Shampoo', '750 ml', 'higiene', 'pza', 1, false, 90],
        ['Gel para cabello', '250 g', 'higiene', 'pza', 1, false, 45],
        ['Pasta de dientes', '100 ml', 'higiene', 'pza', 1, false, 40],
        ['Desodorante', '1 pieza', 'higiene', 'pza', 1, false, 65],
        ['Toallas femeninas', '10 piezas', 'higiene', 'pza', 1, false, 45],
        ['Lentejas', '500 g', 'despensa', 'pza', 1, false, 28],
        ['Pechuga de pollo', 'kg', 'carnes', 'kg', 1, false, 150],
        ['Pescado', 'filete kg', 'carnes', 'kg', 0.5, false, 140],
        ['Calabacita', 'kg', 'frutas', 'kg', 1, false, 35],
        ['Brócoli', 'kg', 'frutas', 'kg', 0.5, false, 50],
        ['Espinaca', 'manojo', 'frutas', 'pza', 1, false, 20],
        ['Nopales', 'kg', 'frutas', 'kg', 0.5, false, 30],
        ['Pepino', 'kg', 'frutas', 'kg', 0.5, false, 25],
        ['Naranja', 'kg', 'frutas', 'kg', 2, false, 25],
        ['Papaya', 'kg', 'frutas', 'kg', 1, false, 35],
        ['Agua mineral', '2 L', 'bebidas', 'pza', 2, false, 30],
    ];

    /** Cada cuántas quincenas se compra normalmente (lo que no está aquí, cada quincena). */
    public const EVERY = [
        'Aceite' => 2, 'Azúcar' => 2, 'Sal' => 8, 'Café' => 2, 'Avena' => 2, 'Consomé de pollo' => 4, 'Mayonesa' => 2,
        'Chiles en lata' => 2, 'Mantequilla' => 2, 'Lentejas' => 2,
        'Detergente en polvo' => 2, 'Detergente líquido' => 2, 'Detergente en cápsulas' => 2, 'Detergente para ropa delicada' => 4,
        'Suavizante de telas' => 2, 'Quitamanchas' => 4, 'Blanqueador para ropa de color' => 4, 'Cloro' => 2, 'Jabón de barra para ropa' => 2,
        'Aromatizante para ropa' => 4, 'Almidón para planchar' => 6,
        'Lavatrastes' => 2, 'Limpiador multiusos' => 2, 'Desengrasante' => 4, 'Esponjas / fibras' => 2,
        'Servilletas' => 2, 'Jabón de tocador' => 2, 'Shampoo' => 4, 'Gel para cabello' => 4, 'Pasta de dientes' => 2, 'Desodorante' => 4, 'Toallas femeninas' => 2,
    ];

    /** Frecuencias que se pueden elegir (en quincenas). */
    public const FREQUENCIES = [1, 2, 3, 4, 6, 8];

    /** Las cantidades del catálogo sugerido están pensadas para una casa de 3 personas. */
    public const BASE_HOUSEHOLD = 3;

    /** Pasillos cuya cantidad depende de cuántos viven en casa (lavandería y limpieza, no tanto). */
    public const PER_PERSON_AREAS = ['panaderia', 'despensa', 'lacteos', 'carnes', 'frutas', 'bebidas', 'higiene'];

    /** Cantidad por quincena de un producto sugerido para una casa de $size personas. */
    public static function scaledQty(float $base, string $area, string $unit, ?int $size): float
    {
        if (! $size || ! in_array($area, self::PER_PERSON_AREAS, true)) return $base;
        $q = $base * $size / self::BASE_HOUSEHOLD;
        return $unit === 'pza' ? max(1, round($q)) : max(0.25, round($q * 4) / 4);
    }

    public function prices() { return $this->hasMany(ProductPrice::class)->orderByDesc('date')->orderByDesc('id'); }

    /** Presentación con la que se registró un precio (los precios viejos usan la del producto). */
    public static function presOf(ProductPrice $p, ?Product $product): ?string
    {
        return $p->presentation ?? $product?->presentation;
    }

    /**
     * Resumen de precios a partir de su historial (más reciente primero):
     * último precio, último por tienda y por marca, la tienda más barata y cuánto ha cambiado.
     * Con distintas presentaciones (1 L vs 3.75 L) se compara por precio por litro/kilo/rollo.
     */
    public static function priceInfo(Collection $prices, ?Carbon $today = null, ?Product $product = null): array
    {
        $today ??= Carbon::today();
        $row = function (ProductPrice $p) use ($product) {
            $pres = self::presOf($p, $product);
            return ['price' => $p->price, 'store_id' => $p->store_id, 'brand' => $p->brand, 'presentation' => $pres,
                'unit_price' => Size::unitPrice($p->price, $pres), 'date' => $p->date->toDateString()];
        };
        // Últimos registros (para que la pantalla calcule el estimado al cambiar marca, tamaño o tienda).
        $records = $prices->take(40)->map(fn ($p) => $row($p) + ['approx' => (bool) $p->is_reference])->values()->all();

        // El precio aproximado de referencia solo se usa mientras no haya ningún precio real.
        $real = $prices->where('is_reference', false)->values();
        if ($real->isEmpty()) {
            $ref = $prices->first();
            return ['last' => $ref ? $row($ref) + ['store_id' => null, 'approx' => true] : null,
                'by_store' => [], 'by_brand' => [], 'cheapest' => null, 'change' => null, 'history_count' => 0, 'records' => $records];
        }
        $last = $real->first();

        $byStore = [];
        $byBrand = [];
        foreach ($real as $p) {
            $byStore[(string) ($p->store_id ?? '')] ??= $row($p);
            if ($p->brand) {
                $byBrand[$p->brand . '|' . self::presOf($p, $product)] ??= $row($p);
            }
        }
        $cmp = fn ($r) => $r['unit_price'] ?? $r['price'];
        $byBrand = collect($byBrand)->sortBy($cmp)->values()->all();

        // Tienda más barata: se compara por litro/kilo si todas las presentaciones se entienden; si no, por precio.
        $recent = collect($byStore)->filter(fn ($s) => $s['store_id'] && Carbon::parse($s['date'])->diffInDays($today) <= self::COMPARE_DAYS);
        $byUnit = $recent->every(fn ($s) => $s['unit_price'] !== null) && $recent->pluck('presentation')->map(fn ($x) => Size::parse($x)['unit'] ?? null)->unique()->count() === 1;
        $cheapest = $recent->count() >= 2 ? $recent->sortBy($byUnit ? 'unit_price' : 'price')->first() + ['by_unit' => $byUnit] : null;

        // Cambio de precio: en la misma tienda si hay historial ahí; el precio viejo se lleva a la presentación actual.
        $sameStore = $real->where('store_id', $last->store_id);
        $hist = $sameStore->count() >= 2 ? $sameStore : $real;
        $first = $hist->last();
        $change = null;
        $from = $first->id !== $last->id ? Size::scale($first->price, self::presOf($first, $product), self::presOf($last, $product)) : null;
        if ($from === null && $first->id !== $last->id && self::presOf($first, $product) === self::presOf($last, $product)) {
            $from = $first->price;
        }
        if ($from && $first->date->diffInDays($last->date) >= 7) {
            $change = ['from' => $from, 'from_date' => $first->date->toDateString(), 'pct' => round(($last->price / $from - 1) * 100, 1)];
        }

        return [
            'last' => $row($last),
            'by_store' => array_values($byStore),
            'by_brand' => $byBrand,
            'cheapest' => $cheapest,
            'change' => $change,
            'history_count' => $real->count(),
            'records' => $records,
        ];
    }

    /**
     * Precio estimado para una compra: busca el precio registrado que más se parezca
     * (misma presentación, luego misma marca, luego misma tienda; en empate el tamaño más parecido y luego el más reciente)
     * y lo ajusta a la presentación elegida (el de 1 L sirve para estimar el de 3.75 L).
     * Sin precios reales usa el aproximado de referencia.
     */
    /** Qué tan distintos son dos tamaños (0 = iguales, menos de 1 siempre): 3.75 L se parece más a 5 L que 950 ml. */
    private static function sizeDistance(?string $a, ?string $b): float
    {
        $x = Size::parse($a);
        $y = Size::parse($b);
        if ($a === $b || ! $x || ! $y) {
            return 0;
        }
        $d = abs(log($x['amount'] / $y['amount']));
        return $d / (1 + $d);
    }

    public static function estimate(Collection $prices, ?Product $product, ?int $storeId = null, ?string $brand = null, ?string $presentation = null): ?float
    {
        $target = $presentation ?? $product?->presentation;
        foreach ([false, true] as $reference) {
            $best = null;
            $bestScore = -1;
            foreach ($prices->where('is_reference', $reference) as $p) {
                $pres = self::presOf($p, $product);
                $value = Size::scale($p->price, $pres, $target);
                if ($value === null) {
                    continue;
                }
                $score = ($pres === $target ? 4 : 0) + ($brand && $p->brand === $brand ? 2 : 0) + ($storeId && (int) $p->store_id === $storeId ? 1 : 0)
                    - self::sizeDistance($pres, $target);
                if ($score > $bestScore) {
                    [$best, $bestScore] = [$value, $score];
                }
            }
            if ($best !== null) {
                return $best;
            }
        }
        return null;
    }
}
