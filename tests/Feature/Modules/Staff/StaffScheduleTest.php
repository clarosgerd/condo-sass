<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffReplacement;
use App\Modules\Staff\Models\StaffShift;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\CondominiumScope;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * PE2 (PER-03, PER-04): turnos de cada asignación y grilla semanal; ausencias de la persona y quién la
 * cubre en cada condominio.
 */

beforeEach(function () {
    // Martes 22 de diciembre: la semana va del lunes 21 al domingo 27.
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/La_Paz')->utc());

    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina']);
    [$this->torres, $this->jardines] = [
        Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Torres del Sur']),
        Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Jardines del Valle']),
    ];
    $this->manager = User::factory()->create();
    app(AddOrganizationManager::class)->handle($this->andina, $this->manager->email);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->torres, $this->admin, CondominiumRole::Admin);

    $this->base = '/mi-administradora/'.$this->andina->id.'/personal';
    $this->asManager = fn () => $this->actingAs($this->manager);
    $this->asAdmin = fn () => $this->actingAs($this->admin)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id]);

    $this->person = function (string $name, string $document, string $position = 'cleaning'): StaffMember {
        ($this->asManager)()->post($this->base, ['name' => $name, 'document_number' => $document, 'position' => $position])->assertSessionHasNoErrors();

        return StaffMember::query()->where('document_number', $document)->sole();
    };
    $this->assign = function (StaffMember $member, Condominium $condominium, array $data = []): StaffAssignment {
        ($this->asManager)()->post($this->base.'/'.$member->id.'/asignaciones', [
            'condominium_id' => $condominium->id, 'position' => $member->position->value, 'starts_on' => '2026-01-01', ...$data,
        ])->assertSessionHasNoErrors();

        return StaffAssignment::forOrganization($this->andina->id)->where('staff_member_id', $member->id)->where('condominium_id', $condominium->id)->latest('id')->firstOrFail();
    };
    $this->shift = fn (StaffAssignment $assignment, array $days, string $from, string $to) => ($this->asManager)()->post(
        $this->base.'/'.$assignment->staff_member_id.'/asignaciones/'.$assignment->id.'/turnos',
        ['days' => $days, 'starts_at' => $from, 'ends_at' => $to, 'tolerance_minutes' => 10],
    );

    $this->rosa = ($this->person)('Rosa Mamani', '4821356');
    $this->juan = ($this->person)('Juan Quispe', '5632187', 'security');
    $this->lucia = ($this->person)('Lucía Flores', '7345921');
    $this->rosaTorres = ($this->assign)($this->rosa, $this->torres);
    $this->juanTorres = ($this->assign)($this->juan, $this->torres);
    $this->luciaJardines = ($this->assign)($this->lucia, $this->jardines);
});

