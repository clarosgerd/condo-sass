<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\LostFoundKind;
use App\Modules\Access\Enums\LostFoundSubject;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Support\LostFoundNotices;
use App\Modules\Access\Support\LostFoundPhotos;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * LF1 (ACC-19): publica un aviso de perdidos y encontrados, con foto si la hay. La vivienda se guarda
 * solo si quien publica quiere mostrarla, y tiene que ser una de las suyas. Un menor avisa a todo el
 * condominio. PV1: si sale de una mascota cargada, usa una copia de su foto.
 */
final class PostLostFound
{
    public function __construct(
        private readonly ListResidentUnits $units,
        private readonly TenantContext $tenant,
        private readonly LostFoundNotices $notices,
    ) {}

    /**
     * @param  array{kind: LostFoundKind, subject: LostFoundSubject, title: string, description: string|null, place: string|null, show_unit: bool, unit_id: int|null}  $data
     */
    public function handle(int $userId, array $data, ?SplFileInfo $photo = null, string $extension = 'jpg', ?string $copyPhotoFrom = null): LostFoundPost
    {
        $unitId = $data['show_unit'] ? $this->unit($userId, $data['unit_id']) : null;
        // PV1: desde una mascota, una copia de su foto, para que borrar una no borre la otra.
        $stored = match (true) {
            $photo !== null => LostFoundPhotos::store($photo, $extension, $this->tenant->idOrFail()),
            $copyPhotoFrom !== null => LostFoundPhotos::copy($copyPhotoFrom, $this->tenant->idOrFail()),
            default => null,
        };

        try {
            return DB::transaction(function () use ($userId, $data, $unitId, $stored): LostFoundPost {
                $post = new LostFoundPost([
                    'user_id' => $userId,
                    'kind' => $data['kind'],
                    'subject' => $data['subject'],
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'place' => $data['place'],
                    'unit_id' => $unitId,
                    'show_unit' => $unitId !== null,
                ]);
                $post->photo_path = $stored;
                $post->save();

                if ($post->subject === LostFoundSubject::Child) {
                    $this->tenant->afterCommit(fn () => $this->notices->child($post));
                }

                return $post;
            });
        } catch (Throwable $exception) {
            LostFoundPhotos::delete($stored);

            throw $exception;
        }
    }

    private function unit(int $userId, ?int $unitId): int
    {
        $mine = array_column($this->units->handle($userId), 'id');

        if ($mine === []) {
            throw ValidationException::withMessages(['unit_id' => __('No figurás en ninguna vivienda: publicalo sin vivienda.')]);
        }

        $unitId ??= count($mine) === 1 ? $mine[0] : null;

        if ($unitId === null) {
            throw ValidationException::withMessages(['unit_id' => __('Elegí la vivienda.')]);
        }

        if (! in_array($unitId, $mine, true)) {
            throw ValidationException::withMessages(['unit_id' => __('Esa vivienda no es tuya.')]);
        }

        return $unitId;
    }
}
