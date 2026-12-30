<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SP5 (doc 22): servicios del plan Profesional.
 *
 * - Una cuenta de ingreso puede ser de un servicio (`service_type`: luz, agua, gas u otro, como
 *   internet o cable). Sus cargos salen de las lecturas o del monto del aviso, como F4.
 * - Un medidor por vivienda y cuenta de servicio, con la empresa y el número de suministro que
 *   figura en su aviso. Las lecturas siguen en `meter_readings`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->string('service_type', 20)->nullable();
        });

        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_service_type_check CHECK (service_type IS NULL OR (type = 'income' AND service_type IN ('electricity', 'water', 'gas', 'other')))");

        Schema::create('utility_meters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('unit_id');
            $table->foreignId('utility_provider_id')->nullable()->constrained('utility_providers')->restrictOnDelete();
            $table->string('supply_number', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->unique(['account_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('utility_meters');
        DB::statement('ALTER TABLE accounts DROP CONSTRAINT IF EXISTS accounts_service_type_check');

        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn('service_type');
        });
    }
};
