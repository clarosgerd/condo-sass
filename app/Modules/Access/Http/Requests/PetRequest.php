<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\PetSpecies;
use App\Modules\Access\Support\PrivatePhotos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * PV1 (ACC-20): cargar o corregir una mascota, desde la web o la app. La vivienda la revisa SavePet.
 */
final class PetRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['name', 'description'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => trim($value) === '' ? null : trim($value)]);
            }
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:60'],
            'species' => ['required', Rule::enum(PetSpecies::class)],
            'description' => ['nullable', 'string', 'max:200'],
            'photo' => ['nullable', 'image', 'mimes:'.PrivatePhotos::MIMES, 'max:'.PrivatePhotos::MAX_KB],
            'remove_photo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['unit_id' => __('vivienda'), 'name' => __('nombre'), 'species' => __('qué es'), 'description' => __('descripción'), 'photo' => __('foto')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.image' => __('La foto tiene que ser una imagen JPG, PNG o WebP.'),
            'photo.mimes' => __('La foto tiene que ser una imagen JPG, PNG o WebP.'),
            'photo.max' => __('La foto pesa más de :max KB.'),
        ];
    }

    /**
     * @return array{unit_id: int|null, name: string, species: PetSpecies, description: string|null, remove_photo: bool}
     */
    public function petData(): array
    {
        $description = $this->validated('description');

        return [
            'unit_id' => $this->filled('unit_id') ? $this->integer('unit_id') : null,
            'name' => (string) $this->validated('name'),
            'species' => PetSpecies::from((string) $this->validated('species')),
            'description' => is_string($description) ? $description : null,
            'remove_photo' => $this->boolean('remove_photo'),
        ];
    }

    public function photo(): ?UploadedFile
    {
        $photo = $this->file('photo');

        return $photo instanceof UploadedFile ? $photo : null;
    }

    public function photoExtension(): string
    {
        $extension = strtolower((string) $this->photo()?->guessExtension());

        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? $extension : 'jpg';
    }
}
