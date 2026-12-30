<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\FindAuthorizedVisitors;
use App\Modules\Access\Actions\FindVisitInvitation;
use App\Modules\Access\Actions\RegisterExits;
use App\Modules\Access\Actions\RegisterVisit;
use App\Modules\Access\Actions\SuggestVisitors;
use App\Modules\Access\Enums\VisitPhotoKind;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Http\Requests\ExitsRequest;
use App\Modules\Access\Http\Requests\VisitRequest;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Support\HouseholdView;
use App\Modules\Access\Support\VisitNotices;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * K2, K3, L2 y O1 (ACC-02, ACC-03, ACC-05, ACC-08, ACC-10): la pantalla de portería, pensada para el teléfono Android del
 * guardia. Registra ingresos y salidas (una o varias) y muestra quién está adentro y quién salió
 * hoy. La autorización va en cada ruta (`can:`).
 */
final class GateController extends Controller
{
    /** Visitas adentro que se muestran (las más nuevas); el total va aparte. */
    private const int INSIDE_LIMIT = 100;

    /** Salidas de hoy que se muestran debajo. */
    private const int EXITED_LIMIT = 30;

    public function index(Request $request, ListActiveUnits $units, DescribeUnits $describe, DescribeActiveCondominium $condominium, HouseholdView $household): Response
    {
        // La medianoche del condominio, en UTC: la base guarda y compara en UTC.
        $since = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay()->utc();

        // K3 (ACC-08): quién está adentro ahora, entre de hoy o de antes (alguien que quedó sin salida).
        $inside = Visit::query()->with(['accessPoint:id,name', 'photos'])->inside()
            ->orderByDesc('entered_at')->orderByDesc('id')
            ->limit(self::INSIDE_LIMIT)->get();
        $exited = Visit::query()->with(['accessPoint:id,name', 'photos'])
            ->where('exited_at', '>=', $since)
            ->orderByDesc('exited_at')->orderByDesc('id')
            ->limit(self::EXITED_LIMIT)->get();
        $described = $describe->handle(array_values(array_filter(
            $inside->concat($exited)->map(fn (Visit $visit) => $visit->unit_id)->unique()->all(),
        )));
        $present = fn (Visit $visit) => [
            'id' => $visit->id,
            // Z3: la salida sin conexión se registra por el client_uuid del ingreso.
            'client_uuid' => $visit->client_uuid,
            'name' => $visit->name,
            'document' => $visit->document,
            'plate' => $visit->plate,
            'type' => $visit->type->value,
            'type_label' => $visit->type->label(),
            'unit' => $visit->unit_id === null ? null : ($described[$visit->unit_id]['code'] ?? null),
            'access_point' => $visit->accessPoint->name,
            'entered_at' => $visit->entered_at->toIso8601String(),
            'entered_today' => $visit->entered_at->greaterThanOrEqualTo($since),
            'exited_at' => $visit->exited_at?->toIso8601String(),
            'notes' => $visit->notes,
            'restricted' => $visit->restricted_person_id !== null,
            'invited' => $visit->visit_invitation_id !== null,
            'frequent' => $visit->authorized_visitor_id !== null,
            'off_schedule' => $visit->off_schedule,
            // FV1 (ACC-16): hasta dos fotos.
            'photos' => VisitPhotoController::present($visit),
        ];

        return Inertia::render('condominium/access/gate', [
            'units' => array_map(fn (array $unit) => [
                'value' => $unit['id'],
                'label' => $unit['resident'] === null ? $unit['code'] : $unit['code'].' · '.$unit['resident'],
            ], $units->handle()),
            'points' => AccessPoint::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (AccessPoint $point) => ['value' => $point->id, 'label' => $point->name])->values(),
            'types' => VisitType::options(),
            'photo_kinds' => VisitPhotoKind::options(),
            // L1: las restricciones activas, para avisar mientras se escribe el CI (y sin conexión, en la 2B).
            'restricted' => RestrictedPerson::query()->where('is_active', true)->orderBy('document')->get()
                ->map(fn (RestrictedPerson $person) => [
                    'document' => $person->document,
                    'name' => $person->name,
                    'reason' => $person->reason,
                    'unit_id' => $person->unit_id,
                ])->values(),
            // PV1 (ACC-20): las placas de los residentes, para avisar de qué vivienda es mientras se escribe.
            'resident_plates' => $request->user() === null ? [] : $household->gatePlates($request->user()),
            'inside' => $inside->map($present)->values(),
            'inside_total' => Visit::query()->inside()->count(),
            'exited_today' => $exited->map($present)->values(),
            // Un uuid nuevo por formulario: si el guardia toca dos veces, el segundo no duplica.
            'client_uuid' => (string) Str::uuid7(),
        ]);
    }

    public function store(VisitRequest $request, RegisterVisit $register, VisitNotices $notices): RedirectResponse
    {
        $result = $register->handle($request->visitData(), $request->user()?->id);

        if ($result['created']) {
            $notices->entered($result['visit']);
        }

        $who = $result['visit']->name ?? $result['visit']->document;

        Inertia::flash('toast', match (true) {
            ! $result['created'] => ['type' => 'info', 'message' => __('Ese ingreso ya estaba registrado.')],
            $result['visit']->restricted_person_id !== null => ['type' => 'warning', 'message' => __('Ingreso de :who registrado con alerta: persona restringida.', ['who' => $who])],
            $result['visit']->off_schedule => ['type' => 'warning', 'message' => __('Ingreso de :who registrado fuera de su día u horario.', ['who' => $who])],
            default => ['type' => 'success', 'message' => __('Ingreso de :who registrado.', ['who' => $who])],
        });

        return to_route('condominium.access.gate');
    }

    public function exits(ExitsRequest $request, RegisterExits $register): RedirectResponse
    {
        $count = $register->handle($request->visitIds(), $request->user()?->id);

        Inertia::flash('toast', $count === 0
            ? ['type' => 'info', 'message' => __('Esas visitas ya tenían la salida registrada.')]
            : ['type' => 'success', 'message' => trans_choice('{1} Salida registrada.|[2,*] :count salidas registradas.', $count, ['count' => $count])]);

        return to_route('condominium.access.gate');
    }

    /**
     * O1: JSON con la invitación que leyó la cámara o escribió el guardia. Si no deja entrar, 422 con
     * el motivo. No gasta el uso: eso pasa al registrar.
     */
    public function invitation(Request $request, FindVisitInvitation $find, DescribeUnits $describe): JsonResponse
    {
        $data = $request->validate(['invitation' => ['required', 'string', 'max:300']], ['invitation.required' => __('Escribí el código de la invitación.')]);
        $invitation = $find->handle($data['invitation'])->load('host:id,name');

        return response()->json(['invitation' => [
            'code' => $invitation->formattedCode(),
            'name' => $invitation->name,
            'type' => $invitation->type->value,
            'document' => $invitation->document,
            'plate' => $invitation->plate,
            'unit_id' => $invitation->unit_id,
            'unit' => $describe->handle([$invitation->unit_id])[$invitation->unit_id]['code'] ?? null,
            'host' => $invitation->hostLabel(),
            'instructions' => $invitation->instructions,
            'max_uses' => $invitation->max_uses,
            'uses' => $invitation->uses,
            'valid_until' => $invitation->valid_until->toIso8601String(),
        ]]);
    }

    /**
     * L2: JSON para el buscador del CI. P2: con el CI completo, `frequent` trae las visitas frecuentes
     * que coinciden y si las esperan ahora. El CI se normaliza como al guardar (mayúsculas, sin espacios).
     */
    public function suggestions(Request $request, SuggestVisitors $suggest, FindAuthorizedVisitors $frequent): JsonResponse
    {
        $document = mb_strtoupper(preg_replace('/\s+/u', '', (string) $request->query('ci')) ?? '');

        $searchable = mb_strlen($document) >= SuggestVisitors::MIN_LENGTH && mb_strlen($document) <= 20;

        return response()->json([
            'suggestions' => $searchable ? $suggest->handle($document) : [],
            'frequent' => array_map(fn (array $match) => [
                'name' => $match['visitor']->name,
                'plate' => $match['visitor']->plate,
                'unit_id' => $match['visitor']->unit_id,
                'type_label' => $match['visitor']->type->label(),
                'schedule' => $match['visitor']->scheduleLabel(),
                'status' => $match['status'],
            ], $searchable ? $frequent->handle($document) : []),
        ]);
    }
}
