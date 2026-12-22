<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class VehicleTire extends Model
{
    public const POSITIONS = [
        'del_izq' => 'Delantera izquierda',
        'del_der' => 'Delantera derecha',
        'tras_izq' => 'Trasera izquierda',
        'tras_der' => 'Trasera derecha',
        'refaccion' => 'Refacción',
    ];

    /** Profundidad mínima legal/segura del dibujo (mm) y a partir de cuándo avisar. */
    public const TREAD_MIN = 1.6;
    public const TREAD_WARN = 3.0;

    protected $fillable = ['user_id', 'position', 'brand', 'model', 'size', 'dot', 'installed_date', 'installed_km', 'cost',
        'expected_km', 'tread_mm', 'tread_date', 'removed_date', 'removed_km', 'notes'];

    protected $casts = [
        'installed_date' => 'date:Y-m-d',
        'installed_km' => 'integer',
        'cost' => 'float',
        'expected_km' => 'integer',
        'tread_mm' => 'float',
        'tread_date' => 'date:Y-m-d',
        'removed_date' => 'date:Y-m-d',
        'removed_km' => 'integer',
    ];

    public function vehicle() { return $this->belongsTo(Vehicle::class); }

    /** Fecha de fabricación según el DOT (4 dígitos: semana y año, ej. 2324 = semana 23 de 2024). */
    public function manufactured(): ?Carbon
    {
        if (! preg_match('/^(\d{2})(\d{2})$/', (string) $this->dot, $m) || (int) $m[1] < 1 || (int) $m[1] > 53) return null;
        return Carbon::now()->setISODate(2000 + (int) $m[2], (int) $m[1])->startOfWeek();
    }

    public function present(int $vehicleKm): array
    {
        $endKm = $this->removed_km ?? $vehicleKm;
        $used = $this->installed_km !== null ? max(0, $endKm - $this->installed_km) : null;
        $made = $this->manufactured();
        $ageYears = $made ? round($made->diffInDays(Carbon::today()) / 365.25, 1) : null;
        $life = $used !== null && $this->expected_km ? (int) round($used / $this->expected_km * 100) : null;

        // Estado: cambiar (dibujo bajo el mínimo, más de 6 años o vida útil agotada), revisar (cerca del límite) u ok.
        $status = 'ok';
        $reasons = [];
        if ($this->tread_mm !== null && $this->tread_mm <= self::TREAD_MIN) { $status = 'cambiar'; $reasons[] = "dibujo de {$this->tread_mm} mm (mínimo 1.6)"; }
        elseif ($this->tread_mm !== null && $this->tread_mm <= self::TREAD_WARN) { $status = 'revisar'; $reasons[] = "dibujo de {$this->tread_mm} mm"; }
        if ($ageYears !== null && $ageYears >= 6) { $status = 'cambiar'; $reasons[] = "tiene {$ageYears} años de fabricada"; }
        elseif ($ageYears !== null && $ageYears >= 5 && $status === 'ok') { $status = 'revisar'; $reasons[] = "tiene {$ageYears} años de fabricada"; }
        if ($life !== null && $life >= 100) { $status = 'cambiar'; $reasons[] = "ya recorrió {$life}% de su vida útil"; }
        elseif ($life !== null && $life >= 85 && $status === 'ok') { $status = 'revisar'; $reasons[] = "lleva {$life}% de su vida útil"; }

        return $this->toArray() + [
            'position_label' => self::POSITIONS[$this->position] ?? $this->position,
            'km_used' => $used,
            'age_years' => $ageYears,
            'life_pct' => $life,
            'status' => $this->removed_date ? 'retirada' : $status,
            'reasons' => $reasons,
            'status_text' => $reasons ? ($status === 'cambiar' ? 'Cambiar: ' : 'Revisar: ').implode(', ', $reasons) : 'En buen estado',
        ];
    }
}
