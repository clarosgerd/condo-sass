<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Actions\RecordStaffAttendance;
use App\Modules\Staff\Actions\RenewStaffSiteCode;
use App\Modules\Staff\Actions\VoidStaffAttendance;
use App\Modules\Staff\Enums\AttendanceKind;
use App\Modules\Staff\Enums\AttendanceMethod;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffSiteCode;
use App\Modules\Staff\Support\AttendanceDay;
use App\Modules\Staff\Support\AttendanceReport;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffQr;
use App\Modules\Staff\Support\StaffWorkplace;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PE3 (PER-07): la asistencia del día en el condominio, comparada con los turnos. La administración
 * corrige: agrega una marca a mano o anula una equivocada, siempre con motivo. También imprime y
 * renueva el QR del condominio con el que el personal marca la propia (PER-06).
 */
final class StaffAttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $today = StaffCalendar::today();
        $day = $this->day($request->query('dia'), $today);
        $manage = Gate::allows('manage', StaffAttendance::class);

        return Inertia::render('condominium/staff/attendance', [
            'day' => $day->toDateString(),
            'today' => $today->toDateString(),
            ...AttendanceDay::build($day),
            'members' => $manage ? StaffMember::query()->whereIn('id', [...StaffWorkplace::memberIds($day), ...StaffWorkplace::memberIds($day->subDay())])
                ->orderBy('name')->get()
                ->map(fn (StaffMember $member): array => ['id' => $member->id, 'name' => $member->name])->values()->all() : [],
            'can' => ['manage' => $manage],
        ]);
    }

    /** PE4 (PER-08): el período, con cobertura por día y por puesto; por persona solo con staff.view. */
    public function report(Request $request): Response
    {
        [$from, $to] = AttendanceReport::period($request->query('desde'), $request->query('hasta'), StaffCalendar::today());
        $report = AttendanceReport::build($from, $to);
        $names = Gate::allows('viewAny', StaffAttendance::class);

        return Inertia::render('condominium/staff/report', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => StaffCalendar::today()->toDateString(),
            'max_days' => AttendanceReport::MAX_DAYS,
            'totals' => $report['totals'],
            'positions' => $report['positions'],
            'days' => $report['days'],
            'people' => $names ? $report['people'] : null,
        ]);
    }

    public function store(Request $request, RecordStaffAttendance $record, #[CurrentUser] User $user): RedirectResponse
    {
        $data = $request->validate([
            'staff_member_id' => ['required', 'integer'],
            'kind' => ['required', Rule::enum(AttendanceKind::class)],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:255'],
        ], [], ['staff_member_id' => __('persona'), 'kind' => __('tipo'), 'date' => __('día'), 'time' => __('hora'), 'reason' => __('motivo')]);
        $member = StaffMember::query()->find((int) $data['staff_member_id']);

        if ($member === null) {
            throw ValidationException::withMessages(['staff_member_id' => __('Elegí a una persona del personal.')]);
        }

        $markedAt = CarbonImmutable::parse($data['date'].' '.$data['time'], StaffCalendar::TIMEZONE)->utc();
        try {
            $record->handle($member, AttendanceKind::from($data['kind']), $markedAt, AttendanceMethod::Manual, $user->id, $data['reason']);
        } catch (ValidationException $exception) {
            // La hora del formulario es `time`.
            $errors = $exception->errors();

            if (isset($errors['marked_at'])) {
                $errors['time'] = $errors['marked_at'];
                unset($errors['marked_at']);
            }

            throw ValidationException::withMessages($errors);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Marca agregada.')]);

        return to_route('condominium.staff.attendance', ['dia' => $data['date']]);
    }

    public function void(Request $request, int $attendance, VoidStaffAttendance $void, #[CurrentUser] User $user): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => __('motivo')]);
        $mark = StaffAttendance::query()->findOrFail($attendance);
        $void->handle($mark, $user->id, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Marca anulada.')]);

        return back();
    }

    public function siteCode(DescribeActiveCondominium $condominium): Response
    {
        $code = StaffSiteCode::query()->first();

        return Inertia::render('condominium/staff/site-code', [
            'condominium' => $condominium->handle()['name'],
            'qr' => $code === null ? null : StaffQr::dataUri($code->content()),
            'renewed_at' => $code?->updated_at?->toIso8601String(),
        ]);
    }

    public function renewSiteCode(RenewStaffSiteCode $renew, #[CurrentUser] User $user): RedirectResponse
    {
        $renew->handle($user->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('QR del condominio listo. Imprimilo y reemplazá el anterior.')]);

        return to_route('condominium.staff.site-code');
    }

    private function day(mixed $value, CarbonImmutable $today): CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return $today;
        }

        $day = CarbonImmutable::parse($value);

        return $day->greaterThan($today) ? $today : $day;
    }
}
