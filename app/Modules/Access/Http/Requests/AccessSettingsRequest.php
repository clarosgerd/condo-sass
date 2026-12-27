<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Models\AccessSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * FV1: el plazo en días de las fotos de visitas. La autorización la hace la ruta.
 */
final class AccessSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return ['visit_photo_days' => ['required', 'integer', 'min:1', 'max:'.AccessSettings::MAX_PHOTO_DAYS]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['visit_photo_days' => __('días')];
    }
}
