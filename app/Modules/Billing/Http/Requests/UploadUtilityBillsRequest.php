<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * SP6: facturas o avisos de servicios, en PDF o en foto. Hasta 10 por vez y 5 MB cada uno (el
 * límite de una imagen para la IA).
 */
final class UploadUtilityBillsRequest extends FormRequest
{
    public const array MIMES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:5120', 'mimetypes:'.implode(',', self::MIMES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'files.*.mimetypes' => __('Subí un PDF o una foto (JPG, PNG o WEBP).'),
            'files.*.max' => __('Cada archivo puede pesar hasta 5 MB.'),
        ];
    }

    /**
     * @return list<array{file: UploadedFile, name: string, mime: string}>
     */
    public function bills(): array
    {
        /** @var list<UploadedFile> $files */
        $files = $this->file('files', []);

        return array_map(fn (UploadedFile $file): array => [
            'file' => $file,
            'name' => $file->getClientOriginalName(),
            'mime' => (string) $file->getMimeType(),
        ], $files);
    }
}
