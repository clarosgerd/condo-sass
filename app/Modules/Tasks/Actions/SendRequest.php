<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\TaskNotices;
use Illuminate\Validation\ValidationException;

/**
 * T1 (TAR-06): envía una solicitud a la administración. Las fotos se agregan después, de a una, con
 * AddAttachment.
 */
final class SendRequest
{
    public function __construct(private readonly TaskNotices $notices) {}

    /**
     * @param  array{title: string, description: string|null, category_id: int, location_id: int|null}  $data
     */
    public function handle(array $data, int $userId): ResidentRequest
    {
        $errors = array_filter([
            'category_id' => ! TaskCategory::query()->whereKey($data['category_id'])->where('is_active', true)->exists(),
            'location_id' => $data['location_id'] !== null && ! Location::query()->whereKey($data['location_id'])->where('is_active', true)->exists(),
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages(array_map(fn (): string => (string) __('Esa opción ya no está disponible: elegí otra.'), $errors));
        }

        $request = new ResidentRequest($data);
        $request->forceFill(['user_id' => $userId])->save();
        $this->notices->requestSent($request);

        return $request;
    }
}
