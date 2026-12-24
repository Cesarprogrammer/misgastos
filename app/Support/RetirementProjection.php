<?php

namespace App\Support;

use App\Models\RetirementProfile;
use App\Models\User;
use Carbon\Carbon;

/**
 * Proyección de pensión para Ley 97 (empezaste a cotizar después del 1 de julio de 1997).
 * Todo en pesos de hoy (rendimiento y aumentos "reales", ya sin inflación).
 *
 * Aportación obligatoria a retiro, cesantía y vejez (% del salario): con la reforma de 2020 sube cada año
 * hasta 15% en 2030 (valores para salarios arriba de 4 UMA; con salarios menores la cuota social compensa).
 * Es aproximado: si conoces tu aportación real (viene en tu estado de cuenta), úsala.
 */
class RetirementProjection
{
    public const CONTRIBUTION_PCT = [2022 => 6.5, 2023 => 7.37, 2024 => 8.46, 2025 => 9.55, 2026 => 10.64, 2027 => 11.73, 2028 => 12.82, 2029 => 13.91, 2030 => 15.0];

    public static function pct(int $year): float
    {
        if ($year <= 2022) return 6.5;
        if ($year >= 2030) return 15.0;
        return self::CONTRIBUTION_PCT[$year];
    }

    /** Semanas que pide la Ley 97 para pensionarse en un año (750 en 2021, +25 por año, hasta 1000 en 2031). */
    public static function weeksRequired(int $year): int
    {
        return (int) min(1000, max(750, 750 + 25 * ($year - 2021)));
    }

    public static function run(User $user, RetirementProfile $p, float $extra = 0, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $retireDate = $p->birth_date->copy()->addYears($p->retire_age);
        $n = max(0, (int) $today->diffInMonths($retireDate, false));
        $ageNow = (int) $p->birth_date->diffInYears($today);
        $rm = pow(1 + $p->real_return / 100, 1 / 12) - 1;
        $g = $p->salary_growth / 100;
        $pctNow = self::pct($today->year);

        // Aportación obligatoria de un mes (pesos de hoy)
        $contribution = function (Carbon $d, float $salary) use ($p, $pctNow) {
            $pct = self::pct($d->year);
            return $p->monthly_contribution
                ? $p->monthly_contribution * ($pct / $pctNow) * ($salary / $p->monthly_salary)
                : $salary * $pct / 100;
        };

        // Saldo de hoy: el del último estado de cuenta + lo que entró desde entonces
        $m0 = max(0, (int) $p->balance_date->diffInMonths($today));
        $balance = $p->balance_rcv + $p->balance_voluntary;
        for ($k = 1; $k <= $m0; $k++) {
            $balance = $balance * (1 + $rm) + $contribution($p->balance_date->copy()->addMonths($k), $p->monthly_salary);
        }
        $voluntarySince = (float) $user->retirementContributions()->where('date', '>', $p->balance_date->toDateString())->where('kind', '!=', 'corto_plazo')->sum('amount');
        $balanceToday = round($balance + $voluntarySince, 2);

        // Hacia el retiro: sin aportaciones extra y con $extra al mes
        $base = $with = $balanceToday;
        $salary = $p->monthly_salary;
        $series = [['age' => $ageNow, 'year' => $today->year, 'base' => round($base), 'with' => round($with)]];
        $totalOwn = 0;
        for ($k = 1; $k <= $n; $k++) {
            $d = $today->copy()->addMonths($k);
            $salary = $p->monthly_salary * pow(1 + $g, $k / 12);
            $c = $contribution($d, $salary);
            $base = $base * (1 + $rm) + $c;
            $with = $with * (1 + $rm) + $c + $extra;
            $totalOwn += $extra;
            if ($k % 12 === 0 || $k === $n) {
                $series[] = ['age' => (int) $p->birth_date->diffInYears($d), 'year' => $d->year, 'base' => round($base), 'with' => round($with)];
            }
        }
        $salaryAtRetirement = round($salary, 2);

        // Pensión: el saldo repartido en los años de retiro (con 1 punto menos de rendimiento, más conservador)
        $i = pow(1 + max(0, $p->real_return - 1) / 100, 1 / 12) - 1;
        $N = $p->years_in_retirement * 12;
        $annuity = fn ($B) => $i > 0 ? $B * $i / (1 - pow(1 + $i, -$N)) : $B / $N;
        $pensionBase = round($annuity($base), 2);
        $pensionWith = round($annuity($with), 2);
        $bienestar = $p->include_bienestar ? round($p->bienestar_bimonthly / 2, 2) : 0;

        // ¿Cuánto aportar de más para llegar a tu meta?
        $fvUnit = $rm > 0 ? (pow(1 + $rm, $n) - 1) / $rm : $n;
        $perPeso = $fvUnit > 0 ? $annuity($fvUnit) : 0;
        $target = round($salaryAtRetirement * $p->target_replacement / 100, 2);
        $needed = $perPeso > 0 ? max(0, round(($target - $pensionBase - $bienestar) / $perPeso, 2)) : null;

        // Semanas
        $weeksNow = $p->weeks !== null ? $p->weeks + intdiv((int) ($p->weeks_date ?? $today)->diffInDays($today), 7) : null;
        $weeksAtRetirement = $weeksNow !== null ? $weeksNow + (int) round($n * 52 / 12) : null;
        $weeksRequired = self::weeksRequired($retireDate->year);

        // Subcuenta de vivienda: con crédito Infonavit activo, la aportación del 5% se va al crédito
        $hasInfonavit = $user->homes()->whereHas('mortgages', fn ($q) => $q->where('is_active', true)->where('lender', 'infonavit'))->exists();
        $housingAtRetirement = round($p->balance_housing * pow(1 + $rm, $n + $m0)
            + ($hasInfonavit ? 0 : ($rm > 0 ? $p->monthly_salary * 0.05 * (pow(1 + $rm, $n) - 1) / $rm : 0)), 2);

        return [
            'age_now' => $ageNow,
            'retire_date' => $retireDate->toDateString(),
            'months_left' => $n,
            'years_left' => round($n / 12, 1),
            'contribution_pct_now' => $pctNow,
            'contribution_now' => round($contribution($today, $p->monthly_salary), 2),
            'balance_today' => $balanceToday,
            'balance_at_retirement' => round($base, 2),
            'balance_with_extra' => round($with, 2),
            'salary_at_retirement' => $salaryAtRetirement,
            'pension' => $pensionBase,
            'pension_with_extra' => $pensionWith,
            'bienestar_monthly' => $bienestar,
            'replacement' => $salaryAtRetirement > 0 ? round(($pensionBase + $bienestar) / $salaryAtRetirement * 100, 1) : 0,
            'replacement_with_extra' => $salaryAtRetirement > 0 ? round(($pensionWith + $bienestar) / $salaryAtRetirement * 100, 1) : 0,
            'target_pension' => $target,
            'needed_extra' => $needed,
            'extra' => $extra,
            'extra_total' => round($totalOwn, 2),
            'pension_per_100' => round($perPeso * 100, 2), // cuánto sube tu pensión por cada $100 extra al mes
            'weeks_now' => $weeksNow,
            'weeks_at_retirement' => $weeksAtRetirement,
            'weeks_required' => $weeksRequired,
            'housing_at_retirement' => $housingAtRetirement,
            'has_infonavit' => $hasInfonavit,
            'series' => $series,
        ];
    }
}
