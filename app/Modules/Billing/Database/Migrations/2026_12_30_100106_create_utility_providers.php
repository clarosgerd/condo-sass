<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SP5 (doc 22): catálogo de la plataforma con las empresas de luz, agua y gas del eje troncal
 * (PRD del extractor, §1 y §5). No es de un condominio: lo comparten todos. El NIT y las palabras
 * clave sirven para reconocer la empresa en una factura (SP6).
 */
return new class extends Migration
{
    /** @var list<array{slug: string, name: string, legal_name: string, nit: string|null, city: string, service_type: string, unit: string, supply_label: string}> */
    private const array PROVIDERS = [
        ['slug' => 'delapaz', 'name' => 'DELAPAZ', 'legal_name' => 'Distribuidora de Electricidad La Paz', 'nit' => '1020613020', 'city' => 'LPZ', 'service_type' => 'electricity', 'unit' => 'kWh', 'supply_label' => 'Nro. de consumidor'],
        ['slug' => 'elfec', 'name' => 'ELFEC', 'legal_name' => 'Empresa de Luz y Fuerza Eléctrica Cochabamba', 'nit' => '1023233029', 'city' => 'CBBA', 'service_type' => 'electricity', 'unit' => 'kWh', 'supply_label' => 'NUS'],
        ['slug' => 'cre', 'name' => 'CRE', 'legal_name' => 'Cooperativa Rural de Electrificación', 'nit' => '1028375021', 'city' => 'SCZ', 'service_type' => 'electricity', 'unit' => 'kWh', 'supply_label' => 'Código fijo'],
        ['slug' => 'epsas', 'name' => 'EPSAS', 'legal_name' => 'Empresa Pública Social de Agua y Saneamiento', 'nit' => null, 'city' => 'LPZ', 'service_type' => 'water', 'unit' => 'm3', 'supply_label' => 'Nro. de cuenta'],
        ['slug' => 'semapa', 'name' => 'SEMAPA', 'legal_name' => 'Servicio Municipal de Agua Potable y Alcantarillado', 'nit' => null, 'city' => 'CBBA', 'service_type' => 'water', 'unit' => 'm3', 'supply_label' => 'Nro. de cuenta'],
        ['slug' => 'saguapac', 'name' => 'SAGUAPAC', 'legal_name' => 'Cooperativa de Servicios Públicos Santa Cruz', 'nit' => null, 'city' => 'SCZ', 'service_type' => 'water', 'unit' => 'm3', 'supply_label' => 'Código de asociado'],
        ['slug' => 'ypfb', 'name' => 'YPFB', 'legal_name' => 'Yacimientos Petrolíferos Fiscales Bolivianos', 'nit' => null, 'city' => 'NATIONAL', 'service_type' => 'gas', 'unit' => 'm3', 'supply_label' => 'Código de usuario'],
    ];

    public function up(): void
    {
        Schema::create('utility_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->string('legal_name', 150);
            $table->string('nit', 20)->nullable();
            $table->string('city', 10);
            $table->string('service_type', 20);
            $table->string('unit', 10);
            $table->string('supply_label', 60);
            $table->jsonb('keywords')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE utility_providers ADD CONSTRAINT utility_providers_city_check CHECK (city IN ('LPZ', 'CBBA', 'SCZ', 'NATIONAL'))");
        DB::statement("ALTER TABLE utility_providers ADD CONSTRAINT utility_providers_service_check CHECK (service_type IN ('electricity', 'water', 'gas'))");

        $now = now();

        foreach (self::PROVIDERS as $provider) {
            DB::table('utility_providers')->insert([
                ...$provider,
                'keywords' => json_encode([$provider['name'], $provider['legal_name']], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('utility_providers');
    }
};
