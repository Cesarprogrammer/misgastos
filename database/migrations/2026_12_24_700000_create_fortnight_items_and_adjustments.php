<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plan de la quincena editable:
 *  - fortnight_items: gastos o ingresos puntuales que agregas a una quincena (un regalo, una reparación, un bono).
 *  - fortnight_adjustments: cambios a un renglón calculado solo para una fecha (otro monto, pasarlo a la siguiente
 *    quincena o no contemplarlo), y el súper / gasto del día a día de una quincena o de todas (date nula).
 * Cuenta, tarjeta y categoría van sin llave foránea: si se borran, el renglón se conserva sin ellas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fortnight_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // gasto | ingreso
            $table->string('name', 100);
            $table->decimal('amount', 12, 2);
            $table->date('date');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('credit_card_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable()->index();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });

        Schema::create('fortnight_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('item_key', 120);
            $table->date('date')->nullable(); // fecha del renglón; nula = para todas las quincenas (súper / día a día)
            $table->string('action', 10); // amount | skip | move
            $table->decimal('amount', 12, 2)->nullable();
            $table->date('move_to')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'item_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fortnight_adjustments');
        Schema::dropIfExists('fortnight_items');
    }
};
