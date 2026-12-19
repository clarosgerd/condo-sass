<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\RevokeVisitInvitation;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Http\Requests\VisitInvitationRequest;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Support\InvitationQr;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * N1 (ACC-09): "Mis visitas", las invitaciones del residente en el condominio activo. La
 * autorización va en cada ruta (`can:`).
 */
final class VisitInvitationController extends Controller
{
    /** Las terminadas que se muestran (las más nuevas). */
    private const int PAST_LIMIT = 20;

    public function index(Request $request, ListResidentUnits $residentUnits, DescribeUnits $describe, DescribeActiveCondominium $condominium): Response
    {
        $userId = (int) $request->user()?->id;
        $open = VisitInvitation::query()->where('host_id', $userId)->open()
            ->orderBy('valid_from')->orderBy('id')->get();
        $past = VisitInvitation::query()->where('host_id', $userId)->whereKeyNot($open->modelKeys())
            ->orderByDesc('valid_until')->orderByDesc('id')->limit(self::PAST_LIMIT)->get();
        $described = $describe->handle(array_values($open->concat($past)->map(fn (VisitInvitation $item): int => $item->unit_id)->all()));
        $row = fn (VisitInvitation $item): array => self::present($item, $described[$item->unit_id]['code'] ?? null);
        $now = CarbonImmutable::now($condominium->handle()['timezone']);

        return Inertia::render('condominium/access/invitations/index', [
            'open' => $open->map($row)->values(),
            'past' => $past->map($row)->values(),
            'units' => array_map(fn (array $unit) => ['value' => $unit['id'], 'label' => $unit['code']], $residentUnits->handle($userId)),
            'types' => VisitType::options(),
            // Hora del condominio, como la espera <input type="datetime-local">.
            'defaults' => [
                'valid_from' => $now->format('Y-m-d\TH:i'),
                'valid_until' => $now->endOfDay()->format('Y-m-d\TH:i'),
            ],
            'max_uses' => VisitInvitationRequest::MAX_USES,
        ]);
    }

    public function store(VisitInvitationRequest $request, CreateVisitInvitation $create): RedirectResponse
    {
        $invitation = $create->handle($request->invitationData(), (int) $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitación lista. Compartila con tu visita.')]);

        return to_route('condominium.access.invitations.show', $invitation);
    }

    public function show(VisitInvitation $visitInvitation, DescribeUnits $describe, DescribeActiveCondominium $condominium): Response
    {
        $unit = $describe->handle([$visitInvitation->unit_id])[$visitInvitation->unit_id]['code'] ?? null;
        $url = route('visits.invitation', $visitInvitation->token());

        return Inertia::render('condominium/access/invitations/show', [
            'invitation' => [
                ...self::present($visitInvitation, $unit),
                'document' => $visitInvitation->document,
                'plate' => $visitInvitation->plate,
                'instructions' => $visitInvitation->instructions,
            ],
            'condominium' => $condominium->handle()['name'],
            'share' => $visitInvitation->status()->isOpen() ? [
                'url' => $url,
                'code' => $visitInvitation->formattedCode(),
                'qr' => InvitationQr::dataUri($url),
            ] : null,
        ]);
    }

    public function destroy(VisitInvitation $visitInvitation, RevokeVisitInvitation $revoke): RedirectResponse
    {
        Inertia::flash('toast', $revoke->handle($visitInvitation)
            ? ['type' => 'success', 'message' => __('Invitación anulada: ya no sirve en portería.')]
            : ['type' => 'info', 'message' => __('Esa invitación ya no estaba vigente.')]);

        return to_route('condominium.access.invitations.index');
    }

    /**
     * @return array{id: int, name: string, type_label: string, unit: string|null, valid_from: string, valid_until: string, max_uses: int, uses: int, status: string, status_label: string, is_open: bool}
     */
    private static function present(VisitInvitation $invitation, ?string $unit): array
    {
        $status = $invitation->status();

        return [
            'id' => $invitation->id,
            'name' => $invitation->name,
            'type_label' => $invitation->type->label(),
            'unit' => $unit,
            'valid_from' => $invitation->valid_from->toIso8601String(),
            'valid_until' => $invitation->valid_until->toIso8601String(),
            'max_uses' => $invitation->max_uses,
            'uses' => $invitation->uses,
            'status' => $status->value,
            'status_label' => $status->label(),
            'is_open' => $status->isOpen(),
        ];
    }
}
