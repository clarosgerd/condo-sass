<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\AttendanceKind;
use App\Modules\Staff\Enums\AttendanceMethod;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffWorkplace;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Tenancy\CondominiumScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * PE3 (PER-05 a PER-07): guarda una marca de entrada o salida en el condominio activo.
 *
 * - La persona tiene que ser de la administradora del condominio y trabajar ahí ese día (asignación
 *   abierta o cubriendo a alguien). Una salida pasada la medianoche también vale con el día anterior.
 * - Portería y la propia cuenta: la persona tiene que estar activa, y la hora no puede ser futura (con
 *   FUTURE_MINUTES de tolerancia) ni de hace más de WINDOW_HOURS (lo marcado sin conexión).
 * - A mano (la administración): con motivo, hasta MANUAL_DAYS atrás.
 * - `client_uuid` la hace idempotente: repetirla devuelve la que ya estaba (`duplicate`).
 */
final class RecordStaffAttendance
{
    public const int FUTURE_MINUTES = 5;

    public const int WINDOW_HOURS = 72;

    public const int MANUAL_DAYS = 31;

    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @return array{attendance: StaffAttendance, duplicate: bool}
     */
    public function handle(
        StaffMember $member,
        AttendanceKind $kind,
        CarbonImmutable $markedAt,
        AttendanceMethod $method,
        ?int $recordedBy,
        ?string $reason = null,
        ?string $clientUuid = null,
    ): array {
        $condominium = $this->condominium->handle();

        if ($clientUuid !== null && ($existing = $this->existing($clientUuid, $member, $condominium['id'])) !== null) {
            return ['attendance' => $existing, 'duplicate' => true];
        }

        $this->check($member, $kind, $markedAt, $method, $reason, $condominium['organization_id']);

        $attendance = new StaffAttendance([
            'kind' => $kind,
            'marked_at' => $markedAt,
            'method' => $method,
            'reason' => $reason === null || trim($reason) === '' ? null : trim($reason),
        ]);
        $attendance->forceFill([
            'staff_member_id' => $member->id,
            'organization_id' => $member->organization_id,
            'recorded_by' => $recordedBy,
            'client_uuid' => $clientUuid,
        ]);

        try {
            $attendance->save();
        } catch (UniqueConstraintViolationException) {
            // Dos envíos del mismo lote a la vez: el otro ya la guardó.
            $existing = $clientUuid === null ? null : $this->existing($clientUuid, $member, $condominium['id']);

            if ($existing === null) {
                throw ValidationException::withMessages(['client_uuid' => __('No se pudo guardar la marca. Probá de nuevo.')]);
            }

            return ['attendance' => $existing, 'duplicate' => true];
        }

        return ['attendance' => $attendance, 'duplicate' => false];
    }

    private function existing(string $clientUuid, StaffMember $member, int $condominiumId): ?StaffAttendance
    {
        $existing = StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->where('client_uuid', $clientUuid)->first();

        if ($existing !== null && ($existing->staff_member_id !== $member->id || $existing->condominium_id !== $condominiumId)) {
            throw ValidationException::withMessages(['client_uuid' => __('Ese identificador ya se usó para otra marca.')]);
        }

        return $existing;
    }

    private function check(StaffMember $member, AttendanceKind $kind, CarbonImmutable $markedAt, AttendanceMethod $method, ?string $reason, int $organizationId): void
    {
        if ($member->organization_id !== $organizationId) {
            throw ValidationException::withMessages(['staff_member_id' => __('La persona no es del personal de la administradora de este condominio.')]);
        }

        if ($method !== AttendanceMethod::Manual && ! $member->is_active) {
            throw ValidationException::withMessages(['staff_member_id' => __(':name está desactivada en el personal.', ['name' => $member->name])]);
        }

        if ($markedAt->greaterThan(now()->addMinutes(self::FUTURE_MINUTES))) {
            throw ValidationException::withMessages(['marked_at' => __('La hora no puede ser futura.')]);
        }

        $oldest = $method === AttendanceMethod::Manual ? now()->subDays(self::MANUAL_DAYS) : now()->subHours(self::WINDOW_HOURS);

        if ($markedAt->lessThan($oldest)) {
            throw ValidationException::withMessages(['marked_at' => $method === AttendanceMethod::Manual
                ? __('Solo se corrigen marcas de los últimos :days días.', ['days' => self::MANUAL_DAYS])
                : __('La marca es de hace más de :hours horas.', ['hours' => self::WINDOW_HOURS])]);
        }

        if ($method === AttendanceMethod::Manual && ($reason === null || trim($reason) === '')) {
            throw ValidationException::withMessages(['reason' => __('Anotá el motivo de la corrección.')]);
        }

        $day = CarbonImmutable::parse($markedAt->setTimezone(StaffCalendar::TIMEZONE)->toDateString());
        $works = StaffWorkplace::includes($member->id, $day)
            || ($kind === AttendanceKind::Out && StaffWorkplace::includes($member->id, $day->subDay()));

        if (! $works) {
            throw ValidationException::withMessages(['staff_member_id' => __(':name no trabaja en este condominio ese día.', ['name' => $member->name])]);
        }
    }
}
