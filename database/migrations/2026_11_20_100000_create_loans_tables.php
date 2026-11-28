<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Préstamos personales (banco, financiera, nómina, familiares...).
 * Igual que en el resto del esquema, solo user_id hace cascada (limitación de SQL Server);
 * loan_payments cuelga de loans en cascada porque es la única ruta hacia ellos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('lender', 100)->nullable();
            $table->string('lender_type', 20)->default('banco'); // banco, financiera, nomina, familiar, otro
            $table->decimal('principal', 14, 2);
            $table->decimal('annual_rate', 6, 2)->default(0);
            $table->boolean('with_iva')->default(true);
            $table->decimal('opening_fee', 14, 2)->default(0);   // comisión por apertura
            $table->unsignedSmallInteger('term');                // número de pagos pactados
            $table->string('frequency', 12)->default('mensual'); // mensual, quincenal, catorcenal, semanal
            $table->decimal('payment', 14, 2);                   // pago periódico vigente
            $table->date('start_date');                          // fecha en que recibiste el dinero
            $table->date('first_payment_date');
            $table->string('color', 20)->default('#0F9D8A');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('cuota'); // cuota, abono (pago extra a capital)
            $table->unsignedSmallInteger('number')->nullable();
            $table->date('due_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('principal', 14, 2);
            $table->decimal('interest', 14, 2);
            $table->decimal('balance', 14, 2);
            $table->date('paid_at')->nullable();
            $table->foreignId('transaction_id')->nullable()->constrained(); // NO ACTION
            $table->timestamps();
            $table->index(['loan_id', 'due_date']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('loan_id')->nullable()->after('credit_card_id')->constrained(); // NO ACTION
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('loan_id');
        });
        Schema::dropIfExists('loan_payments');
        Schema::dropIfExists('loans');
    }
};
