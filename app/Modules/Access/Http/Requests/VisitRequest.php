<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Support\VisitInput;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * K2 (ACC-02): ingreso desde portería. Va el CI o el nombre (en el piloto anotan el CI); lo demás
 * es opcional para que registrar no tarde más que el cuaderno. Limpieza y reglas en VisitInput,
 * las mismas del lote sin conexión (Z1).
 *
 * O1: con una invitación (lo que leyó la cámara o el código) los datos que falten salen de ella.
 */
final class VisitRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(VisitInput::clean($this->all()));
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return VisitInput::rules(
            array_column(app(ListActiveUnits::class)->handle(), 'id'),
            array_values(AccessPoint::query()->where('is_active', true)->pluck('id')->map(intval(...))->all()),
        );
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return VisitInput::attributes();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return VisitInput::messages();
    }

    /**
     * @return array{client_uuid: string, type: string, name: string|null, document: string|null, plate: string|null, unit_id: int|null, access_point_id: int, notes: string|null, invitation: string|null}
     */
    public function visitData(): array
    {
        return VisitInput::data($this->validated());
    }
}
