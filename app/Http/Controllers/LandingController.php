<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Support\PublicDemo;
use App\Shared\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * LP1: la página comercial en `/`. Va en Blade, sin JS, para que llegue entera al buscador y cargue
 * rápido en el celular. Los precios salen de los planes activos con precio (no la Demo): si el
 * superadmin cambia un plan en /plataforma/planes, la página cambia sola.
 */
final class LandingController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('landing', [
            'name' => (string) config('app.name'),
            'signedIn' => $request->user() !== null,
            'plans' => $this->plans(),
            'supportEmail' => (string) config('support.email'),
            // LP2: «Probá la demo», con DEMO_PUBLIC y la Demo creada.
            'demo' => PublicDemo::enabled(),
        ]);
    }

    /**
     * @return list<array{name: string, range: string, price: string, usage: string, unitPrice: string|null, features: list<string>}>
     */
    private function plans(): array
    {
        $plans = [];

        $query = Plan::query()
            ->where('is_active', true)
            ->where('is_demo', false)
            ->whereNotNull('monthly_price')
            ->orderBy('min_units');

        foreach ($query->get() as $plan) {
            $plans[] = [
                'name' => $plan->name,
                'range' => self::range($plan->min_units, $plan->max_units),
                'price' => Money::format((int) $plan->monthly_price, $plan->currency),
                'usage' => rtrim(rtrim(number_format($plan->usage_rate / 100, 2, ',', ''), '0'), ',').' %',
                'unitPrice' => ($plan->unit_price ?? 0) > 0 ? Money::format((int) $plan->unit_price, $plan->currency) : null,
                'features' => array_map(fn (string $feature) => Plan::FEATURES[$feature] ?? $feature, $plan->features),
            ];
        }

        return $plans;
    }

    private static function range(?int $min, ?int $max): string
    {
        return match (true) {
            $max === null && $min !== null && $min > 1 => __('Más de :n viviendas', ['n' => $min - 1]),
            $max === null => __('Sin tope de viviendas'),
            $min === null || $min <= 1 => __('Hasta :n viviendas', ['n' => $max]),
            default => __(':min a :max viviendas', ['min' => $min, 'max' => $max]),
        };
    }
}
