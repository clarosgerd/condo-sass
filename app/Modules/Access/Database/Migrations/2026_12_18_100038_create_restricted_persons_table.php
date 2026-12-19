<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L1 (ACC-04): personas con ingreso restringido (03-modelo-de-datos §5).
 *
 * - Se reconocen por el CI, en mayúsculas y sin espacios como en las visitas.
 * - Alcance: todo el condominio (unit_id null) o una vivienda (solo cuando la visita va a esa).
 * - No se borran: se desactivan. Una sola activa por CI y alcance.
 * - La visita que coincide se registra igual (el guardia decide) y queda marcada con
 *   restricted_person_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restricted_persons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('document', 20);
            $table->string('name', 120)->nullable();
            $table->string('reason', 500);
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->index(['condominium_id', 'document']);
        });

        DB::statement("ALTER TABLE restricted_persons ADD CONSTRAINT restricted_persons_document_check CHECK (btrim(document) <> '')");
        DB::statement("ALTER TABLE restricted_persons ADD CONSTRAINT restricted_persons_reason_check CHECK (btrim(reason) <> '')");
        // Una activa por CI y alcance (el condominio entero cuenta como un alcance más).
        DB::statement('CREATE UNIQUE INDEX restricted_persons_active_unique ON restricted_persons (condominium_id, document, COALESCE(unit_id, 0)) WHERE is_active');

        Schema::table('visits', function (Blueprint $table): void {
            $table->unsignedBigInteger('restricted_person_id')->nullable()->after('notes');
            $table->foreign(['condominium_id', 'restricted_person_id'])->references(['condominium_id', 'id'])->on('restricted_persons')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->dropForeign(['condominium_id', 'restricted_person_id']);
            $table->dropColumn('restricted_person_id');
        });

        Schema::dropIfExists('restricted_persons');
    }
};
