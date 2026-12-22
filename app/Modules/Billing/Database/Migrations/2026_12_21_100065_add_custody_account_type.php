<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RP2: cuentas en custodia (la garantía de una reserva): se cargan, pero la plata no es del condominio.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE accounts DROP CONSTRAINT accounts_type_check');
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_type_check CHECK (type IN ('income', 'expense', 'custody'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE accounts SET type = 'income' WHERE type = 'custody'");
        DB::statement('ALTER TABLE accounts DROP CONSTRAINT accounts_type_check');
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_type_check CHECK (type IN ('income', 'expense'))");
    }
};
