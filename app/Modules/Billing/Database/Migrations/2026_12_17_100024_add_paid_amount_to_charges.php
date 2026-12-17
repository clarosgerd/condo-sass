<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F5 (BIL-06): lo cobrado de cada cargo, para el resumen por período y cuenta. Lo mueven los abonos
 * (G1); hasta entonces queda en 0. El check ata el monto cobrado al estado, así el resumen y el
 * estado del cargo no pueden contradecirse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table): void {
            $table->bigInteger('paid_amount')->default(0);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE charges ADD CONSTRAINT charges_paid_check CHECK (
                paid_amount >= 0 AND paid_amount <= amount AND (
                    (status IN ('pending', 'void') AND paid_amount = 0)
                    OR (status = 'partial' AND paid_amount > 0 AND paid_amount < amount)
                    OR (status = 'paid' AND paid_amount = amount)
                )
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE charges DROP CONSTRAINT IF EXISTS charges_paid_check');

        Schema::table('charges', function (Blueprint $table): void {
            $table->dropColumn('paid_amount');
        });
    }
};
