<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RP3 (RES-08): al cancelar una reserva paga, cuánto quedó a favor de la vivienda para devolver y cuánto
 * de la reserva se quedó el condominio (cancelación tarde). En centavos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->unsignedInteger('refunded_amount')->default(0);
            $table->unsignedInteger('kept_amount')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn(['refunded_amount', 'kept_amount']);
        });
    }
};
