<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * CO2 (CON-02 … CON-04): el cruce de cada línea del extracto con los movimientos del sistema.
 *
 * - bank_statement_matches: qué movimientos (abono, reintegro, egreso o traspaso) explican una
 *   línea, con su monto con signo visto desde la cuenta. Una línea puede tener varios; un
 *   movimiento va a una sola línea por cuenta (un traspaso entre dos cuentas bancarias aparece en
 *   el extracto de cada una). Una propuesta del sistema también es una fila, con la línea en
 *   «proposed».
 * - bank_statement_lines: la nota obligatoria de «no corresponde», quién resolvió la línea y cuándo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $table) {
            $table->string('note', 255)->nullable()->after('status');
            $table->foreignId('resolved_by')->nullable()->after('note')->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable()->after('resolved_by');
            $table->unique(['condominium_id', 'id']);
        });

        Schema::create('bank_statement_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('treasury_id');
            $table->unsignedBigInteger('bank_statement_line_id');
            $table->string('movement_type', 10);
            $table->unsignedBigInteger('movement_id');
            $table->bigInteger('amount');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'treasury_id'])->references(['condominium_id', 'id'])->on('treasuries')->restrictOnDelete();
            $table->foreign(['condominium_id', 'bank_statement_line_id'])->references(['condominium_id', 'id'])->on('bank_statement_lines')->cascadeOnDelete();
            $table->unique(['treasury_id', 'movement_type', 'movement_id']);
            $table->index(['condominium_id', 'bank_statement_line_id']);
        });

        DB::statement("ALTER TABLE bank_statement_matches ADD CONSTRAINT bank_statement_matches_type_check CHECK (movement_type IN ('payment', 'refund', 'expense', 'transfer'))");
        DB::statement('ALTER TABLE bank_statement_matches ADD CONSTRAINT bank_statement_matches_amount_check CHECK (amount <> 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_matches');
        Schema::table('bank_statement_lines', function (Blueprint $table) {
            $table->dropUnique(['condominium_id', 'id']);
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['note', 'resolved_at']);
        });
    }
};
