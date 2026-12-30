<?php

declare(strict_types=1);

use App\Models\NotificationPreference;
use App\Models\User;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Notifications\AlarmNotice;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Notifications\Push\PushChannel;
use App\Notifications\Push\PushMessage;
use App\Notifications\Push\PushResult;
use App\Notifications\Push\PushSender;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * AL1 (ACC-18): un residente activa la alarma; portería y la administración la toman y la cierran.
 * Los avisos no se pueden apagar.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-25 22:40', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->member = function (CondominiumRole $role, ?Condominium $condominium = null) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($condominium ?? $this->a, $user, $role);

        return $user;
    };
    $this->resident = function (array $units, string $name) {
        $user = null;
        foreach ($units as $unit) {
            $user = ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $name, 'email' => Str::slug($name).'@example.test', 'relation' => 'owner', 'is_primary' => true]))->user;
        }
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    };
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    $this->api = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)
            ->json($method, '/api/v1/'.$uri, $body, ['X-Condominium-Id' => (string) $this->a->id]);
    };
    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->guard = ($this->member)(CondominiumRole::Guard);
    $this->board = ($this->member)(CondominiumRole::Board);
    $this->foreignGuard = ($this->member)(CondominiumRole::Guard, $this->b);
    [$this->a101, $this->a102] = ($this->in)(fn () => [Unit::factory()->create(['code' => 'A-101']), Unit::factory()->create(['code' => 'A-102'])]);
    $this->rosa = ($this->resident)([$this->a101], 'Rosa Vecina');
    $this->alarm = fn () => ($this->in)(fn () => Alarm::query()->latest('id')->firstOrFail());
});

it('el residente la activa y les llega a portería y a la administración, aunque tengan los avisos apagados', function () {
    NotificationPreference::query()->create(['user_id' => $this->guard->id, 'type' => 'visits', 'mail' => false, 'push' => false]);

    ($this->login)($this->rosa)->post('/condominio/alarma', ['type' => 'security', 'note' => '  Hay alguien en el techo  '])
        ->assertRedirect('/condominio/alarma');

    $alarm = ($this->alarm)();
    expect($alarm)->toMatchArray(['unit_id' => $this->a101->id, 'user_id' => $this->rosa->id, 'note' => 'Hay alguien en el techo'])
        ->and($alarm->status->value)->toBe('active');

    Notification::assertSentTo([$this->guard, $this->admin], AlarmNotice::class, function (AlarmNotice $notice, array $channels, User $user) {
        $push = $notice->toPush($user);

        return $notice->title === 'Alarma: Inseguridad'
            && $notice->lines === ['A-101 · Rosa Vecina', 'Hay alguien en el techo', 'Activada a las 22:40.']
            && $channels === ['mail'] && $push->urgent && $push->collapseKey === 'alarm-'.($this->alarm)()->id;
    });
    Notification::assertNotSentTo([$this->rosa, $this->board, $this->foreignGuard], AlarmNotice::class);

    // Un segundo toque con la alarma abierta no crea otra ni avisa de nuevo.
    ($this->login)($this->rosa)->post('/condominio/alarma', ['type' => 'fire'])->assertRedirect();
    expect(($this->in)(fn () => Alarm::query()->count()))->toBe(1);
    Notification::assertSentToTimes($this->guard, AlarmNotice::class, 1);

    ($this->login)($this->rosa)->get('/condominio/alarma')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/alarm/index')
        ->where('alarms.0.status', 'active')->where('alarms.0.user', null)
        ->where('units', [['value' => (string) $this->a101->id, 'label' => 'A-101']]));
});

it('sale por push con prioridad alta cuando hay FCM', function () {
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function enabled(): bool
        {
            return true;
        }

        public function send(string $token, PushMessage $message): PushResult
        {
            return PushResult::Sent;
        }
    });

    $notice = new AlarmNotice('Torres del Sol', 'Alarma: Incendio', ['A-101 · Rosa Vecina'], 'https://x', 'app://guard/alarms/1', 'alarm-1');

    expect($notice->via($this->guard))->toBe(['mail', PushChannel::class])
        ->and($notice->toPush($this->guard)->toArray())->toMatchArray(['title' => 'Torres del Sol: Alarma: Incendio', 'urgent' => true, 'collapse_key' => 'alarm-1']);
});

it('pide la vivienda a quien tiene varias y no acepta una ajena', function () {
    $lucia = ($this->resident)([$this->a101, $this->a102], 'Lucía Doble');
    $other = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-1']), $this->b);

    ($this->login)($lucia)->post('/condominio/alarma', ['type' => 'medical'])->assertSessionHasErrors('unit_id');
    ($this->login)($this->rosa)->post('/condominio/alarma', ['type' => 'medical', 'unit_id' => $this->a102->id])->assertSessionHasErrors('unit_id');
    ($this->login)($this->rosa)->post('/condominio/alarma', ['type' => 'medical', 'unit_id' => $other->id])->assertSessionHasErrors('unit_id');
    ($this->login)($this->rosa)->post('/condominio/alarma', ['type' => 'flood'])->assertSessionHasErrors('type');
    expect(($this->in)(fn () => Alarm::query()->count()))->toBe(0);
    Notification::assertNothingSent();

    ($this->login)($lucia)->post('/condominio/alarma', ['type' => 'medical', 'unit_id' => $this->a102->id])->assertSessionHasNoErrors();
    expect(($this->alarm)()->unit_id)->toBe($this->a102->id);
});

