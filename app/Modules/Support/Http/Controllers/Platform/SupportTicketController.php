<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Support\Actions\ReplyToTicket;
use App\Modules\Support\Actions\UpdateTicket;
use App\Modules\Support\Enums\TicketPriority;
use App\Modules\Support\Enums\TicketStatus;
use App\Modules\Support\Http\Requests\TicketRequest;
use App\Modules\Support\Models\SupportAttachment;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Support\SupportFiles;
use App\Modules\Support\Support\SupportInbox;
use App\Modules\Support\Support\TicketView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SP1 (PLT-08): la bandeja de soporte del superadmin. Primero los que esperan respuesta, por prioridad.
 */
final class SupportTicketController extends Controller
{
    private const int LIMIT = 200;

    public function index(Request $request): Response
    {
        $status = TicketStatus::tryFrom((string) $request->query('estado'));
        $tickets = SupportTicket::query()->with(['organization:id,name', 'sourceCondominium:id,name', 'opener:id,name'])
            ->when($status, fn ($query) => $query->where('status', $status), fn ($query) => $query->where('status', '!=', TicketStatus::Resolved->value))
            ->latest('last_message_at')->latest('id')->limit(self::LIMIT)->get()
            ->sortBy(fn (SupportTicket $ticket): array => [
                $ticket->status !== TicketStatus::Resolved && ! $ticket->last_from_platform ? 0 : 1,
                $ticket->priority->rank(),
            ])->values();

        $counts = SupportTicket::query()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');

        return Inertia::render('platform/support/index', [
            'status' => $status?->value,
            'statuses' => TicketStatus::options(),
            'counts' => collect(TicketStatus::cases())->mapWithKeys(fn (TicketStatus $case): array => [$case->value => (int) ($counts[$case->value] ?? 0)]),
            'tickets' => $tickets->map(fn (SupportTicket $ticket): array => TicketView::summary($ticket, platform: true)),
            'inbox' => SupportInbox::address() !== null,
        ]);
    }

    public function show(SupportTicket $ticket): Response
    {
        $ticket->load(['organization:id,name', 'sourceCondominium:id,name', 'opener:id,name,email']);

        return Inertia::render('platform/support/show', [
            'ticket' => TicketView::detail($ticket, platform: true) + ['opener_email' => $ticket->opener?->email],
            'statuses' => TicketStatus::options(),
            'priorities' => TicketPriority::options(),
            'max_files' => SupportFiles::MAX_FILES,
            'max_kb' => SupportFiles::MAX_KB,
        ]);
    }

    public function reply(TicketRequest $request, SupportTicket $ticket, ReplyToTicket $reply): RedirectResponse
    {
        $reply->handle($ticket, $this->user($request), $request->string('body')->toString(), $request->uploads(), fromPlatform: true);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Respuesta enviada. Le avisamos por correo.')]);

        return back();
    }

    public function update(Request $request, SupportTicket $ticket, UpdateTicket $update): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
        ], attributes: ['status' => __('estado'), 'priority' => __('prioridad')]);

        $update->handle($ticket, $this->user($request), TicketStatus::from((string) $data['status']), TicketPriority::from((string) $data['priority']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pedido actualizado.')]);

        return back();
    }

    public function attachment(SupportTicket $ticket, SupportAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->message->ticket_id === $ticket->id, 404);

        return SupportFiles::download($attachment);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
