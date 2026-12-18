<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K2 (ACC-02): la bitácora de portería, una fila por ingreso (03-modelo-de-datos §5).
 *
 * - client_uuid lo genera quien registra (la web o, en la 2B, la app sin conexión): repetirlo
 *   devuelve la misma visita en lugar de duplicarla.
 * - Lleva CI o nombre: en el piloto anotan el CI; un delivery puede ir solo con el nombre.
 * - La vivienda es opcional (un proveedor de la administración, por ejemplo). Vivienda y punto de
 *   acceso apuntan al mismo condominio (clave compuesta).
 * - entered_at y exited_at son la hora del servidor; device_entered_at queda para la 2B.
 * - Las visitas no se borran: la tabla no tiene borrado en la app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->uuid('client_uuid')->unique();
            $table->string('type', 10)->default('person');
            $table->string('name', 120)->nullable();
            $table->string('document', 20)->nullable();
            $table->string('plate', 12)->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('access_point_id');
            $table->timestampTz('entered_at');
            $table->timestampTz('exited_at')->nullable();
            $table->timestampTz('device_entered_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('source', 12)->default('guard');
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('exited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['condominium_id', 'access_point_id'])->references(['condominium_id', 'id'])->on('access_points')->restrictOnDelete();
            $table->index(['condominium_id', 'entered_at']);
            $table->index(['condominium_id', 'document']);
        });

        DB::statement("ALTER TABLE visits ADD CONSTRAINT visits_type_check CHECK (type IN ('person', 'delivery', 'provider'))");
        DB::statement("ALTER TABLE visits ADD CONSTRAINT visits_source_check CHECK (source IN ('guard', 'invitation'))");
        DB::statement("ALTER TABLE visits ADD CONSTRAINT visits_identity_check CHECK (
            (document IS NOT NULL AND btrim(document) <> '') OR (name IS NOT NULL AND btrim(name) <> '')
        )");
        DB::statement('ALTER TABLE visits ADD CONSTRAINT visits_exit_check CHECK (exited_at IS NULL OR exited_at >= entered_at)');
        // "Adentro ahora" (K3): las visitas sin salida.
        DB::statement('CREATE INDEX visits_inside_index ON visits (condominium_id, entered_at) WHERE exited_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
