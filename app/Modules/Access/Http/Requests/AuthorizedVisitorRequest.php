<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\AuthorizedVisitorType;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * P1 (ACC-11): alta y edición de una visita frecuente. El CI y la placa se guardan como en las
 * visitas, para que coincidan. La unidad solo se elige en el alta.
 */
class AuthorizedVisitorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $compact = fn (string $key): ?string => ($value = mb_strtoupper(preg_replace('/\s+/u', '', $this->text($key)) ?? '')) === '' ? null : $value;

        $this->merge([
            'name' => trim(preg_replace('/\s+/u', ' ', $this->text('name')) ?? ''),
            'document' => $compact('document'),
            'plate' => $compact('plate'),
            'starts_at' => $this->text('starts_at') === '' ? null : $this->text('starts_at'),
            'ends_at' => $this->text('ends_at') === '' ? null : $this->text('ends_at'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * Las unidades para las que puede cargar.
     *
     * @return list<int>
     */
    protected function unitIds(): array
    {
        return array_column(app(ListResidentUnits::class)->handle((int) $this->user()?->id), 'id');
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            ...($this->route('authorizedVisitor') instanceof AuthorizedVisitor ? [] : [
                'unit_id' => ['required', 'integer', Rule::in($this->unitIds())],
            ]),
            'type' => ['required', Rule::enum(AuthorizedVisitorType::class)],
            'name' => ['required', 'string', 'max:120'],
            'document' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Z-]+$/'],
            'plate' => ['nullable', 'string', 'max:12', 'regex:/^[0-9A-Z-]+$/'],
            'days' => ['required', 'array', 'list', 'max:7'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'starts_at' => ['nullable', 'required_with:ends_at', 'date_format:H:i'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date_format:H:i', 'different:starts_at'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'unit_id' => __('unidad'),
            'name' => __('nombre'),
            'document' => __('CI'),
            'plate' => __('placa'),
            'days' => __('días'),
            'days.*' => __('día'),
            'starts_at' => __('desde'),
            'ends_at' => __('hasta'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $hours = __('Completá las dos horas, o dejá las dos vacías si viene a cualquier hora.');

        return [
            'unit_id.in' => __('Elegí una de tus unidades.'),
            'document.regex' => __('El CI lleva solo números, letras y guion.'),
            'plate.regex' => __('La placa lleva solo números, letras y guion.'),
            'days.required' => __('Elegí al menos un día.'),
            'starts_at.required_with' => $hours,
            'ends_at.required_with' => $hours,
            'ends_at.different' => __('La hora de fin tiene que ser distinta de la de inicio.'),
        ];
    }

    /**
     * @return array{type: string, name: string, document: string, plate: string|null, days: list<int>, starts_at: string|null, ends_at: string|null, is_active: bool}
     */
    public function visitorData(): array
    {
        $data = $this->validated();
        $days = array_map(intval(...), array_values($data['days']));
        sort($days);

        return [
            'type' => (string) $data['type'],
            'name' => (string) $data['name'],
            'document' => (string) $data['document'],
            'plate' => $data['plate'] ?? null,
            'days' => $days,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /** Un arreglo en lugar de un texto cuenta como vacío. */
    private function text(string $key): string
    {
        $value = $this->input($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
