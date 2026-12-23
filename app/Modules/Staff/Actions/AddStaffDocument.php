<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffDocumentKind;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Support\StaffFiles;
use Carbon\CarbonImmutable;
use SplFileInfo;
use Throwable;

/** PE1 (PER-01): suma un documento a la ficha (contrato, antecedentes, certificado). */
final class AddStaffDocument
{
    /**
     * @param  array{kind: StaffDocumentKind, title: string, expires_on: ?CarbonImmutable}  $data
     * @param  array{file: SplFileInfo, name: string, extension: string, mime_type: string, size: int}  $upload
     */
    public function handle(StaffMember $member, array $data, array $upload, ?int $uploadedBy = null): StaffDocument
    {
        $path = StaffFiles::store($upload['file'], $upload['extension'], $member->organization_id, 'file');

        try {
            $document = new StaffDocument($data);
            $document->forceFill([
                'staff_member_id' => $member->id,
                'file_path' => $path,
                'file_name' => mb_substr($upload['name'], 0, 255),
                'mime_type' => mb_substr($upload['mime_type'], 0, 100),
                'file_size' => $upload['size'],
                'uploaded_by' => $uploadedBy,
            ])->save();
        } catch (Throwable $exception) {
            StaffFiles::delete($path);

            throw $exception;
        }

        return $document;
    }
}
