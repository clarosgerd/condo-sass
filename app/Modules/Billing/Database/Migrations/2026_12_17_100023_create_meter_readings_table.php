<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F4 (BIL-05): lecturas de medidor de una cuenta por consumo (agua), por vivienda y mes. Las carga
 * la importación de consumos; la lectura actual de un mes es la anterior del siguiente en la
 * plantilla. Una lectura con consumo genera su cargo (charge_id); con consumo 0, no.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meter_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('unit_id');
            $table->date('period');
            $table->decimal('previous', 14, 3);
            $table->decimal('current', 14, 3);
            $table->unsignedBigInteger('charge_id')->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['condominium_id', 'charge_id'])->references(['condominium_id', 'id'])->on('charges')->restrictOnDelete();
            $table->unique(['account_id', 'unit_id', 'period']);
        });

        DB::statement('ALTER TABLE meter_readings ADD CONSTRAINT meter_readings_period_check CHECK (EXTRACT(DAY FROM period) = 1)');
        DB::statement('ALTER TABLE meter_readings ADD CONSTRAINT meter_readings_values_check CHECK (previous >= 0 AND current >= previous)');
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_readings');
    }
};
