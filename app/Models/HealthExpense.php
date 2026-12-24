<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HealthExpense extends Model
{
    /** clave => [nombre, ícono, tipo de deducción o null si no es deducible] */
    public const KINDS = [
        'consulta' => ['Consulta médica', 'mdi-stethoscope', 'medicos'],
        'dentista' => ['Dentista', 'mdi-tooth-outline', 'medicos'],
        'terapia' => ['Psicólogo, nutriólogo o terapia', 'mdi-head-heart-outline', 'medicos'],
        'estudios' => ['Análisis y estudios', 'mdi-test-tube', 'hospital'],
        'hospital' => ['Hospital o cirugía', 'mdi-hospital-building', 'hospital'],
        'medicinas' => ['Medicinas de farmacia', 'mdi-pill', null],
        'lentes' => ['Lentes graduados', 'mdi-glasses', 'lentes'],
        'prima' => ['Pago del seguro', 'mdi-shield-plus', 'seguro_gmm'],
        'otro' => ['Otro', 'mdi-medical-bag', null],
    ];

    protected $fillable = ['person_id', 'checkup_id', 'policy_id', 'date', 'kind', 'concept', 'provider', 'amount', 'reimbursed', 'has_invoice', 'notes'];

    protected $casts = [
        'person_id' => 'integer',
        'checkup_id' => 'integer',
        'policy_id' => 'integer',
        'transaction_id' => 'integer',
        'date' => 'date:Y-m-d',
        'amount' => 'float',
        'reimbursed' => 'float',
        'has_invoice' => 'boolean',
    ];

    public function person() { return $this->belongsTo(HealthPerson::class, 'person_id'); }
    public function transaction() { return $this->belongsTo(Transaction::class); }

    public function deductibleType(): ?string
    {
        return self::KINDS[$this->kind][2] ?? null;
    }
}
