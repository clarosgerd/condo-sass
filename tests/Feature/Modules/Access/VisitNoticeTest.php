<?php

declare(strict_types=1);

use App\Enums\NotificationType;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Access\Notifications\VisitEntered;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Membership;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/*
 * Q1 (ACC-12): a quién se le avisa que entró una visita, y qué dice el aviso.
 */

beforeEach(function () {
    Notification::fake();
    // Lunes 21/12/2026, 21:30 en La Paz: en UTC ya es martes.
    $this->travelTo(CarbonImmutable::parse('2026-12-21 21:30', 'America/La_Paz')->utc());

    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));

    $this->resident = function (string $name, string $relation, ?Unit $unit = null) {
        $user = User::factory()->create(['email' => Str::lower($name).'@demo.test', 'name' => $name]);
        ($this->in)(fn () => app(AddResident::class)->handle($unit ?? $this->unit, ['name' => $name, 'email' => $user->email, 'relation' => $relation]));

        return $user;
    };
    $this->rosa = ($this->resident)('Rosa', 'owner');
    $this->member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $user;
    };
    $this->guard = ($this->member)(CondominiumRole::Guard);

    $this->entry = fn (array $overrides = []) => [
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'name' => 'Lucía Fernández', 'document' => '6543210', 'plate' => '1234ABC',
        'unit_id' => $this->unit->id, 'access_point_id' => ($this->in)(fn () => AccessPoint::query()->value('id')), ...$overrides,
    ];
    $this->enter = fn (array $overrides = []) => $this->actingAs($this->guard)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->post('/condominio/porteria/ingresos', ($this->entry)($overrides))->assertSessionHasNoErrors();
    $this->invite = fn (User $host, array $overrides = [], bool $byAdministration = false): VisitInvitation => ($this->in)(fn () => app(CreateVisitInvitation::class)->handle([
        'unit_id' => $this->unit->id, 'type' => 'person', 'name' => 'Cumpleaños de Mateo', 'document' => null, 'plate' => null,
        'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHours(3), 'max_uses' => 1, 'instructions' => null, ...$overrides,
    ], $host->id, $byAdministration));
    $this->frequent = fn (User $host, array $overrides = []) => ($this->in)(fn () => AuthorizedVisitor::query()->create([
        'unit_id' => $this->unit->id, 'host_id' => $host->id, 'type' => 'domestic', 'name' => 'Juana', 'document' => '6543210', 'days' => [1], ...$overrides,
    ]));
});

it('le avisa a quienes viven en la unidad, con la hora del condominio y sin CI ni placa', function () {
    $family = ($this->resident)('Mateo', 'family');
    $neighbour = ($this->resident)('Vecina', 'owner', ($this->in)(fn () => Unit::factory()->create()));
    ($this->enter)();

    Notification::assertSentTo($this->rosa, VisitEntered::class, function (VisitEntered $notice) {
        $mail = $notice->toMail($this->rosa);
        $text = implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines, json_encode($notice->toPush($this->rosa)->toArray(), JSON_UNESCAPED_UNICODE)]);

        expect($notice)->toBeInstanceOf(ShouldQueue::class)
            ->and($mail->subject)->toBe('Torres del Sur: Entró Lucía Fernández')
            ->and($text)->toContain('Va a A-101. Ingreso: 21/12/2026 21:30.')
            ->not->toContain('6543210')->not->toContain('1234ABC')->not->toContain('fuera de');

        return true;
    });
    Notification::assertSentToTimes($family, VisitEntered::class, 1);
    Notification::assertNotSentTo([$neighbour, $this->guard], VisitEntered::class);
});

it('si el guardia solo anotó el CI, el aviso no lo muestra', function () {
    ($this->enter)(['name' => null]);

    Notification::assertSentTo($this->rosa, VisitEntered::class, fn (VisitEntered $notice) => $notice->name === null
        && $notice->toMail($this->rosa)->subject === 'Torres del Sur: Entró una visita');
});

