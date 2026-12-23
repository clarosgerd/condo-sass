<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Requests;

use App\Modules\Staff\Enums\StaffDocumentKind;
use App\Modules\Staff\Support\StaffFiles;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** PE1: un documento de la ficha (PDF o imagen). */
final class StaffDocumentRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(StaffDocumentKind::class)],
            'title' => ['required', 'string', 'max:120'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'file' => ['required', 'file', 'mimes:'.StaffFiles::DOCUMENT_MIMES, 'max:'.StaffFiles::DOCUMENT_MAX_KB],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['kind' => __('tipo'), 'title' => __('título'), 'expires_on' => __('vencimiento'), 'file' => __('archivo')];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.mimes' => __('El archivo tiene que ser un PDF o una imagen JPG, PNG o WebP.'),
            'file.max' => __('El archivo pesa más de :max KB.'),
        ];
    }

    /** @return array{kind: StaffDocumentKind, title: string, expires_on: ?CarbonImmutable} */
    public function documentData(): array
    {
        $expires = (string) $this->input('expires_on');

        return [
            'kind' => StaffDocumentKind::from((string) $this->input('kind')),
            'title' => trim((string) $this->input('title')),
            'expires_on' => $expires === '' ? null : CarbonImmutable::parse($expires),
        ];
    }

    /** @return array{file: UploadedFile, name: string, extension: string, mime_type: string, size: int} */
    public function upload(): array
    {
        $file = $this->file('file');
        assert($file instanceof UploadedFile);
        $extension = str_replace('jpeg', 'jpg', strtolower((string) $file->guessExtension()));

        return [
            'file' => $file,
            'name' => $file->getClientOriginalName(),
            'extension' => in_array($extension, ['pdf', 'jpg', 'png', 'webp'], true) ? $extension : 'bin',
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
        ];
    }
}
