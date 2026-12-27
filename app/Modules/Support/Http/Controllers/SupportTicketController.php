<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Support\Actions\OpenTicket;
use App\Modules\Support\Actions\ReplyToTicket;
use App\Modules\Support\Enums\TicketKind;
use App\Modules\Support\Enums\TicketPriority;
use App\Modules\Support\Http\Requests\TicketRequest;
use App\Modules\Support\Models\SupportAttachment;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Support\SupportFiles;
use App\Modules\Support\Support\TicketView;
use App\Modules\Tenancy\Actions\ListAdministeredOrganizations;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SP1 (PLT-08): la administradora escribe al soporte de la plataforma y sigue sus pedidos.
 */
final class SupportTicketController extends Controller
{
    private const int LIMIT = 100;

    public function index(Request $request, ListAdministeredOrganizations $organizations): Response
    {
        $tickets = SupportTicket::query()->with(['organization:id,name', 'sourceCondominium:id,name', 'opener:id,name'])
            ->whereIn('organization_id', $organizations->handle($this->user($request))->select('organizations.id'))
            ->orderByRaw("status = 'resolved'")->latest('last_message_at')->latest('id')
            ->limit(self::LIMIT)->get();

        return Inertia::render('support/index', [
            'tickets' => $tickets->map(fn (SupportTicket $ticket): array => TicketView::summary($ticket))->values(),
        ]);
    }

    public function create(Request $request, ListAdministeredOrganizations $organizations, TenantContext $tenant): Response
    {
        $options = $organizations->handle($this->user($request))->get(['organizations.id', 'organizations.name']);
        $active = $tenant->has() ? Condominium::query()->whereKey($tenant->id())->value('organization_id') : null;

        return Inertia::render('support/create', [
            'organizations' => $options->map(fn (Organization $organization): array => ['id' => $organization->id, 'name' => $organization->name])->values(),
            'organization_id' => $options->firstWhere('id', $active)->id ?? $options->first()?->id,
            'kinds' => TicketKind::options(),
            'priorities' => TicketPriority::options(),
            'page_url' => $this->previousPage($request),
            'max_files' => SupportFiles::MAX_FILES,
            'max_kb' => SupportFiles::MAX_KB,
        ]);
    }

    public function store(TicketRequest $request, OpenTicket $open, TenantContext $tenant): RedirectResponse
    {
        $ticket = $open->handle($this->user($request), $request->ticketData() + ['source_condominium_id' => $tenant->id()], $request->uploads());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Recibimos tu pedido. Te avisamos por correo cuando te respondamos.')]);

        return to_route('support.show', $ticket);
    }

    public function show(SupportTicket $ticket): Response
    {
        $ticket->load(['organization:id,name', 'sourceCondominium:id,name', 'opener:id,name']);

        return Inertia::render('support/show', [
            'ticket' => TicketView::detail($ticket),
            'max_files' => SupportFiles::MAX_FILES,
            'max_kb' => SupportFiles::MAX_KB,
        ]);
    }

    public function reply(TicketRequest $request, SupportTicket $ticket, ReplyToTicket $reply): RedirectResponse
    {
        $reply->handle($ticket, $this->user($request), $request->string('body')->toString(), $request->uploads());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Mensaje enviado.')]);

        return back();
    }

    public function attachment(SupportTicket $ticket, SupportAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->message->ticket_id === $ticket->id, 404);

        return SupportFiles::download($attachment);
    }

    /** La página de la app donde estaba antes de abrir el pedido, si es de acá y no es el soporte. */
    private function previousPage(Request $request): ?string
    {
        $previous = (string) url()->previous();
        $host = parse_url($previous, PHP_URL_HOST);
        $path = (string) (parse_url($previous, PHP_URL_PATH) ?? '');

        if ($host !== $request->getHost() || $path === '' || Str::startsWith($path, '/soporte')) {
            return null;
        }

        $query = parse_url($previous, PHP_URL_QUERY);

        return Str::limit($path.(is_string($query) && $query !== '' ? '?'.$query : ''), 500, '');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
