<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gastos e ingresos grandes que llegan una vez al año (Navidad, regreso a clases, aguinaldo, PTU...).
        Schema::create('annual_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 10)->default('gasto'); // gasto, ingreso
            $table->date('next_date');
            $table->decimal('amount', 14, 2);
            $table->string('repeats', 10)->default('anual'); // anual, una_vez
            $table->foreignId('category_id')->nullable()->constrained('categories')->noActionOnDelete();
            $table->string('icon', 50)->nullable();
            $table->string('color', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Lo que vas apartando para cada vez que llega el evento (for_date = la fecha de esa vez).
        Schema::create('annual_event_savings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annual_event_id')->constrained('annual_events')->cascadeOnDelete();
            $table->date('for_date');
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->string('note', 150)->nullable();
            $table->timestamps();
            $table->index(['annual_event_id', 'for_date']);
        });

        // Historial: cuánto costó (o llegó) realmente cada año.
        Schema::create('annual_event_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annual_event_id')->constrained('annual_events')->cascadeOnDelete();
            $table->date('for_date');
            $table->date('date');
            $table->decimal('planned', 14, 2);
            $table->decimal('amount', 14, 2);
            $table->decimal('saved', 14, 2)->default(0);
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->noActionOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_event_logs');
        Schema::dropIfExists('annual_event_savings');
        Schema::dropIfExists('annual_events');
    }
};
