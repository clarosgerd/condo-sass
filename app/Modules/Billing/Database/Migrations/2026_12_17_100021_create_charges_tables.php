<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F2 (BIL-03): cargos por vivienda y su generación por período.
 *
 * - accounts.due_day: día del mes en que vencen los cargos de la cuenta (decisión del 2026-12-16).
 *   Si el mes es más corto, vencen el último día.
 * - charge_batches: una corrida de "generar cargos" para una cuenta y un período.
 * - charges: lo que debe una vivienda por una cuenta en un período. Los periódicos (con lote) son
 *   únicos por vivienda, cuenta y período, salvo los anulados: repetir la generación no duplica.
 *
 * Como el libro, nada de esto se borra en cascada: el dinero se anula, no se borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->unsignedSmallInteger('due_day')->default(10);
        });
        DB::statement('ALTER TABLE accounts ADD CONSTRAINT accounts_due_day_check CHECK (due_day BETWEEN 1 AND 31)');

        Schema::create('charge_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->date('period');
            $table->unsignedInteger('charges_count');
            $table->bigInteger('total');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->unique(['condominium_id', 'id']);
            $table->index(['condominium_id', 'period']);
        });
        DB::statement('ALTER TABLE charge_batches ADD CONSTRAINT charge_batches_period_check CHECK (EXTRACT(DAY FROM period) = 1)');

        Schema::create('charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('charge_batch_id')->nullable();
            $table->unsignedBigInteger('unit_id');
            $table->unsignedBigInteger('account_id');
            $table->date('period');
            $table->string('concept', 150);
            $table->bigInteger('amount');
            $table->date('due_date');
            $table->string('status', 10)->default('pending');
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'charge_batch_id'])->references(['condominium_id', 'id'])->on('charge_batches')->restrictOnDelete();
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->unique(['condominium_id', 'id']);
            $table->index(['condominium_id', 'period', 'account_id']);
            $table->index(['condominium_id', 'unit_id', 'status']);
        });
        DB::statement('ALTER TABLE charges ADD CONSTRAINT charges_period_check CHECK (EXTRACT(DAY FROM period) = 1)');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT charges_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE charges ADD CONSTRAINT charges_status_check CHECK (status IN ('pending', 'partial', 'paid', 'void'))");
        // Idempotencia de la generación: un cargo periódico vigente por vivienda, cuenta y período.
        DB::statement("CREATE UNIQUE INDEX charges_periodic_unique ON charges (unit_id, account_id, period) WHERE charge_batch_id IS NOT NULL AND status <> 'void'");
    }

    public function down(): void
    {
        Schema::dropIfExists('charges');
        Schema::dropIfExists('charge_batches');
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn('due_day');
        });
    }
};
