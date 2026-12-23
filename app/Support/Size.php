<?php

namespace App\Support;

/**
 * Lee el tamaño de una presentación para comparar precios por unidad:
 * "3.75 L" → 3.75 L · "950 ml" → 0.95 L · "500 g" → 0.5 kg · "12 rollos" → 12 rollos · "6 × 1 L" → 6 L.
 * Si no se entiende (ej. "grande"), devuelve null y no se calcula precio por unidad.
 */
class Size
{
    /** @return array{amount: float, unit: string, noun: string}|null  unit: L, kg o pza; noun: litro, kilo, rollo, pieza... */
    public static function parse(?string $text): ?array
    {
        if (! $text) {
            return null;
        }
        $t = mb_strtolower(str_replace(',', '.', $text));
        $num = '(\d+(?:\.\d+)?)';

        // "filete kg", "pieza kg": se vende por kilo.
        if (preg_match('/(^|\s)(kg|kilo)\s*$/u', $t) && ! preg_match('/\d/', $t)) {
            return self::measure(1, 'kg');
        }

        // A granel: "kg" o "L" solos es un kilo / un litro.
        if (preg_match('/^\s*(kg|kilo|l|litro)\s*$/u', $t, $m)) {
            return self::measure(1, $m[1]);
        }

        // "6 x 1 L", "4 × 250 ml"
        if (preg_match("/$num\s*[x×]\s*$num\s*(ml|l|lt|litros?|g|gr|kg|kilos?)\b/u", $t, $m)) {
            $one = self::measure((float) $m[2], $m[3]);
            return $one ? ['amount' => round((float) $m[1] * $one['amount'], 4)] + $one : null;
        }
        if (preg_match("/$num\s*(ml|l|lt|litros?|g|gr|kg|kilos?)\b/u", $t, $m)) {
            return self::measure((float) $m[1], $m[2]);
        }
        if (preg_match("/$num\s*(rollos?|piezas?|pzas?|bolsas?|latas?|tabletas?|sobres?|toallas?|cápsulas?|capsulas?)\b/u", $t, $m)) {
            $noun = rtrim(preg_replace('/^pzas?$/', 'pieza', $m[2]), 's');
            $noun = ['pieza' => 'pieza', 'rollo' => 'rollo', 'bolsa' => 'bolsa', 'lata' => 'lata', 'tableta' => 'tableta', 'sobre' => 'sobre', 'toalla' => 'toalla', 'cápsula' => 'cápsula', 'capsula' => 'cápsula'][$noun] ?? 'pieza';
            return ['amount' => (float) $m[1], 'unit' => 'pza', 'noun' => $noun];
        }
        return null;
    }

    private static function measure(float $n, string $u): ?array
    {
        if ($n <= 0) {
            return null;
        }
        return match (true) {
            $u === 'ml' => ['amount' => $n / 1000, 'unit' => 'L', 'noun' => 'litro'],
            in_array($u, ['l', 'lt', 'litro', 'litros'], true) => ['amount' => $n, 'unit' => 'L', 'noun' => 'litro'],
            in_array($u, ['g', 'gr'], true) => ['amount' => $n / 1000, 'unit' => 'kg', 'noun' => 'kilo'],
            default => ['amount' => $n, 'unit' => 'kg', 'noun' => 'kilo'],
        };
    }

    /** Precio por unidad (por litro, kilo, rollo...) o null si la presentación no se entiende. */
    public static function unitPrice(float $price, ?string $presentation): ?float
    {
        $s = self::parse($presentation);
        return $s && $s['amount'] > 0 ? round($price / $s['amount'], 2) : null;
    }

    /** Convierte un precio de una presentación a otra del mismo tipo (1 L → 3.75 L). Null si no son comparables. */
    public static function scale(float $price, ?string $from, ?string $to): ?float
    {
        if ($from === $to) {
            return $price;
        }
        $a = self::parse($from);
        $b = self::parse($to);
        if (! $a || ! $b || $a['unit'] !== $b['unit'] || ($a['unit'] === 'pza' && $a['noun'] !== $b['noun'])) {
            return null;
        }
        return round($price / $a['amount'] * $b['amount'], 2);
    }
}
