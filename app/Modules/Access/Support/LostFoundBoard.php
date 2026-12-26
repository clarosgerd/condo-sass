<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Models\User;
use App\Modules\Access\Enums\LostFoundKind;
use App\Modules\Access\Enums\LostFoundStatus;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Tenancy\Actions\DescribeUnits;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * LF1 (ACC-19): lo que muestra el tablón, en la web y en la API: los publicados y los resueltos hace
 * poco. Quién publicó, solo para portería y la administración (y para quien lo publicó: «Tuyo»).
 */
final class LostFoundBoard
{
    public const int RESOLVED_DAYS = 7;

    public const int LIMIT = 100;

    public function __construct(private readonly DescribeUnits $units) {}

    /**
     * @return Builder<LostFoundPost>
     */
    public static function query(?LostFoundKind $kind = null): Builder
    {
        return LostFoundPost::query()
            ->where(fn ($query) => $query->where('status', LostFoundStatus::Open)
                ->orWhere(fn ($resolved) => $resolved->where('status', LostFoundStatus::Resolved)->where('resolved_at', '>=', now()->subDays(self::RESOLVED_DAYS))))
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind))
            ->with('user:id,name')
            ->orderByRaw("status = 'resolved'")->orderByDesc('id')->limit(self::LIMIT);
    }

    /**
     * @param  iterable<LostFoundPost>  $posts
     * @param  Closure(LostFoundPost): ?string  $photoUrl
     * @return list<array{id: int, kind: string, kind_label: string, subject: string, subject_label: string, title: string, description: string|null, place: string|null, unit: string|null, user: string|null, mine: bool, status: string, status_label: string, resolution: string|null, created_at: string|null, resolved_at: string|null, photo_url: string|null, can: array{resolve: bool, remove: bool}}>
     */
    public function present(iterable $posts, User $viewer, Closure $photoUrl): array
    {
        $posts = collect($posts);
        $manages = Gate::forUser($viewer)->allows('manage', LostFoundPost::class);
        $units = $this->units->handle(array_values(array_filter($posts->pluck('unit_id')->all(), is_int(...))));

        return array_values($posts->map(fn (LostFoundPost $post): array => [
            'id' => $post->id,
            'kind' => $post->kind->value,
            'kind_label' => $post->kind->label(),
            'subject' => $post->subject->value,
            'subject_label' => $post->subject->label(),
            'title' => $post->title,
            'description' => $post->description,
            'place' => $post->place,
            'unit' => $post->show_unit && $post->unit_id !== null ? ($units[$post->unit_id]['code'] ?? null) : null,
            'user' => $manages ? $post->user?->name : null,
            'mine' => $post->user_id === $viewer->id,
            'status' => $post->status->value,
            'status_label' => $post->status->label(),
            'resolution' => $post->resolution,
            'created_at' => $post->created_at?->toIso8601String(),
            'resolved_at' => $post->resolved_at?->toIso8601String(),
            'photo_url' => $post->photo_path === null ? null : $photoUrl($post),
            'can' => [
                'resolve' => Gate::forUser($viewer)->allows('resolve', $post),
                'remove' => Gate::forUser($viewer)->allows('remove', $post),
            ],
        ])->all());
    }
}
