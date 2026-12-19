<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * J1 (PLT-02, 03-modelo-de-datos: `exports`): exportaciones grandes, que se arman en la cola.
 *
 * - type: el tipo registrado (p. ej. billing.payments) y params: los filtros con que se pidió; el
 *   job vuelve a armar la consulta con ellos.
 * - El archivo va al disco privado y lo baja solo quien la pidió. Se borran a los 7 días.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 60);
            $table->string('title', 150);
            $table->string('format', 10);
            $table->jsonb('params');
            $table->string('status', 10)->default('pending');
            $table->unsignedInteger('rows')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->index(['condominium_id', 'user_id', 'created_at']);
        });

        DB::statement("ALTER TABLE exports ADD CONSTRAINT exports_format_check CHECK (format IN ('xlsx', 'pdf'))");
        DB::statement("ALTER TABLE exports ADD CONSTRAINT exports_status_check CHECK (
            (status = 'pending' AND file_path IS NULL)
            OR (status = 'done' AND file_path IS NOT NULL AND rows IS NOT NULL)
            OR status = 'failed'
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
