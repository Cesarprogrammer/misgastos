<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Marca que se compró a ese precio, para comparar marcas del mismo producto. */
    public function up(): void
    {
        Schema::table('product_prices', function (Blueprint $table) {
            $table->string('brand', 80)->nullable()->after('store_id');
        });
    }

    public function down(): void
    {
        Schema::table('product_prices', fn (Blueprint $table) => $table->dropColumn('brand'));
    }
};
