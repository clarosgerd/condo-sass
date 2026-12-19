<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * K3 (ACC-03): salida de una o varias visitas. Solo ids de visitas del condominio activo.
 */
final class ExitsRequest extends FormRequest
{
    /** Tope de una salida masiva. */
    public const int MAX = 200;

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'visit_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'visit_ids.*' => ['integer', 'distinct', Rule::exists('visits', 'id')->where('condominium_id', app(TenantContext::class)->idOrFail())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'visit_ids.required' => __('Elegí al menos una visita.'),
            'visit_ids.*.exists' => __('Una de las visitas no es de este condominio.'),
        ];
    }

    /**
     * @return list<int>
     */
    public function visitIds(): array
    {
        $ids = $this->validated('visit_ids');

        return is_array($ids) ? array_values(array_map(fn (mixed $id): int => (int) $id, $ids)) : [];
    }
}
