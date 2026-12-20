<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Support\CollectionQr;
use App\Modules\Billing\Support\PaymentReceipt;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * I1: PDFs para la app móvil por URL firmada (04-api-movil: "PDF del recibo (URL firmada)"). La API
 * da la URL después de verificar el permiso; la firma, que vence a los pocos minutos, es la
 * autorización de la descarga (se abre en el navegador del teléfono, sin token). Como la ruta no
 * pasa por el middleware del condominio, el condominio va en la URL firmada.
 */
final class SignedDocumentController extends Controller
{
    public const int MINUTES = 10;

    /**
     * @return array{url: string, expires_at: string}
     */
    public static function receiptUrl(Payment $payment): array
    {
        return self::sign('condominium.billing.signed.receipt', ['condominium' => $payment->condominium_id, 'payment' => $payment->id]);
    }

    /**
     * @return array{url: string, expires_at: string}
     */
    public static function statementUrl(int $unitId, string $from, string $to): array
    {
        return self::sign('condominium.billing.signed.statement', [
            'condominium' => app(TenantContext::class)->idOrFail(), 'unit' => $unitId, 'from' => $from, 'to' => $to,
        ]);
    }

    /**
     * @return array{url: string, expires_at: string}
     */
    public static function qrUrl(BankAccount $account): array
    {
        return self::sign('condominium.billing.signed.qr', ['condominium' => $account->condominium_id]);
    }

    public function qr(int $condominium, TenantContext $tenant, CollectionQr $qr): Response
    {
        return $tenant->run($condominium, fn (): Response => CollectionQr::stream($qr->usable()));
    }

    public function receipt(int $condominium, int $payment, TenantContext $tenant): Response
    {
        return $tenant->run($condominium, function () use ($payment): Response {
            $model = Payment::query()->findOrFail($payment);

            return PaymentReceipt::pdf($model)->stream('recibo-'.$model->receiptLabel().'.pdf');
        });
    }

    public function statement(int $condominium, int $unit, TenantContext $tenant): Response
    {
        return $tenant->run($condominium, fn (): Response => AccountStatementController::stream(
            AccountStatementController::build($unit, request()->query('from'), request()->query('to')),
        ));
    }

    /**
     * @param  array<string, int|string>  $parameters
     * @return array{url: string, expires_at: string}
     */
    private static function sign(string $route, array $parameters): array
    {
        $expires = now()->addMinutes(self::MINUTES);

        return ['url' => URL::temporarySignedRoute($route, $expires, $parameters), 'expires_at' => $expires->toIso8601String()];
    }
}
