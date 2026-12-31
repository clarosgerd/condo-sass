<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\MeetingModality;
use App\Modules\Community\Enums\MeetingQuorumBasis;
use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Support\MeetingNotices;
use App\Modules\Community\Support\MeetingRoster;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * MT1 (COM-04): convoca una reunión en borrador. Pide fecha (al menos una hora después de ahora),
 * orden del día y, según la modalidad, link o lugar. Guarda cuántos se convocan y cuánto pesan (para
 * el quórum) y les avisa.
 */
final class CallMeeting
{
    /** Lo mínimo de anticipación para convocar. */
    public const int MIN_MINUTES = 60;

    public function __construct(
        private readonly MeetingRoster $roster,
        private readonly MeetingNotices $notices,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(Meeting $meeting, int $userId): Meeting
    {
        if ($meeting->status !== MeetingStatus::Draft) {
            throw ValidationException::withMessages(['meeting' => __('Esa reunión ya se convocó.')]);
        }

        self::assertReady($meeting->modality, $meeting->starts_at, $meeting->agenda, $meeting->location, $meeting->link);

        if ($meeting->starts_at === null || $meeting->starts_at->lessThan(now()->addMinutes(self::MIN_MINUTES))) {
            throw ValidationException::withMessages(['meeting' => __('Poné la fecha al menos una hora después de ahora.')]);
        }

        $size = $this->roster->size($meeting->audience);

        if ($size['count'] === 0) {
            throw ValidationException::withMessages(['meeting' => $meeting->audience->byUnit() ? __('No hay viviendas con propietarios para convocar.') : __('No hay residentes para convocar.')]);
        }

        if ($meeting->audience->byUnit() && $meeting->quorum_percent !== null && $meeting->quorum_basis === MeetingQuorumBasis::Aliquot && $size['weight'] <= 0) {
            throw ValidationException::withMessages(['meeting' => __('Las viviendas no tienen la alícuota cargada: medí el quórum por viviendas o cargá las alícuotas.')]);
        }

        return DB::transaction(function () use ($meeting, $userId, $size): Meeting {
            $meeting->forceFill([
                'status' => MeetingStatus::Called,
                'called_at' => now(),
                'called_by' => $userId,
                'eligible_count' => $size['count'],
                'eligible_weight' => $size['weight'],
            ])->save();

            $this->tenant->afterCommit(fn () => $this->notices->called($meeting));

            return $meeting;
        });
    }

    /** Lo que tiene que tener una reunión para convocarla (o para seguir convocada al editarla). */
    public static function assertReady(MeetingModality $modality, ?CarbonInterface $startsAt, ?string $agenda, ?string $location, ?string $link): void
    {
        $errors = [];

        if ($startsAt === null) {
            $errors['starts_at'] = __('Poné la fecha y hora.');
        }

        if (trim((string) $agenda) === '') {
            $errors['agenda'] = __('Poné el orden del día.');
        }

        if ($modality->hasLink() && trim((string) $link) === '') {
            $errors['link'] = __('Poné el link de la sala (Meet, Zoom o Jitsi).');
        }

        if ($modality->hasPlace() && trim((string) $location) === '') {
            $errors['location'] = __('Poné el lugar.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
