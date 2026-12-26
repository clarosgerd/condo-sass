<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Enums\SupplierCategory;
use App\Modules\Billing\Support\SupplierDirectory;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SD1 (ACC-21): los proveedores recomendados desde la app.
 */
#[Group('Proveedores recomendados', weight: 4)]
final class RecommendedSupplierController extends Controller
{
    /**
     * Los proveedores que recomienda la administración, por rubro: nombre, contacto, teléfono y una
     * nota. Sin NIT, correo ni egresos.
     */
    #[QueryParameter('category', description: 'El rubro (`plumbing`, `electrical`, `gas`…); sin él, todos.', type: 'string')]
    public function index(Request $request, SupplierDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->list(SupplierCategory::tryFrom((string) $request->query('category')))]);
    }
}
