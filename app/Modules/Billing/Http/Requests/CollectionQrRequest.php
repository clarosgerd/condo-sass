<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Support\CollectionQr;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Bloque U: la imagen del QR (opcional si ya hay una) y hasta cuándo vale.
 */
final class CollectionQrRequest extends FormRequest
{
    public const int IMAGE_MAX_KB = 2_048;

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::IMAGE_MAX_KB],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.app(CollectionQr::class)->today()->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['image' => __('imagen del QR'), 'expires_on' => __('vencimiento')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['expires_on.after_or_equal' => __('El QR ya estaría vencido: revisá la fecha.')];
    }

    public function qrImage(): ?UploadedFile
    {
        $image = $this->file('image');

        return $image instanceof UploadedFile ? $image : null;
    }

    public function expiresOn(): ?CarbonImmutable
    {
        return $this->filled('expires_on') ? CarbonImmutable::parse($this->string('expires_on')->toString()) : null;
    }
}
