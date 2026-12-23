<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * FO1 (FON-01 … FON-05): los fondos, partes del saldo del condominio apartadas para un fin. No son
 * cuentas bancarias: la plata puede estar en cualquier caja.
 *
 * - funds: nombre, meta opcional y saldo inicial a la fecha en que arranca el fondo.
 * - fund_accounts: las cuentas de ingreso que lo alimentan, con desde cuándo y hasta cuándo, así
 *   sacar o agregar una cuenta no cambia lo que ya entró. Una cuenta alimenta a un solo fondo a la vez.
 * - expenses.fund_id: el egreso pagado con un fondo.
 * - fund_transfers: lo que se aparta del saldo libre al fondo (in) o vuelve (out), con motivo. Se
 *   anulan con motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->bigInteger('target')->nullable();
            $table->bigInteger('opening_balance')->default(0);
            $table->date('starts_on');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->unique(['condominium_id', 'name']);
        });

        DB::statement('ALTER TABLE funds ADD CONSTRAINT funds_target_check CHECK (target IS NULL OR target > 0)');
        DB::statement('ALTER TABLE funds ADD CONSTRAINT funds_opening_check CHECK (opening_balance >= 0)');

        Schema::create('fund_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('fund_id');
            $table->unsignedBigInteger('account_id');
            // Cuenta lo cobrado desde `since` (incluido) y hasta antes de `until`.
            $table->date('since');
            $table->date('until')->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'fund_id'])->references(['condominium_id', 'id'])->on('funds')->cascadeOnDelete();
            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->index(['condominium_id', 'fund_id']);
        });

        DB::statement('ALTER TABLE fund_accounts ADD CONSTRAINT fund_accounts_dates_check CHECK (until IS NULL OR until > since)');
        DB::statement('CREATE UNIQUE INDEX fund_accounts_one_open ON fund_accounts (account_id) WHERE until IS NULL');

        Schema::table('expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('fund_id')->nullable()->after('treasury_id');
            $table->index(['condominium_id', 'fund_id']);
        });
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_fund_foreign FOREIGN KEY (condominium_id, fund_id) REFERENCES funds (condominium_id, id) ON DELETE RESTRICT');

        Schema::create('fund_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('fund_id');
            $table->string('direction', 3);
            $table->bigInteger('amount');
            $table->date('transferred_on');
            $table->string('reason', 500);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'fund_id'])->references(['condominium_id', 'id'])->on('funds')->restrictOnDelete();
            $table->index(['condominium_id', 'transferred_on']);
        });

        DB::statement("ALTER TABLE fund_transfers ADD CONSTRAINT fund_transfers_direction_check CHECK (direction IN ('in', 'out'))");
        DB::statement('ALTER TABLE fund_transfers ADD CONSTRAINT fund_transfers_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE fund_transfers ADD CONSTRAINT fund_transfers_void_check CHECK ((voided_at IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND void_reason IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('fund_transfers');
        DB::statement('ALTER TABLE expenses DROP CONSTRAINT expenses_fund_foreign');
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['condominium_id', 'fund_id']);
            $table->dropColumn('fund_id');
        });
        Schema::dropIfExists('fund_accounts');
        Schema::dropIfExists('funds');
    }
};
