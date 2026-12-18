<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * J2 (PLT-01): qué avisos quiere cada persona y por qué canal. Una fila por tipo solo cuando la
 * cambió: sin fila, correo y push están prendidos. Son de la persona, valen en todos sus condominios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 30);
            $table->boolean('mail')->default(true);
            $table->boolean('push')->default(true);
            $table->timestampsTz();

            $table->unique(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
    }
};
