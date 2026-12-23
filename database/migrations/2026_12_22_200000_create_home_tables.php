<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo "Mi casa": equipos, plan de mantenimiento, servicios (visitas de técnicos), recibos/cargas de luz, agua y gas,
 * pagos y documentos de la casa (predial, seguro...) y directorio de proveedores.
 * Como en el resto del esquema, solo user_id hace cascada (SQL Server no permite varias rutas de cascada);
 * home_service_items cuelga en cascada de home_services (única ruta hacia ella).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('address', 255)->nullable();
            $table->string('ownership', 12)->default('propia');      // propia, rentada, prestada
            $table->string('gas_type', 12)->default('estacionario'); // estacionario, cilindro, natural, ninguno
            $table->decimal('gas_tank_liters', 8, 1)->nullable();     // capacidad del tanque (si no se sabe, se estima)
            $table->string('cfe_tariff', 3)->default('1');            // 1, 1A, 1B, 1C, 1D, 1E, 1F (define el límite DAC)
            $table->string('cfe_service_number', 30)->nullable();
            $table->string('water_account', 40)->nullable();
            $table->string('color', 20)->default('#0F9D8A');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('home_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('trade', 20)->default('otro'); // plomero, electricista, minisplit, gas, ...
            $table->string('phone', 30)->nullable();
            $table->unsignedTinyInteger('rating')->nullable(); // 1 a 5
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('home_equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_id')->constrained(); // NO ACTION
            $table->string('name', 100);
            $table->string('type', 20)->default('otro'); // minisplit, boiler, refrigerador, lavadora, tanque_gas, ...
            $table->string('brand', 50)->nullable();
            $table->string('model', 50)->nullable();
            $table->string('serial', 60)->nullable();
            $table->string('location', 60)->nullable(); // ej. Recámara principal
            $table->string('capacity', 40)->nullable(); // ej. 12,000 BTU · 1 ton
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_price', 12, 2)->nullable();
            $table->date('warranty_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('home_id');
        });

        Schema::create('home_maintenance_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_id')->constrained(); // NO ACTION
            $table->foreignId('equipment_id')->nullable()->constrained('home_equipment'); // NO ACTION; null = de la casa en general
            $table->string('name', 100);
            $table->string('area', 20)->default('otro'); // clima, agua, gas, electrico, seguridad, plagas, estructura, limpieza, jardin, otro
            $table->unsignedSmallInteger('interval_months');
            $table->date('base_date')->nullable(); // última vez antes de usar el sistema
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('home_id');
            $table->index('equipment_id');
        });

        Schema::create('home_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_id')->constrained(); // NO ACTION
            $table->foreignId('provider_id')->nullable()->constrained('home_providers'); // NO ACTION
            $table->date('date');
            $table->string('description', 255)->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->date('warranty_until')->nullable();
            $table->foreignId('transaction_id')->nullable()->constrained(); // NO ACTION
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['home_id', 'date']);
        });

        Schema::create('home_service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('maintenance_item_id')->nullable()->constrained('home_maintenance_items'); // NO ACTION
            $table->string('description', 150);
            $table->decimal('cost', 14, 2)->default(0);
            $table->timestamps();
            $table->index('maintenance_item_id');
        });

        Schema::create('home_utility_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_id')->constrained(); // NO ACTION
            $table->string('utility', 8); // luz, agua, gas
            $table->date('date');                       // fecha del pago o de la carga de gas
            $table->date('period_start')->nullable();   // periodo del recibo (luz/agua/gas natural)
            $table->date('period_end')->nullable();
            $table->decimal('consumption', 12, 2)->nullable(); // kWh, m³ o litros cargados
            $table->decimal('amount', 12, 2);
            $table->decimal('price_per_unit', 10, 4)->nullable();
            $table->unsignedTinyInteger('level_before')->nullable(); // % del tanque antes de cargar
            $table->unsignedTinyInteger('level_after')->nullable();  // % después de cargar
            $table->foreignId('transaction_id')->nullable()->constrained(); // NO ACTION
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['home_id', 'utility', 'date']);
        });

        Schema::create('home_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_id')->constrained(); // NO ACTION
            $table->string('type', 20); // predial, agua_anual, seguro, mantenimiento, escrituras, garantia, otro
            $table->string('name', 100);
            $table->string('provider', 100)->nullable();
            $table->string('number', 60)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable(); // vencimiento o fecha límite de pago
            $table->decimal('cost', 12, 2)->nullable();
            $table->unsignedSmallInteger('remind_days')->default(30);
            $table->foreignId('transaction_id')->nullable()->constrained(); // NO ACTION
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('home_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_documents');
        Schema::dropIfExists('home_utility_bills');
        Schema::dropIfExists('home_service_items');
        Schema::dropIfExists('home_services');
        Schema::dropIfExists('home_maintenance_items');
        Schema::dropIfExists('home_equipment');
        Schema::dropIfExists('home_providers');
        Schema::dropIfExists('homes');
    }
};
