<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mi casa, parte 2: patrimonio (valor de la casa y crédito hipotecario) y proyectos/remodelaciones.
 * Solo user_id borra en cascada; lo demás es NO ACTION (SQL Server) y lo limpian los controladores.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Valor de la casa en el tiempo: lo que pagaste, avalúos y estimaciones.
        Schema::create('home_valuations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_id')->constrained();
            $table->date('date');
            $table->decimal('value', 14, 2);
            $table->string('kind', 12)->default('estimado'); // compra, avaluo, estimado
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        // Crédito hipotecario (Infonavit, Fovissste, banco...).
        Schema::create('home_mortgages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_id')->constrained();
            $table->string('lender', 12)->default('infonavit'); // infonavit, fovissste, cofinavit, banco, otro
            $table->string('credit_number', 30)->nullable();
            $table->string('currency', 8)->default('pesos');    // pesos, vsm
            $table->decimal('original_amount', 14, 2)->nullable();
            $table->decimal('annual_rate', 6, 3)->default(0);
            $table->unsignedSmallInteger('term_months')->nullable();
            $table->date('start_date')->nullable();
            $table->decimal('payment', 12, 2)->default(0);               // lo que te descuentan / pagas al mes
            $table->decimal('insurance', 12, 2)->default(0);             // parte del pago que es seguro y cuota de administración
            $table->decimal('employer_contribution', 12, 2)->default(0); // aportación patronal mensual que se abona al crédito
            $table->string('payment_method', 10)->default('nomina');      // nomina, directo
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Saldos del estado de cuenta (el saldo real que reporta el acreedor).
        Schema::create('home_mortgage_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_mortgage_id')->constrained();
            $table->date('date');
            $table->decimal('balance', 14, 2);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('home_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_id')->constrained();
            $table->string('name', 120);
            $table->string('category', 20)->default('remodelacion'); // remodelacion, ampliacion, mejora, reparacion, decoracion, jardin, otro
            $table->string('status', 12)->default('idea');           // idea, cotizando, en_curso, terminado, cancelado
            $table->decimal('budget', 14, 2)->nullable();
            $table->date('start_date')->nullable();
            $table->date('target_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('provider_id')->nullable()->constrained('home_providers');
            $table->boolean('adds_value')->default(false); // mejora que sube el valor de la casa
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('home_project_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('home_providers');
            $table->string('provider_name', 100)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('includes', 500)->nullable(); // qué incluye: material, mano de obra, tiempo...
            $table->date('date')->nullable();
            $table->boolean('chosen')->default(false);
            $table->timestamps();
        });

        Schema::create('home_project_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_project_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('concept', 150);
            $table->decimal('amount', 14, 2);
            $table->foreignId('provider_id')->nullable()->constrained('home_providers');
            $table->foreignId('transaction_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('home_project_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->boolean('done')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['home_project_tasks', 'home_project_expenses', 'home_project_quotes', 'home_projects', 'home_mortgage_statements', 'home_mortgages', 'home_valuations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
