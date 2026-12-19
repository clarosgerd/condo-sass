<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F3 (BIL-04): un cargo anulado queda visible, con cuándo, quién y por qué. Su asiento se revierte
 * con un contra-asiento en el libro (el cargo no se borra).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table): void {
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
        });

        // Anulado si y solo si tiene fecha y motivo de anulación.
        DB::statement("ALTER TABLE charges ADD CONSTRAINT charges_void_check CHECK ((status = 'void') = (voided_at IS NOT NULL AND void_reason IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE charges DROP CONSTRAINT IF EXISTS charges_void_check');

        Schema::table('charges', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason']);
        });
    }
};
