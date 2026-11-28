<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Último saldo real anotado por el usuario (dinero contado / estado del banco) para cuadrar contra el sistema. */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->decimal('real_balance', 14, 2)->nullable()->after('initial_balance');
            $table->date('real_balance_date')->nullable()->after('real_balance');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['real_balance', 'real_balance_date']);
        });
    }
};
