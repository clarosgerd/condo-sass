<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Requests;

use App\Modules\Tasks\Enums\CategoryKind;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\TaskCategory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * R1: alta y edición de una categoría o de una ubicación, según la ruta. El nombre es único en el
 * condominio sin distinguir mayúsculas, igual que el índice de la tabla.
 */
final class CatalogRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => preg_replace('/\s+/u', ' ', trim((string) $this->string('name'))),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|Closure|object>>
     */
    public function rules(): array
    {
        $isCategory = $this->routeIs('condominium.tasks.categories.*');
        $current = $this->route($isCategory ? 'taskCategory' : 'location');
        $ignore = $current instanceof TaskCategory || $current instanceof Location ? $current->id : null;

        return [
            'name' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) use ($isCategory, $ignore): void {
                $query = $isCategory ? TaskCategory::query() : Location::query();

                if ($query->whereRaw('lower(name) = lower(?)', [(string) $value])->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore))->exists()) {
                    $fail(__('Ya hay otra con ese nombre.'));
                }
            }],
            'kind' => $isCategory ? ['required', Rule::enum(CategoryKind::class)] : ['exclude'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => __('nombre'), 'kind' => __('tipo')];
    }

    /**
     * @return array{name: string, kind: CategoryKind, is_active: bool}
     */
    public function categoryData(): array
    {
        return [...$this->locationData(), 'kind' => CategoryKind::from($this->string('kind')->toString())];
    }

    /**
     * @return array{name: string, is_active: bool}
     */
    public function locationData(): array
    {
        return ['name' => $this->string('name')->toString(), 'is_active' => $this->boolean('is_active')];
    }
}
