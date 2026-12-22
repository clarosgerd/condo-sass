<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * X3: una administradora se registra sola y queda `pending` hasta el alta. Teléfono y NIT, para
 * contactarla y facturarle. Los comprobantes de las transferencias que avisa los revisa el superadmin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->string('phone', 30)->nullable();
            $table->string('tax_id', 20)->nullable();
            $table->timestampTz('requested_at')->nullable();
        });
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_status_check CHECK (status IN ('active', 'suspended', 'pending'))");

        Schema::create('subscription_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('BOB');
            $table->date('paid_on');
            $table->string('reference', 100)->nullable();
            $table->string('receipt_path');
            $table->string('receipt_name');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('reject_reason', 255)->nullable();
            $table->foreignId('subscription_payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['organization_id', 'status']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE subscription_receipts ADD CONSTRAINT subscription_receipts_status_check CHECK (
                amount > 0 AND (
                    (status = 'pending' AND reviewed_at IS NULL AND subscription_payment_id IS NULL)
                    OR (status = 'approved' AND reviewed_at IS NOT NULL AND subscription_payment_id IS NOT NULL)
                    OR (status = 'rejected' AND reviewed_at IS NOT NULL AND reject_reason IS NOT NULL AND subscription_payment_id IS NULL)
                )
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_receipts');
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT organizations_status_check');
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn(['phone', 'tax_id', 'requested_at']);
        });
    }
};
