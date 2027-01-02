<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Support\PublicDemo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * LP2: «Probá la demo» en la página comercial. Entra con un clic a la cuenta de la Demo del rol
 * elegido, sin contraseña. Solo con `DEMO_PUBLIC` y la Demo creada; si no, 404. Si ya había una
 * sesión, se cierra antes: la demo no se mezcla con una cuenta real.
 */
final class DemoLoginController extends Controller
{
    public function __invoke(Request $request, string $role): RedirectResponse
    {
        abort_unless(PublicDemo::enabled() && array_key_exists($role, PublicDemo::ROLES), 404);

        $user = User::query()->where('email', PublicDemo::email(PublicDemo::ROLES[$role]))->first();
        abort_if($user === null, 404);

        if (Auth::check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
