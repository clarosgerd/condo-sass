<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Models\PaymentIntent;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * V3 (PAY-06): la consulta periódica, porque un aviso puede no llegar. Pregunta por los QR pendientes,
 * cierra los vencidos y, durante unos días, sigue preguntando por los cerrados: alguien pudo pagarlos
 * justo antes de que se dejaran sin efecto.
 *
 * Recorre los de todos los condominios y los de la plataforma, también si la administradora está
 * suspendida: el dinero ya entró.
 */
final class CheckIntents
{
    public const int CLOSED_DAYS = 7;

    private const int LIMIT = 200;

    public function __construct(private readonly SettleIntent $settle, private readonly CloseIntent $close) {}

    /**
     * @return array{checked: int, failed: int}
     */
    public function handle(): array
    {
        $open = [IntentStatus::Created->value, IntentStatus::Pending->value];
        $closed = [IntentStatus::Expired->value, IntentStatus::Cancelled->value];

        $intents = PaymentIntent::anyOwner()
            // Sin provider_id nunca se llegó a mostrar un QR.
            ->whereNotNull('provider_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('status', $open)
                ->orWhere(fn (Builder $query) => $query->whereIn('status', $closed)
                    ->where('expires_at', '>', now()->subDays(self::CLOSED_DAYS))
                    ->where(fn (Builder $query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', now()->subHour()))))
            // Primero los que hace más que no se consultan: si hay muchos, les toca a todos.
            ->orderByRaw('checked_at ASC NULLS FIRST')->orderBy('id')
            ->limit(self::LIMIT)
            ->get(['id', 'status', 'expires_at']);

        $failed = 0;

        foreach ($intents as $intent) {
            try {
                $intent->status->isOpen() && $intent->expires_at->isPast()
                    ? $this->close->handle($intent->id, IntentStatus::Expired)
                    : $this->settle->handle($intent->id);
            } catch (Throwable $e) {
                // Uno que falla no frena a los demás, y pasa al final de la fila.
                report($e);
                PaymentIntent::anyOwner()->whereKey($intent->id)->update(['checked_at' => now()]);
                $failed++;
            }
        }

        return ['checked' => $intents->count(), 'failed' => $failed];
    }
}
