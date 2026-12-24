<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Category;
use App\Models\User;

/**
 * Deducciones personales de la declaración anual (personas físicas, art. 151 LISR y decreto de colegiaturas).
 * Los topes y tarifas cambian: revisa UMA e ISR cada año. Todo lo que calcula es estimado.
 */
class TaxRules
{
    /**
     * Tipos de deducción.
     * general: entra al tope global (lo menor entre 5 UMA anuales o 15% del ingreso).
     * cash_ok: se puede pagar en efectivo (los demás deben pagarse con tarjeta, transferencia o cheque).
     */
    public const TYPES = [
        'medicos' => ['label' => 'Médicos, dentistas, psicólogos y nutriólogos', 'icon' => 'mdi-stethoscope', 'general' => true, 'cash_ok' => false,
            'hint' => 'Honorarios con factura. Las medicinas de farmacia no son deducibles (solo si vienen en la factura del hospital).'],
        'hospital' => ['label' => 'Hospital, análisis y estudios', 'icon' => 'mdi-hospital-building', 'general' => true, 'cash_ok' => false,
            'hint' => 'Hospitalización, laboratorio, rayos X, enfermeras, prótesis y aparatos de rehabilitación.'],
        'lentes' => ['label' => 'Lentes ópticos graduados', 'icon' => 'mdi-glasses', 'general' => true, 'cash_ok' => false,
            'hint' => 'Hasta $2,500 por persona al año, con la graduación en la factura o la receta.'],
        'seguro_gmm' => ['label' => 'Seguro de gastos médicos', 'icon' => 'mdi-shield-plus', 'general' => true, 'cash_ok' => false,
            'hint' => 'La prima que pagas tú (no la que paga tu empresa).'],
        'intereses_hipotecarios' => ['label' => 'Intereses reales del crédito de tu casa', 'icon' => 'mdi-home-percent', 'general' => true, 'cash_ok' => true,
            'hint' => 'Infonavit o banco: el monto viene en tu constancia anual de intereses (Mi Cuenta Infonavit). Si el crédito es compartido, cada quien deduce su parte.'],
        'funerarios' => ['label' => 'Gastos funerarios', 'icon' => 'mdi-flower', 'general' => true, 'cash_ok' => false,
            'hint' => 'Hasta 1 UMA anual.'],
        'transporte_escolar' => ['label' => 'Transporte escolar obligatorio', 'icon' => 'mdi-bus-school', 'general' => true, 'cash_ok' => false,
            'hint' => 'Solo si la escuela lo exige a todos los alumnos y viene separado en la factura.'],
        'donativos' => ['label' => 'Donativos', 'icon' => 'mdi-hand-heart', 'general' => false, 'cash_ok' => false,
            'hint' => 'A donatarias autorizadas por el SAT, hasta 7% de tu ingreso.'],
        'retiro' => ['label' => 'Aportaciones voluntarias para el retiro', 'icon' => 'mdi-account-clock', 'general' => false, 'cash_ok' => true,
            'hint' => 'Aportaciones complementarias a tu Afore o plan personal de retiro: hasta 10% de tu ingreso (máximo 5 UMA anuales).'],
        'colegiaturas' => ['label' => 'Colegiaturas', 'icon' => 'mdi-school', 'general' => false, 'cash_ok' => false,
            'hint' => 'Escuelas con validez oficial, por alumno al año: preescolar $14,200 · primaria $12,900 · secundaria $19,900 · prof. técnico $17,100 · bachillerato $24,500. No incluye inscripción ni cuotas.'],
    ];

    /** Topes de colegiatura por alumno al año. */
    public const SCHOOL_LIMITS = ['Preescolar' => 14200, 'Primaria' => 12900, 'Secundaria' => 19900, 'Profesional técnico' => 17100, 'Bachillerato' => 24500];

    /** UMA diaria por año (INEGI, se publica en enero). */
    public const UMA_DAILY = [2024 => 108.57, 2025 => 113.14, 2026 => 117.31];

    /** Tarifa anual de ISR (art. 152 LISR): límite inferior => % sobre el excedente. */
    public const ISR_ANNUAL = [
        0.01 => 1.92, 8952.50 => 6.40, 75984.56 => 10.88, 133536.08 => 16.00, 155229.81 => 17.92, 185852.58 => 21.36,
        374837.89 => 23.52, 590796.00 => 30.00, 1127926.85 => 32.00, 1503902.47 => 34.00, 4511707.38 => 35.00,
    ];

