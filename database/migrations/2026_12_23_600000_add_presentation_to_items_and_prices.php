<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Presentación elegida en cada renglón y en cada precio (Cloralex 1 L vs 3.75 L), para comparar por litro/kilo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shopping_list_items', fn (Blueprint $table) => $table->string('presentation', 40)->nullable());
        Schema::table('product_prices', fn (Blueprint $table) => $table->string('presentation', 40)->nullable());

        // Lo que ya existe toma la presentación de su producto.
        DB::statement('UPDATE shopping_list_items SET presentation = (SELECT p.presentation FROM products p WHERE p.id = shopping_list_items.product_id) WHERE product_id IS NOT NULL');
        DB::statement('UPDATE product_prices SET presentation = (SELECT p.presentation FROM products p WHERE p.id = product_prices.product_id)');
    }

    public function down(): void
    {
        Schema::table('shopping_list_items', fn (Blueprint $table) => $table->dropColumn('presentation'));
        Schema::table('product_prices', fn (Blueprint $table) => $table->dropColumn('presentation'));
    }
};
