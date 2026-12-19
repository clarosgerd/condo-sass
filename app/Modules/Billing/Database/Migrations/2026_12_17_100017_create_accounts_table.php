<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E1 (BIL-01): catálogo de cuentas de cobranza por condominio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('name', 100);
            $table->string('type', 10)->default('income');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'code']);
            // Destino de las claves foráneas compuestas (condominium_id, account_id) de tarifas y cargos.
            $table->unique(['condominium_id', 'id']);
        });

        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_type_check CHECK (type IN ('income', 'expense'))");
        // Una cuenta de sistema no se desactiva.
        DB::statement('ALTER TABLE accounts ADD CONSTRAINT accounts_system_active_check CHECK (NOT is_system OR is_active)');
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
