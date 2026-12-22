<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Support\VisitInput;
use App\Modules\Access\Support\VisitNotices;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Z1 (ACC-14): el lote que manda portería al volver la conexión. Ingresos primero y salidas después,
 * así un ingreso y su salida pueden ir en el mismo lote. Cada ítem tiene su resultado y uno malo no
 * frena a los demás:
 *
 * - Ingresos: `created`, `duplicate` (ese client_uuid ya estaba) o `rejected` con sus errores. Va con
 *   `entered_at`, la hora del teléfono, que es la que queda en la bitácora.
 * - Salidas, por el client_uuid del ingreso: `exited`, `duplicate` (ya había salido) o `rejected`.
 * - La hora va en ISO 8601; sin zona se toma la del condominio. No puede ser futura (con FUTURE_MINUTES de tolerancia, por relojes corridos) ni de hace más
 *   de WINDOW_HOURS.
 * - Vivienda y punto de acceso alcanza con que sean del condominio, aunque ya estén desactivados: el
 *   ingreso ocurrió cuando estaban activos.
 * - Si la invitación ya no deja entrar (se usó, la anularon, venció), el ingreso se guarda igual como
 *   visita común, porque la persona ya entró, con el motivo en las observaciones y en `warnings`.
 * - El aviso al residente sale solo si el ingreso fue hace menos de NOTICE_MINUTES: uno de hace horas
 *   ya no le sirve.
 */
final class SyncVisits
{
    public const int WINDOW_HOURS = 72;

    public const int FUTURE_MINUTES = 5;

    public const int NOTICE_MINUTES = 30;

    public function __construct(
        private readonly RegisterVisit $register,
        private readonly RegisterExits $exits,
        private readonly VisitNotices $notices,
        private readonly DescribeUnits $units,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $visits
     * @param  list<array<string, mixed>>  $exits
     * @return array{visits: list<array<string, mixed>>, exits: list<array<string, mixed>>}
     */
    public function handle(array $visits, array $exits, ?int $userId): array
    {
        $unitIds = array_keys($this->units->handle(array_values(array_filter(
            array_map(fn (array $item) => is_numeric($item['unit_id'] ?? null) ? (int) $item['unit_id'] : null, $visits),
        ))));
        $pointIds = array_values(AccessPoint::query()->pluck('id')->map(intval(...))->all());

        return [
            'visits' => array_map(fn (array $item) => $this->visit($item, $unitIds, $pointIds, $userId), $visits),
            'exits' => array_map(fn (array $item) => $this->exit($item, $userId), $exits),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<int>  $unitIds
     * @param  list<int>  $pointIds
     * @return array<string, mixed>
     */
    private function visit(array $item, array $unitIds, array $pointIds, ?int $userId): array
    {
        $uuid = is_string($item['client_uuid'] ?? null) ? $item['client_uuid'] : null;
        $validator = Validator::make(
            VisitInput::clean($item),
            [...VisitInput::rules($unitIds, $pointIds), 'entered_at' => ['required', 'date']],
            [...VisitInput::messages(), 'unit_id.in' => __('La vivienda no es de este condominio.'), 'access_point_id.in' => __('El punto de acceso no es de este condominio.')],
            VisitInput::attributes(),
        );

        if ($validator->fails()) {
            return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => $validator->errors()->toArray()];
        }

        $at = $this->when($validator->validated()['entered_at']);

        if (is_string($at)) {
            return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => ['entered_at' => [$at]]];
        }

        $data = VisitInput::data($validator->validated());
        $warnings = [];

        try {
            $result = $this->register->handle($data, $userId, $at);
        } catch (ValidationException $exception) {
            $reason = $exception->errors()['invitation'][0] ?? null;

            if ($reason === null || $data['invitation'] === null) {
                return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => $exception->errors()];
            }

            $warnings[] = ['code' => 'invitation', 'message' => $reason];
            $result = $this->register->handle([
                ...$data,
                'invitation' => null,
                'name' => $data['name'] ?? ($data['document'] === null ? (string) __('Sin nombre (invitación no válida)') : null),
                'notes' => mb_substr(trim(($data['notes'] ?? '').' '.__('Sin conexión, con invitación: :reason', ['reason' => $reason])), 0, 500),
            ], $userId, $at);
        }

        $visit = $result['visit'];

        if (! $result['created']) {
            return ['client_uuid' => $uuid, 'status' => 'duplicate', 'id' => $visit->id];
        }

        if ($visit->restricted_person_id !== null) {
            $warnings[] = ['code' => 'restricted', 'message' => (string) __('Coincide con una persona restringida.')];
        }

        if ($visit->off_schedule) {
            $warnings[] = ['code' => 'off_schedule', 'message' => (string) __('Vino fuera de su día u horario.')];
        }

        if ($at->greaterThanOrEqualTo(CarbonImmutable::now()->subMinutes(self::NOTICE_MINUTES))) {
            $this->notices->entered($visit);
        }

        return ['client_uuid' => $uuid, 'status' => 'created', 'id' => $visit->id, 'warnings' => $warnings];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function exit(array $item, ?int $userId): array
    {
        $uuid = is_string($item['client_uuid'] ?? null) ? $item['client_uuid'] : null;
        $validator = Validator::make($item, ['client_uuid' => ['required', 'uuid'], 'exited_at' => ['required', 'date']]);

        if ($validator->fails()) {
            return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => $validator->errors()->toArray()];
        }

        $at = $this->when($validator->validated()['exited_at']);

        if (is_string($at)) {
            return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => ['exited_at' => [$at]]];
        }

        $visit = Visit::query()->where('client_uuid', $uuid)->first();

        if ($visit === null) {
            return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => ['client_uuid' => [(string) __('No encontramos ese ingreso.')]]];
        }

        $exited = $this->exits->handle([$visit->id], $userId, $at) === 1;

        return ['client_uuid' => $uuid, 'status' => $exited ? 'exited' : 'duplicate', 'id' => $visit->id];
    }

    /**
     * La hora del teléfono en UTC, o el motivo por el que no se acepta. Con zona es ese instante; sin
     * zona, la hora del condominio. Una un poco adelantada vale como ahora.
     */
    private function when(mixed $value): CarbonImmutable|string
    {
        $at = CarbonImmutable::parse(is_scalar($value) ? (string) $value : '', $this->condominium->handle()['timezone'])->utc();
        $now = CarbonImmutable::now();

        if ($at->greaterThan($now->addMinutes(self::FUTURE_MINUTES))) {
            return (string) __('La hora es futura: revisá la hora del teléfono.');
        }

        if ($at->lessThan($now->subHours(self::WINDOW_HOURS))) {
            return (string) __('Pasaron más de :hours horas: avisale a la administración.', ['hours' => self::WINDOW_HOURS]);
        }

        return $at->min($now);
    }
}
