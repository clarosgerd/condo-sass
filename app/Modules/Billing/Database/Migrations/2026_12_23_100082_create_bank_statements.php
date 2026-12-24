<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * CO1 (CON-01): los extractos del banco de cada cuenta bancaria (una caja de tipo banco).
 *
 * - treasuries.statement_mapping: qué columna del archivo es cada dato, para la próxima vez.
 * - bank_statements: un archivo importado, con el rango de fechas y el saldo inicial y final que
 *   dice el banco. El archivo queda guardado.
 * - bank_statement_lines: cada movimiento del banco, con signo (crédito +, débito −). Una línea ya
 *   importada en la misma cuenta (misma fecha, monto, detalle y referencia) no se repite: la huella
 *   más el número de vez que aparece en el archivo es única por cuenta. El estado es para el cruce
 *   (CO2); por ahora todas quedan por revisar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('treasuries', function (Blueprint $table) {
            $table->jsonb('statement_mapping')->nullable()->after('is_active');
        });

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('treasury_id');
            $table->date('period_from');
            $table->date('period_to');
            $table->bigInteger('opening_balance');
            $table->bigInteger('closing_balance');
            // La suma de todos los movimientos del archivo (también los repetidos): saldo inicial + esto
            // tiene que dar el saldo final.
            $table->bigInteger('movements_total');
            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedInteger('rows_read');
            $table->unsignedInteger('duplicates');
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'treasury_id'])->references(['condominium_id', 'id'])->on('treasuries')->restrictOnDelete();
            $table->index(['condominium_id', 'treasury_id', 'period_to']);
        });

        DB::statement('ALTER TABLE bank_statements ADD CONSTRAINT bank_statements_period_check CHECK (period_to >= period_from)');

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('treasury_id');
            $table->unsignedBigInteger('bank_statement_id');
            $table->unsignedInteger('row');
            $table->date('posted_on');
            $table->string('description', 500);
            $table->string('reference', 100)->nullable();
            $table->bigInteger('amount');
            $table->bigInteger('balance')->nullable();
            $table->string('fingerprint', 64);
            $table->unsignedSmallInteger('occurrence');
            $table->string('status', 12)->default('pending');
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'treasury_id'])->references(['condominium_id', 'id'])->on('treasuries')->restrictOnDelete();
            $table->foreign(['condominium_id', 'bank_statement_id'])->references(['condominium_id', 'id'])->on('bank_statements')->cascadeOnDelete();
            $table->unique(['treasury_id', 'fingerprint', 'occurrence']);
            $table->index(['condominium_id', 'treasury_id', 'posted_on']);
        });

        DB::statement('ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_amount_check CHECK (amount <> 0)');
        DB::statement("ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_status_check CHECK (status IN ('pending', 'proposed', 'matched', 'registered', 'ignored'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
        Schema::table('treasuries', function (Blueprint $table) {
            $table->dropColumn('statement_mapping');
        });
    }
};
