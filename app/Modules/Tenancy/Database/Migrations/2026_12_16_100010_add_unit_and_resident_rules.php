<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reglas de C3/C4 que asegura la base, además de las Actions:
 * - una sola unidad "Administración" por condominio (y se crea en los que ya existen);
 * - una persona figura una sola vez por vivienda;
 * - a lo sumo un residente principal y un contacto de cobro por vivienda.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE UNIQUE INDEX units_one_administration ON units (condominium_id) WHERE type = 'administration'");

        Schema::table('unit_residents', function (Blueprint $table): void {
            $table->unique(['condominium_id', 'unit_id', 'user_id']);
        });

        DB::statement('CREATE UNIQUE INDEX unit_residents_one_primary ON unit_residents (condominium_id, unit_id) WHERE is_primary');
        DB::statement('CREATE UNIQUE INDEX unit_residents_one_billing_contact ON unit_residents (condominium_id, unit_id) WHERE is_billing_contact');

        DB::statement("
            INSERT INTO units (condominium_id, code, type, is_active, created_at, updated_at)
            SELECT c.id, 'ADM', 'administration', true, now(), now()
            FROM condominiums c
            WHERE NOT EXISTS (SELECT 1 FROM units u WHERE u.condominium_id = c.id AND u.type = 'administration')
              AND NOT EXISTS (SELECT 1 FROM units u WHERE u.condominium_id = c.id AND u.code = 'ADM')
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS unit_residents_one_billing_contact');
        DB::statement('DROP INDEX IF EXISTS unit_residents_one_primary');

        Schema::table('unit_residents', function (Blueprint $table): void {
            $table->dropUnique(['condominium_id', 'unit_id', 'user_id']);
        });

        DB::statement('DROP INDEX IF EXISTS units_one_administration');
    }
};
