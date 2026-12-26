<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * AL1 (ACC-18): la alarma que activa un residente. Le llega a portería y a la administración.
 *
 * - active: recién activada; nadie la tomó todavía.
 * - attended: portería o la administración la tomó (`attended_*`).
 * - closed: resuelta, con lo que pasó (`resolution`).
 * - cancelled: quien la activó avisó que fue sin querer, antes de que la cerraran.
 *
 * `client_uuid` hace idempotente el envío desde la app: el mismo toque reenviado no crea otra.
 *
 * Suma los permisos alarms.raise (residentes) y alarms.respond (guardia y administración).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alarms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->string('type', 20);
            $table->string('note', 200)->nullable();
            $table->string('status', 20)->default('active');
            $table->uuid('client_uuid')->nullable();
            $table->timestampTz('attended_at')->nullable();
            $table->foreignId('attended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution', 500)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'client_uuid']);
            $table->index(['condominium_id', 'status']);
            $table->index(['condominium_id', 'created_at']);
        });

        // Si se borra la vivienda, la alarma queda en el historial sin ella.
        DB::statement('ALTER TABLE alarms ADD CONSTRAINT alarms_unit_foreign FOREIGN KEY (condominium_id, unit_id) REFERENCES units (condominium_id, id) ON DELETE SET NULL (unit_id)');
        DB::statement("ALTER TABLE alarms ADD CONSTRAINT alarms_type_check CHECK (type IN ('security', 'medical', 'fire', 'other'))");
        DB::statement("ALTER TABLE alarms ADD CONSTRAINT alarms_status_check CHECK (status IN ('active', 'attended', 'closed', 'cancelled'))");
        DB::statement("ALTER TABLE alarms ADD CONSTRAINT alarms_attended_check CHECK (status NOT IN ('attended', 'closed') OR attended_at IS NOT NULL)");
        DB::statement("ALTER TABLE alarms ADD CONSTRAINT alarms_closed_check CHECK (status <> 'closed' OR closed_at IS NOT NULL)");
        DB::statement("ALTER TABLE alarms ADD CONSTRAINT alarms_cancelled_check CHECK (status <> 'cancelled' OR cancelled_at IS NOT NULL)");

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('alarms');
    }
};
