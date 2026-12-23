<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffPosition;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * PE1 (PER-01): da de alta o edita la ficha de una persona del personal. Al desactivarla terminan hoy
 * sus asignaciones abiertas: deja de trabajar en los condominios.
 */
final class SaveStaffMember
{
    /**
     * @param  array{name: string, document_number: ?string, phone: ?string, position: StaffPosition, hired_on: ?CarbonImmutable, is_active: bool, notes: ?string}  $data
     * @param  array{file: SplFileInfo, extension: string}|null  $photo
     */
    public function handle(int $organizationId, ?StaffMember $member, array $data, ?array $photo = null, bool $removePhoto = false, ?CarbonImmutable $today = null): StaffMember
    {
        $member ??= new StaffMember;
        $previous = $member->photo_path;
        $stored = $photo === null ? null : StaffFiles::store($photo['file'], $photo['extension'], $organizationId, 'photo');
        $today ??= StaffCalendar::today();

        try {
            DB::transaction(function () use ($member, $data, $organizationId, $stored, $removePhoto, $today): void {
                $deactivating = $member->exists && $member->is_active && ! $data['is_active'];
                $member->fill($data);
                $member->organization_id = $organizationId;

                if ($stored !== null || $removePhoto) {
                    $member->photo_path = $stored;
                }

                $member->save();

                if ($deactivating) {
                    $this->endAssignments($member, $today);
                }
            });
        } catch (Throwable $exception) {
            StaffFiles::delete($stored);

            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['document_number' => __('Ya hay otra persona del personal con ese CI.')]);
            }

            throw $exception;
        }

        if (($stored !== null || $removePhoto) && $previous !== null) {
            StaffFiles::delete($previous);
        }

        return $member;
    }

    /** Las que siguen abiertas terminan hoy; las que todavía no empezaron se borran. */
    private function endAssignments(StaffMember $member, CarbonImmutable $today): void
    {
        $open = StaffAssignment::forOrganization($member->organization_id)
            ->where('staff_member_id', $member->id)->openOn($today)->get();

        foreach ($open as $assignment) {
            if ($assignment->starts_on->toDateString() > $today->toDateString()) {
                $assignment->delete();

                continue;
            }

            $assignment->forceFill(['ends_on' => $today->toDateString()])->save();
        }
    }
}
