<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Http\Controllers\AccountStatementController;
use App\Modules\Billing\Http\Controllers\SignedDocumentController;
use App\Modules\Billing\Http\Resources\Amount;
use App\Modules\Billing\Http\Resources\ChargeResource;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Support\ResidentPortal;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * I1: `GET /api/v1/units/{id}/statement`, el estado de cuenta de una unidad del usuario (04-api-movil
 * §5): saldo, deuda, estado, cargos abiertos, últimos abonos y los movimientos del período (como en
 * la web, del 1 de enero a hoy si no se piden fechas).
 */
#[Group('Cobranza', weight: 3)]
final class UnitStatementController extends Controller
{
    private const int RECENT_PAYMENTS = 5;

    /**
     * Estado de cuenta de mi unidad.
     */
    #[QueryParameter('from', description: 'Desde (AAAA-MM-DD). Por defecto, el 1 de enero.', type: 'string')]
    #[QueryParameter('to', description: 'Hasta (AAAA-MM-DD). Por defecto, hoy.', type: 'string')]
    public function show(Request $request, int $unit, ResidentPortal $portal): JsonResponse
    {
        $data = AccountStatementController::build($unit, $request->query('from'), $request->query('to'));
        $mine = collect($portal->units((int) $request->user()?->getAuthIdentifier()))->firstWhere('id', $unit);
        abort_if($mine === null, 404);

        $openCharges = Charge::query()
            ->with('account:id,code,name')
            ->where('unit_id', $unit)
            ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
            ->orderBy('due_date')->orderBy('id')
            ->get();

        return response()->json(['data' => [
            'unit' => ['id' => $data['unit']['id'], 'code' => $data['unit']['code'], 'label' => $data['unit']['contact']],
            'balance' => Amount::of($mine['balance']),
            'debt' => Amount::of($mine['debt']),
            'overdue' => Amount::of($mine['overdue']),
            'months_overdue' => $mine['months'],
            'status' => $mine['in_arrears'] ? 'in_arrears' : 'current',
            'open_charges' => ChargeResource::collection($openCharges)->resolve($request),
            'recent_payments' => PaymentResource::collection(ResidentPortal::payments([$unit])->limit(self::RECENT_PAYMENTS)->get())->resolve($request),
            'period' => [
                ...$data['filters'],
                'opening' => Amount::of($data['statement']['opening']),
                'debits' => Amount::of($data['statement']['debits']),
                'credits' => Amount::of($data['statement']['credits']),
                'closing' => Amount::of($data['statement']['closing']),
                'after' => Amount::of($data['statement']['after']),
                'movements' => array_map(fn (array $movement): array => [
                    ...$movement,
                    'debit' => Amount::of($movement['debit']),
                    'credit' => Amount::of($movement['credit']),
                    'balance' => Amount::of($movement['balance']),
                ], $data['statement']['movements']),
            ],
        ]]);
    }

    /**
     * El PDF del estado de cuenta: una URL firmada que vence en unos minutos.
     */
    #[QueryParameter('from', description: 'Desde (AAAA-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: 'Hasta (AAAA-MM-DD).', type: 'string')]
    public function pdf(Request $request, int $unit): JsonResponse
    {
        $data = AccountStatementController::build($unit, $request->query('from'), $request->query('to'));

        return response()->json(['data' => SignedDocumentController::statementUrl($unit, $data['filters']['from'], $data['filters']['to'])]);
    }
}
