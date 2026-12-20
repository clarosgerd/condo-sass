<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * X4: una solicitud de registro se rechaza con un motivo, a mano o porque venció sin pago. Sin
 * `rejected_by` la rechazó el sistema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->timestampTz('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reject_reason', 255)->nullable();
        });
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT organizations_status_check');
        DB::statement(<<<'SQL'
            ALTER TABLE organizations ADD CONSTRAINT organizations_status_check CHECK (
                status IN ('active', 'suspended', 'pending', 'rejected')
                AND (status = 'rejected') = (rejected_at IS NOT NULL AND reject_reason IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT organizations_status_check');
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_status_check CHECK (status IN ('active', 'suspended', 'pending'))");
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['rejected_at', 'reject_reason']);
        });
    }
};
