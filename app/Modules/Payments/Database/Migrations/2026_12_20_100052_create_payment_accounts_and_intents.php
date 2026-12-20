<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V1 (PAY-01): cobros por QR.
 *
 * - payment_accounts: con qué se cobra. Es de un condominio o de la plataforma; una activa por dueño.
 * - payment_intents: cada QR. La base exige que su cuenta sea del mismo dueño: el dinero de uno nunca
 *   puede ir a la cuenta de otro.
 * - webhook_inbox: los avisos del proveedor, tal como llegaron.
 * - payment_simulations: lo que «sabe el banco» en el simulador (V2). En producción queda vacía.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->nullable()->constrained('condominiums')->restrictOnDelete();
            $table->boolean('is_platform')->default(false);
            $table->string('provider', 20);
            $table->text('credentials');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->unique(['id', 'is_platform']);
        });
        DB::statement('ALTER TABLE payment_accounts ADD CONSTRAINT payment_accounts_owner_check CHECK (is_platform = (condominium_id IS NULL))');
        DB::statement('CREATE UNIQUE INDEX payment_accounts_condominium_active ON payment_accounts (condominium_id) WHERE is_active AND NOT is_platform');
        DB::statement('CREATE UNIQUE INDEX payment_accounts_platform_active ON payment_accounts (is_platform) WHERE is_active AND is_platform');

        Schema::create('payment_intents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->nullable()->constrained('condominiums')->restrictOnDelete();
            $table->boolean('is_platform')->default(false);
            $table->unsignedBigInteger('account_id');
            $table->string('reference', 50)->unique();
            $table->string('provider_id', 100)->nullable();
            $table->string('purpose', 30);
            $table->jsonb('subject');
            $table->string('description', 30);
            $table->bigInteger('amount');
            $table->char('currency', 3)->default('BOB');
            $table->string('status', 20)->default('created');
            $table->string('review_reason', 20)->nullable();
            $table->text('qr_image')->nullable();
            $table->timestampTz('expires_at');
            $table->bigInteger('paid_amount')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'account_id'])->references(['condominium_id', 'id'])->on('payment_accounts')->restrictOnDelete();
            $table->foreign(['account_id', 'is_platform'])->references(['id', 'is_platform'])->on('payment_accounts')->restrictOnDelete();
            $table->index(['status', 'checked_at']);
        });
        DB::statement('ALTER TABLE payment_intents ADD CONSTRAINT payment_intents_owner_check CHECK (is_platform = (condominium_id IS NULL))');
        DB::statement('ALTER TABLE payment_intents ADD CONSTRAINT payment_intents_amount_check CHECK (amount > 0)');
        DB::statement(<<<'SQL'
            ALTER TABLE payment_intents ADD CONSTRAINT payment_intents_status_check CHECK (
                (status IN ('created', 'pending', 'expired', 'cancelled') AND paid_at IS NULL AND paid_amount IS NULL AND review_reason IS NULL)
                OR (status = 'paid' AND paid_at IS NOT NULL AND paid_amount = amount AND review_reason IS NULL)
                OR (status = 'mismatch' AND paid_at IS NOT NULL AND paid_amount IS NOT NULL AND review_reason IS NOT NULL)
            )
            SQL);

        Schema::create('webhook_inbox', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 20);
            $table->foreignId('intent_id')->constrained('payment_intents')->cascadeOnDelete();
            $table->text('body');
            $table->string('result', 20)->default('received');
            $table->string('error', 200)->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();

            $table->index('intent_id');
        });

        Schema::create('payment_simulations', function (Blueprint $table): void {
            $table->string('reference', 50)->primary();
            $table->string('state', 20);
            $table->bigInteger('amount');
            $table->timestampTz('paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_simulations');
        Schema::dropIfExists('webhook_inbox');
        Schema::dropIfExists('payment_intents');
        Schema::dropIfExists('payment_accounts');
    }
};
