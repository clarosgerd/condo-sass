<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SP3 (doc 22): el libro sigue siendo de solo inserción, con una excepción: `plataforma:reiniciar-demo`
 * borra los asientos de la administradora Demo. Lo habilita solo para su transacción con
 * `set_config('app.purging', 'on', true)`. UPDATE y TRUNCATE siguen rechazados siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_entries_append_only() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' AND coalesce(current_setting('app.purging', true), '') = 'on' THEN
                    RETURN OLD;
                END IF;

                RAISE EXCEPTION 'ledger_entries es de solo inserción: % no está permitido', TG_OP
                    USING ERRCODE = 'restrict_violation';
            END;
            $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_entries_append_only() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'ledger_entries es de solo inserción: % no está permitido', TG_OP
                    USING ERRCODE = 'restrict_violation';
            END;
            $$;
            SQL);
    }
};
