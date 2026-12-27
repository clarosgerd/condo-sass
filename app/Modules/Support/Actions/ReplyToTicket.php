<?php

declare(strict_types=1);

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Support\Enums\TicketStatus;
use App\Modules\Support\Models\SupportMessage;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Notifications\SupportInboxNotice;
use App\Modules\Support\Notifications\SupportReplyNotice;
use App\Modules\Support\Support\SupportFiles;
use App\Modules\Support\Support\SupportInbox;
use App\Modules\Support\Support\TicketParticipants;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * SP1 (PLT-08): un mensaje en el pedido. Si responde el soporte, uno abierto pasa a «en curso» y se avisa
 * a la administradora. Si escribe la administradora en uno resuelto, se vuelve a abrir, y se avisa al
 * buzón de soporte.
 */
final class ReplyToTicket
{
    public function __construct(private readonly TicketParticipants $participants) {}

    /**
     * @param  list<array{file: SplFileInfo, name: string, mime: string}>  $files
     */
    public function handle(SupportTicket $ticket, User $user, string $body, array $files = [], bool $fromPlatform = false): SupportMessage
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => __('Escribí el mensaje.')]);
        }

        if (count($files) > SupportFiles::MAX_FILES) {
            throw ValidationException::withMessages(['attachments' => __('Hasta :max adjuntos.', ['max' => SupportFiles::MAX_FILES])]);
        }

        $stored = array_map(fn (array $upload): array => SupportFiles::store($upload, $ticket->organization_id), $files);

        try {
            $message = DB::transaction(function () use ($ticket, $user, $body, $stored, $fromPlatform): SupportMessage {
                $locked = SupportTicket::query()->lockForUpdate()->findOrFail($ticket->id);
                $message = $locked->messages()->create(['user_id' => $user->id, 'from_platform' => $fromPlatform, 'body' => $body]);

                foreach ($stored as $file) {
                    $message->attachments()->create($file);
                }

                $locked->last_message_at = now();
                $locked->last_from_platform = $fromPlatform;

                if ($fromPlatform && $locked->status === TicketStatus::Open) {
                    $locked->status = TicketStatus::InProgress;
                }

                if (! $fromPlatform && $locked->status === TicketStatus::Resolved) {
                    $locked->status = TicketStatus::Open;
                    $locked->resolved_at = null;
                    $locked->resolved_by = null;
                }

                $locked->save();
                $ticket->setRawAttributes($locked->getAttributes(), true);

                return $message;
            });
        } catch (Throwable $exception) {
            SupportFiles::delete(array_column($stored, 'path'));

            throw $exception;
        }

        if ($fromPlatform) {
            Notification::send($this->participants->handle($ticket, except: $user->id), SupportReplyNotice::for($ticket, $body, SupportReplyNotice::REPLIED));
        } else {
            $ticket->loadMissing('organization');
            SupportInbox::send(SupportInboxNotice::for($ticket, $user->name, $body, count($stored), SupportInboxNotice::REPLIED));
        }

        return $message;
    }
}
