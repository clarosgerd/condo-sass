<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\SupplierCategory;
use App\Modules\Billing\Models\Supplier;

/**
 * SD1 (ACC-21): los proveedores que la administración recomienda a los residentes (activos y
 * marcados), por rubro. Solo lo que sirve para llamarlos: nada de NIT, correo, notas internas ni
 * egresos.
 */
final class SupplierDirectory
{
    /**
     * @return list<array{id: int, name: string, category: string, category_label: string, contact_name: string|null, phone: string, public_note: string|null}>
     */
    public function list(?SupplierCategory $category = null): array
    {
        $order = array_flip(array_map(fn (SupplierCategory $case): string => $case->value, SupplierCategory::cases()));

        return array_values(Supplier::query()
            ->where('is_active', true)->where('recommended', true)
            ->when($category !== null, fn ($query) => $query->where('category', $category))
            ->orderBy('name')->get()
            ->sortBy(fn (Supplier $supplier): int => $order[($supplier->category ?? SupplierCategory::Other)->value])
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'category' => ($supplier->category ?? SupplierCategory::Other)->value,
                'category_label' => ($supplier->category ?? SupplierCategory::Other)->label(),
                'contact_name' => $supplier->contact_name,
                'phone' => (string) $supplier->phone,
                'public_note' => $supplier->public_note,
            ])->all());
    }

    /**
     * Los rubros que tienen algún recomendado, para filtrar.
     *
     * @return list<array{value: string, label: string}>
     */
    public function categories(): array
    {
        $used = Supplier::query()->where('is_active', true)->where('recommended', true)->distinct()->pluck('category')
            ->map(fn (mixed $category): ?string => $category instanceof SupplierCategory ? $category->value : null)->filter()->all();

        return array_values(array_filter(SupplierCategory::options(), fn (array $option): bool => in_array($option['value'], $used, true)));
    }
}
