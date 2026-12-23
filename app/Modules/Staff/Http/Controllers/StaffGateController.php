<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Staff\Actions\RecordStaffAttendance;
use App\Modules\Staff\Actions\SyncStaffAttendance;
use App\Modules\Staff\Enums\AttendanceKind;
use App\Modules\Staff\Enums\AttendanceMethod;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\StaffFiles;
use App\Modules\Staff\Support\StaffGateRoster;
use App\Modules\Staff\Support\StaffTokens;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PE3 (PER-05): portería escanea la credencial del personal y marca su entrada o salida. Responde JSON:
 * lo llama la pantalla de portería, que sin conexión usa el paquete y sincroniza después.
 */
final class StaffGateController extends Controller
{
    /** Quién es, por lo que leyó la cámara. No marca nada: portería confirma entrada o salida. */
    public function lookup(Request $request, DescribeActiveCondominium $condominium): JsonResponse
    {
        $data = $request->validate(['credential' => ['required', 'string', 'max:200']]);
        $token = StaffTokens::fromContent($data['credential'], StaffMember::CREDENTIAL_PREFIX);

        if ($token === null) {
            throw ValidationException::withMessages(['credential' => __('Eso no es una credencial del personal.')]);
        }

        $member = StaffMember::query()->where('credential_hash', StaffTokens::hash($token))->first();

        if ($member === null || $member->organization_id !== $condominium->handle()['organization_id']) {
            throw ValidationException::withMessages(['credential' => __('La credencial no es válida: puede que la hayan renovado.')]);
        }

        if (! $member->is_active || ! StaffGateRoster::worksNow($member)) {
            throw ValidationException::withMessages(['credential' => __(':name no trabaja hoy en este condominio.', ['name' => $member->name])]);
        }

        return response()->json(['member' => StaffGateRoster::describe($member)]);
    }

    public function store(Request $request, RecordStaffAttendance $record, #[CurrentUser] User $user): JsonResponse
    {
        $data = $request->validate([
            'staff_member_id' => ['required', 'integer'],
            'kind' => ['required', Rule::enum(AttendanceKind::class)],
            'client_uuid' => ['required', 'uuid'],
        ]);
        $member = StaffMember::query()->find((int) $data['staff_member_id']);

        if ($member === null) {
            throw ValidationException::withMessages(['staff_member_id' => __('La persona no está en el personal.')]);
        }

        $result = $record->handle($member, AttendanceKind::from($data['kind']), CarbonImmutable::now(), AttendanceMethod::Gate, $user->id, clientUuid: $data['client_uuid']);

        return response()->json([
            'status' => $result['duplicate'] ? 'duplicate' : 'created',
            'kind' => $result['attendance']->kind->value,
            'marked_at' => $result['attendance']->marked_at->toIso8601String(),
        ]);
    }

    /** El personal de hoy, para reconocer credenciales sin conexión. */
    public function package(DescribeActiveCondominium $condominium): JsonResponse
    {
        return response()->json([
            'condominium_id' => $condominium->handle()['id'],
            'generated_at' => now()->toIso8601String(),
            'staff' => StaffGateRoster::today(),
        ]);
    }

    public function sync(Request $request, SyncStaffAttendance $sync, #[CurrentUser] User $user): JsonResponse
    {
        $data = $request->validate(['items' => ['required', 'array', 'max:200'], 'items.*' => ['array']]);

        /** @var list<array<string, mixed>> $items */
        $items = array_values($data['items']);

        return response()->json(['items' => $sync->handle($items, $user->id)]);
    }

    /** La foto, para que portería vea que es la persona. Solo de quien trabaja hoy acá. */
    public function photo(StaffMember $staffMember, DescribeActiveCondominium $condominium): StreamedResponse
    {
        abort_if($staffMember->organization_id !== $condominium->handle()['organization_id'] || $staffMember->photo_path === null || ! StaffGateRoster::worksNow($staffMember), 404);

        return StaffFiles::show($staffMember->photo_path);
    }
}
