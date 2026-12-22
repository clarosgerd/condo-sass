<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RES-09: cuándo se mandó el recordatorio del uso (el día antes) y el del saldo y la garantía por vencer.
 * Cada uno sale una sola vez por reserva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('payment_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn(['reminded_at', 'payment_reminded_at']);
        });
    }
};
