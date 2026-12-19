<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P2 (ACC-11): la visita frecuente que se reconoció al ingresar y si vino fuera de su día u horario.
 * Lo segundo se guarda porque el horario puede cambiar después.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->unsignedBigInteger('authorized_visitor_id')->nullable()->after('visit_invitation_id');
            $table->boolean('off_schedule')->default(false)->after('authorized_visitor_id');
            $table->foreign(['condominium_id', 'authorized_visitor_id'])->references(['condominium_id', 'id'])->on('authorized_visitors')->restrictOnDelete();
            $table->index(['condominium_id', 'authorized_visitor_id']);
        });

        DB::statement('ALTER TABLE visits ADD CONSTRAINT visits_off_schedule_check CHECK (NOT off_schedule OR authorized_visitor_id IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE visits DROP CONSTRAINT visits_off_schedule_check');

        Schema::table('visits', function (Blueprint $table): void {
            $table->dropForeign(['condominium_id', 'authorized_visitor_id']);
            $table->dropIndex(['condominium_id', 'authorized_visitor_id']);
            $table->dropColumn(['authorized_visitor_id', 'off_schedule']);
        });
    }
};