    /** Categorías cuyos gastos podrían ser deducibles, y el tipo que se sugiere. */
    public const SUGGEST_BY_CATEGORY = ['Salud' => 'medicos', 'Educación' => 'colegiaturas', 'Seguros' => 'seguro_gmm'];

    public static function umaAnnual(int $year): float
    {
        $known = self::UMA_DAILY;
        $daily = $known[$year] ?? $known[max(array_filter(array_keys($known), fn ($y) => $y <= $year) ?: [min(array_keys($known))])];
        return round($daily * 365, 2);
    }

    /** Tasa marginal del ISR para un ingreso gravable anual. */
    public static function marginalRate(float $income): float
    {
        $rate = 0;
        foreach (self::ISR_ANNUAL as $from => $pct) {
            if ($income >= (float) $from) {
                $rate = $pct;
            }
        }
        return $rate;
    }

    /** Resumen de deducibles del año. */
    public static function summary(User $user, int $year): array
    {
        $income = $user->annual_gross_income ? (float) $user->annual_gross_income : null;
        $uma = self::umaAnnual($year);
        $cashAccounts = Account::where('user_id', $user->id)->where('type', 'efectivo')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $entries = collect();
        $user->transactions()->where('type', 'gasto')->whereNotNull('deductible_type')->where('deductible_type', '!=', 'ninguno')
            ->whereBetween('date', ["$year-01-01", "$year-12-31"])
            ->with(['category:id,name,color,icon', 'account:id,name,type', 'creditCard:id,name'])->orderBy('date')->get()
            ->each(function ($t) use ($entries, $cashAccounts) {
                $entries->push([
                    'source' => 'movimiento', 'id' => $t->id, 'type' => $t->deductible_type, 'date' => $t->date->toDateString(),
                    'description' => $t->description ?: ($t->category?->name ?? 'Gasto'), 'amount' => (float) $t->amount,
                    'has_invoice' => (bool) $t->has_invoice, 'cash' => in_array((int) $t->account_id, $cashAccounts, true),
                    'paid_with' => $t->creditCard?->name ?? $t->account?->name, 'category' => $t->category, 'notes' => $t->notes,
                ]);
            });
        $user->taxDeductions()->where('year', $year)->orderBy('date')->get()->each(fn ($d) => $entries->push([
            'source' => 'manual', 'id' => $d->id, 'type' => $d->type, 'date' => $d->date?->toDateString(), 'description' => $d->description,
            'amount' => $d->amount, 'has_invoice' => $d->has_invoice, 'cash' => false, 'paid_with' => null, 'category' => null, 'notes' => $d->notes,
        ]));

        // Aportaciones voluntarias deducibles registradas en Mi retiro (la constancia la emite tu Afore).
        $user->retirementContributions()->where('deductible', true)->whereBetween('date', ["$year-01-01", "$year-12-31"])->orderBy('date')->get()
            ->each(fn ($c) => $entries->push([
                'source' => 'afore', 'id' => $c->id, 'type' => 'retiro', 'date' => $c->date->toDateString(), 'description' => 'Aportación voluntaria Afore',
                'amount' => $c->amount, 'has_invoice' => true, 'cash' => false, 'paid_with' => null, 'category' => null, 'notes' => $c->note,
            ]));

        // Lo que sí cuenta: con factura y, si el tipo lo exige, sin efectivo.
        $entries = $entries->map(function ($e) {
            $rule = self::TYPES[$e['type']] ?? null;
            $problems = [];
            if (! $e['has_invoice']) $problems[] = 'sin_factura';
            if ($e['cash'] && ! ($rule['cash_ok'] ?? false)) $problems[] = 'efectivo';
            $valid = $problems ? 0 : $e['amount'];
            if ($e['type'] === 'lentes') {
                $valid = min($valid, 2500);
            }
            return $e + ['problems' => $problems, 'valid' => round($valid, 2)];
        });

        $types = [];
        foreach (self::TYPES as $key => $rule) {
            $rows = $entries->where('type', $key);
            $valid = round($rows->sum('valid'), 2);
            $cap = match ($key) {
                'funerarios' => $uma,
                'donativos' => $income ? round($income * 0.07, 2) : null,
                'retiro' => round(min($uma * 5, $income ? $income * 0.10 : INF), 2),
                default => null,
            };
            $types[$key] = $rule + [
                'key' => $key,
                'total' => round($rows->sum('amount'), 2),
                'valid' => $valid,
                'cap' => $cap,
                'applied' => $cap !== null ? min($valid, $cap) : $valid,
                'count' => $rows->count(),
                'missing_invoice' => $rows->filter(fn ($e) => in_array('sin_factura', $e['problems']))->count(),
                'cash' => $rows->filter(fn ($e) => in_array('efectivo', $e['problems']))->count(),
            ];
        }

        $generalLimit = round(min($uma * 5, $income ? $income * 0.15 : INF), 2);
        $generalSum = round(collect($types)->where('general', true)->sum('applied'), 2);
        $generalApplied = min($generalSum, $generalLimit);
        $ownApplied = round(collect($types)->where('general', false)->sum('applied'), 2);
        $applicable = round($generalApplied + $ownApplied, 2);
        $rate = $income ? self::marginalRate($income) : null;

        // Gastos de Salud, Educación o Seguros que aún no has revisado.
        $catIds = Category::where('user_id', $user->id)->whereIn('name', array_keys(self::SUGGEST_BY_CATEGORY))->pluck('name', 'id');
        $suggestions = $user->transactions()->where('type', 'gasto')->whereNull('deductible_type')
            ->whereIn('category_id', $catIds->keys())->whereBetween('date', ["$year-01-01", "$year-12-31"])
            ->with('category:id,name,color,icon')->orderByDesc('date')->limit(30)->get()
            ->map(fn ($t) => ['id' => $t->id, 'date' => $t->date->toDateString(), 'description' => $t->description ?: $t->category->name,
                'amount' => (float) $t->amount, 'category' => $t->category, 'suggested_type' => self::SUGGEST_BY_CATEGORY[$t->category->name] ?? 'medicos',
                'cash' => in_array((int) $t->account_id, $cashAccounts, true)]);

        $tips = [];
        $missing = $entries->filter(fn ($e) => in_array('sin_factura', $e['problems']));
        if ($missing->count()) {
            $tips[] = ['type' => 'warning', 'icon' => 'mdi-file-document-alert', 'text' => "Te falta la factura de {$missing->count()} gasto(s) por $".number_format($missing->sum('amount'), 2)
                .'. Pídela con tu RFC y uso CFDI "D01" (médicos) o el que corresponda; sin factura no cuentan.'];
        }
        $cash = $entries->filter(fn ($e) => in_array('efectivo', $e['problems']));
        if ($cash->count()) {
            $tips[] = ['type' => 'error', 'icon' => 'mdi-cash-remove', 'text' => "{$cash->count()} gasto(s) por $".number_format($cash->sum('amount'), 2)
                .' se pagaron en efectivo y no son deducibles. Paga con tarjeta o transferencia.'];
        }
        $hasMortgage = $user->homes()->whereHas('mortgages', fn ($q) => $q->where('is_active', true))->exists();
        if ($hasMortgage && ! $entries->where('type', 'intereses_hipotecarios')->count()) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-home-percent', 'text' => 'Tienes crédito de vivienda: descarga tu constancia de intereses de '.$year
                .' (Infonavit la publica en enero o febrero) y registra los "intereses reales" como deducción.'];
        }
        if (! $income) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-cash', 'text' => 'Escribe tu ingreso bruto anual (viene en tu constancia de sueldos) para calcular tus topes y cuánto podría regresarte el SAT.'];
        }
        if ($generalSum > $generalLimit) {
            $tips[] = ['type' => 'info', 'icon' => 'mdi-arrow-collapse-up', 'text' => 'Ya pasaste el tope general de deducciones ($'.number_format($generalLimit, 2)
                .'). Lo que gastes de más en esos rubros ya no aumenta tu devolución.'];
        }

        return [
            'year' => $year,
            'declare_in' => 'abril de '.($year + 1),
            'annual_gross_income' => $income,
            'uma_annual' => $uma,
            'general_limit' => $generalLimit,
            'general_sum' => $generalSum,
            'general_applied' => $generalApplied,
            'applicable' => $applicable,
            'marginal_rate' => $rate,
            'refund_estimate' => $rate !== null ? round($applicable * $rate / 100, 2) : null,
            'types' => array_values($types),
            'entries' => $entries->sortBy('date')->values(),
            'suggestions' => $suggestions,
            'school_limits' => self::SCHOOL_LIMITS,
            'tips' => $tips,
        ];
    }
}
