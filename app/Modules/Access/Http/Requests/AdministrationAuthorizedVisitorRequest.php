<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Tenancy\Actions\ListActiveUnits;

/**
 * P1 (ACC-11): la administración las carga para cualquier unidad activa.
 */
final class AdministrationAuthorizedVisitorRequest extends AuthorizedVisitorRequest
{
    protected function unitIds(): array
    {
        return array_column(app(ListActiveUnits::class)->handle(), 'id');
    }

    public function messages(): array
    {
        return [...parent::messages(), 'unit_id.in' => __('Elegí una unidad activa.')];
    }
}
