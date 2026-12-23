<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Actions\SaveStaffMember;
use App\Modules\Staff\Enums\StaffAbsenceKind;
use App\Modules\Staff\Enums\StaffDocumentKind;
use App\Modules\Staff\Enums\StaffPosition;
use App\Modules\Staff\Http\Requests\StaffMemberRequest;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffReplacement;
use App\Modules\Staff\Models\StaffShift;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffFiles;
use App\Modules\Tenancy\Actions\ListManagedOrganizations;
use App\Modules\Tenancy\Actions\ListOrganizationCondominiums;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\CondominiumScope;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PE1 (PER-01, PER-02): el personal de la administradora, para quien responde por ella. Las fichas son
 * de la administradora; cada una dice en qué condominios trabaja.
 */
final class StaffMemberController extends Controller
{
    public function __construct(
        private readonly ListManagedOrganizations $organizations,
        private readonly ListOrganizationCondominiums $condominiums,
    ) {}

    /** La primera que tiene a cargo; casi siempre es la única. */
    public function start(#[CurrentUser] User $user): RedirectResponse
    {
        $first = $this->organizations->handle($user->id)[0] ?? abort(404);

        return to_route('organization.staff.index', $first['id']);
    }

    /** PE4: lo mismo para la asistencia de todos sus condominios. */
    public function reportStart(#[CurrentUser] User $user): RedirectResponse
    {
        $first = $this->organizations->handle($user->id)[0] ?? abort(404);

        return to_route('organization.staff.report', $first['id']);
    }

    public function index(Request $request, Organization $organization, #[CurrentUser] User $user): Response
    {
        $status = in_array($request->query('status'), ['active', 'inactive', 'all'], true) ? (string) $request->query('status') : 'active';
        $search = mb_substr(trim($request->string('search')->toString()), 0, 80);
        $today = StaffCalendar::today();
        $names = array_column($this->condominiums->handle($organization->id), 'name', 'id');

        $members = StaffMember::query()->where('organization_id', $organization->id)
            ->when($status !== 'all', fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereRaw('name ilike ?', ['%'.addcslashes($search, '%_\\').'%'])
                ->orWhere('document_number', mb_strtoupper($search))))
            ->orderBy('name')->orderBy('id')
            ->get();
        $ids = $members->modelKeys();
        $assignments = StaffAssignment::forOrganization($organization->id)->whereIn('staff_member_id', $ids)->openOn($today)
            ->orderBy('starts_on')->get()->groupBy('staff_member_id');
        $documents = StaffDocument::query()->whereIn('staff_member_id', $ids)->whereNotNull('expires_on')
            ->where('expires_on', '<=', $today->addDays(StaffDocument::EXPIRING_DAYS)->toDateString())
            ->get()->groupBy('staff_member_id');

        return Inertia::render('organization/staff/index', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name],
            'organizations' => $this->organizations->handle($user->id),
            'filters' => ['status' => $status, 'search' => $search],
            'counts' => [
                'active' => StaffMember::query()->where('organization_id', $organization->id)->where('is_active', true)->count(),
                'inactive' => StaffMember::query()->where('organization_id', $organization->id)->where('is_active', false)->count(),
            ],
            'members' => $members->map(fn (StaffMember $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'document_number' => $member->document_number,
                'phone' => $member->phone,
                'position_label' => $member->position->label(),
                'is_active' => $member->is_active,
                'condominiums' => array_values(array_unique($assignments->get($member->id, collect())
                    ->map(fn (StaffAssignment $assignment): string => $names[$assignment->condominium_id] ?? '—')->all())),
                'documents_due' => $documents->get($member->id, collect())->count(),
            ])->values()->all(),
        ]);
    }

