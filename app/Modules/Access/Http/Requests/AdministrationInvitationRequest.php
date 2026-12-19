<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Requests;

use App\Modules\Tenancy\Actions\ListActiveUnits;

/**
 * O3 (ACC-09): la administración invita para cualquier unidad activa, incluida "Administración". Lo
 * demás es igual que para un residente.
 */
final class AdministrationInvitationRequest extends VisitInvitationRequest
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
