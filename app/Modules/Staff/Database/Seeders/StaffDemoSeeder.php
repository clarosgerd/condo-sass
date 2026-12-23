<?php

declare(strict_types=1);

namespace App\Modules\Staff\Database\Seeders;

use App\Modules\Staff\Actions\AddStaffDocument;
use App\Modules\Staff\Actions\SaveStaffAbsence;
use App\Modules\Staff\Actions\SaveStaffAssignment;
use App\Modules\Staff\Actions\SaveStaffMember;
use App\Modules\Staff\Actions\SaveStaffShift;
use App\Modules\Staff\Actions\SetStaffReplacement;
use App\Modules\Staff\Enums\StaffAbsenceKind;
use App\Modules\Staff\Enums\StaffDocumentKind;
use App\Modules\Staff\Enums\StaffPosition;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffShift;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Tenancy\Actions\ListOrganizationCondominiums;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use SplFileInfo;

/**
 * PE1: el personal de ejemplo de Gestora Andina. Una persona trabaja en los dos condominios, un
 * contrato vence pronto, unos antecedentes ya vencieron y hay una persona desactivada. Idempotente:
 * si la administradora ya tiene personal, no hace nada.
 */
final class StaffDemoSeeder extends Seeder
{
    public function run(SaveStaffMember $save, SaveStaffAssignment $assign, AddStaffDocument $documents, ListOrganizationCondominiums $condominiums): void
    {
        $organization = Organization::query()->where('name', 'Gestora Andina')->first();

        if ($organization === null) {
            return;
        }

        if (! StaffMember::query()->where('organization_id', $organization->id)->exists()) {
            $this->members($organization, $save, $assign, $documents, $condominiums);
        }

        // PE2: con su propia guarda, para las demos que ya tenían el personal de PE1.
        if (! StaffShift::forOrganization($organization->id)->exists()) {
            $this->shifts($organization);
        }
    }

    private function members(Organization $organization, SaveStaffMember $save, SaveStaffAssignment $assign, AddStaffDocument $documents, ListOrganizationCondominiums $condominiums): void
    {
        $ids = array_column($condominiums->handle($organization->id), 'id', 'name');
        $torres = $ids['Torres del Sur'] ?? null;
        $jardines = $ids['Jardines del Valle'] ?? null;

        if ($torres === null || $jardines === null) {
            return;
        }

        $today = StaffCalendar::today();
        $member = fn (string $name, string $document, string $phone, StaffPosition $position, string $hired): StaffMember => $save->handle($organization->id, null, [
            'name' => $name, 'document_number' => $document, 'phone' => $phone, 'position' => $position,
            'hired_on' => CarbonImmutable::parse($hired), 'is_active' => true, 'notes' => null,
        ]);
        $assignment = fn (StaffMember $person, int $condominium, string $from, ?string $until = null, ?string $notes = null) => $assign->handle($person, null, [
            'condominium_id' => $condominium, 'position' => $person->position, 'starts_on' => CarbonImmutable::parse($from),
            'ends_on' => $until === null ? null : CarbonImmutable::parse($until), 'notes' => $notes,
        ]);

        $rosa = $member('Rosa Mamani', '4821356', '70712345', StaffPosition::Cleaning, '2024-03-01');
        $assignment($rosa, $torres, '2024-03-01');
        $this->document($documents, $rosa, StaffDocumentKind::Contract, 'Contrato 2026', $today->addDays(20));

        $juan = $member('Juan Quispe', '5632187', '71234567', StaffPosition::Security, '2025-01-15');
        $assignment($juan, $torres, '2025-01-15', null, 'Turno noche');
        $this->document($documents, $juan, StaffDocumentKind::Background, 'Antecedentes policiales', $today->addMonths(8));

        $carlos = $member('Carlos Choque', '6198432', '76543210', StaffPosition::Maintenance, '2025-06-01');
        $assignment($carlos, $torres, '2025-06-01', null, 'Lunes a miércoles');
        $assignment($carlos, $jardines, '2025-06-01', null, 'Jueves y viernes');

        $lucia = $member('Lucía Flores', '7345921', '72345678', StaffPosition::Cleaning, '2025-09-01');
        $assignment($lucia, $jardines, '2025-09-01');
        $this->document($documents, $lucia, StaffDocumentKind::Background, 'Antecedentes policiales', $today->subDays(10));

        $pedro = $member('Pedro Condori', '5987123', '73456789', StaffPosition::Gardening, '2024-10-01');
        $assignment($pedro, $jardines, '2024-10-01', '2026-08-31');
        $save->handle($organization->id, $pedro, [
            'name' => $pedro->name, 'document_number' => $pedro->document_number, 'phone' => $pedro->phone, 'position' => $pedro->position,
            'hired_on' => CarbonImmutable::parse('2024-10-01'), 'is_active' => false, 'notes' => 'Dejó de trabajar con la administradora en agosto.',
        ]);
    }

