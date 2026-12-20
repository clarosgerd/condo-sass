<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Enums\CategoryKind;
use App\Modules\Tasks\Models\TaskCategory;

/**
 * R1: crea o edita una categoría.
 */
final class SaveTaskCategory
{
    /**
     * @param  array{name: string, kind: CategoryKind, is_active: bool}  $data
     */
    public function handle(?TaskCategory $category, array $data): TaskCategory
    {
        $category ??= new TaskCategory;
        $category->fill($data)->save();

        return $category;
    }
}
