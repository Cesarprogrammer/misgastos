<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuántas mensualidades ya estaban pagadas al registrar la compra. Esas se pagaron
     * antes de usar el sistema y no deben contar como gasto en los reportes.
     */
    public function up(): void
    {
        Schema::table('installment_plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('prepaid_installments')->default(0)->after('prepaid');
        });
    }

    public function down(): void
    {
        Schema::table('installment_plans', function (Blueprint $table) {
            $table->dropColumn('prepaid_installments');
        });
    }
};
