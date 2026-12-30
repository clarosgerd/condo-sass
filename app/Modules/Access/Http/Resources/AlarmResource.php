<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Support\AlarmView;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * AL1 (ACC-18): una alarma. `user` (quien la activó) va solo para portería y la administración.
 *
 * @mixin Alarm
 */
final class AlarmResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $alarm = $this->resource;
        assert($alarm instanceof Alarm);

        return app(AlarmView::class)->one($alarm->loadMissing(AlarmView::WITH), withUser: (bool) $request->user()?->can('respond', Alarm::class));
    }
}
