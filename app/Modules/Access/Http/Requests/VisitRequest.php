<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * K2 (ACC-02): ingreso desde portería. Va el CI o el nombre (en el piloto anotan el CI); lo demás
 * es opcional para que registrar no tarde más que el cuaderno. CI y placa se guardan en mayúsculas
 * y sin espacios.
 *
 * O1: con una invitación (lo que leyó la cámara o el código) los datos que falten salen de ella.
 */
final class VisitRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $clean = fn (string $key, bool $compact) => ($value = $compact
            ? mb_strtoupper(preg_replace('/\s+/u', '', (string) $this->input($key)) ?? '')
            : trim(preg_replace('/\s+/u', ' ', (string) $this->input($key)) ?? '')) === '' ? null : $value;

        $this->merge([
            'document' => $clean('document', true),
            'plate' => $clean('plate', true),
            'name' => $clean('name', false),
            'notes' => $clean('notes', false),
            'unit_id' => $this->filled('unit_id') ? $this->input('unit_id') : null,
            'invitation' => $this->filled('invitation') ? $this->input('invitation') : null,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'type' => ['required', Rule::enum(VisitType::class)],
            'document' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Z-]+$/', 'required_without_all:name,invitation'],
            'name' => ['nullable', 'string', 'max:120', 'required_without_all:document,invitation'],
            'plate' => ['nullable', 'string', 'max:12', 'regex:/^[0-9A-Z-]+$/'],
            'unit_id' => ['nullable', 'integer', Rule::in(array_column(app(ListActiveUnits::class)->handle(), 'id'))],
            'access_point_id' => ['required', 'integer', Rule::in(AccessPoint::query()->where('is_active', true)->pluck('id')->all())],
            'notes' => ['nullable', 'string', 'max:500'],
            'invitation' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'document' => __('CI'),
            'name' => __('nombre'),
            'plate' => __('placa'),
            'unit_id' => __('vivienda'),
            'access_point_id' => __('punto de acceso'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document.required_without_all' => __('Anotá el CI o el nombre.'),
            'name.required_without_all' => __('Anotá el CI o el nombre.'),
            'document.regex' => __('El CI lleva solo números, letras y guion.'),
            'plate.regex' => __('La placa lleva solo números, letras y guion.'),
            'unit_id.in' => __('Elegí una vivienda activa del condominio.'),
            'access_point_id.in' => __('Elegí un punto de acceso activo.'),
        ];
    }

    /**
     * @return array{client_uuid: string, type: string, name: string|null, document: string|null, plate: string|null, unit_id: int|null, access_point_id: int, notes: string|null, invitation: string|null}
     */
    public function visitData(): array
    {
        $data = $this->validated();

        return [
            'client_uuid' => (string) $data['client_uuid'],
            'type' => (string) $data['type'],
            'name' => $data['name'] ?? null,
            'document' => $data['document'] ?? null,
            'plate' => $data['plate'] ?? null,
            'unit_id' => isset($data['unit_id']) ? (int) $data['unit_id'] : null,
            'access_point_id' => (int) $data['access_point_id'],
            'notes' => $data['notes'] ?? null,
            'invitation' => $data['invitation'] ?? null,
        ];
    }
}