describe('turnos', function () {
    it('carga los turnos de una asignación sin que se pisen, aunque crucen la medianoche', function () {
        ($this->shift)($this->rosaTorres, [1, 2, 3, 4, 5], '07:00', '15:00')->assertSessionHasNoErrors();
        ($this->shift)($this->rosaTorres, [6], '08:00', '12:00')->assertSessionHasNoErrors();
        ($this->shift)($this->rosaTorres, [5, 6], '14:00', '18:00')->assertSessionHasErrors(['starts_at' => 'Se pisa con otro turno de la misma asignación (07:00 a 15:00).']);

        // La noche del domingo sigue el lunes: un lunes de 05:00 se pisa.
        ($this->shift)($this->juanTorres, [7], '22:00', '06:00')->assertSessionHasNoErrors();
        ($this->shift)($this->juanTorres, [1], '05:00', '07:00')->assertSessionHasErrors('starts_at');
        ($this->shift)($this->juanTorres, [1], '06:00', '08:00')->assertSessionHasNoErrors();
        ($this->shift)($this->juanTorres, [2], '10:00', '10:00')->assertSessionHasErrors('ends_at');
        ($this->shift)($this->juanTorres, [], '10:00', '12:00')->assertSessionHasErrors(['days' => 'Elegí al menos un día.']);

        // Es del condominio de la asignación, aunque quien la carga no tenga condominio activo.
        $night = StaffShift::forOrganization($this->andina->id)->where('starts_at', '22:00')->sole();
        expect($night)->condominium_id->toBe($this->torres->id)->overnight()->toBeTrue()
            ->and(StaffShift::forOrganization($this->andina->id)->count())->toBe(4);

        ($this->asManager)()->get($this->base.'/'.$this->rosa->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('assignments.0.shifts.0', [
                'id' => StaffShift::forOrganization($this->andina->id)->where('starts_at', '07:00')->value('id'),
                'days' => [1, 2, 3, 4, 5], 'starts_at' => '07:00', 'ends_at' => '15:00', 'overnight' => false, 'tolerance_minutes' => 10,
            ]));

        $url = $this->base.'/'.$this->juan->id.'/asignaciones/'.$this->juanTorres->id.'/turnos/'.$night->id;
        ($this->asManager)()->put($url, ['days' => [6, 7], 'starts_at' => '21:00', 'ends_at' => '05:00', 'tolerance_minutes' => 15])->assertSessionHasNoErrors();
        expect($night->fresh())->days->toBe([6, 7])->tolerance_minutes->toBe(15);
        ($this->asManager)()->delete($url)->assertRedirect();
        expect(StaffShift::forOrganization($this->andina->id)->count())->toBe(3);
    });

    it('una asignación terminada no suma turnos, y los turnos de otra administradora no se tocan', function () {
        $ended = ($this->assign)($this->rosa, $this->jardines, ['starts_on' => '2025-01-01', 'ends_on' => '2025-12-31']);
        ($this->shift)($ended, [1], '08:00', '12:00')->assertSessionHasErrors(['days' => 'La asignación ya terminó: no lleva turnos nuevos.']);

        $other = User::factory()->create();
        $otherOrg = Organization::factory()->create();
        app(AddOrganizationManager::class)->handle($otherOrg, $other->email);
        $this->actingAs($other)->post('/mi-administradora/'.$otherOrg->id.'/personal/'.$this->rosa->id.'/asignaciones/'.$this->rosaTorres->id.'/turnos', [
            'days' => [1], 'starts_at' => '08:00', 'ends_at' => '12:00', 'tolerance_minutes' => 10,
        ])->assertNotFound();
    });
});

