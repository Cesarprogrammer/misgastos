<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HealthPerson extends Model
{
    protected $table = 'health_people';

    public const RELATIONS = ['yo' => 'Yo', 'pareja' => 'Pareja', 'hijo' => 'Hijo(a)', 'padre' => 'Papá / mamá', 'otro' => 'Otro'];

    protected $fillable = ['name', 'relation', 'color', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
