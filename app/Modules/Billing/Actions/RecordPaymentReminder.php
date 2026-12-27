<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\PaymentReminder;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * WP1 (BIL-16): anota que se abrió WhatsApp con el recordatorio de deuda de una vivienda, con el
 * teléfono y lo que se debía. Si la vivienda ya no tiene nada vencido, o le falta el responsable o
 * su celular, no anota nada.
 */
final class RecordPaymentReminder
{
    public function __construct(private readonly BuildDebtReminders $reminders) {}

    public function handle(int $unitId, int $userId, CarbonImmutable $today): PaymentReminder
    {
        $reminder = $this->reminders->handle([$unitId], $today)[$unitId] ?? null;

        if ($reminder === null || $reminder['url'] === null || $reminder['phone'] === null) {
            throw ValidationException::withMessages(['reminder' => match ($reminder['missing'] ?? null) {
                'contact' => __('La vivienda no tiene responsable de pago.'),
                'phone' => __('El responsable de pago no tiene celular cargado.'),
                default => __('La vivienda no tiene deuda vencida.'),
            }]);
        }

        return PaymentReminder::query()->create([
            'unit_id' => $unitId,
            'recipient_id' => $reminder['recipient_id'],
            'sent_by' => $userId,
            'channel' => 'whatsapp',
            'phone' => $reminder['phone'],
            'overdue' => $reminder['overdue'],
            'debt' => $reminder['debt'],
        ]);
    }
}
