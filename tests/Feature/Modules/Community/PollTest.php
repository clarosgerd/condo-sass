<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Community\Actions\ProcessPolls;
use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Models\PollBallot;
use App\Modules\Community\Models\PollVote;
use App\Modules\Community\Notifications\PollNotice;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * VT1 (COM-03): votaciones. La administración y el directorio las arman y las abren; votan los
 * propietarios (una vez por vivienda, o por alícuota) o, en una encuesta, cada residente. El voto es
 * secreto y el resultado se ve al cerrar.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'America/La_Paz')->utc());
    $this->a = Condominium::factory()->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->a->id, $callback);
    $this->member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->resident = function (Unit $unit, string $name, string $relation = 'owner') {
        $user = ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $name, 'email' => Str::slug($name).'@example.test', 'relation' => $relation, 'is_primary' => $relation === 'owner']))->user;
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
    $this->board = ($this->member)(CondominiumRole::Board);
    $this->guard = ($this->member)(CondominiumRole::Guard);
    [$this->a101, $this->a102, $this->a103] = ($this->in)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '0.50000']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '0.30000']),
        Unit::factory()->create(['code' => 'A-103', 'aliquot' => '0.20000']),
    ]);
    $this->rosa = ($this->resident)($this->a101, 'Rosa Vecina');
    $this->juan = ($this->resident)($this->a102, 'Juan Vecino');
    $this->ana = ($this->resident)($this->a103, 'Ana Vecina');
    $this->leo = ($this->resident)($this->a101, 'Leo Inquilino', 'tenant');
    $this->draft = function (User $by, string $mode = 'units', ?int $quorum = null): Poll {
        ($this->login)($by)->post('/condominio/votaciones', [
            'title' => '¿Pintamos la fachada?',
            'description' => 'Presupuesto de Bs 42.000.',
            'mode' => $mode,
            'quorum_percent' => $quorum,
            'closes_at' => '2026-12-30T20:00',
            'options' => ['Sí', 'No', ' '],
        ])->assertRedirect()->assertSessionHasNoErrors();

        return ($this->in)(fn () => Poll::query()->latest('id')->firstOrFail());
    };
    $this->opened = function (string $mode = 'units', ?int $quorum = null): Poll {
        $poll = ($this->draft)($this->admin, $mode, $quorum);
        ($this->login)($this->admin)->post("/condominio/votaciones/{$poll->id}/abrir")->assertRedirect()->assertSessionHasNoErrors();

        return ($this->in)(fn () => $poll->fresh(['options']));
    };
    $this->option = fn (Poll $poll, string $label): int => $poll->options->firstWhere('label', $label)->id;
    $this->vote = fn (User $user, Poll $poll, string $label, ?Unit $unit = null) => ($this->login)($user)
        ->post("/condominio/votaciones/{$poll->id}/votar", ['option_id' => ($this->option)($poll, $label), 'unit_id' => $unit?->id]);
    $this->detail = function (User $user, Poll $poll): array {
        $props = [];
        ($this->login)($user)->get("/condominio/votaciones/{$poll->id}")->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $props = $page->toArray()['props']['poll'];
            });

        return $props;
    };
});

it('el directorio la arma; al abrirla avisa a los propietarios, que votan una vez por vivienda', function () {
    $poll = ($this->draft)($this->board);
    expect($poll->status)->toBe(PollStatus::Draft)
        ->and($poll->closes_at->toIso8601String())->toBe('2026-12-31T00:00:00+00:00')
        ->and(($this->in)(fn () => $poll->options()->pluck('label')->all()))->toBe(['Sí', 'No']);

    ($this->login)($this->rosa)->get("/condominio/votaciones/{$poll->id}")->assertForbidden();

    ($this->login)($this->board)->post("/condominio/votaciones/{$poll->id}/abrir")->assertRedirect()->assertSessionHasNoErrors();
    $poll = ($this->in)(fn () => $poll->fresh(['options']));
    expect($poll->status)->toBe(PollStatus::Open)->and($poll->eligible_count)->toBe(3);

    Notification::assertSentTo([$this->rosa, $this->juan, $this->ana], PollNotice::class);
    Notification::assertNotSentTo([$this->leo, $this->admin], PollNotice::class);

    $mine = ($this->detail)($this->rosa, $poll);
    expect($mine['mine']['units'])->toBe([['id' => $this->a101->id, 'code' => 'A-101', 'voted' => false]])
        ->and($mine['pending'])->toBeTrue()
        ->and($mine['results'])->toBeNull()
        ->and($mine['turnout'])->toBeNull();

    ($this->vote)($this->rosa, $poll, 'Sí')->assertRedirect()->assertSessionHasNoErrors();
    ($this->vote)($this->rosa, $poll, 'No')->assertSessionHasErrors(['option_id' => 'Esa vivienda ya votó.']);
    ($this->vote)($this->leo, $poll, 'No')->assertSessionHasErrors(['unit_id' => 'En esta votación votan los propietarios.']);

    expect(($this->detail)($this->rosa, $poll)['mine']['units'][0]['voted'])->toBeTrue()
        ->and(($this->in)(fn () => PollVote::query()->count()))->toBe(1);

    // La administración ve quién votó, no qué.
    $turnout = ($this->detail)($this->admin, $poll)['turnout'];
    expect($turnout['cast'])->toBe(1)
        ->and($turnout['list'])->toBe([['label' => 'A-101', 'voted' => true], ['label' => 'A-102', 'voted' => false], ['label' => 'A-103', 'voted' => false]]);
});

