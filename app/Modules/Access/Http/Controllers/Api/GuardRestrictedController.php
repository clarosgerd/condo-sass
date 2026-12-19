<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Http\Resources\RestrictedPersonResource;
use App\Modules\Access\Models\RestrictedPerson;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * M3 (ACC-04): la lista de restringidos para la app del guardia.
 */
#[Group('Portería', weight: 5)]
final class GuardRestrictedController extends Controller
{
    /**
     * Personas restringidas activas. Viene completa, sin paginar, para guardarla en el teléfono y
     * avisar sin conexión. Con `unit_id` null alcanza a todo el condominio.
     */
    public function index(): AnonymousResourceCollection
    {
        return RestrictedPersonResource::collection(
            RestrictedPerson::query()->where('is_active', true)->orderBy('document')->orderBy('id')->get(),
        );
    }
}
