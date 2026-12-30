<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Notifications\AlarmNotice;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * LF1 (ACC-19): perdidos y encontrados. Publican residentes, portería y la administración; el
 * contacto es por portería, y un menor avisa a todo el condominio.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->member = function (CondominiumRole $role, ?Condominium $condominium = null) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($condominium ?? $this->a, $user, $role);

        return $user;
    };
    $this->resident = function (Unit $unit, string $name, ?Condominium $condominium = null) {
        $user = ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $name, 'email' => Str::slug($name).'@example.test', 'relation' => 'owner', 'is_primary' => true]), $condominium)->user;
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
    [$this->a101, $this->a102] = ($this->in)(fn () => [Unit::factory()->create(['code' => 'A-101']), Unit::factory()->create(['code' => 'A-102'])]);
    $this->rosa = ($this->resident)($this->a101, 'Rosa Vecina');
    $this->juan = ($this->resident)($this->a102, 'Juan Vecino');
    $this->outsider = ($this->resident)(($this->in)(fn () => Unit::factory()->create(['code' => 'Z-1']), $this->b), 'Ajeno', $this->b);
    $this->board_of = function (User $user): array {
        $posts = [];
        ($this->login)($user)->get('/condominio/perdidos-y-encontrados')->assertOk()
            ->assertInertia(function (Assert $page) use (&$posts) {
                $posts = $page->toArray()['props']['posts'];
            });

        return $posts;
    };
    $this->pet = ['kind' => 'lost', 'subject' => 'pet', 'title' => 'Perro salchicha marrón', 'description' => 'Collar rojo', 'place' => 'Jardín del bloque B'];
    $this->post = fn () => ($this->in)(fn () => LostFoundPost::query()->latest('id')->firstOrFail());
});

it('publica con foto; los vecinos no ven quién fue, portería sí', function () {
    ($this->login)($this->rosa)->post('/condominio/perdidos-y-encontrados', [...$this->pet, 'show_unit' => true, 'photo' => UploadedFile::fake()->image('perro.jpg')])
        ->assertRedirect('/condominio/perdidos-y-encontrados');

    $post = ($this->post)();
    Storage::disk('local')->assertExists((string) $post->photo_path);
    expect($post->unit_id)->toBe($this->a101->id);
    Notification::assertNothingSent();

    [$seen] = ($this->board_of)($this->juan);
    expect($seen)->toMatchArray(['title' => 'Perro salchicha marrón', 'unit' => 'A-101', 'user' => null, 'mine' => false, 'can' => ['resolve' => false, 'remove' => false]]);
    expect(($this->board_of)($this->rosa)[0])->toMatchArray(['mine' => true, 'user' => null, 'can' => ['resolve' => true, 'remove' => true]])
        ->and(($this->board_of)($this->guard)[0])->toMatchArray(['user' => 'Rosa Vecina', 'can' => ['resolve' => true, 'remove' => true]]);

    ($this->login)($this->juan)->get($seen['photo_url'])->assertOk();
    ($this->login)($this->board)->get('/condominio/perdidos-y-encontrados')->assertForbidden();

    // Sin «mostrar mi vivienda», no se guarda.
    ($this->login)($this->juan)->post('/condominio/perdidos-y-encontrados', ['kind' => 'found', 'subject' => 'object', 'title' => 'Llaves con llavero azul', 'show_unit' => false]);
    expect(($this->post)()->unit_id)->toBeNull()->and(($this->board_of)($this->rosa)[0]['unit'])->toBeNull();
});

it('un menor le avisa a todo el condominio, sin decir quién publicó', function () {
    ($this->login)($this->guard)->post('/condominio/perdidos-y-encontrados', ['kind' => 'found', 'subject' => 'child', 'title' => 'Nene de unos 5 años, remera verde', 'place' => 'Portería principal'])
        ->assertRedirect();

    Notification::assertSentTo([$this->rosa, $this->juan, $this->admin], AlarmNotice::class, fn (AlarmNotice $notice, array $channels, User $user) => $notice->title === 'Se encontró un menor'
        && $notice->lines === ['Nene de unos 5 años, remera verde', 'Dónde: Portería principal', 'Si sabés algo, avisá en portería.']
        && $notice->toPush($user)->urgent && $channels === ['mail']);
    Notification::assertNotSentTo([$this->guard, $this->board, $this->outsider], AlarmNotice::class);
});

