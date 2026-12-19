<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P1 (ACC-11): personal doméstico y visitas frecuentes de una unidad (13-fase-2a2-backlog.md).
 *
 * - Se reconocen por el CI, en mayúsculas y sin espacios como en las visitas.
 * - days son los días ISO en que vienen (1 lunes … 7 domingo). starts_at y ends_at son horas de pared
 *   del condominio; sin ellas, todo el día. Si ends_at es menor, termina al día siguiente.
 * - host_id es quien la cargó y by_administration dice si lo hizo como administración.
 * - No se borran: se pausan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authorized_visitors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('unit_id');
            $table->foreignId('host_id')->constrained('users')->restrictOnDelete();
            $table->boolean('by_administration')->default(false);
            $table->string('type', 10);
            $table->string('name', 120);
            $table->string('document', 20);
            $table->string('plate', 12)->nullable();
            $table->jsonb('days');
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->index(['condominium_id', 'document']);
            $table->index(['condominium_id', 'host_id']);
        });

        DB::statement("ALTER TABLE authorized_visitors ADD CONSTRAINT authorized_visitors_type_check CHECK (type IN ('domestic', 'frequent'))");
        DB::statement("ALTER TABLE authorized_visitors ADD CONSTRAINT authorized_visitors_text_check CHECK (btrim(name) <> '' AND btrim(document) <> '')");
        DB::statement("ALTER TABLE authorized_visitors ADD CONSTRAINT authorized_visitors_days_check CHECK (jsonb_typeof(days) = 'array' AND jsonb_array_length(days) BETWEEN 1 AND 7)");
        DB::statement('ALTER TABLE authorized_visitors ADD CONSTRAINT authorized_visitors_hours_check CHECK ((starts_at IS NULL) = (ends_at IS NULL) AND (starts_at IS NULL OR starts_at <> ends_at))');
        // Una por CI, unidad y residente; y una por CI y unidad de la administración. Dos residentes de
        // la misma unidad pueden cargar a la misma persona sin enterarse uno del otro.
        DB::statement('CREATE UNIQUE INDEX authorized_visitors_host_unique ON authorized_visitors (condominium_id, unit_id, document, host_id) WHERE NOT by_administration');
        DB::statement('CREATE UNIQUE INDEX authorized_visitors_administration_unique ON authorized_visitors (condominium_id, unit_id, document) WHERE by_administration');
    }

    public function down(): void
    {
        Schema::dropIfExists('authorized_visitors');
    }
};
