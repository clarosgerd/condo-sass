<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * N1 (ACC-09): invitaciones de los residentes a sus visitas (13-fase-2a2-backlog.md). No confundir
 * con `user_invitations` de Tenancy, que suma usuarios al condominio.
 *
 * - host_id es quien invita y unit_id la unidad a la que va la visita.
 * - Una invitación grupal es la que tiene más de un uso (max_uses).
 * - public_id va dentro del token firmado del QR; code es lo que se escribe a mano si la cámara no
 *   sirve. Ninguno es el id.
 * - El estado no se guarda: sale de las fechas, los usos y revoked_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('code', 8);
            $table->unsignedBigInteger('unit_id');
            $table->foreignId('host_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 10)->default('person');
            $table->string('name', 120);
            $table->string('document', 20)->nullable();
            $table->string('plate', 12)->nullable();
            $table->timestampTz('valid_from');
            $table->timestampTz('valid_until');
            $table->unsignedSmallInteger('max_uses')->default(1);
            $table->unsignedSmallInteger('uses')->default(0);
            $table->text('instructions')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            // Para que las visitas (O1) referencien la invitación dentro del mismo condominio.
            $table->unique(['condominium_id', 'id']);
            $table->unique(['condominium_id', 'code']);
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->index(['condominium_id', 'host_id', 'valid_until']);
            $table->index(['condominium_id', 'valid_until']);
        });

        DB::statement("ALTER TABLE visit_invitations ADD CONSTRAINT visit_invitations_type_check CHECK (type IN ('person', 'delivery', 'provider'))");
        DB::statement("ALTER TABLE visit_invitations ADD CONSTRAINT visit_invitations_name_check CHECK (btrim(name) <> '')");
        DB::statement('ALTER TABLE visit_invitations ADD CONSTRAINT visit_invitations_period_check CHECK (valid_until > valid_from)');
        DB::statement('ALTER TABLE visit_invitations ADD CONSTRAINT visit_invitations_uses_check CHECK (max_uses >= 1 AND uses >= 0 AND uses <= max_uses)');
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_invitations');
    }
};
