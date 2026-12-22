<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Requests;

use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Support\AmenityPhotos;
use App\Shared\Money\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * RS1: el formulario del área. Las reglas que dependen unas de otras (horario, duraciones) se validan
 * acá con mensajes claros; la base las vuelve a exigir. RP1: los montos se tipean en bolivianos ("150",
 * "150,50") y se guardan en centavos; vacío es 0.
 */
final class AmenityRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $blank = fn (string $key): ?string => trim((string) $this->string($key)) === '' ? null : trim((string) $this->string($key));
        $days = $this->input('days');
        $money = function (string $key): mixed {
            $value = $this->input($key) ?? '';

            if (! is_string($value)) {
                return $value;
            }

            $value = trim(str_replace(',', '.', $value));

            return $value === '' ? '0' : $value;
        };
        $count = fn (string $key): mixed => $this->input($key) === null || $this->input($key) === '' ? 0 : $this->input($key);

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
            'price' => $money('price'),
            'booking_amount' => $money('booking_amount'),
            'deposit' => $money('deposit'),
            'balance_due_days' => $count('balance_due_days'),
            'refund_notice_days' => $count('refund_notice_days'),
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
            'price' => ['required', 'regex:'.Money::INPUT_PATTERN],
            'booking_amount' => ['required', 'regex:'.Money::INPUT_PATTERN],
            'deposit' => ['required', 'regex:'.Money::INPUT_PATTERN],
            'balance_due_days' => ['required', 'integer', 'min:0', 'max:365'],
            'refund_notice_days' => ['required', 'integer', 'min:0', 'max:365'],
        ];
    }

    /**
     * RP1: la reserva es una parte del precio: si el uso se cobra, hay que pagar algo para reservar, y no
     * más que el precio.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['price', 'booking_amount'])) {
                return;
            }

            $price = Money::toMinor((string) $this->input('price'));
            $booking = Money::toMinor((string) $this->input('booking_amount'));

            if ($price > 0 && $booking === 0) {
                $validator->errors()->add('booking_amount', __('Poné cuánto se paga para reservar: puede ser todo el precio.'));
            } elseif ($booking > $price) {
                $validator->errors()->add('booking_amount', __('La reserva no puede ser más que el precio de uso.'));
            }
        }];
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
            'price' => __('precio de uso'),
            'booking_amount' => __('reserva'),
            'deposit' => __('garantía'),
            'balance_due_days' => __('días antes para el saldo'),
            'refund_notice_days' => __('días para devolver la reserva'),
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
            'price.regex' => __('Escribí el monto en bolivianos, con hasta dos decimales.'),
            'booking_amount.regex' => __('Escribí el monto en bolivianos, con hasta dos decimales.'),
            'deposit.regex' => __('Escribí el monto en bolivianos, con hasta dos decimales.'),
        ];
    }

    /**
     * @return array{name: string, description: string|null, is_active: bool, days: list<int>, opens_at: string|null, closes_at: string|null, min_minutes: int, max_minutes: int, min_notice_hours: int, max_advance_days: int, monthly_limit: int|null, requires_approval: bool, price: int, booking_amount: int, deposit: int, balance_due_days: int, refund_notice_days: int}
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
            'price' => Money::toMinor((string) $this->input('price')),
            'booking_amount' => Money::toMinor((string) $this->input('booking_amount')),
            'deposit' => Money::toMinor((string) $this->input('deposit')),
            'balance_due_days' => $this->integer('balance_due_days'),
            'refund_notice_days' => $this->integer('refund_notice_days'),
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
