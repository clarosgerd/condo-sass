<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E3 (BIL-02): tarifas por cuenta, con vigencia mensual, y ajustes por vivienda.
 *
 * - account_rates: una versión por cuenta y mes desde el que vale. amount es el monto por vivienda
 *   (fijo) o el total a repartir (alícuota); amounts_by_type, el monto por tipo de unidad.
 * - unit_rate_overrides: monto ajustado a mano para una vivienda, dentro de una versión.
 *
 * Montos en centavos. Una cuenta con tarifas no se borra (restrict): se desactiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->cascadeOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->date('effective_from');
            $table->string('method', 10);
            $table->bigInteger('amount')->nullable();
            $table->jsonb('amounts_by_type')->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->unique(['account_id', 'effective_from']);
            $table->unique(['condominium_id', 'id']);
        });

        DB::statement("ALTER TABLE account_rates ADD CONSTRAINT account_rates_method_check CHECK (method IN ('fixed', 'aliquot', 'by_type'))");
        DB::statement('ALTER TABLE account_rates ADD CONSTRAINT account_rates_amount_check CHECK (amount IS NULL OR amount >= 0)');
        // La vigencia empieza siempre el primer día de un mes.
        DB::statement('ALTER TABLE account_rates ADD CONSTRAINT account_rates_month_check CHECK (EXTRACT(DAY FROM effective_from) = 1)');

        Schema::create('unit_rate_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->cascadeOnDelete();
            $table->unsignedBigInteger('account_rate_id');
            $table->unsignedBigInteger('unit_id');
            $table->bigInteger('amount');
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'account_rate_id'])->references(['condominium_id', 'id'])->on('account_rates')->cascadeOnDelete();
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->cascadeOnDelete();
            $table->unique(['account_rate_id', 'unit_id']);
        });

        DB::statement('ALTER TABLE unit_rate_overrides ADD CONSTRAINT unit_rate_overrides_amount_check CHECK (amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_rate_overrides');
        Schema::dropIfExists('account_rates');
    }
};
