<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Models\Supplier;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * EG1 (ACC-21): el directorio de proveedores (filtro por estado; búsqueda por nombre, NIT o
 * contacto), con cuántos egresos registrados tiene cada uno. Lo usan la pantalla y la exportación.
 */
final class SupplierList implements Exportable
{
    public readonly Listing $listing;

    public readonly ?bool $active;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'name' => 'name',
            'expenses_count' => 'expenses_count',
        ], defaultSort: 'name');
        $status = $request->query('status');
        $this->active = match ($status) {
            'active' => true,
            'inactive' => false,
            default => null,
        };
    }

    /**
     * @return Builder<Supplier>
     */
    public function query(): Builder
    {
        $query = Supplier::query()
            ->withCount(['expenses' => fn ($expenses) => $expenses->whereNull('voided_at')])
            ->when($this->active !== null, fn ($query) => $query->where('is_active', $this->active));

        $this->listing->search($query, ['name', 'nit', 'contact_name']);
        $this->listing->sort($query)->orderBy('name')->orderBy('id');

        return $query;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'status' => match ($this->active) {
            true => 'active',
            false => 'inactive',
            null => null,
        }];
    }

    public function exportTitle(): string
    {
        return __('Proveedores');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [match ($this->active) {
            true => __('Solo activos'),
            false => __('Solo inactivos'),
            null => null,
        }]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Nombre')),
            new ExportColumn(__('NIT')),
            new ExportColumn(__('Contacto')),
            new ExportColumn(__('Teléfono')),
            new ExportColumn(__('Correo')),
            new ExportColumn(__('Egresos'), ColumnType::Integer),
            new ExportColumn(__('Estado')),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500) as $supplier) {
            yield [
                $supplier->name,
                $supplier->nit,
                $supplier->contact_name,
                $supplier->phone,
                $supplier->email,
                (int) $supplier->getAttribute('expenses_count'),
                $supplier->is_active ? __('Activo') : __('Inactivo'),
            ];
        }
    }
}
