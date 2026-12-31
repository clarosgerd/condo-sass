<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * SC1 (doc 23): una empresa de servicios puede ser de cualquiera de los 9 departamentos, además de
 * las nacionales. La 100106 solo admitía La Paz, Cochabamba y Santa Cruz.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE utility_providers DROP CONSTRAINT IF EXISTS utility_providers_city_check');
        DB::statement("ALTER TABLE utility_providers ADD CONSTRAINT utility_providers_city_check CHECK (city IN ('LPZ', 'CBBA', 'SCZ', 'ORU', 'PTS', 'CHQ', 'TJA', 'BEN', 'PND', 'NATIONAL'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE utility_providers DROP CONSTRAINT IF EXISTS utility_providers_city_check');
        DB::statement("ALTER TABLE utility_providers ADD CONSTRAINT utility_providers_city_check CHECK (city IN ('LPZ', 'CBBA', 'SCZ', 'NATIONAL'))");
    }
};
