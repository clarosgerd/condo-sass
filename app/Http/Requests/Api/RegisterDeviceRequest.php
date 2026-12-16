<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\DevicePlatform;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * D5: alta del token push del dispositivo.
 */
final class RegisterDeviceRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule|Enum>>
     */
    public function rules(): array
    {
        return [
            'platform' => ['required', 'string', Rule::enum(DevicePlatform::class)],
            'token' => ['required', 'string', 'max:512'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['platform' => __('plataforma'), 'token' => __('token de notificaciones')];
    }
}
