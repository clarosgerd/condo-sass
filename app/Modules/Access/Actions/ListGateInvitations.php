<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * O2 y Z2: las invitaciones que portería puede ver hoy, para reconocerlas sin conexión. Abiertas y que
 * empiezan antes del fin del día del condominio. Las de quien ya no reside en su unidad no abren, igual
 * que al buscarlas; las de la administración (O3) valen mientras la unidad siga activa.
 */
final class ListGateInvitations
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListResidentUnits $residentUnits,
        private readonly ListActiveUnits $activeUnits,
    ) {}

    /**
     * @return Collection<int, VisitInvitation>
     */
    public function handle(): Collection
    {
        $endOfDay = CarbonImmutable::now($this->condominium->handle()['timezone'])->endOfDay()->utc();
        $invitations = VisitInvitation::query()->with('host:id,name')->open()
            ->where('valid_from', '<=', $endOfDay)
            ->orderBy('valid_from')->orderBy('id')->get();

        $active = array_column($this->activeUnits->handle(), 'id');
        $units = $invitations->where('by_administration', false)->pluck('host_id')->unique()
            ->mapWithKeys(fn (int $hostId) => [$hostId => array_column($this->residentUnits->handle($hostId), 'id')]);

        return $invitations
            ->filter(fn (VisitInvitation $invitation) => in_array(
                $invitation->unit_id,
                $invitation->by_administration ? $active : $units[$invitation->host_id],
                true,
            ))
            ->values();
    }
}
