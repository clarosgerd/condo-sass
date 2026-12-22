<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RP2 (RES-08): los cargos que una reserva paga le genera a la vivienda. `booking_charge_id` es el que la
 * confirma al pagarse: la reserva del precio, o la garantía si el uso es gratis (entonces es el mismo
 * cargo que `deposit_charge_id`). Los cargos no se borran: se anulan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->foreignId('booking_charge_id')->nullable()->constrained('charges')->restrictOnDelete();
            $table->foreignId('balance_charge_id')->nullable()->constrained('charges')->restrictOnDelete();
            $table->foreignId('deposit_charge_id')->nullable()->constrained('charges')->restrictOnDelete();
            $table->unique('booking_charge_id');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropUnique(['booking_charge_id']);
            $table->dropConstrainedForeignId('booking_charge_id');
            $table->dropConstrainedForeignId('balance_charge_id');
            $table->dropConstrainedForeignId('deposit_charge_id');
        });
    }
};
