<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * CO3 (CON-06, D-08): la regla de los gastos bancarios de cada cuenta bancaria. Los débitos del
 * extracto con una de estas palabras se cargan solos como egreso de esta cuenta. Sin cuenta elegida,
 * van a «Gastos bancarios» (cuenta de sistema, se crea al usarla); sin palabras guardadas (null) valen
 * las de siempre, y una lista vacía apaga la regla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('treasuries', function (Blueprint $table) {
            $table->unsignedBigInteger('bank_fee_account_id')->nullable()->after('statement_mapping');
            $table->jsonb('bank_fee_words')->nullable()->after('bank_fee_account_id');

            $table->foreign(['condominium_id', 'bank_fee_account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('treasuries', function (Blueprint $table) {
            $table->dropForeign(['condominium_id', 'bank_fee_account_id']);
            $table->dropColumn(['bank_fee_account_id', 'bank_fee_words']);
        });
    }
};
