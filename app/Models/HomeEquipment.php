<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeEquipment extends Model
{
    protected $table = 'home_equipment';

    /** Tipo => [nombre, área, plan sugerido [concepto, cada meses]]. */
    public const TYPES = [
        'minisplit' => ['Minisplit / aire acondicionado', 'clima', [
            ['Limpieza de filtros', 1],
            ['Mantenimiento preventivo (lavado de serpentines y drenaje)', 6],
            ['Revisión de gas refrigerante y capacitor', 12],
        ]],
        'boiler' => ['Boiler / calentador', 'agua', [['Purga de sedimentos y revisión', 12], ['Revisión de ánodo de sacrificio', 36]]],
        'tanque_gas' => ['Tanque de gas estacionario', 'gas', [['Revisión de válvulas, regulador y conexiones', 12]]],
        'refrigerador' => ['Refrigerador', 'limpieza', [['Limpieza de serpentín y empaques', 6]]],
        'lavadora' => ['Lavadora', 'limpieza', [['Limpieza de tina y filtro', 3]]],
        'secadora' => ['Secadora', 'limpieza', [['Limpieza del ducto de salida', 12]]],
        'estufa' => ['Estufa / horno', 'gas', [['Limpieza de quemadores y revisión de conexiones', 6]]],
        'filtro_agua' => ['Filtro / purificador de agua', 'agua', [['Cambio de cartucho', 6]]],
        'bomba' => ['Bomba de agua / hidroneumático', 'agua', [['Revisión de bomba y presión', 12]]],
        'porton' => ['Portón eléctrico', 'seguridad', [['Lubricación y ajuste', 6]]],
        'paneles' => ['Paneles solares', 'electrico', [['Limpieza de paneles', 6], ['Revisión de inversor', 12]]],
        'calentador_solar' => ['Calentador solar', 'agua', [['Limpieza de tubos y revisión', 12]]],
        'otro' => ['Otro', 'otro', []],
    ];

    protected $fillable = ['user_id', 'name', 'type', 'brand', 'model', 'serial', 'location', 'capacity', 'purchase_date',
        'purchase_price', 'warranty_until', 'is_active', 'notes'];

    protected $casts = [
        'purchase_date' => 'date:Y-m-d',
        'purchase_price' => 'float',
        'warranty_until' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    public function home() { return $this->belongsTo(Home::class); }

    public function seedPlan(): void
    {
        [, $area, $plan] = self::TYPES[$this->type] ?? self::TYPES['otro'];
        foreach ($plan as [$name, $months]) {
            $item = new HomeMaintenanceItem(['user_id' => $this->user_id, 'name' => $name, 'area' => $area, 'interval_months' => $months]);
            $item->home_id = $this->home_id;
            $item->equipment_id = $this->id;
            $item->save();
        }
    }
}
