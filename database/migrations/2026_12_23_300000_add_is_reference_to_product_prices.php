<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Precio aproximado de referencia (catálogo sugerido). Sirve para estimar mientras no hay precios reales;
     * en cuanto hay uno real deja de usarse y no cuenta para comparar tiendas ni para la inflación.
     */
    public function up(): void
    {
        Schema::table('product_prices', function (Blueprint $table) {
            $table->boolean('is_reference')->default(false)->after('date');
        });
    }

    public function down(): void
    {
        Schema::table('product_prices', function (Blueprint $table) {
            $table->dropColumn('is_reference');
        });
    }
};
