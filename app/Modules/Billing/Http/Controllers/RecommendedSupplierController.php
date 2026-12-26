<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Enums\SupplierCategory;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\SupplierDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SD1 (ACC-21): los proveedores que recomienda la administración, para que los residentes los
 * llamen. La autorización va en la ruta (`can:`).
 */
final class RecommendedSupplierController extends Controller
{
    public function index(Request $request, SupplierDirectory $directory): Response
    {
        $category = SupplierCategory::tryFrom((string) $request->query('rubro'));

        return Inertia::render('condominium/suppliers/index', [
            'suppliers' => $directory->list($category),
            'categories' => $directory->categories(),
            'category' => $category?->value,
            'can' => ['manage' => Gate::allows('create', Supplier::class)],
        ]);
    }
}
