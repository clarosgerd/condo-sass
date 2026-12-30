<?php

declare(strict_types=1);

namespace App\Modules\Staff\Database\Seeders;

use App\Models\User;
use App\Modules\Staff\Actions\AddStaffDocument;
use App\Modules\Staff\Actions\IssueStaffCredential;
use App\Modules\Staff\Actions\LinkStaffAccount;
use App\Modules\Staff\Actions\RecordStaffAttendance;
use App\Modules\Staff\Actions\RenewStaffSiteCode;
use App\Modules\Staff\Actions\SaveStaffAbsence;
use App\Modules\Staff\Actions\SaveStaffAssignment;
use App\Modules\Staff\Actions\SaveStaffMember;
use App\Modules\Staff\Actions\SaveStaffShift;
use App\Modules\Staff\Actions\SetStaffReplacement;
use App\Modules\Staff\Enums\AttendanceKind;
use App\Modules\Staff\Enums\AttendanceMethod;
use App\Modules\Staff\Enums\StaffAbsenceKind;
use App\Modules\Staff\Enums\StaffDocumentKind;
use App\Modules\Staff\Enums\StaffPosition;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffShift;
use App\Modules\Staff\Models\StaffSiteCode;
use App\Modules\Staff\Support\AttendanceDay;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Tenancy\Actions\ListOrganizationCondominiums;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\DemoSeeding;
use App\Shared\Tenancy\CondominiumScope;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use SplFileInfo;

/**
 * PE1: el personal de ejemplo de Gestora Andina. Una persona trabaja en los dos condominios, un
 * contrato vence pronto, unos antecedentes ya vencieron y hay una persona desactivada. Idempotente:
 * si la administradora ya tiene personal, no hace nada. PE2 y PE3 suman turnos y asistencia con su
 * propia guarda.
 */
final class StaffDemoSeeder extends Seeder
{
    private const int HISTORY_DAYS = 21;

    public function run(SaveStaffMember $save, SaveStaffAssignment $assign, AddStaffDocument $documents, ListOrganizationCondominiums $condominiums): void
    {
        $organization = DemoSeeding::organization();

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

        // PE3: credenciales, QR de los condominios, la cuenta del guardia y marcas de los dos días pasados.
        if (! StaffSiteCode::query()->withoutGlobalScope(CondominiumScope::class)->whereIn('condominium_id', array_column($condominiums->handle($organization->id), 'id'))->exists()) {
            $this->attendance($organization, $condominiums);
        }

        // PE4: tres semanas de historia, para que el reporte del período tenga qué mostrar.
        $oldest = StaffCalendar::today()->subDays(self::HISTORY_DAYS);

        if (! StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->where('organization_id', $organization->id)
            ->where('marked_at', '<', CarbonImmutable::parse($oldest->addDays(3)->toDateString(), StaffCalendar::TIMEZONE)->utc())->exists()) {
            $this->history($organization, $condominiums);
        }
    }

    /**
     * Marcas de los últimos HISTORY_DAYS días, salvo los que ya tienen: casi todos puntuales, algunas
     * tardanzas, alguna salida antes y alguna falta. Siempre las mismas para el mismo día y persona.
     */
    private function history(Organization $organization, ListOrganizationCondominiums $condominiums): void
    {
        $tenant = app(TenantContext::class);
        $today = StaffCalendar::today();

        foreach ($condominiums->handle($organization->id) as $condominium) {
            $tenant->run($condominium['id'], function () use ($today, $organization): void {
                for ($day = $today->subDays(self::HISTORY_DAYS); $day->lessThan($today); $day = $day->addDay()) {
                    $midnight = CarbonImmutable::parse($day->toDateString(), StaffCalendar::TIMEZONE);

                    foreach (AttendanceDay::build($day)['rows'] as $row) {
                        $memberId = (int) $row['member_id'];
                        // Por nombre y no por id: la Demo reiniciada (SP3) tiene otros ids y tiene que quedar igual.
                        $roll = crc32($row['name'].'|'.$day->toDateString()) % 20;
                        [$start, $end] = [StaffShift::minutes($row['starts_at']), StaffShift::minutes($row['ends_at'])];
                        $end = $end <= $start ? $end + 1440 : $end;
                        $already = StaffAttendance::query()->where('staff_member_id', $memberId)
                            ->whereBetween('marked_at', [$midnight->addMinutes($start - 180)->utc(), $midnight->addMinutes($end + 180)->utc()])->exists();

                        if ($row['status'] === 'excused' || $roll === 0 || $already) {
                            continue;
                        }

                        $in = $start + ($roll <= 3 ? 5 + $roll * 7 : -($roll % 6));
                        $out = $end + ($roll === 19 ? -25 : $roll % 9);

                        foreach ([[AttendanceKind::In, $in], [AttendanceKind::Out, $out]] as [$kind, $minutes]) {
                            $mark = new StaffAttendance(['kind' => $kind, 'marked_at' => $midnight->addMinutes($minutes)->utc(), 'method' => AttendanceMethod::Gate]);
                            $mark->forceFill(['staff_member_id' => $memberId, 'organization_id' => $organization->id])->save();
                        }
                    }
                }
            });
        }
    }

    private function attendance(Organization $organization, ListOrganizationCondominiums $condominiums): void
    {
        $tenant = app(TenantContext::class);
        $people = StaffMember::query()->where('organization_id', $organization->id)->where('is_active', true)->orderBy('id')->get();

        foreach ($people as $member) {
            app(IssueStaffCredential::class)->handle($member);
        }

        foreach ($condominiums->handle($organization->id) as $condominium) {
            $tenant->run($condominium['id'], fn () => app(RenewStaffSiteCode::class)->handle(null));
        }

        // Juan Quispe es el guardia de la demo: marca su propia asistencia con guardia@demo.test.
        $juan = $people->firstWhere('document_number', '5632187');

        if ($juan !== null && User::query()->where('email', DemoSeeding::email('guardia'))->exists()) {
            app(LinkStaffAccount::class)->handle($juan, DemoSeeding::email('guardia'));
        }

        $today = StaffCalendar::today();
        $marks = [
            // Rosa: anteayer puntual; ayer llegó tarde y salió antes.
            ['4821356', 2, '06:55', AttendanceKind::In], ['4821356', 2, '15:04', AttendanceKind::Out],
            ['4821356', 1, '07:22', AttendanceKind::In], ['4821356', 1, '14:40', AttendanceKind::Out],
            // Juan: la noche de anteayer, con la salida a la mañana de ayer.
            ['5632187', 2, '21:57', AttendanceKind::In], ['5632187', 1, '06:03', AttendanceKind::Out],
        ];

        foreach ($marks as [$document, $daysAgo, $time, $kind]) {
            $member = $people->firstWhere('document_number', $document);
            $day = $today->subDays($daysAgo);
            $assignment = $member === null ? null : StaffAssignment::forOrganization($organization->id)
                ->where('staff_member_id', $member->id)->openOn($day)->orderBy('id')->first();

            if ($member === null || $assignment === null) {
                continue;
            }

            $tenant->run($assignment->condominium_id, fn () => app(RecordStaffAttendance::class)->handle(
                $member, $kind, CarbonImmutable::parse($day->toDateString().' '.$time, StaffCalendar::TIMEZONE)->utc(), AttendanceMethod::Gate, null,
            ));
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
