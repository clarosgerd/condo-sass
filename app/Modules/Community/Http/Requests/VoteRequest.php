<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * VT1 (COM-03): emitir un voto. La opción, la vivienda y si puede votar los revisa CastVote.
 */
final class VoteRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'option_id' => ['required', 'integer'],
            'unit_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['option_id.required' => __('Elegí una de las opciones.')];
    }

    public function optionId(): int
    {
        return $this->integer('option_id');
    }

    public function unitId(): ?int
    {
        return $this->filled('unit_id') ? $this->integer('unit_id') : null;
    }
}
