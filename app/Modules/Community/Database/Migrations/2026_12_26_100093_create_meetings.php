<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * MT1 (COM-04): reuniones del condominio, virtuales (con un link de Meet, Zoom o Jitsi), presenciales
 * o mixtas. Las convocan la administración y el directorio (el mismo permiso de las votaciones).
 *
 * - meetings.audience: owners (asamblea: propietarios, asistencia por vivienda y quórum) o residents
 *   (informativa: todos los residentes, asistencia por persona).
 * - Al convocar se guarda cuántos se convocan (eligible_count) y cuánto pesan (eligible_weight: la
 *   suma de alícuotas), para el quórum. Al cerrar se guarda el acta (minutes), un resumen de la
 *   asistencia y de las votaciones (summary), y el PDF queda en Documentos (document_id).
 * - meeting_attendances: quién estuvo. Por vivienda (unit_id) o por persona (user_id). source dice si
 *   entró con «Unirme» (joined) o lo marcó la administración (manual, con el poder si lo hubo);
 *   marked_by, quién tocó «Unirme» o quién lo marcó.
 * - polls.meeting_id: las votaciones de la reunión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->string('agenda', 4000)->nullable();
            $table->string('audience', 10);
            $table->string('modality', 10);
            $table->timestampTz('starts_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->string('location', 200)->nullable();
            $table->string('link', 500)->nullable();
            $table->string('quorum_basis', 10)->default('units');
            $table->unsignedSmallInteger('quorum_percent')->nullable();
            $table->string('status', 10)->default('draft');
            $table->timestampTz('called_at')->nullable();
            $table->foreignId('called_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->unsignedInteger('eligible_count')->nullable();
            $table->decimal('eligible_weight', 14, 5)->nullable();
            $table->text('minutes')->nullable();
            $table->jsonb('summary')->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->index(['condominium_id', 'status', 'starts_at']);
        });

        Schema::create('meeting_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->unsignedBigInteger('unit_id')->nullable();
            // Solo en las informativas (por persona). Si se borra la persona, se va su asistencia.
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('source', 10);
            $table->string('proxy', 150)->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->nullable();
        });

        Schema::table('polls', function (Blueprint $table) {
            $table->foreignId('meeting_id')->nullable()->after('condominium_id')->constrained('meetings')->nullOnDelete();
        });

        DB::statement("ALTER TABLE meetings ADD CONSTRAINT meetings_audience_check CHECK (audience IN ('owners', 'residents'))");
        DB::statement("ALTER TABLE meetings ADD CONSTRAINT meetings_modality_check CHECK (modality IN ('virtual', 'in_person', 'hybrid'))");
        DB::statement("ALTER TABLE meetings ADD CONSTRAINT meetings_quorum_basis_check CHECK (quorum_basis IN ('units', 'aliquot'))");
        DB::statement("ALTER TABLE meetings ADD CONSTRAINT meetings_status_check CHECK (status IN ('draft', 'called', 'closed', 'cancelled'))");
        DB::statement('ALTER TABLE meetings ADD CONSTRAINT meetings_quorum_check CHECK (quorum_percent IS NULL OR quorum_percent BETWEEN 1 AND 100)');
        DB::statement('ALTER TABLE meetings ADD CONSTRAINT meetings_duration_check CHECK (duration_minutes BETWEEN 15 AND 720)');
        DB::statement("ALTER TABLE meetings ADD CONSTRAINT meetings_called_check CHECK (status IN ('draft', 'cancelled') OR (called_at IS NOT NULL AND starts_at IS NOT NULL AND eligible_count IS NOT NULL))");
        DB::statement("ALTER TABLE meetings ADD CONSTRAINT meetings_closed_check CHECK (status <> 'closed' OR (closed_at IS NOT NULL AND minutes IS NOT NULL AND summary IS NOT NULL))");
        DB::statement("ALTER TABLE meeting_attendances ADD CONSTRAINT meeting_attendances_source_check CHECK (source IN ('joined', 'manual'))");
        DB::statement('ALTER TABLE meeting_attendances ADD CONSTRAINT meeting_attendances_who_check CHECK ((unit_id IS NULL) <> (user_id IS NULL))');
        DB::statement('ALTER TABLE meeting_attendances ADD CONSTRAINT meeting_attendances_unit_foreign FOREIGN KEY (condominium_id, unit_id) REFERENCES units (condominium_id, id) ON DELETE CASCADE');
        DB::statement('CREATE UNIQUE INDEX meeting_attendances_unit_unique ON meeting_attendances (meeting_id, unit_id) WHERE unit_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX meeting_attendances_person_unique ON meeting_attendances (meeting_id, user_id) WHERE user_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('polls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('meeting_id');
        });
        Schema::dropIfExists('meeting_attendances');
        Schema::dropIfExists('meetings');
    }
};