it('la vivienda tiene que ser propia, y sin vivienda no se puede mostrar', function () {
    ($this->login)($this->rosa)->post('/condominio/perdidos-y-encontrados', [...$this->pet, 'show_unit' => true, 'unit_id' => $this->a102->id])->assertSessionHasErrors('unit_id');
    ($this->login)($this->guard)->post('/condominio/perdidos-y-encontrados', [...$this->pet, 'show_unit' => true])->assertSessionHasErrors('unit_id');
    ($this->login)($this->rosa)->post('/condominio/perdidos-y-encontrados', [...$this->pet, 'photo' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
    ($this->login)($this->rosa)->post('/condominio/perdidos-y-encontrados', [...$this->pet, 'subject' => 'car'])->assertSessionHasErrors('subject');

    expect(($this->in)(fn () => LostFoundPost::query()->count()))->toBe(0);
});

it('quien publicó o portería lo resuelven o lo sacan; lo resuelto se va a los 7 días', function () {
    ($this->login)($this->rosa)->post('/condominio/perdidos-y-encontrados', [...$this->pet, 'photo' => UploadedFile::fake()->image('perro.jpg')]);
    $post = ($this->post)();

    ($this->login)($this->juan)->post("/condominio/perdidos-y-encontrados/{$post->id}/resolver")->assertForbidden();
    ($this->login)($this->juan)->delete("/condominio/perdidos-y-encontrados/{$post->id}")->assertForbidden();
    ($this->login)($this->rosa)->post("/condominio/perdidos-y-encontrados/{$post->id}/resolver", ['resolution' => 'Apareció en el bloque C'])->assertRedirect();

    expect(($this->board_of)($this->juan)[0])->toMatchArray(['status' => 'resolved', 'resolution' => 'Apareció en el bloque C'])
        ->and(($this->board_of)($this->juan)[0]['can']['resolve'])->toBeFalse();
    ($this->login)($this->rosa)->post("/condominio/perdidos-y-encontrados/{$post->id}/resolver")->assertForbidden();

    $this->travel(8)->days();
    expect(($this->board_of)($this->juan))->toBe([]);
    $this->travel(-8)->days();

    // Portería saca cualquiera: deja de verse y la foto se borra.
    $path = (string) $post->refresh()->photo_path;
    ($this->login)($this->guard)->delete("/condominio/perdidos-y-encontrados/{$post->id}")->assertRedirect();
    Storage::disk('local')->assertMissing($path);
    expect(($this->board_of)($this->rosa))->toBe([]);
    ($this->login)($this->rosa)->get("/condominio/perdidos-y-encontrados/{$post->id}/foto")->assertForbidden();
});

it('la app publica, ve el tablón con la foto firmada y portería lo resuelve', function () {
    ($this->api)($this->rosa, 'POST', 'lost-found', [...$this->pet, 'photo' => UploadedFile::fake()->image('perro.jpg')])->assertCreated()
        ->assertJsonPath('data.mine', true)->assertJsonPath('data.user', null);
    $post = ($this->post)();

    $url = ($this->api)($this->juan, 'GET', 'lost-found?kind=lost')->assertOk()
        ->assertJsonPath('data.0.title', 'Perro salchicha marrón')->json('data.0.photo_url');
    ($this->api)($this->juan, 'GET', 'lost-found?kind=found')->assertOk()->assertJsonCount(0, 'data');
    app('auth')->forgetGuards();
    $this->get($url)->assertOk();

    ($this->api)($this->juan, 'POST', "lost-found/{$post->id}/resolve")->assertForbidden();
    ($this->api)($this->guard, 'POST', "lost-found/{$post->id}/resolve", ['resolution' => 'Lo retiró la dueña'])->assertOk()
        ->assertJsonPath('data.status', 'resolved')->assertJsonPath('data.user', 'Rosa Vecina');
    ($this->api)($this->rosa, 'DELETE', "lost-found/{$post->id}")->assertNoContent();
    ($this->api)($this->board, 'GET', 'lost-found')->assertForbidden();
});
