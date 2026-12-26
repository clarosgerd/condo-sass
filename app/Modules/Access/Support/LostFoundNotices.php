<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Enums\LostFoundKind;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Notifications\AlarmNotice;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use Illuminate\Support\Facades\Notification;

/**
 * LF1 (ACC-19): un menor perdido (o encontrado) le avisa a todo el condominio, por correo y por
 * push urgente, aunque tengan los avisos apagados. Mascotas y objetos quedan en el tablón, sin aviso.
 * Nunca lleva quién publicó.
 */
final class LostFoundNotices
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListMembersWithPermission $members,
    ) {}

    public function child(LostFoundPost $post): void
    {
        $recipients = $this->members->handle(Permission::LostFoundPost)->whereKeyNot((int) $post->user_id)->get();
        $title = $post->kind === LostFoundKind::Lost ? (string) __('Se perdió un menor') : (string) __('Se encontró un menor');

        Notification::send($recipients, new AlarmNotice(
            $this->condominium->handle()['name'],
            $title,
            array_values(array_filter([
                $post->title,
                $post->place === null ? null : (string) __('Dónde: :place', ['place' => $post->place]),
                $post->description,
                (string) __('Si sabés algo, avisá en portería.'),
            ], fn (?string $line): bool => $line !== null && $line !== '')),
            route('condominium.lost-found.index'),
            'app://lost-found/'.$post->id,
            'lost-found-'.$post->id,
            (string) __('Ver el aviso'),
            (string) __('Los avisos de menores perdidos no se pueden apagar.'),
        ));
    }
}
