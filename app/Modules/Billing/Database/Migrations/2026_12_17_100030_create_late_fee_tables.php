<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * H2 (BIL-12): reglas de mora y las multas que generan.
 *
 * - late_fee_rules: una por cuenta. Pasados los días de gracia desde el vencimiento, un cargo
 *   impago de esa cuenta genera una multa (monto fijo o un porcentaje de lo que falta) como cargo
 *   aparte en otra cuenta (decisión de 1A).
 * - late_fees: qué cargo generó qué multa. Un cargo genera a lo sumo una (único en charge_id): el
 *   proceso diario se puede correr dos veces el mismo día sin duplicar multas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('late_fee_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('fee_account_id');
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->string('type', 10);
            // fixed: centavos; percent: centésimos de punto (250 = 2,5 %).
            $table->unsignedInteger('value');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'account_id']);
            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['condominium_id', 'fee_account_id'])->references(['condominium_id', 'id'])->on('accounts')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE late_fee_rules ADD CONSTRAINT late_fee_rules_type_check CHECK (type IN ('fixed', 'percent'))");
        DB::statement("ALTER TABLE late_fee_rules ADD CONSTRAINT late_fee_rules_value_check CHECK (value > 0 AND (type = 'fixed' OR value <= 10000))");
        DB::statement('ALTER TABLE late_fee_rules ADD CONSTRAINT late_fee_rules_grace_check CHECK (grace_days <= 90)');
        DB::statement('ALTER TABLE late_fee_rules ADD CONSTRAINT late_fee_rules_accounts_check CHECK (fee_account_id <> account_id)');

        Schema::create('late_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('charge_id')->unique();
            $table->unsignedBigInteger('fee_charge_id')->unique();
            $table->foreignId('rule_id')->nullable()->constrained('late_fee_rules')->nullOnDelete();
            $table->date('applied_on');
            $table->timestampTz('notified_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['condominium_id', 'charge_id'])->references(['condominium_id', 'id'])->on('charges')->restrictOnDelete();
            $table->foreign(['condominium_id', 'fee_charge_id'])->references(['condominium_id', 'id'])->on('charges')->restrictOnDelete();
            $table->index(['condominium_id', 'notified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('late_fees');
        Schema::dropIfExists('late_fee_rules');
    }
};
