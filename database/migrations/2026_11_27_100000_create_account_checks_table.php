<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Historial de cuadres: cada vez que el usuario anota su saldo real en una fecha.
     * Reemplaza las columnas real_balance / real_balance_date de accounts (se migran sus valores).
     */
    public function up(): void
    {
        Schema::create('account_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->noActionOnDelete();
            $table->date('date');
            $table->decimal('real_balance', 14, 2);
            $table->decimal('system_balance', 14, 2); // saldo del sistema al momento de anotar (para ver cómo ha cambiado)
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['account_id', 'date']);
        });

        foreach (DB::table('accounts')->whereNotNull('real_balance')->whereNotNull('real_balance_date')->get() as $a) {
            $system = \App\Models\Account::find($a->id)->currentBalance(substr($a->real_balance_date, 0, 10));
            DB::table('account_checks')->insert([
                'user_id' => $a->user_id, 'account_id' => $a->id, 'date' => substr($a->real_balance_date, 0, 10),
                'real_balance' => $a->real_balance, 'system_balance' => $system,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['real_balance', 'real_balance_date']);
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->decimal('real_balance', 14, 2)->nullable()->after('initial_balance');
            $table->date('real_balance_date')->nullable()->after('real_balance');
        });
        Schema::dropIfExists('account_checks');
    }
};
