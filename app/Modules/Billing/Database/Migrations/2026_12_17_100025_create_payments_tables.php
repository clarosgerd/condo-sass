<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * G1 (BIL-07): abonos de una vivienda y su asignación a cargos.
 *
 * - Un abono se asigna a los cargos abiertos más antiguos; lo que sobra queda a favor de la vivienda
 *   y se aplica solo a los cargos que lleguen después.
 * - Lo asignado de un abono nunca supera su monto, y lo cobrado de un cargo es la suma de sus
 *   asignaciones (charges.paid_amount, F5).
 * - Las claves foráneas no borran en cascada: es dinero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('unit_id');
            $table->string('method', 20);
            $table->bigInteger('amount');
            $table->date('paid_on');
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->unique(['condominium_id', 'id']);
            $table->index(['condominium_id', 'unit_id', 'paid_on']);
        });

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash', 'transfer', 'deposit'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)');

        Schema::create('payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('charge_id');
            $table->bigInteger('amount');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['condominium_id', 'payment_id'])->references(['condominium_id', 'id'])->on('payments')->restrictOnDelete();
            $table->foreign(['condominium_id', 'charge_id'])->references(['condominium_id', 'id'])->on('charges')->restrictOnDelete();
            // Un abono cubre un cargo de una vez: si alcanzó para una parte, se agotó ahí.
            $table->unique(['payment_id', 'charge_id']);
            $table->index('charge_id');
        });

        DB::statement('ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
    }
};
