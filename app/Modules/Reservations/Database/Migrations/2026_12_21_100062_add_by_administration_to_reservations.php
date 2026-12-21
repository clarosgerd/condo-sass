<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RS4 (RES-04, RES-05): si la reserva la hizo la administración o la pidió un residente. Decide a quién
 * se le avisa cuando se cancela. Hasta RS3 solo reservaba la administración: las que ya hay son suyas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->boolean('by_administration')->default(false);
        });

        DB::table('reservations')->update(['by_administration' => true]);
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn('by_administration');
        });
    }
};
