<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Actions\RecordStaffAttendance;
use App\Modules\Staff\Enums\AttendanceKind;
use App\Modules\Staff\Enums\AttendanceMethod;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffShift;
use App\Modules\Staff\Models\StaffSiteCode;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffTokens;
use App\Modules\Tenancy\Actions\ListOrganizationCondominiums;
use App\Shared\Tenancy\CondominiumScope;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PE3 (PER-06): quien tiene la cuenta vinculada a su ficha ve sus turnos de hoy y sus marcas, y marca
 * la propia escaneando el QR fijo del condominio (D-05: prueba que está ahí, sin pedir ubicación).
 */
final class OwnAttendanceController extends Controller
{
    public const int RECENT_DAYS = 14;

    public function __construct(private readonly ListOrganizationCondominiums $condominiums) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $members = $this->members($user);
        $names = $this->condominiumNames($members);
        $today = StaffCalendar::today();
        $assignments = StaffAssignment::query()->withoutGlobalScope(CondominiumScope::class)
            ->whereIn('staff_member_id', $members->modelKeys())->where('starts_on', '<=', $today->toDateString())->openOn($today)->get();
        $shifts = StaffShift::query()->withoutGlobalScope(CondominiumScope::class)
            ->whereIn('staff_assignment_id', $assignments->modelKeys())->orderBy('starts_at')->get();
        $marks = StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)
            ->whereIn('staff_member_id', $members->modelKeys())->where('marked_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->latest('marked_at')->latest('id')->limit(100)->get();
        $last = $marks->whereNull('voided_at')->first();

        return Inertia::render('staff/own-attendance', [
            'shifts' => $shifts->filter(fn (StaffShift $shift): bool => in_array($today->isoWeekday(), $shift->days, true))
                ->map(fn (StaffShift $shift): array => [
                    'id' => $shift->id,
                    'condominium' => $names[$shift->condominium_id] ?? '',
                    'starts_at' => $shift->start(),
                    'ends_at' => $shift->end(),
                    'overnight' => $shift->overnight(),
                ])->values()->all(),
            'marks' => $marks->map(fn (StaffAttendance $mark): array => [
                'id' => $mark->id,
                'condominium' => $names[$mark->condominium_id] ?? '',
                'kind' => $mark->kind->value,
                'kind_label' => $mark->kind->label(),
                'marked_at' => $mark->marked_at->toIso8601String(),
                'method_label' => $mark->method->label(),
                'voided' => $mark->voided_at !== null,
            ])->values()->all(),
            'suggested' => $last !== null && $last->kind === AttendanceKind::In && $last->marked_at->greaterThan(now()->subHours(20)) ? 'out' : 'in',
        ]);
    }

    public function store(Request $request, RecordStaffAttendance $record, TenantContext $tenant, #[CurrentUser] User $user): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:200'],
            'kind' => ['required', Rule::enum(AttendanceKind::class)],
            'client_uuid' => ['nullable', 'uuid'],
        ]);
        $token = StaffTokens::fromContent($data['code'], StaffSiteCode::PREFIX);
        $site = $token === null ? null
            : StaffSiteCode::query()->withoutGlobalScope(CondominiumScope::class)->where('token_hash', StaffTokens::hash($token))->first();

        if ($site === null) {
            throw ValidationException::withMessages(['code' => __('Ese no es el QR del condominio, o lo renovaron. Pedí el nuevo en la administración.')]);
        }

        $member = $this->members($user)->first(fn (StaffMember $member): bool => in_array(
            $site->condominium_id,
            array_column($this->condominiums->handle($member->organization_id), 'id'),
            true,
        ));

        if ($member === null) {
            throw ValidationException::withMessages(['code' => __('No sos parte del personal de este condominio.')]);
        }

        $kind = AttendanceKind::from($data['kind']);
        $result = $tenant->run($site->condominium_id, fn (): array => $record->handle(
            $member, $kind, CarbonImmutable::now(), AttendanceMethod::Self, $user->id, clientUuid: $data['client_uuid'] ?? null,
        ));
        $at = $result['attendance']->marked_at->setTimezone(StaffCalendar::TIMEZONE)->format('H:i');
        Inertia::flash('toast', ['type' => 'success', 'message' => $kind === AttendanceKind::In
            ? __('Entrada marcada a las :time.', ['time' => $at]) : __('Salida marcada a las :time.', ['time' => $at])]);

        return to_route('staff.own.index');
    }

    /**
     * @return Collection<int, StaffMember>
     */
    private function members(User $user): Collection
    {
        return StaffMember::query()->where('user_id', $user->id)->where('is_active', true)->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, StaffMember>  $members
     * @return array<int, string>
     */
    private function condominiumNames(Collection $members): array
    {
        $names = [];

        foreach ($members->pluck('organization_id')->unique() as $organizationId) {
            foreach ($this->condominiums->handle((int) $organizationId) as $condominium) {
                $names[$condominium['id']] = $condominium['name'];
            }
        }

        return $names;
    }
}
