<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\DeleteUtilityProvider;
use App\Modules\Billing\Actions\SaveUtilityProvider;
use App\Modules\Billing\Enums\ServiceType;
use App\Modules\Billing\Http\Requests\UtilityProviderRequest;
use App\Modules\Billing\Models\UtilityProvider;
use App\Shared\Geography\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SC2 (doc 23): el catálogo de empresas de servicios, solo superadmin. La autorización va en cada
 * ruta (`can:`). Sumar una empresa no necesita deploy: aparece en Medidores de su ciudad y en la
 * lista que recibe la lectura con IA.
 */
final class UtilityProviderController extends Controller
{
    public function index(Request $request): Response
    {
        $city = $request->string('ciudad')->toString();
        $service = ServiceType::tryFrom($request->string('servicio')->toString());

        $providers = UtilityProvider::query()
            ->when($city !== '', fn ($query) => $query->where('city', $city))
            ->when($service !== null, fn ($query) => $query->where('service_type', $service?->value))
            ->orderByDesc('is_active')->orderBy('city')->orderBy('service_type')->orderBy('name')
            ->get();

        return Inertia::render('platform/utility-providers/index', [
            'providers' => $providers->map(fn (UtilityProvider $provider): array => self::present($provider))->all(),
            'filters' => ['ciudad' => $city === '' ? null : $city, 'servicio' => $service?->value],
            'options' => self::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('platform/utility-providers/create', ['options' => self::options()]);
    }

    public function store(UtilityProviderRequest $request, SaveUtilityProvider $save): RedirectResponse
    {
        $save->handle(new UtilityProvider, $request->providerData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Empresa creada.')]);

        return to_route('platform.utility-providers.index');
    }

    public function edit(UtilityProvider $provider): Response
    {
        return Inertia::render('platform/utility-providers/edit', [
            'provider' => self::present($provider),
            'in_use' => $provider->inUse(),
            'options' => self::options(),
        ]);
    }

    public function update(UtilityProviderRequest $request, UtilityProvider $provider, SaveUtilityProvider $save): RedirectResponse
    {
        $save->handle($provider, $request->providerData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Empresa actualizada.')]);

        return to_route('platform.utility-providers.index');
    }

    public function destroy(UtilityProvider $provider, DeleteUtilityProvider $delete): RedirectResponse
    {
        $delete->handle($provider);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Empresa borrada.')]);

        return to_route('platform.utility-providers.index');
    }

    /**
     * @return array{id: int, name: string, legal_name: string, nit: string|null, city: string, city_label: string, service_type: string, service_label: string, unit: string, supply_label: string, keywords: list<string>, is_active: bool}
     */
    private static function present(UtilityProvider $provider): array
    {
        return [
            'id' => $provider->id,
            'name' => $provider->name,
            'legal_name' => $provider->legal_name,
            'nit' => $provider->nit,
            'city' => $provider->city,
            'city_label' => UtilityProvider::cityLabel($provider->city),
            'service_type' => $provider->service_type->value,
            'service_label' => $provider->service_type->label(),
            'unit' => $provider->unit,
            'supply_label' => $provider->supply_label,
            'keywords' => $provider->keywords,
            'is_active' => $provider->is_active,
        ];
    }

    /**
     * @return array{cities: list<array{value: string, label: string}>, services: list<array{value: string, label: string}>}
     */
    private static function options(): array
    {
        return [
            'cities' => [...Department::options(), ['value' => Department::NATIONAL, 'label' => __('Nacional (todo el país)')]],
            'services' => array_values(array_filter(ServiceType::options(), fn (array $option): bool => isset(UtilityProvider::UNITS[$option['value']]))),
        ];
    }
}
