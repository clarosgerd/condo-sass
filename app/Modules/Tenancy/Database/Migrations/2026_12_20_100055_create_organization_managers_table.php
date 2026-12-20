<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * X1: quién responde por una administradora ante la plataforma. Ve su plan, sus cobros y sus pagos. No
 * da acceso a ningún condominio: eso sigue siendo la membresía.
 *
 * X2: el cobro por QR que originó un pago del plan. Único: un cobro se registra una sola vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_managers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampsTz();

            $table->unique(['organization_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->foreignId('payment_intent_id')->nullable()->unique()->constrained('payment_intents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_intent_id');
        });
        Schema::dropIfExists('organization_managers');
    }
};
