<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Actions\CloseIntent;
use App\Modules\Payments\Actions\SimulatePayment;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\Scenario;
use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\IntentPresenter;
use App\Modules\Payments\Support\PaymentPurposes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * W1 (PAY-02): la pantalla de un QR. Se actualiza sola hasta que el pago entra. V2: si el cobro es
 * simulado, trae qué hacer que pase.
 */
final class IntentController extends Controller
{
    public function show(PaymentIntent $intent, IntentPresenter $presenter): Response
    {
        return Inertia::render('condominium/payments/intent', [
            'intent' => fn (): array => $presenter->present($intent),
            'urls' => ['cancel' => self::url($intent, 'cancel'), 'simulate' => self::url($intent, 'simulate')],
            'scenarios' => Gate::allows('simulate', $intent)
                ? array_map(fn (Scenario $scenario): array => ['value' => $scenario->value, 'label' => $scenario->label()], Scenario::cases())
                : [],
        ]);
    }

    public function cancel(PaymentIntent $intent, CloseIntent $close, PaymentPurposes $purposes): RedirectResponse
    {
        try {
            $status = $close->handle($intent->id, IntentStatus::Cancelled);
        } catch (ProviderUnavailable) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('El banco no responde. Probá de nuevo en unos minutos.')]);

            return back();
        }

        // Se pagó justo antes: lo muestra en vez de decir que se canceló.
        return $status->isSettled()
            ? redirect(self::url($intent, 'show'))
            : redirect($purposes->describe($intent)['back_url']);
    }

    public function simulate(Request $request, PaymentIntent $intent, SimulatePayment $simulate): RedirectResponse
    {
        $data = $request->validate(['scenario' => ['required', Rule::enum(Scenario::class)]]);

        try {
            $simulate->handle($intent, Scenario::from($data['scenario']));
        } catch (ProviderUnavailable) {
            // «El banco no responde», con la cola en modo sync: el cobro sigue pendiente, como en la cola.
        }

        return redirect(self::url($intent, 'show'));
    }

    /** X2: los cobros de la plataforma tienen sus propias rutas, sin condominio activo. */
    private static function url(PaymentIntent $intent, string $action): string
    {
        return route(($intent->is_platform ? 'organization' : 'condominium').'.payments.'.$action, $intent->id);
    }
}
