<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * PE4 (PER-08, PER-09): reportes y avisos del personal.
 *
 * - staff_documents.expiry_notified_for: el vencimiento del que ya se avisó (si cambia la fecha, se
 *   avisa de nuevo).
 * - staff_alerts: los turnos sin cubrir de los que ya se avisó, uno por turno y día en cada condominio.
 * - El permiso staff.summary (cobertura y asistencia resumida, sin datos personales) para el
 *   directorio y la administración, con SyncRolesAndPermissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_documents', function (Blueprint $table) {
            $table->date('expiry_notified_for')->nullable();
        });

        Schema::create('staff_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->cascadeOnDelete();
            $table->string('slot_key', 40);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'slot_key']);
        });

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_alerts');

        Schema::table('staff_documents', function (Blueprint $table) {
            $table->dropColumn('expiry_notified_for');
        });
    }
};
