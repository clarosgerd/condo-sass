<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * VT1 (COM-03): votaciones y encuestas. Las crean la administración y el directorio; votan los
 * residentes.
 *
 * - polls.mode: units (una vivienda, un voto), aliquot (una vivienda, su alícuota) o people (una
 *   persona, un voto: encuestas). Por vivienda votan solo los propietarios.
 * - Al abrir se guarda cuántos votan (eligible_count) y cuánto pesan (eligible_weight), para la
 *   participación y el quórum. Al cerrar se guarda el resultado (results).
 * - El voto es secreto: poll_ballots dice quién votó (para no votar dos veces y para recordar a los
 *   que faltan) y poll_votes cuenta qué se votó, sin nada que los una (uuid, sin fecha).
 *
 * Suma los permisos polls.manage (administración y directorio) y polls.vote (residentes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->string('description', 2000)->nullable();
            $table->string('mode', 10);
            $table->unsignedSmallInteger('quorum_percent')->nullable();
            $table->string('status', 10)->default('draft');
            $table->timestampTz('closes_at')->nullable();
            $table->timestampTz('opened_at')->nullable();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->unsignedInteger('eligible_count')->nullable();
            $table->decimal('eligible_weight', 14, 5)->nullable();
            $table->jsonb('results')->nullable();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->index(['condominium_id', 'status', 'closes_at']);
        });

        Schema::create('poll_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('label', 150);

            $table->unique(['poll_id', 'position']);
        });

        Schema::create('poll_ballots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->nullable();
        });

        Schema::create('poll_votes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->foreignId('poll_option_id')->constrained('poll_options')->cascadeOnDelete();
            $table->decimal('weight', 14, 5);

            $table->index(['poll_id', 'poll_option_id']);
        });

        DB::statement("ALTER TABLE polls ADD CONSTRAINT polls_mode_check CHECK (mode IN ('units', 'aliquot', 'people'))");
        DB::statement("ALTER TABLE polls ADD CONSTRAINT polls_status_check CHECK (status IN ('draft', 'open', 'closed', 'cancelled'))");
        DB::statement('ALTER TABLE polls ADD CONSTRAINT polls_quorum_check CHECK (quorum_percent IS NULL OR quorum_percent BETWEEN 1 AND 100)');
        DB::statement("ALTER TABLE polls ADD CONSTRAINT polls_open_check CHECK (status = 'draft' OR status = 'cancelled' OR (opened_at IS NOT NULL AND closes_at IS NOT NULL AND eligible_count IS NOT NULL))");
        DB::statement("ALTER TABLE polls ADD CONSTRAINT polls_closed_check CHECK (status <> 'closed' OR (closed_at IS NOT NULL AND results IS NOT NULL))");
        DB::statement('ALTER TABLE poll_ballots ADD CONSTRAINT poll_ballots_unit_foreign FOREIGN KEY (condominium_id, unit_id) REFERENCES units (condominium_id, id) ON DELETE CASCADE');
        DB::statement('CREATE UNIQUE INDEX poll_ballots_unit_unique ON poll_ballots (poll_id, unit_id) WHERE unit_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX poll_ballots_person_unique ON poll_ballots (poll_id, user_id) WHERE unit_id IS NULL');
        DB::statement('ALTER TABLE poll_votes ADD CONSTRAINT poll_votes_weight_check CHECK (weight >= 0)');

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_votes');
        Schema::dropIfExists('poll_ballots');
        Schema::dropIfExists('poll_options');
        Schema::dropIfExists('polls');
    }
};
