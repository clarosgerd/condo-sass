<?php

declare(strict_types=1);

namespace App\Shared\Http;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Archivo de una importación (C5, E2, F4): Excel o CSV de hasta 5 MB. La autorización la hace la
 * ruta (`can:`).
 */
class ImportFileRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('Elegí el archivo.'),
            'file.extensions' => __('El archivo tiene que ser Excel (.xlsx, .xls) o CSV.'),
            'file.max' => __('El archivo no puede pasar de 5 MB.'),
        ];
    }

    public function importFile(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
