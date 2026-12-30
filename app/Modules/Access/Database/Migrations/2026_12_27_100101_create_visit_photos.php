<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FV1 (ACC-16): fotos opcionales de una visita (visitante, documento o placa), hasta dos. Se borran
 * solas a los días que diga access_settings.visit_photo_days (30 si nunca se cambió). La ubicación
 * del registro es su punto de acceso, que la visita ya tiene: no se guarda GPS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->unique()->constrained('condominiums')->restrictOnDelete();
            $table->unsignedSmallInteger('visit_photo_days')->default(30);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE access_settings ADD CONSTRAINT access_settings_photo_days_check CHECK (visit_photo_days BETWEEN 1 AND 365)');

        Schema::create('visit_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('visit_id');
            $table->string('kind', 20);
            $table->string('path');
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'visit_id'])->references(['condominium_id', 'id'])->on('visits')->restrictOnDelete();
            $table->index(['condominium_id', 'visit_id']);
            $table->index(['condominium_id', 'created_at']);
        });

        DB::statement("ALTER TABLE visit_photos ADD CONSTRAINT visit_photos_kind_check CHECK (kind IN ('person', 'document', 'plate'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_photos');
        Schema::dropIfExists('access_settings');
    }
};