    /**
     * PE2: el turno de cada uno, y Rosa de vacaciones la semana que viene, cubierta por Lucía en Torres
     * del Sur. Juan hace la noche: cruza la medianoche.
     */
    private function shifts(Organization $organization): void
    {
        $shifts = app(SaveStaffShift::class);
        $people = StaffMember::query()->where('organization_id', $organization->id)->get()->keyBy('document_number');
        $plan = [
            '4821356' => [[[1, 2, 3, 4, 5], '07:00', '15:00'], [[6], '08:00', '12:00']],
            '5632187' => [[[1, 2, 3, 4, 5, 6, 7], '22:00', '06:00']],
            '6198432' => [[[1, 2, 3], '09:00', '17:00'], [[4, 5], '09:00', '17:00']],
            '7345921' => [[[1, 2, 3, 4, 5], '08:00', '16:00']],
        ];
        $today = StaffCalendar::today();

        foreach ($plan as $document => $rows) {
            $member = $people->get($document);

            if ($member === null) {
                continue;
            }

            $open = StaffAssignment::forOrganization($organization->id)->where('staff_member_id', $member->id)->openOn($today)->orderBy('starts_on')->orderBy('id')->get();

            foreach ($open as $index => $assignment) {
                // Carlos: lunes a miércoles en Torres, jueves y viernes en Jardines.
                $own = count($open) > 1 ? [$rows[$index] ?? $rows[0]] : $rows;

                foreach ($own as [$days, $from, $to]) {
                    $shifts->handle($assignment, null, ['days' => $days, 'starts_at' => $from, 'ends_at' => $to, 'tolerance_minutes' => 10]);
                }
            }
        }

        $rosa = $people->get('4821356');
        $lucia = $people->get('7345921');
        $torres = StaffAssignment::forOrganization($organization->id)->where('staff_member_id', $rosa?->id)->openOn($today)->first();

        if ($rosa === null || $lucia === null || $torres === null) {
            return;
        }

        $monday = $today->startOfWeek(CarbonImmutable::MONDAY)->addWeek();
        $absence = app(SaveStaffAbsence::class)->handle($rosa, [
            'kind' => StaffAbsenceKind::Vacation, 'starts_on' => $monday, 'ends_on' => $monday->addDays(5), 'notes' => null,
        ]);
        app(TenantContext::class)->run($torres->condominium_id, fn () => app(SetStaffReplacement::class)->handle($absence, $lucia->id, 'Por la mañana, antes de Jardines'));
    }

    /** Un PDF mínimo de una página, para que el documento se pueda bajar. */
    private function document(AddStaffDocument $documents, StaffMember $member, StaffDocumentKind $kind, string $title, CarbonImmutable $expires): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'staff');
        file_put_contents($path, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");

        try {
            $documents->handle($member, ['kind' => $kind, 'title' => $title, 'expires_on' => $expires], [
                'file' => new SplFileInfo($path), 'name' => str_replace(' ', '-', mb_strtolower($title)).'.pdf',
                'extension' => 'pdf', 'mime_type' => 'application/pdf', 'size' => (int) filesize($path),
            ]);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
