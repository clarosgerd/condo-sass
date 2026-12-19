<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\InvitationStatus;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Support\InvitationToken;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Illuminate\Validation\ValidationException;

/**
 * O1 (ACC-10): la invitación que se presenta en portería, por lo que leyó la cámara (la URL o el
 * token) o por el código escrito. Solo del condominio activo y solo si deja entrar ahora; si no,
 * falla con el motivo para que el guardia lo explique. Siempre puede registrar el ingreso a mano.
 */
final class FindVisitInvitation
{
    public function __construct(
        private readonly ListResidentUnits $residentUnits,
        private readonly DescribeActiveCondominium $condominium,
        private readonly DescribeUnits $units,
    ) {}

    /**
     * @param  bool  $lock  bloquea la fila hasta el fin de la transacción, para descontar un uso
     */
    public function handle(string $presented, bool $lock = false): VisitInvitation
    {
        $query = VisitInvitation::query()->when($lock, fn ($query) => $query->lockForUpdate());
        $token = preg_match('~(?:^|/visita/)([A-Za-z0-9_-]{43})(?:$|[?#/])~', trim($presented), $match) === 1 ? $match[1] : null;

        if ($token !== null) {
            $publicId = InvitationToken::read($token);
            $invitation = $publicId === null ? null : $query->where('public_id', $publicId)->first();
        } else {
            // ABCD-2345, abcd 2345…
            $code = mb_strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $presented) ?? '');
            $invitation = strlen($code) === 8 ? $query->where('code', $code)->first() : null;
        }

        $problem = $invitation === null ? __('No encontramos esa invitación en este condominio.') : $this->problem($invitation);

        if ($invitation === null || $problem !== null) {
            throw ValidationException::withMessages(['invitation' => $problem]);
        }

        return $invitation;
    }

    private function problem(VisitInvitation $invitation): ?string
    {
        $at = fn ($date): string => $date->setTimezone($this->condominium->handle()['timezone'])->format('d/m/Y H:i');

        return match ($invitation->status()) {
            InvitationStatus::Revoked => (string) __('La invitación de :name fue anulada por quien invitó.', ['name' => $invitation->name]),
            InvitationStatus::Used => (string) __('La invitación de :name ya se usó.', ['name' => $invitation->name]),
            InvitationStatus::Expired => (string) __('La invitación de :name venció el :date.', ['name' => $invitation->name, 'date' => $at($invitation->valid_until->copy())]),
            InvitationStatus::Scheduled => (string) __('La invitación de :name empieza el :date.', ['name' => $invitation->name, 'date' => $at($invitation->valid_from->copy())]),
            InvitationStatus::Active => $this->hostProblem($invitation),
        };
    }

    /**
     * Quien invitó se mudó o su unidad se desactivó: ya no puede hacer entrar a nadie. La de la
     * administración (O3) no depende de quién la cargó, solo de que la unidad siga activa.
     */
    private function hostProblem(VisitInvitation $invitation): ?string
    {
        if ($invitation->by_administration) {
            return ($this->units->handle([$invitation->unit_id])[$invitation->unit_id]['is_active'] ?? false)
                ? null
                : (string) __('La unidad a la que va :name está desactivada.', ['name' => $invitation->name]);
        }

        return $this->residentUnits->includes($invitation->host_id, $invitation->unit_id)
            ? null
            : (string) __('Quien invitó a :name ya no reside en esa unidad.', ['name' => $invitation->name]);
    }
}
