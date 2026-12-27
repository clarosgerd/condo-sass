<?php

declare(strict_types=1);

namespace App\Modules\Support\Support;

use App\Modules\Support\Enums\TicketStatus;
use App\Modules\Support\Models\SupportAttachment;
use App\Modules\Support\Models\SupportMessage;
use App\Modules\Support\Models\SupportTicket;

/**
 * @internal SP1 (PLT-08): lo que ven de un pedido la administradora y el soporte. A la administradora, los
 * mensajes del soporte le llegan firmados «Soporte»; la página y el navegador los ve solo el soporte.
 */
final class TicketView
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(SupportTicket $ticket, bool $platform = false): array
    {
        return [
            'id' => $ticket->id,
            'subject' => $ticket->subject,
            'kind' => $ticket->kind->value,
            'kind_label' => $ticket->kind->label(),
            'priority' => $ticket->priority->value,
            'priority_label' => $ticket->priority->label(),
            'status' => $ticket->status->value,
            'status_label' => $ticket->status->label(),
            'organization' => $ticket->organization->name,
            'condominium' => $ticket->sourceCondominium?->name,
            'opened_by' => $ticket->opener?->name,
            'created_at' => $ticket->created_at?->toIso8601String(),
            'last_message_at' => $ticket->last_message_at->toIso8601String(),
            // Le toca contestar al otro lado.
            'waiting' => $ticket->status !== TicketStatus::Resolved && ($platform ? ! $ticket->last_from_platform : $ticket->last_from_platform),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(SupportTicket $ticket, bool $platform = false): array
    {
        $ticket->loadMissing(['messages' => fn ($query) => $query->orderBy('id'), 'messages.author:id,name', 'messages.attachments']);
        $attachmentRoute = $platform ? 'platform.support.attachments.show' : 'support.attachments.show';

        return self::summary($ticket, $platform) + [
            'resolved_at' => $ticket->resolved_at?->toIso8601String(),
            'page_url' => $platform ? $ticket->page_url : null,
            'user_agent' => $platform ? $ticket->user_agent : null,
            'messages' => $ticket->messages->map(fn (SupportMessage $message): array => [
                'id' => $message->id,
                'from_platform' => $message->from_platform,
                'author' => $message->from_platform && ! $platform
                    ? __('Soporte')
                    : ($message->author->name ?? __('Usuario eliminado')),
                'body' => $message->body,
                'created_at' => $message->created_at->toIso8601String(),
                'attachments' => $message->attachments->map(fn (SupportAttachment $attachment): array => [
                    'id' => $attachment->id,
                    'name' => $attachment->name,
                    'size' => $attachment->size,
                    'url' => route($attachmentRoute, ['ticket' => $ticket->id, 'attachment' => $attachment->id], absolute: false),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
