<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Actions\DeleteStaffAbsence;
use App\Modules\Staff\Actions\ReportStaffAbsence;
use App\Modules\Staff\Actions\SetStaffReplacement;
use App\Modules\Staff\Enums\StaffAbsenceKind;
use App\Modules\Staff\Http\Requests\StaffAbsenceRequest;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffReplacement;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffWeek;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PE1 y PE2: la administración del condominio ve quién trabaja en él (lo asigna la administradora), la
 * grilla semanal de turnos, y carga las ausencias y quién las cubre.
 */
final class CondominiumStaffController extends Controller
{
    public function index(DescribeActiveCondominium $condominium): Response
    {
        $today = StaffCalendar::today();
        $assignments = StaffAssignment::query()->with('member')->openOn($today)->get();
        $memberIds = $assignments->pluck('staff_member_id')->unique()->values()->all();
        $absences = StaffAbsence::query()->with('member')->whereIn('staff_member_id', $memberIds)
            ->where('ends_on', '>=', $today->toDateString())->orderBy('starts_on')->orderBy('id')->get();
        $replacements = StaffReplacement::query()->with('replacement')->whereIn('staff_absence_id', $absences->modelKeys())->get()->keyBy('staff_absence_id');
        $manage = Gate::allows('manage', StaffAssignment::class);

        return Inertia::render('condominium/staff/index', [
            'assignments' => $assignments
                ->sortBy(fn (StaffAssignment $assignment): string => $assignment->position->value.'|'.mb_strtolower($assignment->member->name))
                ->map(fn (StaffAssignment $assignment): array => [
                    'id' => $assignment->id,
                    'name' => $assignment->member->name,
                    'document_number' => $assignment->member->document_number,
                    'phone' => $assignment->member->phone,
                    'position_label' => $assignment->position->label(),
                    'starts_on' => $assignment->starts_on->toDateString(),
                    'ends_on' => $assignment->ends_on?->toDateString(),
                    'notes' => $assignment->notes,
                    'state' => $assignment->state($today),
                ])->values()->all(),
            'absences' => $absences->map(fn (StaffAbsence $absence): array => [
                'id' => $absence->id,
                'member_id' => $absence->staff_member_id,
                'name' => $absence->member->name,
                'kind_label' => $absence->kind->label(),
                'starts_on' => $absence->starts_on->toDateString(),
                'ends_on' => $absence->ends_on->toDateString(),
                'notes' => $absence->notes,
                'current' => $absence->covers($today->toDateString()),
                'replacement' => ($replacement = $replacements->get($absence->id)) === null ? null
                    : ['id' => $replacement->replacement_id, 'name' => $replacement->replacement->name],
            ])->values()->all(),
            'options' => $manage ? [
                'members' => $assignments->map(fn (StaffAssignment $assignment): array => ['id' => $assignment->staff_member_id, 'name' => $assignment->member->name])
                    ->unique('id')->sortBy('name')->values()->all(),
                'replacements' => StaffMember::query()->where('organization_id', $condominium->handle()['organization_id'])->where('is_active', true)
                    ->orderBy('name')->get()
                    ->map(fn (StaffMember $member): array => ['id' => $member->id, 'name' => $member->name.' · '.$member->position->label()])->values()->all(),
                'kinds' => StaffAbsenceKind::options(),
            ] : null,
            'today' => $today->toDateString(),
            'can' => ['manage' => $manage],
        ]);
    }

    public function week(Request $request): Response
    {
        $today = StaffCalendar::today();
        $requested = $request->string('week')->toString();
        $base = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requested) === 1 && checkdate((int) substr($requested, 5, 2), (int) substr($requested, 8, 2), (int) substr($requested, 0, 4))
            ? CarbonImmutable::parse($requested) : $today;
        $monday = $base->startOfWeek(CarbonImmutable::MONDAY);

        return Inertia::render('condominium/staff/week', [
            'week' => $monday->toDateString(),
            'previous' => $monday->subWeek()->toDateString(),
            'next' => $monday->addWeek()->toDateString(),
            'today' => $today->toDateString(),
            'days' => StaffWeek::build($monday),
        ]);
    }

    public function storeAbsence(StaffAbsenceRequest $request, ReportStaffAbsence $report, #[CurrentUser] User $user): RedirectResponse
    {
        $member = $this->memberHere($request->integer('staff_member_id'));
        $report->handle($member, $request->absenceData(), $request->replacementId(), $user->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ausencia cargada.')]);

        return to_route('condominium.staff.index');
    }

    public function replacement(Request $request, int $absence, SetStaffReplacement $set): RedirectResponse
    {
        $request->validate(['replacement_id' => ['nullable', 'integer'], 'notes' => ['nullable', 'string', 'max:255']]);
        $set->handle($this->absenceHere($absence), $request->filled('replacement_id') ? $request->integer('replacement_id') : null, $request->string('notes')->trim()->toString() ?: null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reemplazo guardado.')]);

        return to_route('condominium.staff.index');
    }

    public function destroyAbsence(int $absence, DeleteStaffAbsence $delete): RedirectResponse
    {
        $delete->handle($this->absenceHere($absence));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ausencia quitada.')]);

        return to_route('condominium.staff.index');
    }

    /** Alguien que trabaja (o va a trabajar) en el condominio activo. */
    private function memberHere(int $id): StaffMember
    {
        $assignment = StaffAssignment::query()->with('member')->where('staff_member_id', $id)->openOn(StaffCalendar::today())->first();

        if ($assignment === null) {
            throw ValidationException::withMessages(['staff_member_id' => __('La persona no trabaja en este condominio.')]);
        }

        return $assignment->member;
    }

    private function absenceHere(int $id): StaffAbsence
    {
        $absence = StaffAbsence::query()->findOrFail($id);
        abort_unless(StaffAssignment::query()->where('staff_member_id', $absence->staff_member_id)->exists(), 404);

        return $absence;
    }
}
