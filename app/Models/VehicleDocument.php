<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** Seguro, tenencia/refrendo, verificación, tarjeta de circulación, licencia, garantía... */
class VehicleDocument extends Model
{
    public const TYPES = ['seguro', 'tenencia', 'verificacion', 'tarjeta_circulacion', 'licencia', 'placas', 'garantia', 'otro'];

    protected $fillable = ['user_id', 'type', 'name', 'provider', 'number', 'issue_date', 'expiry_date', 'cost', 'remind_days', 'transaction_id', 'notes'];

    protected $casts = [
        'issue_date' => 'date:Y-m-d',
        'expiry_date' => 'date:Y-m-d',
        'cost' => 'float',
        'remind_days' => 'integer',
    ];

    public function vehicle() { return $this->belongsTo(Vehicle::class); }
    public function transaction() { return $this->belongsTo(Transaction::class); }

    public function present(): array
    {
        $days = $this->expiry_date ? (int) round(Carbon::today()->diffInDays($this->expiry_date)) : null;
        $status = $days === null ? 'sin_vencimiento' : ($days < 0 ? 'vencido' : ($days <= $this->remind_days ? 'proximo' : 'vigente'));
        return $this->toArray() + ['days_left' => $days, 'status' => $status];
    }
}
