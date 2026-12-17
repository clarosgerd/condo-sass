<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * G2 (BIL-09): cada abono tiene un número de recibo correlativo por condominio. Es un recibo interno,
 * no una factura.
 *
 * El número sale de receipt_sequences dentro de la transacción del abono: la fila queda bloqueada
 * hasta que termina, así dos abonos a la vez no toman el mismo número, y si el abono falla el número
 * vuelve (no quedan saltos). No se usa una SEQUENCE de Postgres porque esas no vuelven atrás.
 *
 * Los abonos que ya existen se numeran por orden de registro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_sequences', function (Blueprint $table): void {
            $table->foreignId('condominium_id')->primary()->constrained('condominiums')->restrictOnDelete();
            $table->bigInteger('last_number')->default(0);
        });

        DB::statement('ALTER TABLE receipt_sequences ADD CONSTRAINT receipt_sequences_last_number_check CHECK (last_number >= 0)');

        Schema::table('payments', function (Blueprint $table): void {
            $table->bigInteger('receipt_number')->nullable();
        });

        DB::statement(<<<'SQL'
            UPDATE payments SET receipt_number = numbered.n
            FROM (SELECT id, row_number() OVER (PARTITION BY condominium_id ORDER BY id) AS n FROM payments) AS numbered
            WHERE payments.id = numbered.id
            SQL);
        DB::statement(<<<'SQL'
            INSERT INTO receipt_sequences (condominium_id, last_number)
            SELECT condominium_id, max(receipt_number) FROM payments GROUP BY condominium_id
            SQL);

        DB::statement('ALTER TABLE payments ALTER COLUMN receipt_number SET NOT NULL');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_receipt_number_check CHECK (receipt_number > 0)');

        Schema::table('payments', function (Blueprint $table): void {
            $table->unique(['condominium_id', 'receipt_number']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique(['condominium_id', 'receipt_number']);
        });
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_receipt_number_check');

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('receipt_number');
        });

        Schema::dropIfExists('receipt_sequences');
    }
};
