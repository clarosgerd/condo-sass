<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\ReviewSubscriptionReceipt;
use App\Modules\Tenancy\Actions\SubmitSubscriptionReceipt;
use App\Modules\Tenancy\Http\Requests\SubscriptionReceiptRequest;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Support\SubscriptionReceiptFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * X3: los comprobantes de las transferencias del plan. La administradora los sube; el superadmin los
 * aprueba o los rechaza en Facturación.
 */
final class SubscriptionReceiptController extends Controller
{
    public function store(SubscriptionReceiptRequest $request, Organization $organization, SubmitSubscriptionReceipt $submit): RedirectResponse
    {
        $submit->handle($organization, $request->receiptData(), (int) $request->user()?->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Comprobante enviado. Te avisamos por correo cuando lo revisemos.')]);

        return to_route('organization.show', $organization);
    }

    public function download(Organization $organization, SubscriptionReceipt $receipt): StreamedResponse
    {
        return SubscriptionReceiptFiles::download($receipt->receipt_path, $receipt->receipt_name);
    }

    public function approve(Request $request, Organization $organization, SubscriptionReceipt $receipt, ReviewSubscriptionReceipt $review): RedirectResponse
    {
        $review->handle($organization, $receipt->id, (int) $request->user()?->id);

        return self::done($organization, __('Comprobante aprobado: el pago ya está en la cuenta.'));
    }

    public function reject(Request $request, Organization $organization, SubscriptionReceipt $receipt, ReviewSubscriptionReceipt $review): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], attributes: ['reason' => __('motivo')]);
        $review->handle($organization, $receipt->id, (int) $request->user()?->id, trim($data['reason']));

        return self::done($organization, __('Comprobante rechazado: le avisamos a la administradora.'));
    }

    private static function done(Organization $organization, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('platform.subscriptions.show', $organization);
    }
}
