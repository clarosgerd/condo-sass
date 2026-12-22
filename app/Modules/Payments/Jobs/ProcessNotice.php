<?php

declare(strict_types=1);

namespace App\Modules\Payments\Jobs;

use App\Modules\Payments\Actions\SettleIntent;
use App\Modules\Payments\Enums\NoticeResult;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Models\WebhookNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * V3: procesa un aviso. No es TenantAwareJob porque el cobro puede ser de la plataforma: SettleIntent
 * fija el contexto del dueño. Si el proveedor no responde, reintenta; después queda la consulta periódica.
 */
final class ProcessNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly int $noticeId) {}

    public function handle(SettleIntent $settle): void
    {
        $notice = WebhookNotice::query()->findOrFail($this->noticeId);

        if ($notice->result !== NoticeResult::Received) {
            return;
        }

        $already = PaymentIntent::anyOwner()->findOrFail($notice->intent_id)->status->isSettled();
        $status = $settle->handle($notice->intent_id);

        $notice->update([
            'result' => match (true) {
                $already => NoticeResult::Duplicate,
                $status->isSettled() => NoticeResult::Processed,
                default => NoticeResult::Unconfirmed,
            },
            'processed_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        // Solo el tipo de error: el mensaje puede traer datos del proveedor.
        WebhookNotice::query()->whereKey($this->noticeId)->update([
            'result' => NoticeResult::Failed->value,
            'error' => $exception === null ? null : class_basename($exception),
            'processed_at' => now(),
        ]);
    }
}
