<?php

use Illuminate\Support\Facades\Route;

// SPA: todas las rutas que no son /api las resuelve Vue Router.
// Los archivos de /build que no existen dan 404 real (no la SPA), para detectar versiones viejas en caché.
Route::view('/{any?}', 'app')->where('any', '^(?!api|build/|storage/).*$');
