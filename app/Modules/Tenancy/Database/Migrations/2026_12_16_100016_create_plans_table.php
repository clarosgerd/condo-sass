<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D8: planes de la plataforma por cantidad de viviendas. Reemplaza el texto libre
 * `organizations.plan`: cada valor que hubiera pasa a ser un plan sin tope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60)->unique();
            // Viviendas facturables (activas, de tipo vivienda o comercial). Sin valor: sin tope.
            $table->unsignedInteger('max_units')->nullable();
            // Referencia en unidad menor; los precios todavía no están definidos (Q-16).
            $table->unsignedBigInteger('monthly_price')->nullable();
            $table->char('currency', 3)->default('BOB');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->foreignId('plan_id')->nullable()->after('country')->constrained('plans')->restrictOnDelete();
        });

        $names = DB::table('organizations')->whereNotNull('plan')->where('plan', '!=', '')->distinct()->pluck('plan');

        foreach ($names as $name) {
            $id = DB::table('plans')->insertGetId(['name' => mb_substr(trim((string) $name), 0, 60), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('organizations')->where('plan', $name)->update(['plan_id' => $id]);
        }

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('plan');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->string('plan')->nullable();
        });

        DB::statement('UPDATE organizations SET plan = plans.name FROM plans WHERE plans.id = organizations.plan_id');

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('plan_id');
        });

        Schema::dropIfExists('plans');
    }
};
