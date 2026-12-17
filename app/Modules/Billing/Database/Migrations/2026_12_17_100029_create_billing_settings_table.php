<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * H1 (BIL-11): ajustes de cobranza del condominio. Por ahora, la tolerancia de mora: cuántos meses
 * vencidos se aceptan antes de marcar la vivienda EN MORA. Sin fila, rige la de BillingSettings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->unique()->constrained('condominiums')->cascadeOnDelete();
            $table->unsignedSmallInteger('delinquency_tolerance_months')->default(1);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE billing_settings ADD CONSTRAINT billing_settings_tolerance_check CHECK (delinquency_tolerance_months BETWEEN 0 AND 12)');
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_settings');
    }
};
