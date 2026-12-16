<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * C5: archivo de viviendas y residentes. La autorización la hace la ruta (`can:`).
 */
final class UnitImportRequest extends FormRequest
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
