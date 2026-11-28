<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nota SQL Server: no admite múltiples rutas de ON DELETE CASCADE / SET NULL.
 * Por eso solo user_id hace cascada; las demás llaves foráneas son NO ACTION
 * y la limpieza se resuelve en los controladores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 20)->default('debito'); // efectivo, debito, ahorro, inversion
            $table->decimal('initial_balance', 14, 2)->default(0);
            $table->string('color', 20)->default('#1E88E5');
            $table->string('icon', 50)->default('mdi-bank');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 10); // ingreso, gasto
            $table->string('classification', 20)->nullable(); // necesidad, deseo, ahorro (regla 50/30/20)
            $table->string('color', 20)->default('#757575');
            $table->string('icon', 50)->default('mdi-tag');
            $table->timestamps();
        });

        Schema::create('credit_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('bank', 100)->nullable();
            $table->string('last_four', 4)->nullable();
            $table->decimal('credit_limit', 14, 2)->default(0);
            $table->unsignedTinyInteger('cut_day');      // día de corte
            $table->unsignedTinyInteger('payment_day');  // día límite de pago
            $table->decimal('annual_rate', 6, 2)->default(0); // tasa anual %
            $table->decimal('initial_balance', 14, 2)->default(0); // deuda al registrarla
            $table->string('color', 20)->default('#3949AB');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // ingreso, gasto, transferencia, pago_tarjeta
            $table->decimal('amount', 14, 2);
            $table->date('date');
            $table->string('description', 255)->nullable();
            $table->foreignId('category_id')->nullable()->constrained('categories')->noActionOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->noActionOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('accounts')->noActionOnDelete();
            $table->foreignId('credit_card_id')->nullable()->constrained('credit_cards')->noActionOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date']);
            $table->index(['user_id', 'type']);
        });

        Schema::create('installment_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_card_id')->constrained('credit_cards')->noActionOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->noActionOnDelete();
            $table->string('description', 255);
            $table->decimal('total_amount', 14, 2);       // precio de contado
            $table->unsignedSmallInteger('months');
            $table->decimal('annual_rate', 6, 2)->default(0); // 0 = meses sin intereses
            $table->decimal('monthly_payment', 14, 2);
            $table->decimal('total_with_interest', 14, 2);
            $table->decimal('prepaid', 14, 2)->default(0); // mensualidades pagadas antes de registrar la compra
            $table->date('purchase_date');
            $table->date('first_payment_date');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installment_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('due_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('principal', 14, 2);
            $table->decimal('interest', 14, 2);
            $table->decimal('balance', 14, 2); // saldo restante después del pago
            $table->date('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->noActionOnDelete();
            $table->decimal('amount', 14, 2); // límite mensual
            $table->timestamps();
            $table->unique(['user_id', 'category_id']);
        });

        Schema::create('savings_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('target_amount', 14, 2);
            $table->date('target_date')->nullable();
            $table->string('color', 20)->default('#43A047');
            $table->string('icon', 50)->default('mdi-piggy-bank');
            $table->boolean('is_emergency_fund')->default(false);
            $table->timestamps();
        });

        Schema::create('goal_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_goal_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2); // negativo = retiro
            $table->date('date');
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('recurring_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('amount', 14, 2);
            $table->foreignId('category_id')->nullable()->constrained('categories')->noActionOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->noActionOnDelete();
            $table->foreignId('credit_card_id')->nullable()->constrained('credit_cards')->noActionOnDelete();
            $table->string('frequency', 20)->default('mensual'); // semanal, quincenal, mensual, bimestral, anual
            $table->date('next_date');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_payments');
        Schema::dropIfExists('goal_contributions');
        Schema::dropIfExists('savings_goals');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('installments');
        Schema::dropIfExists('installment_plans');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('credit_cards');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('accounts');
    }
};
