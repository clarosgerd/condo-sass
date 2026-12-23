<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PR2 (PRE-05): el directorio publica el presupuesto aprobado para los residentes. Queda el documento
 * de Comunidad con la versión de totales (otro módulo: sin FK), cuándo y quién. Solo se publica uno
 * aprobado; al reemplazarlo, el documento queda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->unsignedBigInteger('document_id')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_published_check CHECK (published_at IS NULL OR (document_id IS NOT NULL AND status IN ('approved', 'superseded')))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE budgets DROP CONSTRAINT IF EXISTS budgets_published_check');

        Schema::table('budgets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('published_by');
            $table->dropColumn(['document_id', 'published_at']);
        });
    }
};
