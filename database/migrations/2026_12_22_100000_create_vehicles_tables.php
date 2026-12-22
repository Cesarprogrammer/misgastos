<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo "Mi auto": vehículos, plan de mantenimiento, servicios, gasolina, llantas y documentos.
 * Como en el resto del esquema, solo user_id hace cascada (SQL Server no permite varias rutas de cascada):
 * las llaves hacia vehicles y transactions son NO ACTION y los controladores hacen la limpieza.
 * vehicle_service_items cuelga en cascada de vehicle_services (única ruta hacia ella).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('brand', 50)->nullable();
            $table->string('model', 50)->nullable();
            $table->string('version', 50)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('plate', 20)->nullable();
            $table->string('vin', 30)->nullable();
            $table->string('fuel_type', 12)->default('magna'); // magna, premium, diesel, hibrido, electrico, gas
            $table->decimal('tank_liters', 6, 2)->nullable();
            $table->unsignedInteger('initial_odometer')->default(0); // km cuando lo registraste
            $table->unsignedInteger('odometer')->default(0);         // último km conocido
            $table->date('odometer_date')->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_price', 14, 2)->nullable();
            $table->string('tire_size', 30)->nullable();     // ej. 205/55 R16
            $table->string('tire_pressure', 30)->nullable(); // ej. 32 psi
            $table->string('oil_type', 50)->nullable();      // ej. 5W-30 sintético, 4.2 L
            $table->string('color', 20)->default('#1E4FD8');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicle_maintenance_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained(); // NO ACTION
            $table->string('name', 100);
            $table->string('system', 20)->default('otro'); // motor, frenos, llantas, suspension, clima, electrico, transmision, enfriamiento, carroceria, otro
            $table->unsignedInteger('interval_km')->nullable();
            $table->unsignedSmallInteger('interval_months')->nullable();
            $table->unsignedInteger('base_km')->nullable(); // última vez que se hizo antes de usar el sistema
            $table->date('base_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('vehicle_id');
        });

        Schema::create('vehicle_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained(); // NO ACTION
            $table->date('date');
            $table->unsignedInteger('odometer')->nullable();
            $table->string('kind', 15)->default('mantenimiento'); // mantenimiento, reparacion, revision, otro
            $table->string('workshop', 100)->nullable();
            $table->string('description', 255)->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->date('warranty_until')->nullable();
            $table->foreignId('transaction_id')->nullable()->constrained(); // NO ACTION
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['vehicle_id', 'date']);
        });

        Schema::create('vehicle_service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('maintenance_item_id')->nullable()->constrained('vehicle_maintenance_items'); // NO ACTION
            $table->string('description', 150);
            $table->decimal('cost', 14, 2)->default(0);
            $table->timestamps();
            $table->index('maintenance_item_id');
        });

        Schema::create('vehicle_fuel_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained(); // NO ACTION
            $table->date('date');
            $table->unsignedInteger('odometer');
            $table->decimal('liters', 8, 2);
            $table->decimal('price_per_liter', 8, 3);
            $table->decimal('total', 12, 2);
            $table->boolean('full_tank')->default(true);
            $table->string('fuel_type', 12)->nullable();
            $table->string('station', 100)->nullable();
            $table->foreignId('transaction_id')->nullable()->constrained(); // NO ACTION
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['vehicle_id', 'odometer']);
        });

        Schema::create('vehicle_tires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained(); // NO ACTION
            $table->string('position', 12); // del_izq, del_der, tras_izq, tras_der, refaccion
            $table->string('brand', 50);
            $table->string('model', 50)->nullable();
            $table->string('size', 30)->nullable();
            $table->string('dot', 10)->nullable(); // semana/año de fabricación, ej. 2324
            $table->date('installed_date');
            $table->unsignedInteger('installed_km')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->unsignedInteger('expected_km')->nullable(); // vida útil que promete el fabricante
            $table->decimal('tread_mm', 4, 1)->nullable();     // profundidad de la última medición
            $table->date('tread_date')->nullable();
            $table->date('removed_date')->nullable();
            $table->unsignedInteger('removed_km')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('vehicle_id');
        });

        Schema::create('vehicle_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained(); // NO ACTION
            $table->string('type', 20); // seguro, tenencia, verificacion, tarjeta_circulacion, licencia, placas, garantia, otro
            $table->string('name', 100);
            $table->string('provider', 100)->nullable();
            $table->string('number', 60)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->unsignedSmallInteger('remind_days')->default(30);
            $table->foreignId('transaction_id')->nullable()->constrained(); // NO ACTION
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('vehicle_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_documents');
        Schema::dropIfExists('vehicle_tires');
        Schema::dropIfExists('vehicle_fuel_logs');
        Schema::dropIfExists('vehicle_service_items');
        Schema::dropIfExists('vehicle_services');
        Schema::dropIfExists('vehicle_maintenance_items');
        Schema::dropIfExists('vehicles');
    }
};
