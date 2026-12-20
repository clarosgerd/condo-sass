<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * W1 (PAY-02): el cobro por QR del que salió un abono. Único: un cobro no puede dejar dos abonos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('payment_intent_id')->nullable()->unique();
            $table->foreign(['condominium_id', 'payment_intent_id'])->references(['condominium_id', 'id'])->on('payment_intents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('payment_intent_id'));
    }
};
