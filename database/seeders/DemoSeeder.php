<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Usuario de demostración con 6 meses de movimientos.
 *   php artisan db:seed --class=DemoSeeder
 * Acceso: demo@misfinanzas.test / demo1234
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(42);
        User::where('email', 'demo@misfinanzas.test')->get()->each->delete();

        DB::transaction(function () {
            $user = User::create(['name' => 'Usuario Demo', 'email' => 'demo@misfinanzas.test', 'password' => 'demo1234']);
            $user->seedDefaults();

            $cat = fn (string $name) => Category::where('user_id', $user->id)->where('name', $name)->value('id');
            $cash = $user->accounts()->first();
            $cash->update(['initial_balance' => 1500]);
            $nomina = $user->accounts()->create(['name' => 'Nómina', 'type' => 'debito', 'initial_balance' => 8000, 'color' => '#1E4FD8', 'icon' => 'mdi-bank']);
            $ahorro = $user->accounts()->create(['name' => 'Ahorro', 'type' => 'ahorro', 'initial_balance' => 15000, 'color' => '#16A34A', 'icon' => 'mdi-piggy-bank']);

            $oro = $user->creditCards()->create(['name' => 'Oro', 'bank' => 'Banco Azul', 'last_four' => '4821', 'credit_limit' => 45000, 'cut_day' => 8, 'payment_day' => 28, 'annual_rate' => 42.5, 'initial_balance' => 3200, 'color' => '#B45309']);
            $clasica = $user->creditCards()->create(['name' => 'Clásica', 'bank' => 'Banco Rojo', 'last_four' => '1937', 'credit_limit' => 20000, 'cut_day' => 20, 'payment_day' => 10, 'annual_rate' => 58, 'initial_balance' => 0, 'color' => '#4338CA']);

            $start = Carbon::today()->startOfMonth()->subMonths(5);
            $today = Carbon::today();
            $tx = [];
            $add = function ($type, $amount, $date, $desc, $category = null, $account = null, $card = null, $to = null) use (&$tx, $user) {
                $tx[] = [
                    'user_id' => $user->id, 'type' => $type, 'amount' => round($amount, 2), 'date' => $date->toDateString(),
                    'description' => $desc, 'category_id' => $category, 'account_id' => $account, 'credit_card_id' => $card,
                    'to_account_id' => $to, 'created_at' => now(), 'updated_at' => now(),
                ];
            };

            for ($m = $start->copy(); $m->lte($today); $m->addMonth()) {
                $day = fn ($d) => $m->copy()->day(min($d, $m->daysInMonth));
                $inMonth = fn ($d) => $day($d)->lte($today);

                if ($inMonth(15)) $add('ingreso', 14500, $day(15), 'Quincena', $cat('Salario'), $nomina->id);
                if ($inMonth(30)) $add('ingreso', 14500, $day(30), 'Quincena', $cat('Salario'), $nomina->id);
                if ($inMonth(20) && mt_rand(0, 1)) $add('ingreso', mt_rand(2000, 6000), $day(20), 'Proyecto freelance', $cat('Negocio / Freelance'), $nomina->id);
                if ($inMonth(1)) $add('gasto', 9500, $day(1), 'Renta', $cat('Vivienda / Renta'), $nomina->id);
                if ($inMonth(5)) $add('gasto', mt_rand(900, 1400), $day(5), 'Luz y agua', $cat('Servicios (luz, agua, gas, internet)'), $nomina->id);
                if ($inMonth(6)) $add('gasto', 599, $day(6), 'Internet', $cat('Servicios (luz, agua, gas, internet)'), $nomina->id);
                if ($inMonth(16)) $add('transferencia', 3000, $day(16), 'Ahorro quincenal', null, $nomina->id, null, $ahorro->id);
                if ($inMonth(2)) $add('transferencia', 1500, $day(2), 'Retiro de cajero', null, $nomina->id, null, $cash->id);

                foreach ([3, 10, 17, 24] as $d) {
                    if ($inMonth($d)) $add('gasto', mt_rand(1100, 1900), $day($d), 'Despensa', $cat('Supermercado'), null, $oro->id);
                }
                foreach ([4, 9, 13, 19, 26] as $d) {
                    if ($inMonth($d)) $add('gasto', mt_rand(150, 650), $day($d), mt_rand(0, 1) ? 'Comida con amigos' : 'Cafetería', $cat('Restaurantes / Comida fuera'), mt_rand(0, 1) ? $cash->id : null, null);
                    $tx[array_key_last($tx)]['credit_card_id'] ??= $tx[array_key_last($tx)]['account_id'] ? null : $clasica->id;
                }
                foreach ([7, 21] as $d) {
                    if ($inMonth($d)) $add('gasto', mt_rand(600, 900), $day($d), 'Gasolina', $cat('Transporte / Gasolina'), null, $oro->id);
                }
                if ($inMonth(12)) $add('gasto', mt_rand(300, 1200), $day(12), 'Cine / salida', $cat('Entretenimiento'), null, $clasica->id);
                if ($inMonth(14)) $add('gasto', 299, $day(14), 'Netflix', $cat('Suscripciones'), null, $clasica->id);
                if ($inMonth(14)) $add('gasto', 129, $day(14), 'Spotify', $cat('Suscripciones'), null, $clasica->id);
                if ($inMonth(22) && mt_rand(0, 2) === 0) $add('gasto', mt_rand(800, 2500), $day(22), 'Ropa', $cat('Ropa y calzado'), null, $clasica->id);
                if ($inMonth(25) && mt_rand(0, 3) === 0) $add('gasto', mt_rand(500, 1800), $day(25), 'Consulta médica', $cat('Salud'), $nomina->id);

                // Pagos a tarjetas
                if ($m->lt($today->copy()->startOfMonth())) {
                    if ($inMonth(27)) $add('pago_tarjeta', mt_rand(7000, 9000), $day(27), 'Pago tarjeta Oro', null, $nomina->id, $oro->id);
                    if ($inMonth(9)) $add('pago_tarjeta', mt_rand(2500, 3500), $day(9), 'Pago tarjeta Clásica', null, $nomina->id, $clasica->id);
                }
            }
            foreach (array_chunk($tx, 100) as $chunk) {
                DB::table('transactions')->insert($chunk);
            }

            // Compras a meses
            $plans = [
                [$oro, 'Laptop', 18999, 12, 0, $today->copy()->subMonths(4)->day(12), 'Educación'],
                [$oro, 'Refrigerador', 12500, 18, 0, $today->copy()->subMonths(2)->day(3), 'Vivienda / Renta'],
                [$clasica, 'Celular', 9800, 12, 34, $today->copy()->subMonth()->day(25), 'Otros gastos'],
            ];
            foreach ($plans as [$card, $desc, $amount, $months, $rate, $date, $catName]) {
                $first = $card->paymentDateForCut($card->nextCutDate($date));
                $s = InstallmentPlan::schedule($amount, $months, $rate, $first);
                $plan = $user->installmentPlans()->create([
                    'credit_card_id' => $card->id, 'category_id' => $cat($catName), 'description' => $desc, 'total_amount' => $amount,
                    'months' => $months, 'annual_rate' => $rate, 'monthly_payment' => $s['monthly_payment'], 'total_with_interest' => $s['total'],
                    'purchase_date' => $date->toDateString(), 'first_payment_date' => $first->toDateString(),
                ]);
                $plan->installments()->createMany($s['rows']);
                $plan->installments()->where('due_date', '<', $today->toDateString())->update(['paid_at' => DB::raw('due_date')]);
            }

            // Presupuestos
            foreach (['Supermercado' => 6000, 'Restaurantes / Comida fuera' => 1800, 'Entretenimiento' => 800, 'Transporte / Gasolina' => 1600, 'Suscripciones' => 400, 'Ropa y calzado' => 1000] as $n => $a) {
                $user->budgets()->create(['category_id' => $cat($n), 'amount' => $a]);
            }

            // Metas
            $fondo = $user->savingsGoals()->create(['name' => 'Fondo de emergencia', 'target_amount' => 90000, 'target_date' => $today->copy()->addMonths(14)->toDateString(), 'color' => '#0891B2', 'icon' => 'mdi-shield-check', 'is_emergency_fund' => true]);
            $viaje = $user->savingsGoals()->create(['name' => 'Viaje a la playa', 'target_amount' => 25000, 'target_date' => $today->copy()->addMonths(7)->toDateString(), 'color' => '#D97706', 'icon' => 'mdi-beach']);
            for ($i = 5; $i >= 0; $i--) {
                $d = $today->copy()->subMonths($i)->startOfMonth()->addDays(16);
                if ($d->gt($today)) continue;
                $fondo->contributions()->create(['amount' => 3000, 'date' => $d->toDateString(), 'note' => 'Ahorro quincenal']);
                if ($i < 4) $viaje->contributions()->create(['amount' => 1500, 'date' => $d->toDateString()]);
            }

            // Pagos fijos
            $user->recurringPayments()->createMany([
                ['name' => 'Renta', 'amount' => 9500, 'category_id' => $cat('Vivienda / Renta'), 'account_id' => $nomina->id, 'frequency' => 'mensual', 'next_date' => $today->copy()->addMonthNoOverflow()->startOfMonth()->toDateString()],
                ['name' => 'Netflix', 'amount' => 299, 'category_id' => $cat('Suscripciones'), 'credit_card_id' => $clasica->id, 'frequency' => 'mensual', 'next_date' => $today->copy()->day(14)->lt($today) ? $today->copy()->addMonthNoOverflow()->day(14)->toDateString() : $today->copy()->day(14)->toDateString()],
                ['name' => 'Spotify', 'amount' => 129, 'category_id' => $cat('Suscripciones'), 'credit_card_id' => $clasica->id, 'frequency' => 'mensual', 'next_date' => $today->copy()->addDays(9)->toDateString()],
                ['name' => 'Gimnasio', 'amount' => 650, 'category_id' => $cat('Salud'), 'account_id' => $nomina->id, 'frequency' => 'mensual', 'next_date' => $today->copy()->addDays(3)->toDateString()],
                ['name' => 'Seguro de auto', 'amount' => 8900, 'category_id' => $cat('Seguros'), 'account_id' => $nomina->id, 'frequency' => 'anual', 'next_date' => $today->copy()->addMonths(4)->toDateString()],
            ]);
        });
    }
}
