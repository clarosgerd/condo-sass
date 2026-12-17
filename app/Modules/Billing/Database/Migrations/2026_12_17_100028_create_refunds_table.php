<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * G4 (BIL-10): reintegros. Devuelven a la vivienda parte de lo que un abono dejó a favor; cada uno
 * con su débito en el libro (03-modelo-de-datos.md §3).
 *
 * El reintegro sale siempre de un abono y de la misma vivienda (FK compuesta con unit_id). Que no
 * supere lo que el abono tiene a favor lo controla RegisterRefund, con el candado de la vivienda.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Para la FK compuesta: el abono de un reintegro es de su misma vivienda.
        Schema::table('payments', function (Blueprint $table) {
            $table->unique(['condominium_id', 'id', 'unit_id']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('unit_id');
            $table->unsignedBigInteger('payment_id');
            $table->string('method', 20);
            $table->bigInteger('amount');
            $table->date('refunded_on');
            $table->string('reason', 255);
            $table->string('reference', 100)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['condominium_id', 'payment_id', 'unit_id'])->references(['condominium_id', 'id', 'unit_id'])->on('payments')->restrictOnDelete();
            $table->index(['condominium_id', 'refunded_on']);
            $table->index('payment_id');
        });

        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_method_check CHECK (method IN ('cash', 'transfer', 'deposit'))");
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_reason_check CHECK (btrim(reason) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['condominium_id', 'id', 'unit_id']);
        });
    }
};
