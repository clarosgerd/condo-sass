<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\RoundCheckpoint;
use Illuminate\Validation\ValidationException;

/**
 * RD1 (ACC-17): crea o edita un punto de control. El nombre no se repite en el condominio.
 */
final class SaveRoundCheckpoint
{
    /**
     * @param  array{name: string, hint?: string|null, is_active?: bool}  $data
     */
    public function handle(?RoundCheckpoint $checkpoint, array $data): RoundCheckpoint
    {
        $name = trim($data['name']);
        $taken = RoundCheckpoint::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($checkpoint !== null, fn ($query) => $query->whereKeyNot($checkpoint->id))->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('Ya hay un punto con ese nombre.')]);
        }

        $checkpoint ??= new RoundCheckpoint;
        $checkpoint->fill(['name' => $name, 'hint' => $data['hint'] ?? null, 'is_active' => $data['is_active'] ?? true])->save();

        return $checkpoint;
    }
}
