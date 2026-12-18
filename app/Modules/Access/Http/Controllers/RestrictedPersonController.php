<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\SaveRestrictedPerson;
use App\Modules\Access\Http\Requests\RestrictedPersonRequest;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * L1 (ACC-04): la lista de personas restringidas del condominio activo, con cuántas veces se
 * presentaron. La autorización va en cada ruta (`can:`).
 */
final class RestrictedPersonController extends Controller
{
    public function index(DescribeUnits $describe, ListActiveUnits $units): Response
    {
        $people = RestrictedPerson::query()->orderByDesc('is_active')->orderBy('document')->get();
        $described = $describe->handle(array_values(array_filter($people->map(fn (RestrictedPerson $person) => $person->unit_id)->all())));
        $attempts = Visit::query()->whereIn('restricted_person_id', $people->modelKeys())
            ->selectRaw('restricted_person_id, count(*) as total, max(entered_at) as last_at')
            ->groupBy('restricted_person_id')->toBase()->get()->keyBy('restricted_person_id');

        return Inertia::render('condominium/access/restricted/index', [
            'people' => $people->map(fn (RestrictedPerson $person) => [
                'id' => $person->id,
                'document' => $person->document,
                'name' => $person->name,
                'reason' => $person->reason,
                'unit_id' => $person->unit_id,
                'unit' => $person->unit_id === null ? null : ($described[$person->unit_id]['code'] ?? null),
                'is_active' => $person->is_active,
                'attempts' => (int) ($attempts[$person->id]->total ?? 0),
                'last_attempt_at' => isset($attempts[$person->id]) ? CarbonImmutable::parse((string) $attempts[$person->id]->last_at)->toIso8601String() : null,
            ])->values(),
            'units' => array_map(fn (array $unit) => [
                'value' => $unit['id'],
                'label' => $unit['resident'] === null ? $unit['code'] : $unit['code'].' · '.$unit['resident'],
            ], $units->handle()),
        ]);
    }

    public function store(RestrictedPersonRequest $request, SaveRestrictedPerson $save): RedirectResponse
    {
        $person = $save->handle(null, $request->personData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('CI :document restringido.', ['document' => $person->document])]);

        return to_route('condominium.access.restricted.index');
    }

    public function update(RestrictedPersonRequest $request, RestrictedPerson $restrictedPerson, SaveRestrictedPerson $save): RedirectResponse
    {
        $save->handle($restrictedPerson, $request->personData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Restricción actualizada.')]);

        return to_route('condominium.access.restricted.index');
    }
}
