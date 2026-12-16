<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Auditoría (C9) con spatie/laravel-activitylog. Cambios sobre la publicada: condominium_id (cada
 * actividad pertenece a un condominio, nulo para la plataforma), fechas con zona y jsonb.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->nullable()->constrained('condominiums')->cascadeOnDelete();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer', 'causer');
            $table->jsonb('attribute_changes')->nullable();
            $table->jsonb('properties')->nullable();
            $table->timestampsTz();

            $table->index(['condominium_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
