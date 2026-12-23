<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Notifications\StaffNotice;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Tenancy\Actions\ListOrganizationManagers;
use Illuminate\Support\Facades\Notification;

/**
 * PE4 (PER-09): avisa a quienes responden por la administradora de los documentos del personal activo
 * que vencen en los próximos EXPIRING_DAYS días o que ya vencieron. Un aviso por administradora, con
 * todos; cada documento una vez por fecha de vencimiento (si la cambian, se avisa de nuevo).
 */
final class NotifyExpiringStaffDocuments
{
    public function __construct(private readonly ListOrganizationManagers $managers) {}

    /** @return int cuántos documentos avisó */
    public function handle(): int
    {
        $today = StaffCalendar::today();
        $documents = StaffDocument::query()
            ->whereNotNull('expires_on')
            ->where('expires_on', '<=', $today->addDays(StaffDocument::EXPIRING_DAYS)->toDateString())
            ->whereRaw('expiry_notified_for IS DISTINCT FROM expires_on')
            ->whereIn('staff_member_id', StaffMember::query()->where('is_active', true)->select('id'))
            ->orderBy('expires_on')->orderBy('id')->get();
        $members = StaffMember::query()->whereIn('id', $documents->pluck('staff_member_id')->unique()->all())->get()->keyBy('id');

        foreach ($documents->groupBy(fn (StaffDocument $document): int => (int) $members->get($document->staff_member_id)?->organization_id) as $organizationId => $group) {
            $lines = $group->map(fn (StaffDocument $document): string => __(
                $document->expires_on?->lessThan($today) ? ':title de :name venció el :date.' : ':title de :name vence el :date.',
                ['title' => $document->title, 'name' => $members->get($document->staff_member_id)->name ?? '', 'date' => $document->expires_on?->format('d/m/Y')],
            ))->values()->all();

            Notification::send($this->managers->handle((int) $organizationId), new StaffNotice(
                __('Documentos del personal por vencer'),
                [...$lines, __('Renovalos y subí el nuevo en la ficha de cada persona.')],
                __('Ver el personal'),
                route('organization.staff.index', ['organization' => $organizationId]),
            ));
        }

        foreach ($documents as $document) {
            $document->forceFill(['expiry_notified_for' => $document->expires_on])->saveQuietly();
        }

        return $documents->count();
    }
}
