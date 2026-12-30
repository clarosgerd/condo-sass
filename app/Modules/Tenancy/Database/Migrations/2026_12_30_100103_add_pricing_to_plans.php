<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * SP1 (doc 22): planes Básico, Premium, Profesional y Demo.
 *
 * - plans.unit_price: precio por vivienda facturable al mes, en centavos; null = sin cobro por vivienda.
 * - plans.min_units: desde cuántas viviendas corresponde el plan; solo informa ("más de 150").
 * - plans.features: funciones que trae el plan, por ejemplo ["utilities"] (SP4).
 * - plans.is_demo: el plan de la administradora Demo (SP3). Hay uno solo.
 * - El porcentaje por uso queda entre 1 % y 3 % (100–300 puntos básicos) en el plan y en la
 *   administradora. Lo que estuviera fuera se lleva al rango: 0 pasa a 1 % y más de 3 % a 3 %
 *   (decisión del usuario, 2026-12-30). Nadie queda exento: para no cobrarle a alguien se baja el
 *   precio de su plan.
 * - Los planes de ejemplo se renombran (así cada administradora conserva el suyo y sus cambios
 *   programados) y los que falten se crean sin precio, para que el superadmin los complete.
 */
return new class extends Migration
{
    /** Nombre anterior → [nombre, mínimo, tope, funciones]. */
    private const array PLANS = [
        'Hasta 50' => ['Básico', 1, 50, []],
        'Hasta 150' => ['Premium', 51, 150, []],
        'Sin tope' => ['Profesional', 151, null, ['utilities']],
    ];

    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->unsignedBigInteger('unit_price')->nullable()->after('monthly_price');
            $table->unsignedInteger('min_units')->nullable()->after('max_units');
            $table->jsonb('features')->default('[]');
            $table->boolean('is_demo')->default(false);
        });
        DB::statement('CREATE UNIQUE INDEX plans_single_demo ON plans (is_demo) WHERE is_demo');

        DB::statement('ALTER TABLE plans DROP CONSTRAINT IF EXISTS plans_usage_rate_check');
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT IF EXISTS organizations_usage_rate_check');
        DB::statement('UPDATE plans SET usage_rate = LEAST(GREATEST(usage_rate, 100), 300)');
        DB::statement('UPDATE organizations SET usage_rate = LEAST(GREATEST(usage_rate, 100), 300) WHERE usage_rate IS NOT NULL');
        DB::statement('ALTER TABLE plans ALTER COLUMN usage_rate SET DEFAULT 300');
        DB::statement('ALTER TABLE plans ADD CONSTRAINT plans_usage_rate_check CHECK (usage_rate BETWEEN 100 AND 300)');
        DB::statement('ALTER TABLE organizations ADD CONSTRAINT organizations_usage_rate_check CHECK (usage_rate IS NULL OR usage_rate BETWEEN 100 AND 300)');

        $now = now();

        foreach (self::PLANS as $old => [$name, $min, $max, $features]) {
            $data = ['min_units' => $min, 'max_units' => $max, 'features' => json_encode($features), 'updated_at' => $now];

            if (DB::table('plans')->where('name', $name)->exists()) {
                DB::table('plans')->where('name', $name)->update($data);
            } elseif (DB::table('plans')->where('name', $old)->exists()) {
                DB::table('plans')->where('name', $old)->update(['name' => $name, ...$data]);
            } else {
                DB::table('plans')->insert(['name' => $name, 'currency' => 'BOB', 'is_active' => true, 'usage_rate' => 300, 'created_at' => $now, ...$data]);
            }
        }

        if (! DB::table('plans')->where('is_demo', true)->exists()) {
            DB::table('plans')->insert([
                'name' => DB::table('plans')->where('name', 'Demo')->exists() ? 'Demo (plataforma)' : 'Demo',
                'currency' => 'BOB', 'is_active' => true, 'usage_rate' => 300, 'is_demo' => true,
                'features' => json_encode(['utilities']), 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::PLANS as $old => [$name]) {
            if (! DB::table('plans')->where('name', $old)->exists()) {
                DB::table('plans')->where('name', $name)->update(['name' => $old]);
            }
        }
        DB::table('plans')->where('is_demo', true)->whereNotExists(fn ($q) => $q->from('organizations')->whereColumn('organizations.plan_id', 'plans.id'))->delete();

        DB::statement('ALTER TABLE plans DROP CONSTRAINT IF EXISTS plans_usage_rate_check');
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT IF EXISTS organizations_usage_rate_check');
        DB::statement('ALTER TABLE plans ADD CONSTRAINT plans_usage_rate_check CHECK (usage_rate <= 10000)');
        DB::statement('ALTER TABLE organizations ADD CONSTRAINT organizations_usage_rate_check CHECK (usage_rate IS NULL OR usage_rate <= 10000)');
        DB::statement('DROP INDEX IF EXISTS plans_single_demo');

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn(['unit_price', 'min_units', 'features', 'is_demo']);
        });
    }
};
