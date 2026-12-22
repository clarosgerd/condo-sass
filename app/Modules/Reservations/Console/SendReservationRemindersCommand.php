<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Console;

use App\Modules\Reservations\Actions\SendReservationReminders;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Console\Command;

/**
 * RES-09: los recordatorios diarios de reservas de cada condominio. Correrlo de nuevo no repite avisos.
 */
final class SendReservationRemindersCommand extends Command
{
    protected $signature = 'reservas:recordar';

    protected $description = 'Recuerda a los residentes las reservas de mañana y el saldo o la garantía por vencer';

    public function handle(RunForEachCondominium $forEach, SendReservationReminders $send): int
    {
        $use = 0;
        $payment = 0;
        $forEach->handle(function () use ($send, &$use, &$payment): void {
            $sent = $send->handle();
            $use += $sent['use'];
            $payment += $sent['payment'];
        });

        $this->components->info(__('Recordatorios de uso: :use. De pago: :payment.', ['use' => $use, 'payment' => $payment]));

        return self::SUCCESS;
    }
}
