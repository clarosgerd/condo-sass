<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Z1 (ACC-14): el sobre del lote. Acá solo se mira la forma; cada ingreso y cada salida se valida
 * aparte en SyncVisits, para que uno malo no rechace a los demás.
 */
final class SyncVisitsRequest extends FormRequest
{
    public const int MAX_ITEMS = 200;

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'visits' => ['required_without:exits', 'array', 'list', 'max:'.self::MAX_ITEMS],
            'visits.*' => ['array'],
            'exits' => ['required_without:visits', 'array', 'list', 'max:'.self::MAX_ITEMS],
            'exits.*' => ['array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'visits.required_without' => __('Mandá ingresos o salidas.'),
            'exits.required_without' => __('Mandá ingresos o salidas.'),
            'visits.max' => __('Van hasta :max ingresos por lote.'),
            'exits.max' => __('Van hasta :max salidas por lote.'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visits(): array
    {
        return $this->items('visits');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function exits(): array
    {
        return $this->items('exits');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(string $key): array
    {
        $items = $this->validated()[$key] ?? [];

        /** @var list<array<string, mixed>> */
        return is_array($items) ? array_values(array_filter($items, is_array(...))) : [];
    }
}
