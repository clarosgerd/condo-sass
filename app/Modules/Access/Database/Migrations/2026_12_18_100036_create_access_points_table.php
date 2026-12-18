<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K1 (ACC-01): puntos de acceso del condominio (General, Vehicular…).
 *
 * - El nombre es único en el condominio sin distinguir mayúsculas.
 * - No se borran: se desactivan. Uno inactivo no se ofrece al registrar una visita.
 * - Cada condominio que ya existe recibe "General"; los nuevos lo reciben al crearse
 *   (CondominiumCreated). Va por SQL directo, sin el modelo.
 *
 * Suma los permisos de portería (access.*) con SyncRolesAndPermissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_points', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            // Para que las visitas (K2) referencien el punto dentro del mismo condominio.
            $table->unique(['condominium_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX access_points_condominium_name_unique ON access_points (condominium_id, lower(name))');
        DB::statement("ALTER TABLE access_points ADD CONSTRAINT access_points_name_check CHECK (btrim(name) <> '')");

        $now = now();

        foreach (DB::table('condominiums')->pluck('id') as $condominiumId) {
            DB::table('access_points')->insert([
                'condominium_id' => $condominiumId, 'name' => 'General', 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('access_points');
    }
};
