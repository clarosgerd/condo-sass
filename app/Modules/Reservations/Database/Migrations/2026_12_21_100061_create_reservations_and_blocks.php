<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RS2 (RES-03, RES-07): reservas de un área para una vivienda, y bloqueos del área.
 *
 * - Dos reservas pendientes o aprobadas de la misma área no se pisan: lo asegura una restricción de
 *   exclusión sobre el rango [inicio, fin) con btree_gist. Una rechazada o cancelada libera el horario.
 * - La reserva y el área son del mismo condominio (FK compuesta), igual que la vivienda.
 * - Un bloqueo no impide guardar reservas en la base: la aplicación no deja reservar encima, y al crear
 *   un bloqueo sobre reservas ya hechas avisa cuáles toca (no las anula sola).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('amenity_id');
            $table->unsignedBigInteger('unit_id');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'amenity_id'])->references(['condominium_id', 'id'])->on('amenities')->restrictOnDelete();
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->index(['condominium_id', 'amenity_id', 'starts_at']);
            $table->index(['condominium_id', 'unit_id', 'starts_at']);
        });

        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))");
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_range_check CHECK (starts_at < ends_at)');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_no_overlap EXCLUDE USING gist (
            amenity_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&
        ) WHERE (status IN ('pending', 'approved'))");

        Schema::create('amenity_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('amenity_id');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason', 150);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'amenity_id'])->references(['condominium_id', 'id'])->on('amenities')->cascadeOnDelete();
            $table->index(['condominium_id', 'amenity_id', 'starts_at']);
        });

        DB::statement('ALTER TABLE amenity_blocks ADD CONSTRAINT amenity_blocks_range_check CHECK (starts_at < ends_at)');
        DB::statement("ALTER TABLE amenity_blocks ADD CONSTRAINT amenity_blocks_reason_check CHECK (btrim(reason) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('amenity_blocks');
        Schema::dropIfExists('reservations');
    }
};
