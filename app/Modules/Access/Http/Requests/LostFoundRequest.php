<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\LostFoundKind;
use App\Modules\Access\Enums\LostFoundSubject;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Support\LostFoundPhotos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * LF1 (ACC-19): publicar un aviso de perdidos y encontrados, desde la web o la app. La vivienda la
 * revisa PostLostFound.
 */
final class LostFoundRequest extends FormRequest
{
    /** PV1: con `pet_id`, el aviso sale de una mascota cargada, y hay que poder editarla. */
    public function authorize(): bool
    {
        return ! $this->filled('pet_id') || ($this->pet() !== null && Gate::allows('update', $this->pet()));
    }

    protected function prepareForValidation(): void
    {
        foreach (['title', 'description', 'place'] as $field) {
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
            'kind' => ['required', Rule::enum(LostFoundKind::class)],
            'subject' => ['required', Rule::enum(LostFoundSubject::class)],
            'title' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'place' => ['nullable', 'string', 'max:120'],
            'show_unit' => ['boolean'],
            'unit_id' => ['nullable', 'integer'],
            'photo' => ['nullable', 'image', 'mimes:'.LostFoundPhotos::MIMES, 'max:'.LostFoundPhotos::MAX_KB],
            'pet_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'kind' => __('tipo'), 'subject' => __('qué es'), 'title' => __('título'), 'description' => __('descripción'),
            'place' => __('dónde'), 'unit_id' => __('vivienda'), 'photo' => __('foto'),
        ];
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
     * @return array{kind: LostFoundKind, subject: LostFoundSubject, title: string, description: string|null, place: string|null, show_unit: bool, unit_id: int|null}
     */
    public function postData(): array
    {
        $text = fn (string $field): ?string => is_string($value = $this->validated($field)) ? $value : null;

        return [
            'kind' => LostFoundKind::from((string) $this->validated('kind')),
            'subject' => LostFoundSubject::from((string) $this->validated('subject')),
            'title' => (string) $this->validated('title'),
            'description' => $text('description'),
            'place' => $text('place'),
            'show_unit' => $this->boolean('show_unit'),
            'unit_id' => $this->filled('unit_id') ? $this->integer('unit_id') : null,
        ];
    }

    public function photo(): ?UploadedFile
    {
        $photo = $this->file('photo');

        return $photo instanceof UploadedFile ? $photo : null;
    }

    /** PV1 (ACC-20): la mascota de la que sale el aviso, si la hay. */
    public function pet(): ?UnitPet
    {
        return $this->filled('pet_id') ? UnitPet::query()->find($this->integer('pet_id')) : null;
    }

    /** Sin foto nueva, la de la mascota (se copia). */
    public function photoToCopy(): ?string
    {
        return $this->photo() === null ? $this->pet()?->photo_path : null;
    }

    public function photoExtension(): string
    {
        $extension = strtolower((string) $this->photo()?->guessExtension());

        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? $extension : 'jpg';
    }
}
