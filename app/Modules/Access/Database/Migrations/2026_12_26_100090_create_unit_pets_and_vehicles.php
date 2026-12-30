<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PV1 (ACC-20): las mascotas y los vehículos de cada vivienda. Los cargan sus residentes y la
 * administración; los ven la vivienda, portería y la administración. Portería busca una placa para
 * saber de qué vivienda es: la placa es única en el condominio.
 *
 * Suma los permisos household.register (residentes), household.view (portería) y
 * household.manage (administración).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_pets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('unit_id');
            $table->string('name', 60);
            $table->string('species', 10);
            $table->string('description', 200)->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['condominium_id', 'unit_id']);
        });

        Schema::create('unit_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('unit_id');
            $table->string('plate', 12);
            $table->string('kind', 10);
            $table->string('description', 80)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'plate']);
            $table->index(['condominium_id', 'unit_id']);
        });

        DB::statement('ALTER TABLE unit_pets ADD CONSTRAINT unit_pets_unit_foreign FOREIGN KEY (condominium_id, unit_id) REFERENCES units (condominium_id, id) ON DELETE CASCADE');
        DB::statement("ALTER TABLE unit_pets ADD CONSTRAINT unit_pets_species_check CHECK (species IN ('dog', 'cat', 'other'))");
        DB::statement('ALTER TABLE unit_vehicles ADD CONSTRAINT unit_vehicles_unit_foreign FOREIGN KEY (condominium_id, unit_id) REFERENCES units (condominium_id, id) ON DELETE CASCADE');
        DB::statement("ALTER TABLE unit_vehicles ADD CONSTRAINT unit_vehicles_kind_check CHECK (kind IN ('car', 'motorcycle', 'other'))");
        DB::statement("ALTER TABLE unit_vehicles ADD CONSTRAINT unit_vehicles_plate_check CHECK (plate ~ '^[0-9A-Z-]+$')");

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_vehicles');
        Schema::dropIfExists('unit_pets');
    }
};
