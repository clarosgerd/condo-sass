<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Z1 (ACC-14): la hora del teléfono para una salida registrada sin conexión, como device_entered_at
 * para el ingreso. exited_at sigue siendo la que vale para la bitácora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->timestampTz('device_exited_at')->nullable()->after('device_entered_at');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->dropColumn('device_exited_at');
        });
    }
};
