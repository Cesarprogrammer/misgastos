<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo "Súper": catálogo de productos (canasta básica, limpieza...), tiendas, historial de precios por tienda,
 * listas de compra con estimado vs real y un ticket por tienda (cada ticket puede quedar como gasto en Movimientos).
 * Como en el resto del esquema, solo user_id hace cascada; los renglones y tickets cuelgan en cascada de su lista.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('color', 20)->default('#1E4FD8');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('presentation', 40)->nullable(); // "1 L", "3 kg", "paquete de 4"
            $table->string('area', 20)->default('despensa'); // despensa, frutas, carnes, lacteos, panaderia, bebidas, limpieza, higiene, bebe, mascotas, otros
            $table->string('unit', 10)->default('pza');      // pza, kg, L
            $table->decimal('default_qty', 8, 2)->default(1); // cuánto compras por quincena
            $table->boolean('is_basic')->default(false);      // "mis básicos": entra solo a cada lista nueva
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('shopping_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->date('date');
            $table->string('status', 10)->default('abierta'); // abierta, cerrada
            $table->decimal('estimated_total', 12, 2)->default(0); // se fija al cerrar
            $table->decimal('real_total', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('shopping_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shopping_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->noActionOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->noActionOnDelete();
            $table->string('name', 100);          // copia del nombre (o texto libre si no está en el catálogo)
            $table->decimal('qty', 8, 2)->default(1);
            $table->decimal('estimated_price', 10, 2)->nullable(); // precio unitario estimado
            $table->decimal('real_price', 10, 2)->nullable();      // precio unitario que pagaste
            $table->boolean('checked')->default(false);
            $table->timestamps();
        });

        Schema::create('shopping_list_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shopping_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->noActionOnDelete();
            $table->decimal('total', 12, 2);
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->noActionOnDelete();
            $table->timestamps();
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->noActionOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->noActionOnDelete();
            $table->foreignId('shopping_list_id')->nullable()->constrained('shopping_lists')->noActionOnDelete();
            $table->decimal('price', 10, 2);
            $table->date('date');
            $table->timestamps();
            $table->index(['product_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('shopping_list_tickets');
        Schema::dropIfExists('shopping_list_items');
        Schema::dropIfExists('shopping_lists');
        Schema::dropIfExists('products');
        Schema::dropIfExists('stores');
    }
};
