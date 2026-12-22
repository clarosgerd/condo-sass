<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RP1 (RES-08): la administración puede reservar un área que se cobra sin cobrarla (una asamblea, uso del
 * condominio). La reserva queda aprobada con los montos en 0 y `no_charge` dice por qué.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->boolean('no_charge')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn('no_charge');
        });
    }
};
