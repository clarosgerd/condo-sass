<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Models\User;
use App\Modules\Community\Enums\MeetingQuorumBasis;
use App\Modules\Community\Models\Meeting;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;

/**
 * @internal MT1 (COM-04): el acta de una reunión en PDF (A4): convocatoria, orden del día, asistencia
 * y quórum, votaciones y lo que escribió quien la cerró. Sin el link de la sala.
 */
final class MeetingMinutesPdf
{
    public static function render(Meeting $meeting): Document
    {
        return Pdf::setOption(['isFontSubsettingEnabled' => true, 'tempDir' => storage_path('framework')])
            ->loadView('community::meetings.minutes', self::viewData($meeting))
            ->setPaper('a4');
    }

    /** @return array<string, mixed> */
    public static function viewData(Meeting $meeting): array
    {
        $place = app(DescribeActiveCondominium::class)->handle();
        $summary = $meeting->summary ?? [];
        $local = fn ($date): ?string => $date?->copy()->setTimezone($place['timezone'])->format('d/m/Y H:i');

        return [
            'condominium' => ['name' => $place['name'], 'address' => $place['address']],
            'meeting' => [
                'title' => $meeting->title,
                'kind' => $meeting->audience->label(),
                'modality' => $meeting->modality->label(),
                'location' => $meeting->location,
                'starts' => $local($meeting->starts_at),
                'called' => $local($meeting->called_at),
                'closed' => $local($meeting->closed_at),
                'closed_by' => $meeting->closed_by ? User::query()->whereKey($meeting->closed_by)->value('name') : null,
                'agenda' => $meeting->agendaItems(),
                'by_unit' => $meeting->audience->byUnit(),
                'quorum_basis' => $meeting->quorum_basis === MeetingQuorumBasis::Aliquot ? __('alícuota') : __('viviendas'),
            ],
            'attendance' => $summary['attendance'] ?? null,
            'polls' => $summary['polls'] ?? [],
            'minutes' => (string) $meeting->minutes,
        ];
    }
}
