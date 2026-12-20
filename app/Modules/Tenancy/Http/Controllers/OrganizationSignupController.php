<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\RegisterOrganization;
use App\Modules\Tenancy\Http\Requests\OrganizationSignupRequest;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * X3: el registro público de una administradora. Sin sesión; con límite de intentos por IP.
 */
final class OrganizationSignupController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/organization-signup', [
            'plans' => Plan::query()->where('is_active', true)->where('monthly_price', '>', 0)
                ->orderByRaw('max_units is null')->orderBy('max_units')->orderBy('name')->get()
                ->map(fn (Plan $plan): array => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'max_units' => $plan->max_units,
                    'price' => Money::format((int) $plan->monthly_price, SubscriptionAccount::CURRENCY),
                ]),
            'days_to_pay' => RegisterOrganization::DAYS_TO_PAY,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(OrganizationSignupRequest $request, RegisterOrganization $register): RedirectResponse
    {
        $result = $register->handle($request->signupData());
        Auth::login($result['user']);
        $request->session()->regenerate();

        // Hasta verificar el correo, `verified` lo lleva al aviso de verificación.
        return to_route('organization.show', $result['organization']);
    }
}
