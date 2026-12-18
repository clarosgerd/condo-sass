<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Requests;

use App\Modules\Community\Enums\DocumentCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use SplFileInfo;

/**
 * I3: título, categoría, roles y archivo de un documento. Al subirlo el archivo es obligatorio; al
 * editarlo, opcional (si viene, reemplaza al anterior). Qué roles valen lo revisa SaveDocument.
 */
final class DocumentRequest extends FormRequest
{
    public const int FILE_MAX_KB = 20_480;

    public const string MIMES = 'pdf,doc,docx,xls,xlsx,odt,ods,jpg,jpeg,png';

    protected function prepareForValidation(): void
    {
        $this->merge(['title' => trim((string) $this->input('title'))]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::enum(DocumentCategory::class)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'max:20'],
            'file' => [$this->route('document') === null ? 'required' : 'nullable', 'file', 'mimes:'.self::MIMES, 'max:'.self::FILE_MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => __('título'), 'category' => __('categoría'), 'roles' => __('quién lo ve'), 'file' => __('archivo')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'roles.required' => __('Elegí quién lo ve: al menos un rol.'),
            'file.required' => __('Subí el archivo del documento.'),
            'file.mimes' => __('El archivo tiene que ser PDF, Word, Excel, OpenDocument o una imagen (JPG o PNG).'),
        ];
    }

    /**
     * @return array{title: string, category: DocumentCategory, roles: list<string>}
     */
    public function documentData(): array
    {
        $roles = $this->input('roles');
        $roles = is_array($roles) ? $roles : [];

        return [
            'title' => $this->string('title')->toString(),
            'category' => DocumentCategory::from($this->string('category')->toString()),
            'roles' => array_values(array_map(strval(...), array_filter($roles, is_string(...)))),
        ];
    }

    /**
     * @return array{file: SplFileInfo, name: string}|null
     */
    public function upload(): ?array
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? ['file' => $file, 'name' => $file->getClientOriginalName()] : null;
    }
}
