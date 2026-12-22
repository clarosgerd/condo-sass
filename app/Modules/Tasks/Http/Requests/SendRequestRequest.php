<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * T1: lo que escribe quien envía una solicitud. Que la categoría y la ubicación sirvan lo controla
 * SendRequest.
 */
final class SendRequestRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->string('title')),
            'description' => trim((string) $this->string('description')) ?: null,
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => __('qué pasa'), 'description' => __('detalles'), 'category_id' => __('categoría'), 'location_id' => __('ubicación')];
    }

    /**
     * @return array{title: string, description: string|null, category_id: int, location_id: int|null}
     */
    public function requestData(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'description' => $this->input('description'),
            'category_id' => $this->integer('category_id'),
            'location_id' => $this->integer('location_id') ?: null,
        ];
    }
}
