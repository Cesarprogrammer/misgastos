<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Archivo adjunto (PDF o foto) de los documentos del auto y de la casa. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['vehicle_documents', 'home_documents'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->string('file_path', 255)->nullable();
                $table->string('file_name', 150)->nullable();
                $table->string('file_mime', 100)->nullable();
                $table->unsignedInteger('file_size')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['vehicle_documents', 'home_documents'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn(['file_path', 'file_name', 'file_mime', 'file_size']));
        }
    }
};
