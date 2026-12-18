<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Notifications\AnnouncementPublished;
use App\Modules\Community\Support\Audience;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * I2: publica un borrador y avisa por correo a su audiencia de ese momento, una sola vez (dos
 * pedidos a la vez: el segundo ve que ya está publicado).
 */
final class PublishAnnouncement
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @return int a cuántas personas se avisó
     */
    public function handle(Announcement $announcement): int
    {
        $published = DB::transaction(function () use ($announcement): bool {
            $fresh = Announcement::query()->whereKey($announcement->id)->lockForUpdate()->firstOrFail();

            if ($fresh->isPublished()) {
                return false;
            }

            $fresh->forceFill(['published_at' => now()])->save();
            $announcement->setRawAttributes($fresh->getAttributes(), sync: true);

            return true;
        });

        if (! $published) {
            throw ValidationException::withMessages(['announcement' => __('El comunicado ya está publicado.')]);
        }

        $recipients = Audience::recipients($announcement)->get();
        Notification::send($recipients, new AnnouncementPublished($announcement, $this->condominium->handle()['name']));

        return $recipients->count();
    }
}
