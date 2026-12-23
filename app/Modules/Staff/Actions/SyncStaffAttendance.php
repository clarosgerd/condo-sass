<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\AttendanceKind;
use App\Modules\Staff\Enums\AttendanceMethod;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * PE3 (PER-05): las marcas del personal que la portería tomó sin conexión, en un lote. Cada una trae su
 * resultado (`created`, `duplicate` o `rejected` con sus errores) y una mala no frena a las demás. La
 * hora es la del teléfono, en ISO 8601; sin zona se toma la del condominio.
 */
final class SyncStaffAttendance
{
    public function __construct(
        private readonly RecordStaffAttendance $record,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{client_uuid: string|null, status: string, errors?: array<string, list<string>>}>
     */
    public function handle(array $items, ?int $userId): array
    {
        $timezone = $this->condominium->handle()['timezone'];

        return array_map(function (array $item) use ($userId, $timezone): array {
            $uuid = is_string($item['client_uuid'] ?? null) ? $item['client_uuid'] : null;
            $validator = Validator::make($item, [
                'client_uuid' => ['required', 'uuid'],
                'staff_member_id' => ['required', 'integer'],
                'kind' => ['required', Rule::enum(AttendanceKind::class)],
                'marked_at' => ['required', 'date'],
            ]);

            if ($validator->fails()) {
                return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => $validator->errors()->toArray()];
            }

            /** @var array{client_uuid: string, staff_member_id: int|string, kind: string, marked_at: string} $data */
            $data = $validator->validated();
            $member = StaffMember::query()->find((int) $data['staff_member_id']);

            if ($member === null) {
                return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => ['staff_member_id' => [__('La persona no está en el personal.')]]];
            }

            try {
                $result = $this->record->handle(
                    $member,
                    AttendanceKind::from($data['kind']),
                    CarbonImmutable::parse($data['marked_at'], $timezone)->utc(),
                    AttendanceMethod::Gate,
                    $userId,
                    clientUuid: $data['client_uuid'],
                );
            } catch (ValidationException $exception) {
                return ['client_uuid' => $uuid, 'status' => 'rejected', 'errors' => $exception->errors()];
            }

            return ['client_uuid' => $uuid, 'status' => $result['duplicate'] ? 'duplicate' : 'created'];
        }, $items);
    }
}
