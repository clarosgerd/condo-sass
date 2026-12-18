<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * I3 (COM-02): documentos del condominio (reglamento, actas, balances) con visibilidad por rol
 * (03-modelo-de-datos: `documents`).
 *
 * - roles: los roles que lo ven (lista no vacía). La administración ve todos; mantenimiento ninguno.
 * - El archivo va en el disco privado (`local`) con un nombre propio; file_name es el original, que
 *   solo se usa para la descarga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('category', 20);
            $table->jsonb('roles');
            $table->string('file_path');
            $table->string('file_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->index(['condominium_id', 'category']);
        });

        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_category_check CHECK (category IN ('rules', 'minutes', 'financial', 'other'))");
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_roles_check CHECK (jsonb_typeof(roles) = 'array' AND jsonb_array_length(roles) > 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