it('portería la toma y la cierra, y quien la activó se entera de cada paso', function () {
    ($this->login)($this->rosa)->post('/condominio/alarma', ['type' => 'medical']);
    $alarm = ($this->alarm)();

    // El directorio mira, pero no la toma ni ve el aviso en pantalla.
    ($this->login)($this->board)->get('/condominio/porteria/alarmas')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('open.0.user', 'Rosa Vecina')->where('can.respond', false));
    ($this->login)($this->board)->post("/condominio/porteria/alarmas/{$alarm->id}/tomar")->assertForbidden();
    ($this->login)($this->board)->getJson('/condominio/porteria/alarmas/abiertas')->assertForbidden();
    ($this->login)($this->rosa)->get('/condominio/porteria/alarmas')->assertForbidden();

    ($this->login)($this->guard)->getJson('/condominio/porteria/alarmas/abiertas')->assertOk()
        ->assertJson(['count' => 1, 'active' => 1, 'latest' => ['unit' => 'A-101', 'type_label' => 'Emergencia médica']]);

    ($this->login)($this->guard)->post("/condominio/porteria/alarmas/{$alarm->id}/tomar")->assertRedirect();
    // Si después la quiere tomar otro, figura el primero.
    ($this->login)($this->admin)->post("/condominio/porteria/alarmas/{$alarm->id}/tomar")->assertRedirect();
    expect($alarm->refresh())->toMatchArray(['attended_by' => $this->guard->id])->and($alarm->status->value)->toBe('attended');
    Notification::assertSentToTimes($this->rosa, AlarmNotice::class, 1);
    Notification::assertSentTo($this->rosa, AlarmNotice::class, fn (AlarmNotice $notice) => $notice->title === 'Vieron tu alarma'
        && $notice->lines === [$this->guard->name.' la tomó a las 22:40.']);

    ($this->login)($this->guard)->getJson('/condominio/porteria/alarmas/abiertas')->assertJson(['count' => 1, 'active' => 0]);

    ($this->login)($this->guard)->post("/condominio/porteria/alarmas/{$alarm->id}/cerrar", ['resolution' => ''])->assertSessionHasErrors('resolution');
    ($this->login)($this->guard)->post("/condominio/porteria/alarmas/{$alarm->id}/cerrar", ['resolution' => 'Llegó la ambulancia.'])->assertSessionHasNoErrors();
    expect($alarm->refresh()->status->value)->toBe('closed');
    Notification::assertSentTo($this->rosa, AlarmNotice::class, fn (AlarmNotice $notice) => $notice->title === 'Se cerró tu alarma'
        && in_array('Llegó la ambulancia.', $notice->lines, true));

    ($this->login)($this->admin)->post("/condominio/porteria/alarmas/{$alarm->id}/cerrar", ['resolution' => 'Otra vez'])->assertSessionHasErrors('resolution');
    ($this->login)($this->guard)->getJson('/condominio/porteria/alarmas/abiertas')->assertJson(['count' => 0, 'latest' => null]);

    // Cerrada, se puede activar otra.
    ($this->login)($this->rosa)->post('/condominio/alarma', ['type' => 'other']);
    expect(($this->in)(fn () => Alarm::query()->count()))->toBe(2);
});

it('quien la activó avisa que fue sin querer; nadie más puede', function () {
    ($this->login)($this->rosa)->post('/condominio/alarma', ['type' => 'fire']);
    $alarm = ($this->alarm)();
    $neighbor = ($this->resident)([$this->a102], 'Otro Vecino');

    ($this->login)($neighbor)->post("/condominio/alarma/{$alarm->id}/cancelar")->assertForbidden();
    ($this->login)($this->rosa)->post("/condominio/alarma/{$alarm->id}/cancelar")->assertRedirect('/condominio/alarma');

    expect($alarm->refresh()->status->value)->toBe('cancelled');
    Notification::assertSentTo($this->guard, AlarmNotice::class, fn (AlarmNotice $notice) => $notice->title === 'Alarma cancelada'
        && $notice->lines === ['A-101: quien la activó avisó que fue sin querer.']);

    ($this->login)($this->rosa)->post("/condominio/alarma/{$alarm->id}/cancelar")->assertSessionHasErrors('alarm');
});

it('la app la activa una sola vez por envío y portería la atiende por la API', function () {
    $uuid = (string) Str::uuid();

    ($this->api)($this->rosa, 'POST', 'alarms', ['type' => 'security', 'client_uuid' => $uuid])->assertCreated()
        ->assertJson(['data' => ['type' => 'security', 'status' => 'active', 'unit' => 'A-101', 'user' => null]]);
    ($this->api)($this->rosa, 'POST', 'alarms', ['type' => 'security', 'client_uuid' => $uuid])->assertOk();
    $alarm = ($this->alarm)();
    expect(($this->in)(fn () => Alarm::query()->count()))->toBe(1);

    ($this->api)($this->guard, 'GET', 'guard/alarms')->assertOk()->assertJsonPath('data.0.user', 'Rosa Vecina');
    ($this->api)($this->rosa, 'GET', 'guard/alarms')->assertForbidden();
    ($this->api)($this->guard, 'POST', 'alarms', ['type' => 'security'])->assertForbidden();
    ($this->api)($this->guard, 'POST', "guard/alarms/{$alarm->id}/attend")->assertOk()->assertJsonPath('data.status', 'attended');
    ($this->api)($this->rosa, 'GET', 'alarms')->assertOk()->assertJsonPath('data.0.attendant', $this->guard->name);
    ($this->api)($this->guard, 'POST', "guard/alarms/{$alarm->id}/close", ['resolution' => 'Era un gato.'])->assertOk()->assertJsonPath('data.status', 'closed');
    ($this->api)($this->rosa, 'POST', "alarms/{$alarm->id}/cancel")->assertUnprocessable();

    // Otro condominio no la ve.
    ($this->api)($this->foreignGuard, 'POST', "guard/alarms/{$alarm->id}/attend")->assertForbidden();
});
