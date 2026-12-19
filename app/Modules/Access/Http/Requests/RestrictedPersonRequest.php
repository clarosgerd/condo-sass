<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * L1: alta y edición de una persona restringida. El CI se guarda como en las visitas (mayúsculas,
 * sin espacios) para que coincida. Una sola activa por CI y alcance.
 */
final class RestrictedPersonRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $this->input('name')) ?? '');

        $this->merge([
            'document' => mb_strtoupper(preg_replace('/\s+/u', '', (string) $this->input('document')) ?? ''),
            'name' => $name === '' ? null : $name,
            'reason' => trim((string) $this->input('reason')),
            'unit_id' => $this->filled('unit_id') ? $this->input('unit_id') : null,
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|Closure|object>>
     */
    public function rules(): array
    {
        $current = $this->route('restrictedPerson');
        $ignore = $current instanceof RestrictedPerson ? $current->id : null;
        $units = array_column(app(ListActiveUnits::class)->handle(), 'id');

        // La vivienda que ya tenía vale aunque se haya desactivado: si no, no se podría levantar.
        if ($current instanceof RestrictedPerson && $current->unit_id !== null) {
            $units[] = $current->unit_id;
        }

        return [
            'document' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Z-]+$/', function (string $attribute, mixed $value, Closure $fail) use ($ignore): void {
                if (! $this->boolean('is_active')) {
                    return;
                }

                $unitId = $this->filled('unit_id') ? (int) $this->input('unit_id') : null;
                $taken = RestrictedPerson::query()->where('is_active', true)->where('document', (string) $value)
                    ->when($unitId === null, fn ($query) => $query->whereNull('unit_id'), fn ($query) => $query->where('unit_id', $unitId))
                    ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore))
                    ->exists();

                if ($taken) {
                    $fail(__('Ese CI ya está restringido con el mismo alcance.'));
                }
            }],
            'name' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:500'],
            'unit_id' => ['nullable', 'integer', Rule::in($units)],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['document' => __('CI'), 'reason' => __('motivo'), 'unit_id' => __('alcance')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document.regex' => __('El CI lleva solo números, letras y guion.'),
            'unit_id.in' => __('Elegí una vivienda activa del condominio.'),
        ];
    }

    /**
     * @return array{document: string, name: string|null, reason: string, unit_id: int|null, is_active: bool}
     */
    public function personData(): array
    {
        $data = $this->validated();

        return [
            'document' => (string) $data['document'],
            'name' => isset($data['name']) ? (string) $data['name'] : null,
            'reason' => (string) $data['reason'],
            'unit_id' => isset($data['unit_id']) ? (int) $data['unit_id'] : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
