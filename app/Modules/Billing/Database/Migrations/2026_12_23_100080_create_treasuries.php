<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * CJ1 (CAJ-01 … CAJ-04): las cajas, dónde está la plata del condominio.
 *
 * - treasuries: la caja de efectivo (una por condominio) y las cuentas bancarias. La de cobro, la que
 *   ven los residentes, se enlaza con bank_accounts; las demás son solo de la administración. Saldo
 *   inicial con su fecha (D-07: lo carga la administración); sin fecha, sin saldo inicial.
 * - payments, expenses y refunds dicen su caja. Lo ya cargado se asigna como la propuesta: efectivo a
 *   la caja de efectivo; lo demás a la cuenta bancaria (la de cobro o, si no hay, una «Cuenta
 *   bancaria» que se crea para eso).
 * - treasury_transfers: los traspasos entre cajas (depositar efectivo, retirar). Se anulan con motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasuries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('kind', 10);
            $table->string('name', 100);
            // La cuenta de cobro (otro registro de Billing, del mismo condominio).
            $table->foreignId('bank_account_id')->nullable()->unique()->constrained('bank_accounts')->restrictOnDelete();
            $table->bigInteger('opening_balance')->default(0);
            $table->date('opening_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
        });

        DB::statement("ALTER TABLE treasuries ADD CONSTRAINT treasuries_kind_check CHECK (kind IN ('cash', 'bank'))");
        DB::statement("ALTER TABLE treasuries ADD CONSTRAINT treasuries_bank_account_check CHECK (bank_account_id IS NULL OR kind = 'bank')");
        DB::statement('ALTER TABLE treasuries ADD CONSTRAINT treasuries_opening_check CHECK (opening_on IS NOT NULL OR opening_balance = 0)');
        DB::statement("CREATE UNIQUE INDEX treasuries_one_cash ON treasuries (condominium_id) WHERE kind = 'cash'");

        DB::statement("INSERT INTO treasuries (condominium_id, kind, name, created_at, updated_at) SELECT id, 'cash', 'Caja de efectivo', now(), now() FROM condominiums");
        DB::statement("INSERT INTO treasuries (condominium_id, kind, name, bank_account_id, created_at, updated_at) SELECT condominium_id, 'bank', left(bank_name || ' · cuenta de cobro', 100), id, now(), now() FROM bank_accounts");
        DB::statement(<<<'SQL'
            INSERT INTO treasuries (condominium_id, kind, name, created_at, updated_at)
            SELECT c.id, 'bank', 'Cuenta bancaria', now(), now() FROM condominiums c
            WHERE NOT EXISTS (SELECT 1 FROM bank_accounts b WHERE b.condominium_id = c.id)
              AND (EXISTS (SELECT 1 FROM payments p WHERE p.condominium_id = c.id AND p.method <> 'cash')
                OR EXISTS (SELECT 1 FROM expenses e WHERE e.condominium_id = c.id AND e.method <> 'cash')
                OR EXISTS (SELECT 1 FROM refunds r WHERE r.condominium_id = c.id AND r.method <> 'cash'))
            SQL);

        foreach (['payments', 'expenses', 'refunds'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('treasury_id')->nullable();
                $blueprint->index(['condominium_id', 'treasury_id']);
            });

            DB::statement(<<<SQL
                UPDATE {$table} m SET treasury_id = t.id FROM treasuries t
                WHERE t.condominium_id = m.condominium_id
                  AND ((m.method = 'cash' AND t.kind = 'cash') OR (m.method <> 'cash' AND t.kind = 'bank'))
                SQL);
            DB::statement("ALTER TABLE {$table} ALTER COLUMN treasury_id SET NOT NULL");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_treasury_foreign FOREIGN KEY (condominium_id, treasury_id) REFERENCES treasuries (condominium_id, id) ON DELETE RESTRICT");
        }

        Schema::create('treasury_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('from_treasury_id');
            $table->unsignedBigInteger('to_treasury_id');
            $table->bigInteger('amount');
            $table->date('transferred_on');
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'from_treasury_id'])->references(['condominium_id', 'id'])->on('treasuries')->restrictOnDelete();
            $table->foreign(['condominium_id', 'to_treasury_id'])->references(['condominium_id', 'id'])->on('treasuries')->restrictOnDelete();
            $table->index(['condominium_id', 'transferred_on']);
        });

        DB::statement('ALTER TABLE treasury_transfers ADD CONSTRAINT treasury_transfers_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE treasury_transfers ADD CONSTRAINT treasury_transfers_distinct_check CHECK (from_treasury_id <> to_treasury_id)');
        DB::statement('ALTER TABLE treasury_transfers ADD CONSTRAINT treasury_transfers_void_check CHECK ((voided_at IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND void_reason IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_transfers');

        foreach (['payments', 'expenses', 'refunds'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_treasury_foreign");
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropIndex(['condominium_id', 'treasury_id']);
                $blueprint->dropColumn('treasury_id');
            });
        }

        Schema::dropIfExists('treasuries');
    }
};
