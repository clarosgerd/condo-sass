<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * W2 (PAY-05): qué decidió la administración con un pago en revisión: aplicarlo (applied), devolverlo
 * (refund) y, cuando la plata ya se devolvió, refunded. El cobro sigue en `mismatch`: así se sabe que
 * no se registró solo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_intents', function (Blueprint $table): void {
            $table->string('resolution', 20)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->string('resolution_note', 255)->nullable();
            $table->date('refunded_on')->nullable();
            $table->string('refund_reference', 100)->nullable();

            $table->index(['condominium_id', 'paid_at']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE payment_intents ADD CONSTRAINT payment_intents_resolution_check CHECK (
                (resolution IS NULL AND resolved_at IS NULL AND refunded_on IS NULL)
                OR (status = 'mismatch' AND resolved_at IS NOT NULL AND (
                    (resolution = 'applied' AND refunded_on IS NULL)
                    OR (resolution = 'refund' AND refunded_on IS NULL AND resolution_note IS NOT NULL)
                    OR (resolution = 'refunded' AND refunded_on IS NOT NULL AND resolution_note IS NOT NULL)
                ))
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payment_intents DROP CONSTRAINT payment_intents_resolution_check');
        Schema::table('payment_intents', function (Blueprint $table): void {
            $table->dropIndex(['condominium_id', 'paid_at']);
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['resolution', 'resolved_at', 'resolution_note', 'refunded_on', 'refund_reference']);
        });
    }
};
