<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RP4 (RES-08): después del uso, la administración cierra la garantía: la devuelve o la retiene entera,
 * con motivo. Mientras no se cierra, `deposit_outcome` es null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->string('deposit_outcome', 10)->nullable();
            $table->string('deposit_note', 500)->nullable();
            $table->foreignId('deposit_closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('deposit_closed_at')->nullable();
        });

        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_deposit_outcome_check CHECK (deposit_outcome IS NULL OR deposit_outcome IN ('returned', 'kept'))");
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_deposit_kept_note_check CHECK (deposit_outcome IS DISTINCT FROM 'kept' OR deposit_note IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_deposit_kept_note_check');
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_deposit_outcome_check');

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('deposit_closed_by');
            $table->dropColumn(['deposit_outcome', 'deposit_note', 'deposit_closed_at']);
        });
    }
};
