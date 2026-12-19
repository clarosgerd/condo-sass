<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Models\AccessPoint;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

/**
 * Alta y edición de un punto de acceso (K1). El nombre es único en el condominio sin distinguir
 * mayúsculas, igual que el índice de la tabla.
 */
final class AccessPointRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => preg_replace('/\s+/u', ' ', trim((string) $this->input('name'))),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|Closure>>
     */
    public function rules(): array
    {
        $point = $this->route('accessPoint');
        $ignore = $point instanceof AccessPoint ? $point->id : null;

        return [
            'name' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) use ($ignore): void {
                $taken = DB::table('access_points')
                    ->where('condominium_id', app(TenantContext::class)->idOrFail())
                    ->whereRaw('lower(name) = lower(?)', [(string) $value])
                    ->when($ignore !== null, fn ($query) => $query->where('id', '<>', $ignore))
                    ->exists();

                if ($taken) {
                    $fail(__('Ya hay un punto de acceso con ese nombre.'));
                }
            }],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array{name: string, is_active: bool}
     */
    public function pointData(): array
    {
        /** @var array{name: string, is_active: bool} */
        return $this->validated();
    }
}
