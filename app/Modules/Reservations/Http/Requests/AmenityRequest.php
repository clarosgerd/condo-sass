<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Requests;

use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Support\AmenityPhotos;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * RS1: el formulario del área. Las reglas que dependen unas de otras (horario, duraciones) se validan
 * acá con mensajes claros; la base las vuelve a exigir.
 */
final class AmenityRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $blank = fn (string $key): ?string => trim((string) $this->string($key)) === '' ? null : trim((string) $this->string($key));
        $days = $this->input('days');

        $this->merge([
            'name' => preg_replace('/\s+/u', ' ', trim((string) $this->string('name'))),
            'description' => $blank('description'),
            'is_active' => $this->boolean('is_active', true),
            'requires_approval' => $this->boolean('requires_approval', true),
            'all_day' => $this->boolean('all_day'),
            'opens_at' => $blank('opens_at'),
            'closes_at' => $blank('closes_at'),
            'monthly_limit' => $blank('monthly_limit'),
            'remove_photo' => $this->boolean('remove_photo'),
            'days' => is_array($days) ? array_values(array_unique(array_map('intval', $days))) : $days,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|Closure|object>>
     */
    public function rules(): array
    {
        $current = $this->route('amenity');
        $ignore = $current instanceof Amenity ? $current->id : null;
        $timed = $this->boolean('all_day') ? ['exclude'] : ['required', 'date_format:H:i'];

        return [
            'name' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) use ($ignore): void {
                if (Amenity::query()->whereRaw('lower(name) = lower(?)', [(string) $value])->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore))->exists()) {
                    $fail(__('Ya hay otra área con ese nombre.'));
                }
            }],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'requires_approval' => ['boolean'],
            'days' => ['required', 'array', 'list', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            'all_day' => ['boolean'],
            'opens_at' => $timed,
            'closes_at' => [...$timed, ...($this->boolean('all_day') ? [] : ['after:opens_at'])],
            'min_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'max_minutes' => ['required', 'integer', 'gte:min_minutes', 'max:1440'],
            'min_notice_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'monthly_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'photo' => ['nullable', 'image', 'mimes:'.AmenityPhotos::MIMES, 'max:'.AmenityPhotos::MAX_KB],
            'remove_photo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('nombre'),
            'description' => __('descripción'),
            'days' => __('días'),
            'opens_at' => __('desde'),
            'closes_at' => __('hasta'),
            'min_minutes' => __('duración mínima'),
            'max_minutes' => __('duración máxima'),
            'min_notice_hours' => __('anticipación mínima'),
            'max_advance_days' => __('anticipación máxima'),
            'monthly_limit' => __('límite por vivienda'),
            'photo' => __('foto'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'days.required' => __('Elegí al menos un día.'),
            'days.min' => __('Elegí al menos un día.'),
            'closes_at.after' => __('El horario tiene que terminar después de empezar, el mismo día.'),
            'max_minutes.gte' => __('La duración máxima no puede ser menor que la mínima.'),
            'photo.image' => __('La foto tiene que ser una imagen JPG, PNG o WebP.'),
            'photo.mimes' => __('La foto tiene que ser una imagen JPG, PNG o WebP.'),
            'photo.max' => __('La foto pesa más de :max KB.'),
        ];
    }

    /**
     * @return array{name: string, description: string|null, is_active: bool, days: list<int>, opens_at: string|null, closes_at: string|null, min_minutes: int, max_minutes: int, min_notice_hours: int, max_advance_days: int, monthly_limit: int|null, requires_approval: bool}
     */
    public function amenityData(): array
    {
        $allDay = $this->boolean('all_day');
        /** @var list<int> $days */
        $days = $this->validated('days');
        sort($days);

        return [
            'name' => $this->string('name')->toString(),
            'description' => $this->filled('description') ? $this->string('description')->toString() : null,
            'is_active' => $this->boolean('is_active'),
            'days' => $days,
            'opens_at' => $allDay ? null : $this->string('opens_at')->toString(),
            'closes_at' => $allDay ? null : $this->string('closes_at')->toString(),
            'min_minutes' => $this->integer('min_minutes'),
            'max_minutes' => $this->integer('max_minutes'),
            'min_notice_hours' => $this->integer('min_notice_hours'),
            'max_advance_days' => $this->integer('max_advance_days'),
            'monthly_limit' => $this->filled('monthly_limit') ? $this->integer('monthly_limit') : null,
            'requires_approval' => $this->boolean('requires_approval'),
        ];
    }

    public function photo(): ?UploadedFile
    {
        $photo = $this->file('photo');

        return $photo instanceof UploadedFile ? $photo : null;
    }

    /** La extensión según el contenido, no según el nombre que mandó el navegador. */
    public function photoExtension(): string
    {
        $extension = strtolower((string) $this->photo()?->guessExtension());

        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? str_replace('jpeg', 'jpg', $extension) : 'jpg';
    }
}
