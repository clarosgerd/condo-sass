<?php

declare(strict_types=1);

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Support\Enums\TicketKind;
use App\Modules\Support\Enums\TicketPriority;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Notifications\SupportInboxNotice;
use App\Modules\Support\Support\SupportFiles;
use App\Modules\Support\Support\SupportInbox;
use App\Modules\Tenancy\Actions\ListAdministeredOrganizations;
use App\Modules\Tenancy\Models\Condominium;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * SP1 (PLT-08): la administradora abre un pedido con su primer mensaje y hasta 3 capturas. Se avisa al
 * buzón de soporte después de guardar.
 */
final class OpenTicket
{
    public function __construct(private readonly ListAdministeredOrganizations $organizations) {}

    /**
     * @param  array{organization_id: int, kind: TicketKind, priority: TicketPriority, subject: string, body: string, page_url?: string|null, user_agent?: string|null, source_condominium_id?: int|null}  $data
     * @param  list<array{file: SplFileInfo, name: string, mime: string}>  $files
     */
    public function handle(User $user, array $data, array $files = []): SupportTicket
    {
        $organizationId = $data['organization_id'];

        if (! $this->organizations->includes($user, $organizationId)) {
            throw ValidationException::withMessages(['organization_id' => __('No podés escribir por esa administradora.')]);
        }

        if (count($files) > SupportFiles::MAX_FILES) {
            throw ValidationException::withMessages(['attachments' => __('Hasta :max adjuntos.', ['max' => SupportFiles::MAX_FILES])]);
        }

        $source = $data['source_condominium_id'] ?? null;

        if ($source !== null && ! Condominium::query()->whereKey($source)->where('organization_id', $organizationId)->exists()) {
            $source = null;
        }

        $stored = array_map(fn (array $upload): array => SupportFiles::store($upload, $organizationId), $files);

        try {
            $ticket = DB::transaction(function () use ($user, $data, $organizationId, $source, $stored): SupportTicket {
                $ticket = SupportTicket::query()->create([
                    'organization_id' => $organizationId,
                    'source_condominium_id' => $source,
                    'opened_by' => $user->id,
                    'kind' => $data['kind'],
                    'priority' => $data['priority'],
                    'subject' => trim($data['subject']),
                    'page_url' => $data['page_url'] ?? null,
                    'user_agent' => $data['user_agent'] ?? null,
                    'last_message_at' => now(),
                ]);
                $message = $ticket->messages()->create(['user_id' => $user->id, 'from_platform' => false, 'body' => trim($data['body'])]);

                foreach ($stored as $file) {
                    $message->attachments()->create($file);
                }

                return $ticket;
            });
        } catch (Throwable $exception) {
            SupportFiles::delete(array_column($stored, 'path'));

            throw $exception;
        }

        $ticket->load('organization');
        SupportInbox::send(SupportInboxNotice::for($ticket, $user->name, trim($data['body']), count($stored), SupportInboxNotice::OPENED));

        return $ticket;
    }
}
