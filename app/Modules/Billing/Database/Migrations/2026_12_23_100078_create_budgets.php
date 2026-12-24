<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PR1 (PRE-01, PRE-02): el presupuesto anual del condominio, por cuenta y por mes.
 *
 * - budgets: una versión del presupuesto de un año. draft → submitted → approved, o observed (vuelve
 *   a la administración). Al reformular uno aprobado nace una versión nueva en borrador; cuando esa se
 *   aprueba, la anterior pasa a superseded. Rige la última aprobada: una sola aprobada por año y una
 *   sola abierta (borrador, enviada u observada).
 * - budget_lines: el monto de una cuenta (ingreso o egreso) en un mes. Sin fila, cero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->timestampTz('observed_at')->nullable();
            $table->foreignId('observed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('superseded_at')->nullable();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'year', 'version']);
            $table->unique(['condominium_id', 'id']);
        });

        DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_status_check CHECK (status IN ('draft', 'submitted', 'observed', 'approved', 'superseded'))");
        DB::statement('ALTER TABLE budgets ADD CONSTRAINT budgets_year_check CHECK (year BETWEEN 2000 AND 2100)');
        DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_submitted_check CHECK (status NOT IN ('submitted', 'approved', 'superseded') OR submitted_at IS NOT NULL)");
        DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_observed_check CHECK (status <> 'observed' OR observation IS NOT NULL)");
        DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_approved_check CHECK (status NOT IN ('approved', 'superseded') OR approved_at IS NOT NULL)");
        DB::statement("CREATE UNIQUE INDEX budgets_one_approved ON budgets (condominium_id, year) WHERE status = 'approved'");
        DB::statement("CREATE UNIQUE INDEX budgets_one_open ON budgets (condominium_id, year) WHERE status IN ('draft', 'submitted', 'observed')");

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('budget_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedSmallInteger('month');
            $table->bigInteger('amount');

            $table->foreign(['condominium_id', 'budget_id'])->references(['condominium_id', 'id'])->on('budgets')->cascadeOnDelete();
            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->unique(['budget_id', 'account_id', 'month']);
        });

        DB::statement('ALTER TABLE budget_lines ADD CONSTRAINT budget_lines_month_check CHECK (month BETWEEN 1 AND 12)');
        DB::statement('ALTER TABLE budget_lines ADD CONSTRAINT budget_lines_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('budgets');
    }
};
