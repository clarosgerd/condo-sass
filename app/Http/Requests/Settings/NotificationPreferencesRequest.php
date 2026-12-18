<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Enums\NotificationType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * J2: las preferencias de aviso, igual en la web y en la app. Se mandan los tipos que cambian; los
 * que faltan quedan como estaban.
 */
final class NotificationPreferencesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array', Rule::array(array_column(NotificationType::cases(), 'value'))],
            'preferences.*' => ['required', 'array:mail,push'],
            'preferences.*.mail' => ['required', 'boolean'],
            'preferences.*.push' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, array{mail: bool, push: bool}>
     */
    public function preferences(): array
    {
        $all = [];
        foreach (NotificationType::cases() as $type) {
            $row = $this->input('preferences.'.$type->value);

            if (is_array($row)) {
                $all[$type->value] = ['mail' => filter_var($row['mail'] ?? true, FILTER_VALIDATE_BOOL), 'push' => filter_var($row['push'] ?? true, FILTER_VALIDATE_BOOL)];
            }
        }

        return $all;
    }
}
