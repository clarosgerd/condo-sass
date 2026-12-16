<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('block', 30)->nullable();
            $table->string('floor', 10)->nullable();
            $table->string('type', 20)->default('dwelling');
            $table->decimal('aliquot', 8, 5)->nullable();
            $table->decimal('area_m2', 8, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'code']);
            // Destino de las claves foráneas compuestas (condominium_id, unit_id): una fila que apunta
            // a una vivienda tiene que ser del mismo condominio, también a nivel de base.
            $table->unique(['condominium_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
