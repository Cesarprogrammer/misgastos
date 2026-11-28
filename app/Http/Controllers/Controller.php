<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

abstract class Controller
{
    /** Verifica que el registro pertenezca al usuario autenticado (404 si no). */
    protected function authorizeOwner(Model $model, string $column = 'user_id'): void
    {
        abort_if((int) $model->{$column} !== (int) auth()->id(), 404);
    }

    /** Regla "exists" limitada a los registros del usuario autenticado. */
    protected function ownedExists(string $table)
    {
        return Rule::exists($table, 'id')->where('user_id', auth()->id());
    }
}
