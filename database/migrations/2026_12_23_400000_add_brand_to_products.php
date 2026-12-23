<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Marca u opción elegida: la preferida del producto y la de cada renglón de la lista. */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('brand', 80)->nullable()->after('presentation');
        });
        Schema::table('shopping_list_items', function (Blueprint $table) {
            $table->string('brand', 80)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('brand'));
        Schema::table('shopping_list_items', fn (Blueprint $table) => $table->dropColumn('brand'));
    }
};