    public function create(Organization $organization): Response
    {
        return Inertia::render('organization/staff/form', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name],
            'member' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(StaffMemberRequest $request, Organization $organization, SaveStaffMember $save): RedirectResponse
    {
        $member = $save->handle($organization->id, null, $request->memberData(), $request->photo());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ficha creada. Sumale sus documentos y asignale condominios.')]);

        return to_route('organization.staff.show', [$organization->id, $member->id]);
    }

    public function show(Organization $organization, StaffMember $staffMember): Response
    {
        $this->ensureOwned($organization, $staffMember);
        $today = StaffCalendar::today();
        $condominiums = $this->condominiums->handle($organization->id);
        $names = array_column($condominiums, 'name', 'id');
        $assignments = StaffAssignment::forOrganization($organization->id)->where('staff_member_id', $staffMember->id)
            ->orderByRaw('ends_on is not null')->orderByDesc('starts_on')->orderByDesc('id')->get();
        $shifts = StaffShift::forOrganization($organization->id)->whereIn('staff_assignment_id', $assignments->modelKeys())
            ->orderBy('starts_at')->get()->groupBy('staff_assignment_id');
        $replacements = StaffReplacement::query()->withoutGlobalScope(CondominiumScope::class)->with('replacement')
            ->whereHas('absence', fn (Builder $query) => $query->where('staff_member_id', $staffMember->id))
            ->get()->groupBy('staff_absence_id');

        return Inertia::render('organization/staff/show', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name],
            'member' => $this->member($organization, $staffMember),
            'documents' => $staffMember->documents()->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('id')->get()
                ->map(fn (StaffDocument $document): array => [
                    'id' => $document->id,
                    'kind_label' => $document->kind->label(),
                    'title' => $document->title,
                    'expires_on' => $document->expires_on?->toDateString(),
                    'expiry' => $document->expiry($today),
                    'file_name' => $document->file_name,
                    'file_size' => $document->file_size,
                ])->values()->all(),
            'assignments' => $assignments->map(fn (StaffAssignment $assignment): array => [
                'id' => $assignment->id,
                'condominium_id' => $assignment->condominium_id,
                'condominium' => $names[$assignment->condominium_id] ?? '—',
                'position' => $assignment->position->value,
                'position_label' => $assignment->position->label(),
                'starts_on' => $assignment->starts_on->toDateString(),
                'ends_on' => $assignment->ends_on?->toDateString(),
                'notes' => $assignment->notes,
                'state' => $assignment->state($today),
                'shifts' => $shifts->get($assignment->id, collect())->map(fn (StaffShift $shift): array => [
                    'id' => $shift->id,
                    'days' => $shift->days,
                    'starts_at' => $shift->start(),
                    'ends_at' => $shift->end(),
                    'overnight' => $shift->overnight(),
                    'tolerance_minutes' => $shift->tolerance_minutes,
                ])->values()->all(),
            ])->values()->all(),
            'absences' => StaffAbsence::query()->where('staff_member_id', $staffMember->id)
                ->orderByDesc('starts_on')->orderByDesc('id')->limit(30)->get()
                ->map(fn (StaffAbsence $absence): array => [
                    'id' => $absence->id,
                    'kind_label' => $absence->kind->label(),
                    'starts_on' => $absence->starts_on->toDateString(),
                    'ends_on' => $absence->ends_on->toDateString(),
                    'notes' => $absence->notes,
                    'replacements' => $replacements->get($absence->id, collect())
                        ->map(fn (StaffReplacement $replacement): string => ($names[$replacement->condominium_id] ?? '—').': '.$replacement->replacement->name)
                        ->values()->all(),
                ])->values()->all(),
            'absence_kinds' => StaffAbsenceKind::options(),
            // PE3: la credencial con QR y la cuenta con la que marca su propia asistencia.
            'credential' => ['issued_at' => $staffMember->credential_issued_at?->toIso8601String()],
            'account' => $staffMember->user_id === null ? null : ['email' => User::query()->find($staffMember->user_id)?->email],
            'condominiums' => $condominiums,
            'today' => $today->toDateString(),
            ...$this->formOptions(),
        ]);
    }

    public function edit(Organization $organization, StaffMember $staffMember): Response
    {
        $this->ensureOwned($organization, $staffMember);

        return Inertia::render('organization/staff/form', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name],
            'member' => $this->member($organization, $staffMember),
            ...$this->formOptions(),
        ]);
    }

    public function update(StaffMemberRequest $request, Organization $organization, StaffMember $staffMember, SaveStaffMember $save): RedirectResponse
    {
        $this->ensureOwned($organization, $staffMember);
        $wasActive = $staffMember->is_active;
        $member = $save->handle($organization->id, $staffMember, $request->memberData(), $request->photo(), $request->boolean('remove_photo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => $wasActive && ! $member->is_active
            ? __('Ficha desactivada: sus asignaciones abiertas terminaron hoy.')
            : __('Ficha guardada.')]);

        return to_route('organization.staff.show', [$organization->id, $member->id]);
    }

    public function photo(Organization $organization, StaffMember $staffMember): StreamedResponse
    {
        $this->ensureOwned($organization, $staffMember);

        return StaffFiles::show($staffMember->photo_path);
    }

    private function ensureOwned(Organization $organization, StaffMember $member): void
    {
        abort_unless($member->organization_id === $organization->id, 404);
    }

    /** @return array<string, mixed> */
    private function member(Organization $organization, StaffMember $member): array
    {
        return [
            'id' => $member->id,
            'name' => $member->name,
            'document_number' => $member->document_number,
            'phone' => $member->phone,
            'position' => $member->position->value,
            'position_label' => $member->position->label(),
            'hired_on' => $member->hired_on?->toDateString(),
            'is_active' => $member->is_active,
            'notes' => $member->notes,
            'photo_url' => $member->photo_path === null ? null
                : route('organization.staff.photo', [$organization->id, $member->id, 'v' => $member->updated_at?->getTimestamp()]),
        ];
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'positions' => StaffPosition::options(),
            'kinds' => StaffDocumentKind::options(),
            'limits' => [
                'photo_mimes' => StaffFiles::PHOTO_MIMES,
                'photo_max_kb' => StaffFiles::PHOTO_MAX_KB,
                'document_mimes' => StaffFiles::DOCUMENT_MIMES,
                'document_max_kb' => StaffFiles::DOCUMENT_MAX_KB,
            ],
        ];
    }
}
