<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Enums\VisitPhotoKind;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Listings\VisitLog;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AccessSettings;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * M1 (ACC-06): la bitácora de portería para la administración y el directorio (access.view). La
 * autorización va en la ruta (`can:`); la exportación usa el mismo listado (VisitLog).
 */
final class VisitLogController extends Controller
{
    public function index(Request $request, DescribeUnits $describe, ListActiveUnits $units): Response
    {
        $log = new VisitLog($request);
        $page = $log->listing->paginate($log->query()->with('photos'));
        $described = $describe->handle(array_values(array_unique(array_filter(
            $page->getCollection()->map(fn (Visit $visit) => $visit->unit_id)->all(),
        ))));

        return Inertia::render('condominium/access/log', [
            'visits' => $page->through(fn (Visit $visit) => [
                'id' => $visit->id,
                'entered_at' => $visit->entered_at->toIso8601String(),
                'exited_at' => $visit->exited_at?->toIso8601String(),
                'document' => $visit->document,
                'name' => $visit->name,
                'type_label' => $visit->type->label(),
                'unit' => $visit->unit_id === null ? null : ($described[$visit->unit_id]['code'] ?? '—'),
                'plate' => $visit->plate,
                'access_point' => $visit->accessPoint->name,
                'notes' => $visit->notes,
                'restricted' => $visit->restricted_person_id !== null,
                'invited' => $visit->visit_invitation_id !== null,
                'frequent' => $visit->authorized_visitor_id !== null,
                'off_schedule' => $visit->off_schedule,
                'registrar' => $visit->registrar?->name,
                'can_edit_notes' => Gate::allows('updateNotes', $visit),
                // FV1: null si quien mira no puede verlas (el directorio).
                'photos' => VisitPhotoController::present($visit),
            ]),
            'photo_kinds' => VisitPhotoKind::options(),
            'photo_settings' => [
                'days' => AccessSettings::current()->visit_photo_days,
                'max_days' => AccessSettings::MAX_PHOTO_DAYS,
                'can_update' => Gate::allows('update', AccessSettings::class),
            ],
            'filters' => $log->filters(),
            'units' => array_map(fn (array $unit) => ['value' => $unit['id'], 'label' => $unit['code']], $units->handle()),
            'types' => VisitType::options(),
            'points' => AccessPoint::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (AccessPoint $point) => ['value' => $point->id, 'label' => $point->name])->values(),
        ]);
    }
}
