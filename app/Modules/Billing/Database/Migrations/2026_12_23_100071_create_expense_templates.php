<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * EG2 (EGR-04): los gastos fijos del condominio (sueldos, servicios) y su carga mensual.
 *
 * - expense_templates: cada gasto fijo, con la cuenta, el proveedor, el monto y el día del mes que se
 *   proponen al cargarlo. No genera nada solo: la administración revisa y confirma cada mes.
 * - expenses.template_id y expenses.period: de qué gasto fijo y de qué mes salió un egreso. Un gasto
 *   fijo se carga una vez por mes (índice único sin contar los anulados: si se anula, se puede volver
 *   a cargar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('description', 255);
            $table->bigInteger('amount');
            $table->string('method', 20);
            $table->unsignedSmallInteger('day')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['condominium_id', 'supplier_id'])->references(['condominium_id', 'id'])->on('suppliers')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE expense_templates ADD CONSTRAINT expense_templates_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE expense_templates ADD CONSTRAINT expense_templates_day_check CHECK (day BETWEEN 1 AND 31)');
        DB::statement("ALTER TABLE expense_templates ADD CONSTRAINT expense_templates_method_check CHECK (method IN ('cash', 'transfer', 'check', 'qr'))");

        Schema::table('expenses', function (Blueprint $table) {
            // Si se borra el gasto fijo, sus egresos quedan (sin el vínculo).
            $table->foreignId('template_id')->nullable()->after('supplier_id')->constrained('expense_templates')->nullOnDelete();
            $table->date('period')->nullable()->after('template_id');
        });

        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_template_period_check CHECK ((template_id IS NULL) OR (period IS NOT NULL))');
        DB::statement('CREATE UNIQUE INDEX expenses_template_period_unique ON expenses (template_id, period) WHERE voided_at IS NULL AND template_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS expenses_template_period_unique');
        DB::statement('ALTER TABLE expenses DROP CONSTRAINT IF EXISTS expenses_template_period_check');

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
            $table->dropColumn('period');
        });

        Schema::dropIfExists('expense_templates');
    }
};
