<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AuthorizedVisitor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * P1 (ACC-11): carga o cambia a alguien que viene seguido, también para pausarlo. La unidad y quien la cargó
 * no cambian. Los datos llegan validados.
 */
final class SaveAuthorizedVisitor
{
    /**
     * @param  array{type: string, name: string, document: string, plate: string|null, days: list<int>, starts_at: string|null, ends_at: string|null, is_active: bool}  $data
     * @param  array{unit_id: int, host_id: int, by_administration: bool}|null  $owner  solo en el alta
     */
    public function handle(?AuthorizedVisitor $visitor, array $data, ?array $owner = null): AuthorizedVisitor
    {
        try {
            return DB::transaction(function () use ($visitor, $data, $owner): AuthorizedVisitor {
                if ($visitor === null) {
                    return AuthorizedVisitor::query()->create([...$data, ...($owner ?? [])]);
                }

                $visitor->update($data);

                return $visitor;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['document' => __('Ese CI ya está cargado para esa unidad: editalo en la lista.')]);
        }
    }
}
