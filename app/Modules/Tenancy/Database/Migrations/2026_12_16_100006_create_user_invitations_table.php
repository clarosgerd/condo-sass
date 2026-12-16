<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 40);
            $table->unsignedBigInteger('unit_id')->nullable();
            // Se guarda el hash del token, nunca el token.
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            // Si trae vivienda, tiene que ser del mismo condominio (sin vivienda no se verifica).
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['condominium_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitations');
    }
};
