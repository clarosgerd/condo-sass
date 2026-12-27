<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Actions\PurgeVisitPhotos;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AccessSettings;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitPhoto;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * FV1 (ACC-16): fotos opcionales de una visita (visitante, documento o placa), hasta dos, que se
 * borran solas al pasar el plazo del condominio. Las ven portería y la administración.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-27 17:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    app(EnsureDefaultAccessPoint::class)->handle($this->a->id);
    app(EnsureDefaultAccessPoint::class)->handle($this->b->id);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => $this->tenant->run(($condominium ?? $this->a)->id, $callback);

    $this->member = function (CondominiumRole $role): User {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->login = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    $this->api = function (User $user, string $method, string $uri, array $body = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($user->createToken('Teléfono')->plainTextToken)
            ->json($method, '/api/v1/'.$uri, $body, ['X-Condominium-Id' => (string) $this->a->id]);
    };
    $this->visit = fn (?Condominium $condominium = null, ?string $exited = null) => ($this->in)(fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'document' => '5123456', 'name' => 'Pedro Visita',
        'entered_at' => $exited === null ? now()->subHour() : CarbonImmutable::parse($exited, 'America/La_Paz')->subHour()->utc(),
        'exited_at' => $exited === null ? null : CarbonImmutable::parse($exited, 'America/La_Paz')->utc(),
        'access_point_id' => AccessPoint::query()->sole()->id,
    ]), $condominium);
    $this->photoUrl = fn (Visit $visit) => "/condominio/porteria/visitas/{$visit->id}/fotos";

    $this->admin = ($this->member)(CondominiumRole::Admin);
    $this->guard = ($this->member)(CondominiumRole::Guard);
    $this->board = ($this->member)(CondominiumRole::Board);
});

it('portería saca hasta dos fotos de una visita y las ve en su pantalla', function () {
    $visit = ($this->visit)();

    ($this->login)($this->guard)->post(($this->photoUrl)($visit), ['kind' => 'person', 'photo' => UploadedFile::fake()->image('cara.jpg')])
        ->assertSessionHasNoErrors()->assertRedirect();
    ($this->login)($this->guard)->post(($this->photoUrl)($visit), ['kind' => 'plate', 'photo' => UploadedFile::fake()->image('placa.png')])
        ->assertSessionHasNoErrors();
    ($this->login)($this->guard)->post(($this->photoUrl)($visit), ['kind' => 'document', 'photo' => UploadedFile::fake()->image('ci.jpg')])
        ->assertSessionHasErrors('photo');

    $photos = ($this->in)(fn () => VisitPhoto::query()->orderBy('id')->get());
    expect($photos)->toHaveCount(2)
        ->and($photos->pluck('kind')->map->value->all())->toBe(['person', 'plate'])
        ->and($photos[0]->taken_by)->toBe($this->guard->id)
        ->and($photos[0]->path)->toStartWith("condominiums/{$this->a->id}/visits/");
    Storage::disk('local')->assertExists($photos->pluck('path')->all());

    ($this->login)($this->guard)->get('/condominio/porteria')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('photo_kinds', 3)
            ->has('inside.0.photos', 2)
            ->where('inside.0.photos.0.kind_label', 'Visitante'));

    ($this->login)($this->guard)->get("/condominio/porteria/visitas/{$visit->id}/fotos/{$photos[0]->id}")->assertOk();
});

it('valida la foto y su tipo', function () {
    $visit = ($this->visit)();

    ($this->login)($this->guard)->post(($this->photoUrl)($visit), ['kind' => 'person', 'photo' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('photo');
    ($this->login)($this->guard)->post(($this->photoUrl)($visit), ['kind' => 'cara', 'photo' => UploadedFile::fake()->image('cara.jpg')])
        ->assertSessionHasErrors('kind');
    ($this->login)($this->guard)->post(($this->photoUrl)($visit), ['kind' => 'person'])
        ->assertSessionHasErrors('photo');

    expect(($this->in)(fn () => VisitPhoto::query()->count()))->toBe(0);
});

it('la administración ve y borra las fotos en la bitácora; el directorio no las ve', function () {
    $visit = ($this->visit)(exited: '2026-12-20 10:00');
    ($this->login)($this->admin)->post(($this->photoUrl)($visit), ['kind' => 'document', 'photo' => UploadedFile::fake()->image('ci.jpg')])
        ->assertSessionHasNoErrors();
    $photo = ($this->in)(fn () => VisitPhoto::query()->sole());

    ($this->login)($this->admin)->get('/condominio/porteria/bitacora?from=2026-12-20&to=2026-12-27')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('visits.data.0.photos', 1)
            ->where('photo_settings', ['days' => 30, 'max_days' => 365, 'can_update' => true]));
    ($this->login)($this->board)->get('/condominio/porteria/bitacora?from=2026-12-20&to=2026-12-27')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('visits.data.0.photos', null)
            ->where('photo_settings.can_update', false));
    ($this->login)($this->board)->get("/condominio/porteria/visitas/{$visit->id}/fotos/{$photo->id}")->assertForbidden();

    // Portería ya no la tiene en su pantalla (salió otro día): no la ve ni le saca fotos.
    ($this->login)($this->guard)->get("/condominio/porteria/visitas/{$visit->id}/fotos/{$photo->id}")->assertForbidden();
    ($this->login)($this->guard)->post(($this->photoUrl)($visit), ['kind' => 'person', 'photo' => UploadedFile::fake()->image('cara.jpg')])->assertForbidden();

    ($this->login)($this->admin)->delete("/condominio/porteria/visitas/{$visit->id}/fotos/{$photo->id}")->assertRedirect();
    expect(($this->in)(fn () => VisitPhoto::query()->count()))->toBe(0);
    Storage::disk('local')->assertMissing($photo->path);
});

