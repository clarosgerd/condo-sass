<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\SupplierCategory;
use App\Modules\Billing\Models\Supplier;
use Illuminate\Validation\ValidationException;

/**
 * EG1 (ACC-21): crea o cambia un proveedor. El nombre no se repite en el condominio, sin distinguir
 * mayúsculas (el índice único de la base es la última palabra). SD1: un recomendado necesita
 * teléfono y rubro (lo pide la request y lo asegura la base).
 */
final class SaveSupplier
{
    /**
     * @param  array{name: string, nit?: string|null, contact_name?: string|null, phone?: string|null, email?: string|null, notes?: string|null, is_active?: bool, category?: SupplierCategory|null, recommended?: bool, public_note?: string|null}  $data
     */
    public function handle(array $data, ?Supplier $supplier = null): Supplier
    {
        $taken = Supplier::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])
            ->when($supplier !== null, fn ($query) => $query->whereKeyNot($supplier->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('Ya hay un proveedor con ese nombre.')]);
        }

        $supplier ??= new Supplier;
        $supplier->fill($data)->save();

        return $supplier;
    }
}
