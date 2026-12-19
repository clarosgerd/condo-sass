<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use Carbon\CarbonImmutable;

/**
 * Lo que muestran de una invitación "Mis visitas" (N1) y la pantalla de la administración (O3).
 */
final class InvitationView
{
    public function __construct(
        private readonly DescribeUnits $units,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * @return array{id: int, name: string, type_label: string, unit: string|null, valid_from: string, valid_until: string, max_uses: int, uses: int, status: string, status_label: string, is_open: bool}
     */
    public function row(VisitInvitation $invitation, ?string $unit): array
    {
        $status = $invitation->status();

        return [
            'id' => $invitation->id,
            'name' => $invitation->name,
            'type_label' => $invitation->type->label(),
            'unit' => $unit,
            'valid_from' => $invitation->valid_from->toIso8601String(),
            'valid_until' => $invitation->valid_until->toIso8601String(),
            'max_uses' => $invitation->max_uses,
            'uses' => $invitation->uses,
            'status' => $status->value,
            'status_label' => $status->label(),
            'is_open' => $status->isOpen(),
        ];
    }

    /**
     * La invitación completa con lo que se comparte (null si ya no sirve). Solo para quien la puede
     * compartir: lleva el QR y el código.
     *
     * @return array{invitation: array<string, mixed>, condominium: string, share: array{url: string, code: string, qr: string}|null}
     */
    public function detail(VisitInvitation $invitation): array
    {
        $unit = $this->units->handle([$invitation->unit_id])[$invitation->unit_id]['code'] ?? null;
        $url = route('visits.invitation', $invitation->token());

        return [
            'invitation' => [
                ...$this->row($invitation, $unit),
                'document' => $invitation->document,
                'plate' => $invitation->plate,
                'instructions' => $invitation->instructions,
            ],
            'condominium' => $this->condominium->handle()['name'],
            'share' => $invitation->status()->isOpen() ? [
                'url' => $url,
                'code' => $invitation->formattedCode(),
                'qr' => InvitationQr::dataUri($url),
            ] : null,
        ];
    }

    /**
     * El período que propone el formulario: de ahora a la medianoche. Hora del condominio, como la
     * espera <input type="datetime-local">.
     *
     * @return array{valid_from: string, valid_until: string}
     */
    public function defaults(): array
    {
        $now = CarbonImmutable::now($this->condominium->handle()['timezone']);

        return [
            'valid_from' => $now->format('Y-m-d\TH:i'),
            'valid_until' => $now->endOfDay()->format('Y-m-d\TH:i'),
        ];
    }
}
