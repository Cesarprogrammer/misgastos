<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mi salud: solo lo que cuesta (gastos, seguro, chequeos). El expediente médico no vive aquí. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('relation', 15)->default('yo'); // yo, pareja, hijo, padre, otro
            $table->string('color', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('health_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 15)->default('gmm'); // gmm, dental, membresia, otro
            $table->string('insurer', 80);
            $table->string('policy_number', 40)->nullable();
            $table->string('paid_by', 10)->default('yo'); // yo, empresa
            $table->decimal('premium', 14, 2)->default(0); // prima anual que pagas tú
            $table->string('pay_frequency', 12)->default('anual'); // anual, semestral, trimestral, mensual
            $table->date('renewal_date')->nullable();
            $table->decimal('deductible', 14, 2)->nullable();
            $table->decimal('coinsurance_pct', 5, 2)->nullable();
            $table->decimal('coinsurance_cap', 14, 2)->nullable();
            $table->decimal('sum_insured', 16, 2)->nullable();
            $table->string('covers', 255)->nullable(); // a quiénes cubre
            $table->string('phone', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('health_checkups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('health_people')->noActionOnDelete();
            $table->string('name', 80);
            $table->string('kind', 15)->default('consulta');
            $table->unsignedSmallInteger('interval_months')->default(12);
            $table->date('base_date')->nullable(); // la última vez, si no está registrada como gasto
            $table->decimal('estimated_cost', 14, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('health_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('health_people')->noActionOnDelete();
            $table->foreignId('checkup_id')->nullable()->constrained('health_checkups')->noActionOnDelete();
            $table->foreignId('policy_id')->nullable()->constrained('health_policies')->noActionOnDelete();
            $table->date('date');
            $table->string('kind', 15); // consulta, dentista, terapia, estudios, hospital, medicinas, lentes, prima, otro
            $table->string('concept', 150);
            $table->string('provider', 100)->nullable(); // doctor, clínica, farmacia
            $table->decimal('amount', 14, 2);
            $table->decimal('reimbursed', 14, 2)->default(0); // lo que te regresó el seguro
            $table->boolean('has_invoice')->default(false);
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->noActionOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_expenses');
        Schema::dropIfExists('health_checkups');
        Schema::dropIfExists('health_policies');
        Schema::dropIfExists('health_people');
    }
};