it('no se mezclan las fotos de otro condominio', function () {
    $mine = ($this->visit)();
    $other = ($this->visit)($this->b);
    $foreign = ($this->in)(fn () => VisitPhoto::query()->create(['visit_id' => $other->id, 'kind' => 'person', 'path' => 'x.jpg']), $this->b);

    ($this->login)($this->admin)->post(($this->photoUrl)($other), ['kind' => 'person', 'photo' => UploadedFile::fake()->image('cara.jpg')])->assertNotFound();
    ($this->login)($this->admin)->get("/condominio/porteria/visitas/{$mine->id}/fotos/{$foreign->id}")->assertNotFound();
});

it('se borran solas al pasar el plazo, que la administración cambia', function () {
    $visit = ($this->visit)();
    ($this->login)($this->guard)->post(($this->photoUrl)($visit), ['kind' => 'person', 'photo' => UploadedFile::fake()->image('vieja.jpg')]);
    $old = ($this->in)(fn () => VisitPhoto::query()->sole());

    $this->travel(10)->days();
    ($this->login)($this->guard)->post(($this->photoUrl)(($this->visit)()), ['kind' => 'person', 'photo' => UploadedFile::fake()->image('nueva.jpg')]);

    // A los 30 días (por defecto) todavía no; con plazo de 7, la vieja se va.
    expect(($this->in)(fn () => app(PurgeVisitPhotos::class)->handle()))->toBe(0);

    ($this->login)($this->admin)->put('/condominio/porteria/ajustes/fotos', ['visit_photo_days' => 7])->assertSessionHasNoErrors();
    ($this->login)($this->admin)->put('/condominio/porteria/ajustes/fotos', ['visit_photo_days' => 0])->assertSessionHasErrors('visit_photo_days');
    ($this->login)($this->guard)->put('/condominio/porteria/ajustes/fotos', ['visit_photo_days' => 60])->assertForbidden();
    expect(($this->in)(fn () => AccessSettings::current()->visit_photo_days))->toBe(7);

    Artisan::call('porteria:borrar-fotos');

    expect(($this->in)(fn () => VisitPhoto::query()->pluck('id')->all()))->not->toContain($old->id)
        ->and(($this->in)(fn () => VisitPhoto::query()->count()))->toBe(1)
        ->and(($this->in)(fn () => Visit::query()->whereKey($visit->id)->exists()))->toBeTrue();
    Storage::disk('local')->assertMissing($old->path);
});

it('la app del guardia sube, lista y borra fotos con URL firmada', function () {
    $visit = ($this->visit)();

    $created = ($this->api)($this->guard, 'POST', "guard/visits/{$visit->id}/photos", ['kind' => 'plate', 'photo' => UploadedFile::fake()->image('placa.jpg')])
        ->assertCreated()
        ->assertJsonPath('data.kind', 'plate')
        ->assertJsonPath('data.kind_label', 'Placa')
        ->json('data');

    ($this->api)($this->guard, 'GET', "guard/visits/{$visit->id}/photos")->assertOk()->assertJsonCount(1, 'data');

    app('auth')->forgetGuards();
    $this->get($created['url'])->assertOk();
    $this->get(Str::before($created['url'], '?'))->assertForbidden();

    ($this->api)($this->board, 'GET', "guard/visits/{$visit->id}/photos")->assertForbidden();
    ($this->api)($this->guard, 'DELETE', "guard/visits/{$visit->id}/photos/{$created['id']}")->assertNoContent();
    expect(($this->in)(fn () => VisitPhoto::query()->count()))->toBe(0);
});