it('no se puede editar abierta, ni abrir sin cierre o con el cierre muy cerca', function () {
    $poll = ($this->draft)($this->admin);
    ($this->login)($this->admin)->put("/condominio/votaciones/{$poll->id}", ['title' => 'Otra', 'mode' => 'units', 'closes_at' => '2026-12-26T10:30', 'options' => ['Sí', 'No']])->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post("/condominio/votaciones/{$poll->id}/abrir")->assertSessionHasErrors(['poll' => 'Poné el cierre al menos una hora después de ahora.']);

    ($this->login)($this->admin)->put("/condominio/votaciones/{$poll->id}", ['title' => 'Otra', 'mode' => 'units', 'closes_at' => '2026-12-28T10:00', 'options' => ['Sí', 'sí']])->assertSessionHasErrors(['options' => 'Hay opciones repetidas.']);
    ($this->login)($this->admin)->put("/condominio/votaciones/{$poll->id}", ['title' => 'Otra', 'mode' => 'units', 'closes_at' => '2026-12-28T10:00', 'options' => ['Sí', 'No']])->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post("/condominio/votaciones/{$poll->id}/abrir")->assertSessionHasNoErrors();

    ($this->login)($this->admin)->put("/condominio/votaciones/{$poll->id}", ['title' => 'Cambiada', 'mode' => 'units', 'closes_at' => '2026-12-28T10:00', 'options' => ['Sí', 'No']])->assertForbidden();
    ($this->login)($this->admin)->get("/condominio/votaciones/{$poll->id}/editar")->assertForbidden();
});

it('el voto es secreto: la boleta dice quién votó y el voto qué, sin nada que los una', function () {
    expect(Schema::getColumnListing('poll_votes'))->toEqualCanonicalizing(['id', 'condominium_id', 'poll_id', 'poll_option_id', 'weight']);

    $poll = ($this->opened)();
    ($this->vote)($this->rosa, $poll, 'Sí');
    ($this->vote)($this->juan, $poll, 'No');

    ($this->in)(function () use ($poll) {
        expect(PollBallot::query()->where('poll_id', $poll->id)->pluck('unit_id')->sort()->values()->all())->toBe([$this->a101->id, $this->a102->id])
            ->and(PollVote::query()->where('poll_id', $poll->id)->count())->toBe(2);
    });
});

it('por alícuota cada vivienda pesa lo suyo; al cerrar se publica el resultado con el quórum', function () {
    $poll = ($this->opened)('aliquot', 60);
    ($this->vote)($this->rosa, $poll, 'Sí');
    ($this->vote)($this->ana, $poll, 'No');

    expect(($this->detail)($this->juan, $poll)['results'])->toBeNull();

    ($this->login)($this->rosa)->post("/condominio/votaciones/{$poll->id}/cerrar")->assertForbidden();
    ($this->login)($this->admin)->post("/condominio/votaciones/{$poll->id}/cerrar")->assertRedirect();

    $results = ($this->detail)($this->juan, $poll)['results'];
    expect($results['options'][0])->toMatchArray(['label' => 'Sí', 'votes' => 1, 'weight' => 0.5])
        ->and($results['options'][0]['percent'])->toEqual(71.43)
        ->and($results['options'][1])->toMatchArray(['label' => 'No', 'votes' => 1, 'weight' => 0.2])
        ->and($results['cast_count'])->toBe(2)
        ->and($results['participation'])->toEqual(70)
        ->and($results['quorum_reached'])->toBeTrue();

    ($this->vote)($this->juan, $poll, 'No')->assertForbidden();
});

