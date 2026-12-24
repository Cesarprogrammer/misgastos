<?php

namespace App\Support;

use App\Http\Controllers\Api\HealthController;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Lo que toca pagar o hacer en Mi auto y Mi casa hasta una fecha (incluye lo vencido). */
class LifeAgenda
{
    public static function items(User $user, Carbon $limit): Collection
    {
        $today = Carbon::today();
        $out = collect();

        // Mi auto: documentos por vencer (seguro, verificación...) y mantenimientos que tocan.
        foreach ($user->vehicles()->where('is_active', true)->get() as $v) {
            $v->loadEverything();
            foreach ($v->documents->map(fn ($doc) => $doc->present()) as $doc) {
                if ($doc['expiry_date'] && $doc['expiry_date'] <= $limit->toDateString()) {
                    $out->push(['type' => 'vehiculo', 'name' => "{$doc['name']} · {$v->name}", 'date' => $doc['expiry_date'],
                        'amount' => $doc['cost'], 'color' => $v->color, 'icon' => 'mdi-file-certificate', 'id' => $v->id, 'remind_days' => $doc['remind_days']]);
                }
            }
            foreach ($v->maintenancePlan()->whereIn('status', ['vencido', 'proximo', 'ok']) as $m) {
                if ($m['status'] === 'ok' && ! $m['due_date']) continue;
                $date = $m['due_date'] ?? $today->toDateString();
                if ($date <= $limit->toDateString()) {
                    $out->push(['type' => 'vehiculo', 'name' => "{$m['name']} · {$v->name}", 'date' => $date,
                        'amount' => $m['last_cost'], 'color' => $v->color, 'icon' => 'mdi-car-wrench', 'id' => $v->id, 'remind_days' => 15]);
                }
            }
        }

        // Mi casa: predial, seguro y demás pagos; mantenimientos que tocan y cuándo pedir gas.
        foreach ($user->homes()->where('is_active', true)->get() as $h) {
            $a = $h->loadEverything()->analysis();
            foreach ($h->documents->map(fn ($doc) => $doc->present()) as $doc) {
                if ($doc['expiry_date'] && $doc['expiry_date'] <= $limit->toDateString()) {
                    $out->push(['type' => 'casa', 'name' => "{$doc['name']} · {$h->name}", 'date' => $doc['expiry_date'],
                        'amount' => $doc['cost'], 'color' => $h->color, 'icon' => 'mdi-file-certificate', 'id' => $h->id, 'remind_days' => $doc['remind_days']]);
                }
            }
            foreach ($a['plan']->whereIn('status', ['vencido', 'proximo', 'ok']) as $m) {
                if ($m['next_date'] && $m['next_date'] <= $limit->toDateString()) {
                    $out->push(['type' => 'casa', 'name' => $m['name'].($m['equipment_name'] ? " ({$m['equipment_name']})" : ''), 'date' => $m['next_date'],
                        'amount' => $m['last_cost'], 'color' => $h->color, 'icon' => 'mdi-hammer-wrench', 'id' => $h->id, 'remind_days' => 7]);
                }
            }
            if ($a['gas']['next_date'] && $a['gas']['next_date'] <= $limit->toDateString()) {
                $out->push(['type' => 'casa', 'name' => "Pedir gas · {$h->name}", 'date' => $a['gas']['next_date'],
                    'amount' => ($a['gas']['monthly_cost'] ?? null) && ($a['gas']['avg_days_between'] ?? null) ? round($a['gas']['monthly_cost'] * $a['gas']['avg_days_between'] / 30.4, 2) : null, 'color' => $h->color, 'icon' => 'mdi-gas-cylinder', 'id' => $h->id, 'remind_days' => 7]);
            }
        }

        // Mi salud: chequeos que tocan y pagos del seguro
        foreach (HealthController::checkups($user)->whereIn('status', ['vencido', 'proximo', 'ok']) as $c) {
            if ($c['next_date'] && $c['next_date'] <= $limit->toDateString()) {
                $out->push(['type' => 'salud', 'name' => $c['name'].($c['person_name'] ? " · {$c['person_name']}" : ''), 'date' => $c['next_date'],
                    'amount' => $c['last_cost'], 'color' => '#D81B60', 'icon' => $c['icon'], 'id' => $c['id'], 'remind_days' => 15, 'link' => '/salud']);
            }
        }
        foreach ($user->healthPolicies()->where('is_active', true)->where('paid_by', 'yo')->where('premium', '>', 0)->whereNotNull('renewal_date')->get() as $p) {
            for ($d = $p->renewal_date->copy(), $n = 0; $d->lte($limit) && $n < 24; $d = $p->advance($d), $n++) {
                $out->push(['type' => 'salud', 'name' => "Seguro {$p->insurer}", 'date' => $d->toDateString(), 'amount' => $p->installment(),
                    'color' => '#D81B60', 'icon' => 'mdi-shield-plus', 'id' => $p->id, 'remind_days' => 15, 'link' => '/salud']);
            }
        }

        return $out->map(fn ($x) => $x + ['link' => ($x['type'] === 'vehiculo' ? '/autos/' : '/casa/').$x['id']]);
    }
}
