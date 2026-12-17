<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F1: libro de cobranza de solo inserción (02-arquitectura §6, ADR-05).
 *
 * - Un cargo genera un débito a la vivienda; un abono, un crédito; un reintegro, un débito.
 * - El saldo de una vivienda es la suma de sus asientos (débitos menos créditos).
 * - Nada se edita ni se borra: un trigger rechaza UPDATE, DELETE y TRUNCATE. Para corregir se inserta
 *   un contra-asiento con reversal_of, que es único (un asiento se anula una sola vez).
 * - Las claves foráneas no borran en cascada: un condominio, una vivienda o una cuenta con
 *   movimientos no se borra (se desactiva).
 *
 * Montos en centavos y siempre positivos: el sentido lo da direction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('unit_id');
            $table->unsignedBigInteger('account_id');
            $table->string('direction', 6);
            $table->bigInteger('amount');
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('reversal_of')->nullable()->unique();
            $table->string('description')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'reversal_of'])->references(['condominium_id', 'id'])->on('ledger_entries')->restrictOnDelete();

            $table->index(['condominium_id', 'unit_id', 'occurred_at']);
            $table->index(['source_type', 'source_id']);
        });

        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_direction_check CHECK (direction IN ('debit', 'credit'))");
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_source_check CHECK (source_type IN ('charge', 'payment', 'refund'))");
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_reversal_check CHECK (reversal_of IS NULL OR reversal_of <> id)');

        // OR REPLACE: migrate:fresh borra las tablas pero no las funciones, y la función quedaría de antes.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_entries_append_only() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'ledger_entries es de solo inserción: % no está permitido', TG_OP
                    USING ERRCODE = 'restrict_violation';
            END;
            $$;

            CREATE TRIGGER ledger_entries_no_update_delete
                BEFORE UPDATE OR DELETE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION ledger_entries_append_only();

            CREATE TRIGGER ledger_entries_no_truncate
                BEFORE TRUNCATE ON ledger_entries
                FOR EACH STATEMENT EXECUTE FUNCTION ledger_entries_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        DB::unprepared('DROP FUNCTION IF EXISTS ledger_entries_append_only()');
    }
};
