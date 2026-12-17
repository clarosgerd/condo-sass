<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * G3 (BIL-08): solicitudes de pago de los residentes y la cuenta bancaria del condominio.
 *
 * - bank_accounts: una por condominio; es lo que el residente ve para transferir o depositar.
 * - payment_requests: el residente avisa que pagó y sube el comprobante. La administración aprueba
 *   (se crea el abono, G1) o rechaza con motivo. Los checks atan cada estado a sus datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->unique()->constrained('condominiums')->restrictOnDelete();
            $table->string('bank_name', 100);
            $table->string('account_type', 50)->nullable();
            $table->string('account_number', 50);
            $table->string('holder_name', 150);
            $table->string('holder_document', 30)->nullable();
            $table->string('instructions', 500)->nullable();
            $table->timestampsTz();
        });

        Schema::create('payment_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('unit_id');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 20);
            $table->bigInteger('amount');
            $table->date('paid_on');
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('receipt_path');
            $table->string('receipt_name');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->unsignedBigInteger('payment_id')->nullable()->unique();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['condominium_id', 'payment_id'])->references(['condominium_id', 'id'])->on('payments')->restrictOnDelete();
            $table->index(['condominium_id', 'status', 'created_at']);
            $table->index(['condominium_id', 'submitted_by']);
        });

        // Un residente no paga en efectivo a distancia.
        DB::statement("ALTER TABLE payment_requests ADD CONSTRAINT payment_requests_method_check CHECK (method IN ('transfer', 'deposit'))");
        DB::statement('ALTER TABLE payment_requests ADD CONSTRAINT payment_requests_amount_check CHECK (amount > 0)');
        DB::statement(<<<'SQL'
            ALTER TABLE payment_requests ADD CONSTRAINT payment_requests_status_check CHECK (
                (status = 'pending' AND reviewed_at IS NULL AND payment_id IS NULL AND rejection_reason IS NULL)
                OR (status = 'approved' AND reviewed_at IS NOT NULL AND payment_id IS NOT NULL AND rejection_reason IS NULL)
                OR (status = 'rejected' AND reviewed_at IS NOT NULL AND payment_id IS NULL AND rejection_reason IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_requests');
        Schema::dropIfExists('bank_accounts');
    }
};
