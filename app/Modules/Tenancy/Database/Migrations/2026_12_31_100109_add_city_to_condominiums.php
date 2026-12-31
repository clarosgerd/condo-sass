<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * SC1 (doc 23): la ciudad del condominio, que es su departamento de Bolivia. Es opcional: los que ya
 * existen quedan sin ciudad hasta que la administración la elija. Sirve para ofrecer primero las
 * empresas de servicios de esa ciudad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('condominiums', function (Blueprint $table): void {
            $table->string('city', 10)->nullable();
        });

        DB::statement("ALTER TABLE condominiums ADD CONSTRAINT condominiums_city_check CHECK (city IS NULL OR city IN ('LPZ', 'CBBA', 'SCZ', 'ORU', 'PTS', 'CHQ', 'TJA', 'BEN', 'PND'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE condominiums DROP CONSTRAINT IF EXISTS condominiums_city_check');

        Schema::table('condominiums', function (Blueprint $table): void {
            $table->dropColumn('city');
        });
    }
};
