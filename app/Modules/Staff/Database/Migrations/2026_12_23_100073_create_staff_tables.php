<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PE1 (PER-01, PER-02): el personal propio de la administradora (limpieza, guardia, mantenimiento).
 *
 * - staff_members: de la administradora, no de un condominio. Con el CI único dentro de ella.
 * - staff_documents: contrato, antecedentes, certificados; vencimiento opcional. Archivos privados.
 * - staff_assignments: persona → condominio, con puesto, desde y hasta. Una persona puede tener
 *   varias a la vez, pero no dos que se pisen en el mismo condominio (lo revisa SaveStaffAssignment).
 *
 * Suma el permiso staff.view (la administración del condominio) con SyncRolesAndPermissions.
 */
return new class extends Migration
{
    private const string POSITIONS = "('cleaning', 'security', 'maintenance', 'gardening', 'other')";

    public function up(): void
    {
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('document_number', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('position', 20);
            $table->date('hired_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'is_active']);
        });

        DB::statement('CREATE UNIQUE INDEX staff_members_document_unique ON staff_members (organization_id, document_number) WHERE document_number IS NOT NULL');
        DB::statement('ALTER TABLE staff_members ADD CONSTRAINT staff_members_position_check CHECK (position IN '.self::POSITIONS.')');

        Schema::create('staff_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained('staff_members')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('title', 120);
            $table->date('expires_on')->nullable();
            $table->string('file_path');
            $table->string('file_name');
            $table->string('mime_type', 100);
            $table->unsignedInteger('file_size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE staff_documents ADD CONSTRAINT staff_documents_kind_check CHECK (kind IN ('contract', 'background', 'certificate', 'other'))");

        Schema::create('staff_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained('staff_members')->restrictOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('position', 20);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestampsTz();

            $table->index(['condominium_id', 'ends_on']);
            $table->index(['staff_member_id', 'condominium_id']);
        });

        DB::statement('ALTER TABLE staff_assignments ADD CONSTRAINT staff_assignments_position_check CHECK (position IN '.self::POSITIONS.')');
        DB::statement('ALTER TABLE staff_assignments ADD CONSTRAINT staff_assignments_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_assignments');
        Schema::dropIfExists('staff_documents');
        Schema::dropIfExists('staff_members');
    }
};
