<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\SaveSupplier;
use App\Modules\Billing\Enums\SupplierCategory;
use App\Modules\Billing\Http\Requests\SupplierRequest;
use App\Modules\Billing\Listings\SupplierList;
use App\Modules\Billing\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * EG1 (ACC-21): el directorio de proveedores del condominio. Uno con egresos no se borra: se
 * desactiva. La autorización va en cada ruta (`can:`).
 */
final class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $list = new SupplierList($request);

        return Inertia::render('condominium/billing/suppliers/index', [
            'suppliers' => $list->listing->paginate($list->query())->through(fn (Supplier $supplier) => [
                ...$this->present($supplier),
                'expenses_count' => (int) $supplier->getAttribute('expenses_count'),
            ]),
            'filters' => $list->filters(),
            'can' => ['create' => Gate::allows('create', Supplier::class)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('condominium/billing/suppliers/create', ['categories' => SupplierCategory::options()]);
    }

    public function store(SupplierRequest $request, SaveSupplier $save): RedirectResponse
    {
        $supplier = $save->handle($request->supplierData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proveedor :name creado.', ['name' => $supplier->name])]);

        return to_route('condominium.billing.suppliers.index');
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('condominium/billing/suppliers/edit', [
            'supplier' => $this->present($supplier),
            'categories' => SupplierCategory::options(),
            'can' => ['delete' => Gate::allows('delete', $supplier)],
        ]);
    }

    public function update(SupplierRequest $request, Supplier $supplier, SaveSupplier $save): RedirectResponse
    {
        $save->handle($request->supplierData(), $supplier);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proveedor guardado.')]);

        return to_route('condominium.billing.suppliers.index');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $supplier->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proveedor borrado.')]);

        return to_route('condominium.billing.suppliers.index');
    }

    /**
     * @return array{id: int, name: string, nit: string|null, contact_name: string|null, phone: string|null, email: string|null, notes: string|null, is_active: bool, category: string|null, category_label: string|null, recommended: bool, public_note: string|null}
     */
    private function present(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'nit' => $supplier->nit,
            'contact_name' => $supplier->contact_name,
            'phone' => $supplier->phone,
            'email' => $supplier->email,
            'notes' => $supplier->notes,
            'is_active' => $supplier->is_active,
            'category' => $supplier->category?->value,
            'category_label' => $supplier->category?->label(),
            'recommended' => $supplier->recommended,
            'public_note' => $supplier->public_note,
        ];
    }
}