describe('grilla semanal', function () {
    it('muestra los turnos de cada día, quién falta y quién lo cubre', function () {
        ($this->shift)($this->rosaTorres, [1, 2, 3, 4, 5], '07:00', '15:00')->assertSessionHasNoErrors();
        ($this->shift)($this->juanTorres, [1, 2, 3, 4, 5, 6, 7], '22:00', '06:00')->assertSessionHasNoErrors();
        ($this->shift)($this->luciaJardines, [1, 2, 3, 4, 5], '08:00', '16:00')->assertSessionHasNoErrors();

        // Rosa falta el jueves y el viernes; la cubre Lucía (de Jardines).
        ($this->asAdmin)()->post('/condominio/personal/ausencias', [
            'staff_member_id' => $this->rosa->id, 'replacement_id' => $this->lucia->id, 'kind' => 'leave', 'starts_on' => '2026-12-24', 'ends_on' => '2026-12-25',
        ])->assertSessionHasNoErrors();

        $days = [];
        ($this->asAdmin)()->get('/condominio/personal/semana?week=2026-12-23')->assertOk()
            ->assertInertia(function (Assert $page) use (&$days) {
                $page->component('condominium/staff/week')->where('week', '2026-12-21')->where('previous', '2026-12-14')->where('next', '2026-12-28');
                $days = $page->toArray()['props']['days'];
            });

        expect(array_column($days, 'date'))->toBe(['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'])
            ->and(array_map(fn (array $slot) => [$slot['starts_at'], $slot['name'], $slot['absence'], $slot['replacement']], $days[3]['slots']))->toBe([
                ['07:00', 'Rosa Mamani', 'Permiso', 'Lucía Flores'],
                ['22:00', 'Juan Quispe', null, null],
            ])
            ->and($days[3]['slots'][1]['overnight'])->toBeTrue()
            ->and(array_column($days[0]['slots'], 'absence'))->toBe([null, null])
            // El sábado solo está Juan; Lucía (de Jardines) no aparece en Torres.
            ->and(array_column($days[5]['slots'], 'name'))->toBe(['Juan Quispe']);

        // Una asignación que termina el miércoles deja de aparecer el jueves.
        ($this->asManager)()->put($this->base.'/'.$this->juan->id.'/asignaciones/'.$this->juanTorres->id, ['position' => 'security', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-23'])
            ->assertSessionHasNoErrors();
        ($this->asAdmin)()->get('/condominio/personal/semana')->assertInertia(fn (Assert $page) => $page->where('week', '2026-12-21')
            ->where('days.2.slots.1.name', 'Juan Quispe')->has('days.3.slots', 1));
    });
});

describe('ausencias', function () {
    it('desde la ficha se carga una ausencia que vale en todos sus condominios', function () {
        ($this->assign)($this->rosa, $this->jardines);
        $store = fn (array $data) => ($this->asManager)()->post($this->base.'/'.$this->rosa->id.'/ausencias', ['kind' => 'vacation', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-15', ...$data]);

        $store([])->assertSessionHasNoErrors();
        $store(['starts_on' => '2027-01-10', 'ends_on' => '2027-01-20'])->assertSessionHasErrors(['starts_on' => 'Ya tiene una ausencia cargada en esas fechas.']);
        $store(['starts_on' => '2027-01-20', 'ends_on' => '2027-01-10'])->assertSessionHasErrors('ends_on');

        $absence = StaffAbsence::query()->sole();
        expect($absence)->organization_id->toBe($this->andina->id)->created_by->toBe($this->manager->id);

        // Cada condominio elige quién la cubre.
        ($this->asAdmin)()->put('/condominio/personal/ausencias/'.$absence->id.'/reemplazo', ['replacement_id' => $this->juan->id])->assertSessionHasNoErrors();
        ($this->asManager)()->get($this->base.'/'.$this->rosa->id)->assertInertia(fn (Assert $page) => $page
            ->where('absences.0.kind_label', 'Vacaciones')->where('absences.0.replacements', ['Torres del Sur: Juan Quispe']));

        ($this->asManager)()->delete($this->base.'/'.$this->rosa->id.'/ausencias/'.$absence->id)->assertRedirect();
        expect(StaffAbsence::query()->count())->toBe(0)
            ->and(StaffReplacement::query()->withoutGlobalScope(CondominiumScope::class)->count())->toBe(0);
    });

    it('el reemplazo es otra persona activa, que no falte ni esté cubriendo a otra en esas fechas', function () {
        $pedro = ($this->person)('Pedro Condori', '5987123', 'gardening');
        ($this->asManager)()->post($this->base.'/'.$pedro->id, ['name' => 'Pedro Condori', 'document_number' => '5987123', 'position' => 'gardening', 'is_active' => 0])->assertSessionHasNoErrors();
        $report = fn (StaffMember $member, ?StaffMember $replacement, string $from = '2027-01-04', string $to = '2027-01-08') => ($this->asAdmin)()->post('/condominio/personal/ausencias', [
            'staff_member_id' => $member->id, 'replacement_id' => $replacement?->id, 'kind' => 'sick', 'starts_on' => $from, 'ends_on' => $to,
        ]);

        $report($this->rosa, $this->rosa)->assertSessionHasErrors(['replacement_id' => 'Elegí a otra persona activa del personal.']);
        $report($this->rosa, $pedro)->assertSessionHasErrors(['replacement_id' => 'Elegí a otra persona activa del personal.']);
        // Todo o nada: si el reemplazo no sirve, la ausencia tampoco queda.
        expect(StaffAbsence::query()->count())->toBe(0);

        $report($this->lucia, null)->assertSessionHasErrors(['staff_member_id' => 'La persona no trabaja en este condominio.']);
        $report($this->juan, null, '2027-01-06', '2027-01-07')->assertSessionHasNoErrors();
        $report($this->rosa, $this->juan)->assertSessionHasErrors(['replacement_id' => 'Juan Quispe también falta en esas fechas.']);
        $report($this->rosa, $this->lucia)->assertSessionHasNoErrors();

        // Lucía ya cubre a Rosa: no puede faltar esos días, ni cubrir a Juan a la vez.
        $juanAbsence = StaffAbsence::query()->where('staff_member_id', $this->juan->id)->sole();
        ($this->asAdmin)()->put('/condominio/personal/ausencias/'.$juanAbsence->id.'/reemplazo', ['replacement_id' => $this->lucia->id])
            ->assertSessionHasErrors(['replacement_id' => 'Lucía Flores ya está cubriendo a otra persona acá en esas fechas.']);
        ($this->asManager)()->post($this->base.'/'.$this->lucia->id.'/ausencias', ['kind' => 'leave', 'starts_on' => '2027-01-05', 'ends_on' => '2027-01-05'])
            ->assertSessionHasErrors(['starts_on' => 'En esas fechas está reemplazando a otra persona: cambiá ese reemplazo primero.']);

        // Sacar el reemplazo.
        $rosaAbsence = StaffAbsence::query()->where('staff_member_id', $this->rosa->id)->sole();
        ($this->asAdmin)()->put('/condominio/personal/ausencias/'.$rosaAbsence->id.'/reemplazo', ['replacement_id' => null])->assertSessionHasNoErrors();
        expect(StaffReplacement::query()->withoutGlobalScope(CondominiumScope::class)->count())->toBe(0);
    });

    it('la administración ve las ausencias de su gente y solo ella las carga', function () {
        ($this->asAdmin)()->post('/condominio/personal/ausencias', ['staff_member_id' => $this->rosa->id, 'kind' => 'leave', 'starts_on' => '2026-12-22', 'ends_on' => '2026-12-23'])
            ->assertSessionHasNoErrors();
        ($this->asManager)()->post($this->base.'/'.$this->lucia->id.'/ausencias', ['kind' => 'vacation', 'starts_on' => '2026-12-28', 'ends_on' => '2027-01-02'])
            ->assertSessionHasNoErrors();
        ($this->asManager)()->post($this->base.'/'.$this->juan->id.'/ausencias', ['kind' => 'leave', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-02'])
            ->assertSessionHasNoErrors();

        // Solo la de Rosa: Lucía trabaja en Jardines y la de Juan ya pasó.
        ($this->asAdmin)()->get('/condominio/personal')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('absences', 1)->where('absences.0.name', 'Rosa Mamani')->where('absences.0.current', true)
            ->where('can.manage', true)->has('options.replacements', 3));

        $lucia = StaffAbsence::query()->where('staff_member_id', $this->lucia->id)->sole();
        ($this->asAdmin)()->delete('/condominio/personal/ausencias/'.$lucia->id)->assertNotFound();
        ($this->asAdmin)()->put('/condominio/personal/ausencias/'.$lucia->id.'/reemplazo', ['replacement_id' => $this->juan->id])->assertNotFound();

        foreach ([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Guard] as $role) {
            $user = User::factory()->create();
            app(AddMember::class)->handle($this->torres, $user, $role);
            $as = $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id]);
            $as->get('/condominio/personal/semana')->assertForbidden();
            $as->post('/condominio/personal/ausencias', ['staff_member_id' => $this->rosa->id, 'kind' => 'leave', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-04'])->assertForbidden();
        }
    });
});
