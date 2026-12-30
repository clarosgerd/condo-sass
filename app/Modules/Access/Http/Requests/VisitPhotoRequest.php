<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\VisitPhotoKind;
use App\Modules\Access\Support\VisitPhotos;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * FV1 (ACC-16): una foto de una visita (multipart), en la web y en la app del guardia. La
 * autorización la hace la ruta (`can:photos`).
 */
final class VisitPhotoRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:'.VisitPhotos::MIMES, 'max:'.VisitPhotos::MAX_KB],
            'kind' => ['required', Rule::enum(VisitPhotoKind::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => __('Elegí o sacá una foto.'),
            'photo.image' => __('La foto tiene que ser una imagen JPG, PNG o WebP.'),
            'photo.mimes' => __('La foto tiene que ser una imagen JPG, PNG o WebP.'),
            'photo.max' => __('La foto pesa más de :max KB.'),
        ];
    }

    public function photo(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('photo');
    }

    public function extension(): string
    {
        return strtolower($this->photo()->extension() ?: 'jpg');
    }

    public function kind(): VisitPhotoKind
    {
        return VisitPhotoKind::from($this->string('kind')->toString());
    }
}
