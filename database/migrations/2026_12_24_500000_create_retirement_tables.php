<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mi retiro (Ley 97): Afore, semanas cotizadas, proyección de pensión y aportaciones voluntarias. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retirement_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('birth_date');
            $table->unsignedTinyInteger('retire_age')->default(65);
            $table->string('afore', 60)->nullable();
            $table->decimal('monthly_salary', 14, 2); // salario base de cotización mensual (bruto)
            $table->decimal('balance_rcv', 14, 2)->default(0); // retiro, cesantía y vejez
            $table->decimal('balance_voluntary', 14, 2)->default(0);
            $table->decimal('balance_housing', 14, 2)->default(0); // subcuenta de vivienda (Infonavit)
            $table->date('balance_date');
            $table->unsignedSmallInteger('weeks')->nullable(); // semanas cotizadas
            $table->date('weeks_date')->nullable();
            $table->decimal('real_return', 5, 2)->default(4.00); // rendimiento real anual esperado (%)
            $table->decimal('salary_growth', 5, 2)->default(1.00); // aumento real del sueldo al año (%)
            $table->unsignedTinyInteger('years_in_retirement')->default(20);
            $table->unsignedTinyInteger('target_replacement')->default(70); // % del sueldo que quieres como pensión
            $table->decimal('monthly_contribution', 14, 2)->nullable(); // aportación obligatoria mensual, si la conoces
            $table->boolean('include_bienestar')->default(true); // pensión universal de adultos mayores
            $table->decimal('bienestar_bimonthly', 10, 2)->default(6200);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('retirement_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('balance_rcv', 14, 2);
            $table->decimal('balance_voluntary', 14, 2);
            $table->decimal('balance_housing', 14, 2);
            $table->timestamps();
        });

        Schema::create('retirement_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->string('kind', 20)->default('largo_plazo'); // corto_plazo, largo_plazo, complementaria
            $table->boolean('deductible')->default(true);
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->noActionOnDelete();
            $table->string('note', 150)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retirement_contributions');
        Schema::dropIfExists('retirement_snapshots');
        Schema::dropIfExists('retirement_profiles');
    }
};
