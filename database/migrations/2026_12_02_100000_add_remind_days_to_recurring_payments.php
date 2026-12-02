<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Días de anticipación con los que se avisa de cada pago fijo. */
    public function up(): void
    {
        Schema::table('recurring_payments', function (Blueprint $table) {
            $table->unsignedSmallInteger('remind_days')->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('recurring_payments', function (Blueprint $table) {
            $table->dropColumn('remind_days');
        });
    }
};
