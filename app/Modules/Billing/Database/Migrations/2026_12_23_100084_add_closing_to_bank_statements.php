<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * CO2b (CON-05): la conciliación de un extracto se cierra cuando cuadra. `reconciliation` guarda los
 * números del cierre (saldo del sistema, en tránsito, lo que no corresponde) para que el reporte de
 * un extracto cerrado no cambie. Se reabre con motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_statements', function (Blueprint $table) {
            $table->timestampTz('closed_at')->nullable()->after('imported_by');
            $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            $table->jsonb('reconciliation')->nullable()->after('closed_by');
            $table->timestampTz('reopened_at')->nullable()->after('reconciliation');
            $table->foreignId('reopened_by')->nullable()->after('reopened_at')->constrained('users')->nullOnDelete();
            $table->string('reopen_reason', 255)->nullable()->after('reopened_by');
        });
    }

    public function down(): void
    {
        Schema::table('bank_statements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropConstrainedForeignId('reopened_by');
            $table->dropColumn(['closed_at', 'reconciliation', 'reopened_at', 'reopen_reason']);
        });
    }
};
