<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RS1 (RES-01, RES-06): las áreas comunes que se reservan, con sus reglas en la misma fila
 * (18-reservas-backlog.md).
 *
 * - No se borran: se desactivan. El nombre es único sin distinguir mayúsculas.
 * - days: días ISO en que se puede reservar (1 = lunes). opens_at/closes_at: el horario en la hora del
 *   condominio; los dos null es todo el día. No cruza la medianoche.
 * - Duración en minutos, anticipación mínima en horas y máxima en días. monthly_limit es por vivienda;
 *   null es sin límite.
 * - La foto va al disco privado y se sirve con permiso del condominio.
 *
 * Suma los permisos reservations.* con SyncRolesAndPermissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('amenities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('name', 60);
            $table->text('description')->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->jsonb('days');
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->unsignedSmallInteger('min_minutes')->default(60);
            $table->unsignedSmallInteger('max_minutes')->default(240);
            $table->unsignedSmallInteger('min_notice_hours')->default(0);
            $table->unsignedSmallInteger('max_advance_days')->default(60);
            $table->unsignedSmallInteger('monthly_limit')->nullable();
            $table->boolean('requires_approval')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX amenities_condominium_name_unique ON amenities (condominium_id, lower(name))');
        DB::statement("ALTER TABLE amenities ADD CONSTRAINT amenities_name_check CHECK (btrim(name) <> '')");
        DB::statement('ALTER TABLE amenities ADD CONSTRAINT amenities_hours_check CHECK (
            (opens_at IS NULL AND closes_at IS NULL) OR (opens_at IS NOT NULL AND closes_at IS NOT NULL AND opens_at < closes_at)
        )');
        DB::statement('ALTER TABLE amenities ADD CONSTRAINT amenities_duration_check CHECK (min_minutes >= 15 AND min_minutes <= max_minutes AND max_minutes <= 1440)');
        DB::statement('ALTER TABLE amenities ADD CONSTRAINT amenities_advance_check CHECK (max_advance_days >= 1 AND max_advance_days <= 365 AND min_notice_hours <= 720)');
        DB::statement('ALTER TABLE amenities ADD CONSTRAINT amenities_limit_check CHECK (monthly_limit IS NULL OR monthly_limit >= 1)');
        DB::statement("ALTER TABLE amenities ADD CONSTRAINT amenities_days_check CHECK (jsonb_typeof(days) = 'array' AND jsonb_array_length(days) >= 1)");

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('amenities');
    }
};
