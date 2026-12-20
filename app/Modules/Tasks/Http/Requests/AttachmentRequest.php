<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * S1 (TAR-04): un archivo por pedido, así varios juntos no pasan el límite del servidor.
 */
final class AttachmentRequest extends FormRequest
{
    public const int FILE_MAX_KB = 10_240;

    public const string MIMES = 'jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,ppt,pptx';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:'.self::MIMES, 'max:'.self::FILE_MAX_KB]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('Elegí un archivo.'),
            'file.mimes' => __('El archivo tiene que ser una imagen (JPG, PNG o WebP), PDF, Word, Excel o PowerPoint.'),
            'file.max' => __('El archivo no puede pesar más de :max MB.', ['max' => intdiv(self::FILE_MAX_KB, 1024)]),
            'file.uploaded' => __('No se pudo subir el archivo: puede ser demasiado pesado.'),
        ];
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
