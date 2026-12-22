<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Support\InvitationQr;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * N2 (ACC-09): la página que abre el invitado, sin cuenta. El token firmado es la autorización para
 * verla. Nunca muestra el CI ni la placa; si ya no sirve, solo dice eso.
 */
final class PublicInvitationController extends Controller
{
    public function show(Request $request, string $token, TenantContext $tenant, DescribeActiveCondominium $condominium, DescribeUnits $describe): Response
    {
        $invitation = VisitInvitation::findByToken($token);
        abort_if($invitation === null, 404);

        $status = $invitation->status();
        $props = ['status' => $status->value, 'invitation' => null];

        if ($status->isOpen()) {
            $props['invitation'] = $tenant->run($invitation->condominium_id, function () use ($invitation, $condominium, $describe): array {
                $place = $condominium->handle();

                return [
                    'name' => $invitation->name,
                    'host' => $invitation->hostLabel(),
                    'condominium' => $place['name'],
                    'address' => $place['address'],
                    'timezone' => $place['timezone'],
                    'unit' => $describe->handle([$invitation->unit_id])[$invitation->unit_id]['code'] ?? null,
                    'valid_from' => $invitation->valid_from->toIso8601String(),
                    'valid_until' => $invitation->valid_until->toIso8601String(),
                    'max_uses' => $invitation->max_uses,
                    'instructions' => $invitation->instructions,
                    'code' => $invitation->formattedCode(),
                    'qr' => InvitationQr::dataUri(route('visits.invitation', $invitation->token())),
                ];
            });
        }

        $response = Inertia::render('auth/visit-invitation', $props)->toResponse($request);
        // El enlace abre la puerta: ni buscadores, ni cachés, ni sitios enlazados lo reciben.
        $response->headers->add([
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, private',
        ]);

        return $response;
    }
}
