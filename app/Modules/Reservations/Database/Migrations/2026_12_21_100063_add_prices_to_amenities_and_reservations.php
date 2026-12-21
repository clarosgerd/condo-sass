<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RP1 (RES-08): un área se puede cobrar por uso. Montos en centavos.
 *
 * - En el área: precio de uso, cuánto de ese precio se paga para reservar, garantía, cuántos días antes
 *   del uso vencen el saldo y la garantía, y con cuántos días de anticipación se devuelve la reserva si
 *   el residente cancela.
 * - En la reserva se copian al pedirla: si el área cambia de precio, la reserva sigue con el suyo.
 * - Estado nuevo "esperando pago": ocupa el horario igual que pendiente y aprobada, así que la
 *   restricción de solapes se rehace con él.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('amenities', function (Blueprint $table): void {
            $table->unsignedInteger('price')->default(0);
            $table->unsignedInteger('booking_amount')->default(0);
            $table->unsignedInteger('deposit')->default(0);
            $table->unsignedSmallInteger('balance_due_days')->default(0);
            $table->unsignedSmallInteger('refund_notice_days')->default(0);
        });

        DB::statement('ALTER TABLE amenities ADD CONSTRAINT amenities_prices_check CHECK (
            price >= 0 AND deposit >= 0 AND booking_amount >= 0 AND booking_amount <= price
            AND (price = 0 OR booking_amount > 0)
        )');

        Schema::table('reservations', function (Blueprint $table): void {
            $table->unsignedInteger('price')->default(0);
            $table->unsignedInteger('booking_amount')->default(0);
            $table->unsignedInteger('deposit')->default(0);
            $table->unsignedSmallInteger('balance_due_days')->default(0);
            $table->unsignedSmallInteger('refund_notice_days')->default(0);
            $table->foreignId('payment_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('payment_confirmed_at')->nullable();
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_prices_check CHECK (booking_amount <= price)');
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_status_check');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('pending', 'awaiting_payment', 'approved', 'rejected', 'cancelled'))");
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_no_overlap');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_no_overlap EXCLUDE USING gist (
            amenity_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&
        ) WHERE (status IN ('pending', 'awaiting_payment', 'approved'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE reservations SET status = 'approved' WHERE status = 'awaiting_payment'");
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_no_overlap');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_no_overlap EXCLUDE USING gist (
            amenity_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&
        ) WHERE (status IN ('pending', 'approved'))");
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_status_check');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))");
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_prices_check');

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_confirmed_by');
            $table->dropColumn(['price', 'booking_amount', 'deposit', 'balance_due_days', 'refund_notice_days', 'payment_confirmed_at']);
        });

        DB::statement('ALTER TABLE amenities DROP CONSTRAINT amenities_prices_check');

        Schema::table('amenities', function (Blueprint $table): void {
            $table->dropColumn(['price', 'booking_amount', 'deposit', 'balance_due_days', 'refund_notice_days']);
        });
    }
};
