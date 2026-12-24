<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lista automática del súper:
 *  - products.every_fortnights: cada cuántas quincenas lo compras (1 = cada quincena, 2 = cada mes...).
 *  - users.household_size: cuántas personas viven en casa (para ajustar cantidades de comida e higiene).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->unsignedTinyInteger('every_fortnights')->default(1));
        Schema::table('users', fn (Blueprint $table) => $table->unsignedTinyInteger('household_size')->nullable());

        // Lo que ya tenías del catálogo sugerido toma la frecuencia de referencia.
        foreach (Product::EVERY as $name => $every) {
            DB::table('products')->where('name', $name)->update(['every_fortnights' => $every]);
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('every_fortnights'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('household_size'));
    }
};
