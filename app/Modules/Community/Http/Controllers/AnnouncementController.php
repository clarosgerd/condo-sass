<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Community\Actions\DeleteAnnouncement;
use App\Modules\Community\Actions\MarkAnnouncementRead;
use App\Modules\Community\Actions\PublishAnnouncement;
use App\Modules\Community\Actions\SaveAnnouncement;
use App\Modules\Community\Enums\AnnouncementAudience;
use App\Modules\Community\Http\Requests\AnnouncementRequest;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\AnnouncementRead;
use App\Modules\Community\Support\Audience;
use App\Modules\Tenancy\Actions\ListBlocks;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * I2 (COM-01): comunicados. La administración ve todos (borradores incluidos) con cuántos los
 * leyeron; los demás ven los publicados de su audiencia y, al abrir uno, queda leído. La
 * autorización va en cada ruta (`can:`).
 */
final class AnnouncementController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = (int) $request->user()?->id;

        if (! Gate::allows('manage', Announcement::class)) {
            $page = Audience::publishedFor($userId)
                ->withExists(['reads as read' => fn ($query) => $query->where('user_id', $userId)])
                ->orderByDesc('published_at')->orderByDesc('id')
                ->paginate(20)->withQueryString();

            return Inertia::render('condominium/community/announcements/feed', [
                'announcements' => $page->through(fn (Announcement $announcement) => [
                    ...self::present($announcement),
                    'excerpt' => mb_strimwidth($announcement->body, 0, 280, '…'),
                    'read' => (bool) $announcement->getAttribute('read'),
                ]),
            ]);
        }

        $listing = Listing::fromRequest($request, ['published_at' => 'published_at', 'title' => 'title'], defaultSort: 'published_at', defaultDirection: 'desc');
        $query = Announcement::query()->withCount('reads');
        $listing->search($query, ['title', 'body']);
        // Los borradores (sin fecha) primero, después lo publicado.
        $listing->sort($query)->orderByDesc('id');
        $page = $listing->paginate($query);

        return Inertia::render('condominium/community/announcements/index', [
            'announcements' => $page->through(fn (Announcement $announcement) => [
                ...self::present($announcement),
                'reads' => (int) $announcement->getAttribute('reads_count'),
                'audience_size' => $announcement->isPublished() ? Audience::recipients($announcement)->count() : null,
            ]),
            'filters' => $listing->filters(),
        ]);
    }

    public function create(ListBlocks $blocks): Response
    {
        return Inertia::render('condominium/community/announcements/form', [
            'announcement' => null,
            ...self::options($blocks),
        ]);
    }

    public function store(AnnouncementRequest $request, SaveAnnouncement $save): RedirectResponse
    {
        $announcement = $save->handle(null, $request->announcementData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Borrador guardado. Revisalo y publicalo cuando esté listo.')]);

        return to_route('condominium.community.announcements.show', $announcement);
    }

    public function show(Request $request, Announcement $announcement, MarkAnnouncementRead $mark): Response
    {
        $user = $request->user();
        $userId = (int) $user?->id;

        if (Audience::reaches($announcement, $userId)) {
            $mark->handle($announcement, $userId);
        }

        $manage = $user !== null && Gate::allows('update', $announcement);

        return Inertia::render('condominium/community/announcements/show', [
            'announcement' => [...self::present($announcement), 'body' => $announcement->body, 'author' => $announcement->author?->name],
            'readers' => $manage && $announcement->isPublished() ? self::readers($announcement) : null,
            'audience_preview' => $manage && ! $announcement->isPublished() ? Audience::recipients($announcement)->count() : null,
            'share_url' => route('condominium.community.announcements.show', $announcement),
            'can' => [
                'update' => $manage,
                'publish' => $user !== null && Gate::allows('publish', $announcement),
                'delete' => $user !== null && Gate::allows('delete', $announcement),
            ],
        ]);
    }

    public function edit(Announcement $announcement, ListBlocks $blocks): Response
    {
        return Inertia::render('condominium/community/announcements/form', [
            'announcement' => [...self::present($announcement), 'body' => $announcement->body],
            ...self::options($blocks),
        ]);
    }

    public function update(AnnouncementRequest $request, Announcement $announcement, SaveAnnouncement $save): RedirectResponse
    {
        $save->handle($announcement, $request->announcementData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Comunicado guardado.')]);

        return to_route('condominium.community.announcements.show', $announcement);
    }

    public function publish(Announcement $announcement, PublishAnnouncement $publish): RedirectResponse
    {
        $sent = $publish->handle($announcement);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('Publicado: se avisó por correo a :count persona.|Publicado: se avisó por correo a :count personas.', $sent, ['count' => $sent])]);

        return to_route('condominium.community.announcements.show', $announcement);
    }

    public function destroy(Announcement $announcement, DeleteAnnouncement $delete): RedirectResponse
    {
        $delete->handle($announcement);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Comunicado borrado.')]);

        return to_route('condominium.community.announcements.index');
    }

    /**
     * @return array{id: int, title: string, audience: string, audience_value: string|null, audience_label: string, published_at: string|null}
     */
    public static function present(Announcement $announcement): array
    {
        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'audience' => $announcement->audience->value,
            'audience_value' => $announcement->audience_value,
            'audience_label' => $announcement->audienceLabel(),
            'published_at' => $announcement->published_at?->toIso8601String(),
        ];
    }

    /**
     * Su audiencia de hoy, con quién lo leyó y cuándo (quienes no, al final).
     *
     * @return list<array{name: string, read_at: string|null}>
     */
    private static function readers(Announcement $announcement): array
    {
        $reads = AnnouncementRead::query()->where('announcement_id', $announcement->id)->get()->keyBy('user_id');

        $rows = array_values(Audience::recipients($announcement)->get(['users.id', 'users.name'])
            ->map(fn (User $user) => ['name' => $user->name, 'read_at' => $reads->get($user->id)?->read_at->toIso8601String()])
            ->all());

        usort($rows, fn (array $a, array $b) => [$a['read_at'] === null, $a['name']] <=> [$b['read_at'] === null, $b['name']]);

        return $rows;
    }

    /**
     * @return array{audiences: list<array{value: string, label: string}>, blocks: list<string>, roles: list<array{value: string, label: string}>}
     */
    private static function options(ListBlocks $blocks): array
    {
        return [
            'audiences' => array_map(fn (AnnouncementAudience $audience) => ['value' => $audience->value, 'label' => $audience->label()], AnnouncementAudience::cases()),
            'blocks' => $blocks->handle(),
            'roles' => array_values(array_map(
                fn (CondominiumRole $role) => ['value' => $role->value, 'label' => $role->label()],
                array_filter(CondominiumRole::cases(), fn (CondominiumRole $role) => $role !== CondominiumRole::Maintenance),
            )),
        ];
    }
}
