<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * SP2 (doc 22): el cobro mensual suma una línea por condominio con sus viviendas facturables por el
 * precio por vivienda del plan (kind = units: units = viviendas, base = precio por vivienda). La línea
 * de uso pasa a tomar lo recaudado el mes anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE subscription_charge_lines DROP CONSTRAINT subscription_charge_lines_kind_check');
        DB::statement("ALTER TABLE subscription_charge_lines ADD CONSTRAINT subscription_charge_lines_kind_check CHECK (
            (kind = 'plan' AND usage_period IS NULL)
            OR (kind = 'units' AND usage_period IS NULL AND units IS NOT NULL AND base IS NOT NULL)
            OR (kind = 'usage' AND usage_period IS NOT NULL AND units IS NOT NULL AND base IS NOT NULL AND rate IS NOT NULL)
        )");
    }

    public function down(): void
    {
        DB::table('subscription_charge_lines')->where('kind', 'units')->delete();
        DB::statement('ALTER TABLE subscription_charge_lines DROP CONSTRAINT subscription_charge_lines_kind_check');
        DB::statement("ALTER TABLE subscription_charge_lines ADD CONSTRAINT subscription_charge_lines_kind_check CHECK (
            (kind = 'plan' AND usage_period IS NULL)
            OR (kind = 'usage' AND usage_period IS NOT NULL AND units IS NOT NULL AND base IS NOT NULL AND rate IS NOT NULL)
        )");
    }
};
