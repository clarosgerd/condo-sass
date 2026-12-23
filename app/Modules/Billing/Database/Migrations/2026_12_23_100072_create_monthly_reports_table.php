<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * RE4 (REP-06, REP-07): la rendición de cuentas de un mes. Una por mes y condominio.
 *
 * - draft: la administración la arma (notas y, en la primera, el saldo inicial). Los números salen
 *   en vivo.
 * - closed: cerrada; los números quedan fijos en `snapshot` y espera la aprobación del directorio.
 * - observed: el directorio la devolvió con un motivo; se corrige y se vuelve a cerrar.
 * - approved: aprobada; la versión para residentes quedó en Documentos (`document_id`). Ya no cambia.
 *
 * Suma el permiso billing.approve (el directorio) con SyncRolesAndPermissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->date('period');
            $table->string('status', 20)->default('draft');
            $table->bigInteger('opening_balance')->nullable();
            $table->text('notes')->nullable();
            $table->jsonb('snapshot')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->timestampTz('observed_at')->nullable();
            $table->foreignId('observed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            // Documento de Comunidad con la versión para residentes (otro módulo: sin FK).
            $table->unsignedBigInteger('document_id')->nullable();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'period']);
        });

        DB::statement("ALTER TABLE monthly_reports ADD CONSTRAINT monthly_reports_status_check CHECK (status IN ('draft', 'closed', 'observed', 'approved'))");
        DB::statement("ALTER TABLE monthly_reports ADD CONSTRAINT monthly_reports_period_check CHECK (period = date_trunc('month', period)::date)");
        // Cerrada o aprobada: con sus números fijos y la fecha de cierre.
        DB::statement("ALTER TABLE monthly_reports ADD CONSTRAINT monthly_reports_snapshot_check CHECK (status NOT IN ('closed', 'approved') OR (snapshot IS NOT NULL AND closed_at IS NOT NULL))");
        DB::statement("ALTER TABLE monthly_reports ADD CONSTRAINT monthly_reports_approved_check CHECK (status <> 'approved' OR approved_at IS NOT NULL)");

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_reports');
    }
};
