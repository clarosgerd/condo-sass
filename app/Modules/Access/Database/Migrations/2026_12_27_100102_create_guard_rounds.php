<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RD1 (ACC-17): supervisión de rondas.
 *
 * - round_checkpoints: los puntos de control, cada uno con un QR impreso (token).
 * - round_schedules: las rondas con horario (desde, hasta, cada cuántos minutos, qué días) y sus
 *   puntos (checkpoint_ids). Un horario que termina antes de empezar cruza la medianoche.
 * - round_scans: cada vez que un guardia escaneó un punto (hora y, si hay, GPS). Idempotente por
 *   client_uuid: la marca sin conexión se manda después.
 * - round_results: cada ronda que ya terminó, con su estado (completa, incompleta o no hecha). La
 *   cierra el comando porteria:cerrar-rondas, que avisa a la administración si no se hizo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('round_checkpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('hint', 160)->nullable();
            $table->string('token', 40)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX round_checkpoints_name_unique ON round_checkpoints (condominium_id, lower(name))');

        Schema::create('round_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('name', 80);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('every_minutes');
            $table->jsonb('days');
            $table->jsonb('checkpoint_ids');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
        });

        DB::statement('ALTER TABLE round_schedules ADD CONSTRAINT round_schedules_every_check CHECK (every_minutes BETWEEN 15 AND 1440)');

        Schema::create('round_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('checkpoint_id');
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->timestampTz('scanned_at');
            $table->timestampTz('device_scanned_at')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'checkpoint_id'])->references(['condominium_id', 'id'])->on('round_checkpoints')->restrictOnDelete();
            $table->index(['condominium_id', 'scanned_at']);
        });

        Schema::create('round_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('schedule_id');
            $table->timestampTz('slot_start');
            $table->timestampTz('slot_end');
            $table->string('status', 20);
            $table->unsignedSmallInteger('expected');
            $table->unsignedSmallInteger('done');
            $table->jsonb('missing');
            $table->timestampTz('notified_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'schedule_id'])->references(['condominium_id', 'id'])->on('round_schedules')->restrictOnDelete();
            $table->unique(['schedule_id', 'slot_start']);
            $table->index(['condominium_id', 'slot_start']);
        });

        DB::statement("ALTER TABLE round_results ADD CONSTRAINT round_results_status_check CHECK (status IN ('complete', 'incomplete', 'missed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('round_results');
        Schema::dropIfExists('round_scans');
        Schema::dropIfExists('round_schedules');
        Schema::dropIfExists('round_checkpoints');
    }
};
