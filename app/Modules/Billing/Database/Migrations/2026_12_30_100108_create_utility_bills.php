<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SP6 (doc 22): facturas y avisos de servicios leídos solos. Se sube el PDF o la foto, la cola lo
 * lee (texto del PDF y, si hace falta, IA) y queda con los datos sugeridos hasta que alguien lo
 * confirma: recién ahí se crean la lectura y el cargo de SP5. Nada se cobra sin verificar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('utility_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->string('status', 20)->default('pending');
            $table->string('method', 20)->nullable();
            $table->string('error', 300)->nullable();
            $table->jsonb('extracted')->nullable();
            $table->foreignId('utility_provider_id')->nullable()->constrained('utility_providers')->restrictOnDelete();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->string('supply_number', 60)->nullable();
            $table->date('period')->nullable();
            $table->decimal('previous', 12, 3)->nullable();
            $table->decimal('current', 12, 3)->nullable();
            $table->bigInteger('amount')->nullable();
            $table->date('due_date')->nullable();
            $table->foreignId('charge_id')->nullable()->constrained('charges')->restrictOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->index(['condominium_id', 'status']);
        });

        DB::statement("ALTER TABLE utility_bills ADD CONSTRAINT utility_bills_status_check CHECK (status IN ('pending', 'extracted', 'failed', 'verified', 'discarded'))");
        DB::statement("ALTER TABLE utility_bills ADD CONSTRAINT utility_bills_method_check CHECK (method IS NULL OR method IN ('native_pdf', 'ai', 'manual'))");
        DB::statement('ALTER TABLE utility_bills ADD CONSTRAINT utility_bills_amount_check CHECK (amount IS NULL OR amount >= 0)');
        DB::statement("ALTER TABLE utility_bills ADD CONSTRAINT utility_bills_verified_check CHECK (status <> 'verified' OR verified_at IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('utility_bills');
    }
};
