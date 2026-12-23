<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PE3 (PER-05, PER-06, PER-07): asistencia del personal.
 *
 * - staff_members suma la cuenta vinculada (opcional, una por administradora) y la credencial: el
 *   token va cifrado, para volver a imprimirla, y su hash, para reconocerla al escanearla.
 * - staff_site_codes: el QR fijo de cada condominio, que la persona con cuenta escanea para marcar su
 *   propia asistencia (D-05: prueba que está ahí, sin ubicación). Se puede renovar.
 * - staff_attendance: cada marca de entrada o salida. Cómo se marcó: gate (portería escaneó la
 *   credencial), self (la persona escaneó el QR del condominio) o manual (la administración, con
 *   motivo). Una marca equivocada no se borra: se anula con motivo. `client_uuid` hace idempotente lo
 *   marcado sin conexión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_members', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('organization_id')->constrained('users')->nullOnDelete();
            $table->text('credential_token')->nullable();
            $table->string('credential_hash', 64)->nullable()->unique();
            $table->timestampTz('credential_issued_at')->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX staff_members_user_unique ON staff_members (organization_id, user_id) WHERE user_id IS NOT NULL');

        Schema::create('staff_site_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->unique()->constrained('condominiums')->restrictOnDelete();
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('staff_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained('staff_members')->restrictOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('kind', 3);
            $table->timestampTz('marked_at');
            $table->string('method', 10);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestampsTz();

            $table->index(['condominium_id', 'marked_at']);
            $table->index(['staff_member_id', 'marked_at']);
        });

        DB::statement("ALTER TABLE staff_attendance ADD CONSTRAINT staff_attendance_kind_check CHECK (kind IN ('in', 'out'))");
        DB::statement("ALTER TABLE staff_attendance ADD CONSTRAINT staff_attendance_method_check CHECK (method IN ('gate', 'self', 'manual'))");
        // A mano, con motivo; anulada, con motivo.
        DB::statement("ALTER TABLE staff_attendance ADD CONSTRAINT staff_attendance_reason_check CHECK (method <> 'manual' OR reason IS NOT NULL)");
        DB::statement('ALTER TABLE staff_attendance ADD CONSTRAINT staff_attendance_void_check CHECK (voided_at IS NULL OR void_reason IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendance');
        Schema::dropIfExists('staff_site_codes');
        DB::statement('DROP INDEX IF EXISTS staff_members_user_unique');

        Schema::table('staff_members', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['credential_token', 'credential_hash', 'credential_issued_at']);
        });
    }
};
