<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PL2 (doc 21): cobro por uso de la plataforma.
 *
 * - plans.usage_rate: porcentaje de la cuota ordinaria emitida, en puntos básicos (300 = 3 %).
 * - organizations.usage_rate: el mismo porcentaje para una administradora en particular; null toma
 *   el de su plan.
 * - subscription_charge_lines: el detalle de un cobro mensual, una línea por el plan y una de uso por
 *   condominio, con los datos con que se calculó. El total del cobro es la suma de sus líneas. Los
 *   cobros anteriores, y los que se cargan a mano, no tienen líneas.
 *   source_condominium_id en vez de condominium_id: no es un dato del condominio (TenancyArchTest).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->unsignedInteger('usage_rate')->default(300);
        });
        DB::statement('ALTER TABLE plans ADD CONSTRAINT plans_usage_rate_check CHECK (usage_rate <= 10000)');

        Schema::table('organizations', function (Blueprint $table): void {
            $table->unsignedInteger('usage_rate')->nullable();
        });
        DB::statement('ALTER TABLE organizations ADD CONSTRAINT organizations_usage_rate_check CHECK (usage_rate IS NULL OR usage_rate <= 10000)');

        Schema::create('subscription_charge_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_charge_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('description', 150);
            $table->foreignId('source_condominium_id')->nullable()->constrained('condominiums')->nullOnDelete();
            $table->date('usage_period')->nullable();
            $table->unsignedInteger('units')->nullable();
            $table->bigInteger('base')->nullable();
            $table->unsignedInteger('rate')->nullable();
            $table->bigInteger('amount');
            $table->timestampsTz();

            $table->index('source_condominium_id');
        });

        DB::statement("ALTER TABLE subscription_charge_lines ADD CONSTRAINT subscription_charge_lines_kind_check CHECK (
            (kind = 'plan' AND usage_period IS NULL)
            OR (kind = 'usage' AND usage_period IS NOT NULL AND units IS NOT NULL AND base IS NOT NULL AND rate IS NOT NULL)
        )");
        DB::statement('ALTER TABLE subscription_charge_lines ADD CONSTRAINT subscription_charge_lines_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_charge_lines');
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT IF EXISTS organizations_usage_rate_check');

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('usage_rate');
        });

        DB::statement('ALTER TABLE plans DROP CONSTRAINT IF EXISTS plans_usage_rate_check');

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('usage_rate');
        });
    }
};
