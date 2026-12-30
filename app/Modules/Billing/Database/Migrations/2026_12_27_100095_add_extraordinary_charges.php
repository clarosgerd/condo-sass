<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PL1 (doc 21): cuotas extraordinarias con concepto, monto y fecha límite propios.
 *
 * - charge_batches: una emisión extraordinaria guarda su concepto, su vencimiento y cómo se calculó
 *   (monto fijo por vivienda o un total repartido por alícuota). En los lotes periódicos quedan null.
 * - charges.extraordinary: el cargo salió de una emisión extraordinaria. El índice de los periódicos
 *   (uno por vivienda, cuenta y mes) los deja afuera; los extraordinarios tienen el suyo, por
 *   vivienda, cuenta, mes y concepto: dos cuotas distintas en el mismo mes conviven, y repetir la
 *   misma no la duplica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charge_batches', function (Blueprint $table): void {
            $table->string('concept', 120)->nullable();
            $table->date('due_date')->nullable();
            $table->string('method', 10)->nullable();
            // fixed: centavos por vivienda; aliquot: centavos del total a repartir.
            $table->bigInteger('amount')->nullable();
        });

        DB::statement("ALTER TABLE charge_batches ADD CONSTRAINT charge_batches_extraordinary_check CHECK (
            (concept IS NULL AND due_date IS NULL AND method IS NULL AND amount IS NULL)
            OR (concept IS NOT NULL AND due_date IS NOT NULL AND method IN ('fixed', 'aliquot') AND amount > 0)
        )");

        Schema::table('charges', function (Blueprint $table): void {
            $table->boolean('extraordinary')->default(false);
        });

        DB::statement('ALTER TABLE charges ADD CONSTRAINT charges_extraordinary_check CHECK (NOT extraordinary OR charge_batch_id IS NOT NULL)');
        DB::statement('DROP INDEX charges_periodic_unique');
        DB::statement("CREATE UNIQUE INDEX charges_periodic_unique ON charges (unit_id, account_id, period) WHERE charge_batch_id IS NOT NULL AND status <> 'void' AND NOT extraordinary");
        DB::statement("CREATE UNIQUE INDEX charges_extraordinary_unique ON charges (unit_id, account_id, period, lower(concept)) WHERE extraordinary AND status <> 'void'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS charges_extraordinary_unique');
        DB::statement('DROP INDEX charges_periodic_unique');
        DB::statement("CREATE UNIQUE INDEX charges_periodic_unique ON charges (unit_id, account_id, period) WHERE charge_batch_id IS NOT NULL AND status <> 'void'");
        DB::statement('ALTER TABLE charges DROP CONSTRAINT IF EXISTS charges_extraordinary_check');

        Schema::table('charges', function (Blueprint $table): void {
            $table->dropColumn('extraordinary');
        });

        DB::statement('ALTER TABLE charge_batches DROP CONSTRAINT IF EXISTS charge_batches_extraordinary_check');

        Schema::table('charge_batches', function (Blueprint $table): void {
            $table->dropColumn(['concept', 'due_date', 'method', 'amount']);
        });
    }
};
