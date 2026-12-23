<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ingresos fijos (sueldo, renta que cobras...): marcan las quincenas del plan.
        Schema::create('income_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('amount', 14, 2);
            $table->string('frequency', 15)->default('quincenal'); // semanal, quincenal, mensual
            $table->date('next_date');
            $table->foreignId('account_id')->nullable()->constrained('accounts')->noActionOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->noActionOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Gastos deducibles para la declaración anual.
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('deductible_type', 30)->nullable();
            $table->boolean('has_invoice')->default(false);
        });

        // Deducciones que no son un movimiento (constancia de intereses de Infonavit, aportaciones por nómina...).
        Schema::create('tax_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('type', 30);
            $table->decimal('amount', 14, 2);
            $table->date('date')->nullable();
            $table->string('description', 150);
            $table->boolean('has_invoice')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'year']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->decimal('annual_gross_income', 14, 2)->nullable(); // ingreso bruto anual, para topes y devolución estimada
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('annual_gross_income'));
        Schema::dropIfExists('tax_deductions');
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['deductible_type', 'has_invoice']);
        });
        Schema::dropIfExists('income_sources');
    }
};
