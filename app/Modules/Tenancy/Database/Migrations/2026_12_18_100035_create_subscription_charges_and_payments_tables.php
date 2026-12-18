<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * J4 (PLT-04): facturación manual del SaaS a las administradoras. Un cobro por administradora y
 * mes (con el plan y las viviendas de ese momento) y los pagos que se registran contra su saldo.
 * No son de un condominio: es la cuenta de la plataforma con cada administradora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            // Primer día del mes que se cobra.
            $table->date('period');
            $table->string('plan_name', 60)->nullable();
            $table->unsignedInteger('billable_units');
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('BOB');
            $table->date('due_date');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'period']);
        });

        // Un cobro vigente por administradora y mes; anulado, se puede volver a cobrar.
        DB::statement('CREATE UNIQUE INDEX subscription_charges_period_unique ON subscription_charges (organization_id, period) WHERE voided_at IS NULL');
        DB::statement('ALTER TABLE subscription_charges ADD CONSTRAINT subscription_charges_period_check CHECK (EXTRACT(DAY FROM period) = 1)');
        DB::statement('ALTER TABLE subscription_charges ADD CONSTRAINT subscription_charges_amount_check CHECK (amount > 0)');

        Schema::create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('BOB');
            $table->date('paid_on');
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'paid_on']);
        });

        DB::statement("ALTER TABLE subscription_payments ADD CONSTRAINT subscription_payments_method_check CHECK (method IN ('transfer', 'deposit', 'qr', 'cash', 'other'))");
        DB::statement('ALTER TABLE subscription_payments ADD CONSTRAINT subscription_payments_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscription_charges');
    }
};
