<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PL2 (doc 21): la cuenta de la cuota ordinaria. Lo que se emite en ella por la generación mensual es
 * la base del cobro por uso de la plataforma. Solo una cuenta de ingreso puede serlo; EXPEN, la de
 * sistema, viene marcada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->boolean('is_ordinary')->default(false);
        });

        DB::statement("UPDATE accounts SET is_ordinary = true WHERE code = 'EXPEN' AND is_system AND type = 'income'");
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_ordinary_check CHECK (NOT is_ordinary OR type = 'income')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE accounts DROP CONSTRAINT IF EXISTS accounts_ordinary_check');

        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn('is_ordinary');
        });
    }
};
