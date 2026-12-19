<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D5: tokens de notificaciones push (FCM) de cada dispositivo. No es de un condominio: es del
 * usuario. Cada uno cuelga del token de Sanctum de la sesión, así que cerrar sesión (o volver a
 * entrar en el mismo dispositivo) lo borra por cascada y no quedan avisos para un celular sin
 * sesión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personal_access_token_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 10);
            // El token lo emite FCM; es único: un mismo celular no puede quedar en dos cuentas.
            $table->string('token', 512)->unique();
            $table->timestampTz('last_seen_at');
            $table->timestampsTz();

            $table->index('user_id');
            $table->index('personal_access_token_id');
        });

        DB::statement("ALTER TABLE device_tokens ADD CONSTRAINT device_tokens_platform_check CHECK (platform IN ('android', 'ios', 'web'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
