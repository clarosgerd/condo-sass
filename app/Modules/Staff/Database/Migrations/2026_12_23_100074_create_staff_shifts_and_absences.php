<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PE2 (PER-03, PER-04): turnos, ausencias y reemplazos del personal.
 *
 * - staff_shifts: el turno tipo de una asignación. Días ISO (1 = lunes) y horario en la hora del
 *   condominio; si termina antes de empezar, cruza la medianoche (22:00 a 06:00). Tolerancia de
 *   llegada en minutos. Una asignación puede tener varios (lunes a viernes y otro el sábado).
 * - staff_absences: permiso, vacaciones o baja de una persona, por fechas. Es de la persona: vale en
 *   todos sus condominios.
 * - staff_replacements: quién cubre a la persona ausente en un condominio. Uno por ausencia y
 *   condominio.
 *
 * Suma el permiso staff.manage (la administración del condominio) con SyncRolesAndPermissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_assignment_id')->constrained('staff_assignments')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->jsonb('days');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('tolerance_minutes')->default(10);
            $table->timestampsTz();

            $table->index('condominium_id');
        });

        DB::statement("ALTER TABLE staff_shifts ADD CONSTRAINT staff_shifts_days_check CHECK (jsonb_typeof(days) = 'array' AND jsonb_array_length(days) >= 1)");
        DB::statement('ALTER TABLE staff_shifts ADD CONSTRAINT staff_shifts_times_check CHECK (starts_at <> ends_at)');
        DB::statement('ALTER TABLE staff_shifts ADD CONSTRAINT staff_shifts_tolerance_check CHECK (tolerance_minutes <= 120)');

        Schema::create('staff_absences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained('staff_members')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('kind', 20);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['staff_member_id', 'ends_on']);
        });

        DB::statement("ALTER TABLE staff_absences ADD CONSTRAINT staff_absences_kind_check CHECK (kind IN ('leave', 'vacation', 'sick', 'other'))");
        DB::statement('ALTER TABLE staff_absences ADD CONSTRAINT staff_absences_dates_check CHECK (ends_on >= starts_on)');

        Schema::create('staff_replacements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_absence_id')->constrained('staff_absences')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('replacement_id')->constrained('staff_members')->restrictOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestampsTz();

            $table->unique(['staff_absence_id', 'condominium_id']);
        });

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_replacements');
        Schema::dropIfExists('staff_absences');
        Schema::dropIfExists('staff_shifts');
    }
};
