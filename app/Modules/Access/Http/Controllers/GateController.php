<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\RegisterVisit;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Http\Requests\VisitRequest;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * K2 (ACC-02): la pantalla de portería, pensada para el teléfono Android del guardia. Registra el
 * ingreso y muestra los de hoy. La autorización va en cada ruta (`can:`).
 */
final class GateController extends Controller
{
    /** Ingresos de hoy que se muestran debajo del formulario. */
    private const int TODAY_LIMIT = 30;

    public function index(ListActiveUnits $units, DescribeUnits $describe, DescribeActiveCondominium $condominium): Response
    {
        // La medianoche del condominio, en UTC: la base guarda y compara en UTC.
        $since = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay()->utc();

        $today = Visit::query()->with('accessPoint:id,name')
            ->where('entered_at', '>=', $since)
            ->orderByDesc('entered_at')->orderByDesc('id')
            ->limit(self::TODAY_LIMIT)->get();
        $described = $describe->handle(array_values(array_filter($today->map(fn (Visit $visit) => $visit->unit_id)->all())));

        return Inertia::render('condominium/access/gate', [
            'units' => array_map(fn (array $unit) => [
                'value' => $unit['id'],
                'label' => $unit['resident'] === null ? $unit['code'] : $unit['code'].' · '.$unit['resident'],
            ], $units->handle()),
            'points' => AccessPoint::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (AccessPoint $point) => ['value' => $point->id, 'label' => $point->name])->values(),
            'types' => VisitType::options(),
            'today' => $today->map(fn (Visit $visit) => [
                'id' => $visit->id,
                'name' => $visit->name,
                'document' => $visit->document,
                'plate' => $visit->plate,
                'type' => $visit->type->value,
                'type_label' => $visit->type->label(),
                'unit' => $visit->unit_id === null ? null : ($described[$visit->unit_id]['code'] ?? null),
                'access_point' => $visit->accessPoint->name,
                'entered_at' => $visit->entered_at->toIso8601String(),
                'exited_at' => $visit->exited_at?->toIso8601String(),
                'notes' => $visit->notes,
            ])->values(),
            // Un uuid nuevo por formulario: si el guardia toca dos veces, el segundo no duplica.
            'client_uuid' => (string) Str::uuid7(),
        ]);
    }

    public function store(VisitRequest $request, RegisterVisit $register): RedirectResponse
    {
        $result = $register->handle($request->visitData(), $request->user()?->id);
        $who = $result['visit']->name ?? $result['visit']->document;

        Inertia::flash('toast', $result['created']
            ? ['type' => 'success', 'message' => __('Ingreso de :who registrado.', ['who' => $who])]
            : ['type' => 'info', 'message' => __('Ese ingreso ya estaba registrado.')]);

        return to_route('condominium.access.gate');
    }
}
