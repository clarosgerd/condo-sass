<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * EG1 (EGR-01..03, ACC-21): los gastos del condominio y su directorio de proveedores.
 *
 * - suppliers: del condominio. El nombre no se repite (sin distinguir mayúsculas). Con egresos no se
 *   borra: se desactiva.
 * - expenses: un gasto del condominio (no de una vivienda), en una cuenta de egreso. El número es un
 *   correlativo del condominio (Sequences). No se borra ni se edita: se anula con motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('nit', 20)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX suppliers_name_unique ON suppliers (condominium_id, lower(name))');

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->date('spent_on');
            $table->string('description', 255);
            $table->bigInteger('amount');
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            // Para el libro de compras del contador (REP-09). Opcionales.
            $table->string('invoice_number', 30)->nullable();
            $table->string('invoice_nit', 20)->nullable();
            $table->string('invoice_authorization', 100)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'number']);
            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['condominium_id', 'supplier_id'])->references(['condominium_id', 'id'])->on('suppliers')->restrictOnDelete();
            $table->index(['condominium_id', 'spent_on']);
        });

        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE expenses ADD CONSTRAINT expenses_method_check CHECK (method IN ('cash', 'transfer', 'check', 'qr'))");
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_void_check CHECK ((voided_at IS NULL) = (void_reason IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('suppliers');
    }
};
