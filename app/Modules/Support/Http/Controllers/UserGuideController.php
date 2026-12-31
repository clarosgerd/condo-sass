<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Support\Support\UserGuides;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GU1: las guías del panel de ayuda, según el rol en el condominio activo. */
final class UserGuideController extends Controller
{
    public function __invoke(Request $request, UserGuides $guides): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['guides' => $guides->render($guides->keysFor($user))]);
    }
}
