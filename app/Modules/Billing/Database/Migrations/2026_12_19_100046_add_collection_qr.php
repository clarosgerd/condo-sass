<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bloque U: el QR propio del condominio, la imagen que generó en su banco. Va con la cuenta bancaria.
 * Se suma la forma de pago "qr".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table): void {
            $table->string('qr_path')->nullable();
            $table->date('qr_expires_on')->nullable();
            $table->timestampTz('qr_expiry_notified_at')->nullable();
        });
        DB::statement('ALTER TABLE bank_accounts ADD CONSTRAINT bank_accounts_qr_check CHECK (qr_path IS NOT NULL OR (qr_expires_on IS NULL AND qr_expiry_notified_at IS NULL))');

        $this->methods("'cash', 'transfer', 'deposit', 'qr'", "'transfer', 'deposit', 'qr'");
    }

    public function down(): void
    {
        // Lo pagado por QR era una transferencia: sin la forma de pago, queda como tal.
        foreach (['payments', 'refunds', 'payment_requests'] as $table) {
            DB::table($table)->where('method', 'qr')->update(['method' => 'transfer']);
        }
        $this->methods("'cash', 'transfer', 'deposit'", "'transfer', 'deposit'");

        DB::statement('ALTER TABLE bank_accounts DROP CONSTRAINT bank_accounts_qr_check');
        Schema::table('bank_accounts', fn (Blueprint $table) => $table->dropColumn(['qr_path', 'qr_expires_on', 'qr_expiry_notified_at']));
    }

    private function methods(string $all, string $remote): void
    {
        foreach (['payments' => $all, 'refunds' => $all, 'payment_requests' => $remote] as $table => $values) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_method_check");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_method_check CHECK (method IN ({$values}))");
        }
    }
};