it('en una unidad alquilada avisa al inquilino y no al propietario', function () {
    $tenant = ($this->resident)('Beto', 'tenant');
    ($this->enter)();

    Notification::assertSentTo($tenant, VisitEntered::class);
    Notification::assertNotSentTo($this->rosa, VisitEntered::class);

    // Cuando el inquilino se va, vuelve a recibirlos el propietario.
    ($this->in)(fn () => UnitResident::query()->where('user_id', $tenant->id)->update(['until' => '2026-12-20']));
    ($this->enter)();
    Notification::assertSentToTimes($tenant, VisitEntered::class, 1);
    Notification::assertSentToTimes($this->rosa, VisitEntered::class, 1);
});

it('con invitación avisa solo a quien invitó', function () {
    $family = ($this->resident)('Mateo', 'family');
    ($this->enter)(['invitation' => ($this->invite)($family)->code]);

    Notification::assertSentTo($family, VisitEntered::class);
    Notification::assertNotSentTo($this->rosa, VisitEntered::class);
});

it('de un grupo avisa solo la primera llegada', function () {
    $invitation = ($this->invite)($this->rosa, ['max_uses' => 20]);

    foreach (['Ana', 'Luis', 'Eva'] as $name) {
        ($this->enter)(['invitation' => $invitation->code, 'name' => $name]);
    }

    Notification::assertSentToTimes($this->rosa, VisitEntered::class, 1);
    Notification::assertSentTo($this->rosa, VisitEntered::class, fn (VisitEntered $notice) => $notice->group
        && $notice->toMail($this->rosa)->subject === 'Torres del Sur: Empezó a llegar Cumpleaños de Mateo');
});

it('la invitación de la administración avisa a quien la cargó, mientras siga en el cargo', function () {
    $admin = ($this->member)(CondominiumRole::Admin);
    $first = ($this->invite)($admin, byAdministration: true);
    ($this->enter)(['invitation' => $first->code]);

    Notification::assertSentTo($admin, VisitEntered::class, fn (VisitEntered $notice) => $notice->url === route('condominium.access.guests.show', $first));
    Notification::assertNotSentTo($this->rosa, VisitEntered::class);

    Membership::query()->where('user_id', $admin->id)->delete();
    ($this->enter)(['invitation' => ($this->invite)($admin, byAdministration: true)->code]);
    Notification::assertSentToTimes($admin, VisitEntered::class, 1);
});

it('una visita frecuente avisa a quien la cargó; la de la administración, a la unidad', function () {
    $family = ($this->resident)('Mateo', 'family');
    $visitor = ($this->frequent)($family, ['days' => [2]]);
    ($this->enter)();

    Notification::assertSentTo($family, VisitEntered::class, fn (VisitEntered $notice) => $notice->offSchedule
        && in_array('Vino fuera de su día u horario.', $notice->toMail($family)->introLines, true));
    Notification::assertNotSentTo($this->rosa, VisitEntered::class);

    ($this->in)(fn () => $visitor->update(['by_administration' => true]));
    ($this->enter)();
    Notification::assertSentToTimes($this->rosa, VisitEntered::class, 1);
    Notification::assertSentToTimes($family, VisitEntered::class, 2);
});

it('no avisa dos veces el mismo ingreso ni si la visita no va a una unidad', function () {
    $entry = ['client_uuid' => (string) Str::uuid7()];
    ($this->enter)($entry);
    ($this->enter)($entry);
    Notification::assertSentToTimes($this->rosa, VisitEntered::class, 1);

    ($this->enter)(['unit_id' => null]);
    Notification::assertCount(1);
});

it('también avisa desde la app del guardia', function () {
    Sanctum::actingAs($this->guard);
    $this->postJson('/api/v1/guard/visits', ($this->entry)(), ['X-Condominium-Id' => (string) $this->condominium->id])->assertCreated();

    Notification::assertSentTo($this->rosa, VisitEntered::class);
});

it('respeta a quien apagó los avisos de visitas', function () {
    NotificationPreference::query()->forceCreate(['user_id' => $this->rosa->id, 'type' => NotificationType::Visits, 'mail' => false, 'push' => false]);
    ($this->enter)();

    Notification::assertNotSentTo($this->rosa, VisitEntered::class);
});