it('sin quórum, el resultado lo dice', function () {
    $poll = ($this->opened)('units', 50);
    ($this->vote)($this->rosa, $poll, 'Sí');
    ($this->login)($this->admin)->post("/condominio/votaciones/{$poll->id}/cerrar");

    $results = ($this->detail)($this->rosa, $poll)['results'];
    expect($results['participation'])->toEqual(33.33)->and($results['quorum_reached'])->toBeFalse();
});

it('en una encuesta vota cada residente, también el inquilino', function () {
    $poll = ($this->opened)('people');
    expect($poll->eligible_count)->toBe(4);
    Notification::assertSentTo([$this->rosa, $this->leo], PollNotice::class);

    ($this->vote)($this->leo, $poll, 'Sí')->assertSessionHasNoErrors();
    ($this->vote)($this->rosa, $poll, 'No')->assertSessionHasNoErrors();
    ($this->vote)($this->leo, $poll, 'No')->assertSessionHasErrors(['option_id' => 'Ya votaste.']);

    expect(($this->detail)($this->leo, $poll)['mine']['person'])->toBe(['eligible' => true, 'voted' => true]);
});

it('portería no la ve; los residentes no ven los borradores ni las canceladas', function () {
    $draft = ($this->draft)($this->admin);
    $open = ($this->opened)();

    ($this->login)($this->guard)->get('/condominio/votaciones')->assertForbidden();
    ($this->login)($this->guard)->post('/condominio/votaciones', [])->assertForbidden();
    ($this->login)($this->rosa)->post('/condominio/votaciones', [])->assertForbidden();

    ($this->login)($this->rosa)->get('/condominio/votaciones')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('polls', 1)->where('polls.0.id', $open->id)->where('polls.0.pending', true));
    ($this->login)($this->admin)->get('/condominio/votaciones')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('polls', 2)->where('polls.0.id', $open->id)->where('polls.1.id', $draft->id));

    ($this->login)($this->admin)->post("/condominio/votaciones/{$open->id}/cancelar")->assertRedirect();
    ($this->login)($this->rosa)->get("/condominio/votaciones/{$open->id}")->assertForbidden();
    ($this->vote)($this->rosa, ($this->in)(fn () => $open->fresh(['options'])), 'Sí')->assertForbidden();
});

it('se cierra sola al vencer y recuerda la víspera solo a los que faltan, en horario', function () {
    $poll = ($this->opened)();
    ($this->vote)($this->rosa, $poll, 'Sí');
    Notification::fake();

    // 29/12 a las 22:00: falta menos de un día, pero es de noche.
    $this->travelTo(CarbonImmutable::parse('2026-12-29 22:00', 'America/La_Paz')->utc());
    ($this->in)(fn () => app(ProcessPolls::class)->handle());
    Notification::assertNothingSent();

    $this->travelTo(CarbonImmutable::parse('2026-12-30 08:30', 'America/La_Paz')->utc());
    $this->artisan('votaciones:procesar')->assertSuccessful();
    Notification::assertSentTo([$this->juan, $this->ana], PollNotice::class, fn (PollNotice $notice) => $notice->reminder);
    Notification::assertNotSentTo($this->rosa, PollNotice::class);

    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00', 'America/La_Paz')->utc());
    $this->artisan('votaciones:procesar')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(CarbonImmutable::parse('2026-12-30 20:05', 'America/La_Paz')->utc());
    $this->artisan('votaciones:procesar')->assertSuccessful();
    $poll = ($this->in)(fn () => $poll->fresh());
    expect($poll->status)->toBe(PollStatus::Closed)->and($poll->results['cast_count'])->toBe(1);
});

it('por API: lista, detalle y voto', function () {
    $poll = ($this->opened)();

    ($this->api)($this->juan, 'GET', 'polls')->assertOk()->assertJsonPath('data.0.id', $poll->id)->assertJsonPath('data.0.pending', true);
    ($this->api)($this->juan, 'GET', "polls/{$poll->id}")->assertOk()->assertJsonPath('data.mine.units.0.code', 'A-102');
    ($this->api)($this->juan, 'POST', "polls/{$poll->id}/vote", ['option_id' => ($this->option)($poll, 'No')])->assertCreated();
    ($this->api)($this->juan, 'POST', "polls/{$poll->id}/vote", ['option_id' => ($this->option)($poll, 'Sí')])
        ->assertUnprocessable()->assertJsonPath('error.fields.option_id.0', 'Esa vivienda ya votó.');
    ($this->api)($this->leo, 'POST', "polls/{$poll->id}/vote", ['option_id' => ($this->option)($poll, 'Sí')])
        ->assertUnprocessable()->assertJsonPath('error.fields.unit_id.0', 'En esta votación votan los propietarios.');
});
