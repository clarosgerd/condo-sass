<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Audit\Activity;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RS1 (RES-01, RES-06): áreas comunes con foto y reglas.
 */

beforeEach(function () {
    Storage::fake('local');
    [$this->a, $this->b] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    };
    $this->valid = fn (array $overrides = []) => [
        'name' => 'Salón de eventos', 'description' => 'Para 40 personas.', 'is_active' => '1',
        'requires_approval' => '1', 'days' => [5, 6, 7], 'all_day' => '0', 'opens_at' => '10:00',
        'closes_at' => '23:00', 'min_minutes' => '120', 'max_minutes' => '480', 'min_notice_hours' => '48',
        'max_advance_days' => '90', 'monthly_limit' => '2', ...$overrides,
    ];
});

it('crea un área con foto y reglas, y la muestra con su horario', function () {
    ($this->as)(CondominiumRole::Admin)
        ->post(route('condominium.reservations.amenities.store'), ($this->valid)([
            'name' => '  Salón   de eventos ', 'days' => ['7', '5', '6', '6'],
            'photo' => UploadedFile::fake()->image('salon.jpg', 800, 450),
        ]))
        ->assertRedirect(route('condominium.reservations.amenities.index'))
        ->assertSessionHasNoErrors();

    $amenity = ($this->in)(fn () => Amenity::query()->sole());
    expect($amenity->name)->toBe('Salón de eventos')
        ->and($amenity->days)->toBe([5, 6, 7])
        ->and($amenity->opensAt())->toBe('10:00')
        ->and($amenity->monthly_limit)->toBe(2)
        ->and($amenity->photo_path)->toStartWith("condominiums/{$this->a->id}/amenities/");
    Storage::disk('local')->assertExists((string) $amenity->photo_path);

    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.amenities.index'))
        ->assertInertia(fn (Assert $page) => $page->component('condominium/reservations/amenities')
            ->where('amenities.0.schedule', 'Vie, Sáb, Dom · 10:00 a 23:00')
            ->where('can.manage', true));

    // La auditoría registra el alta, sin la ruta de la foto.
    $activity = ($this->in)(fn () => Activity::query()->where('subject_type', $amenity->getMorphClass())->sole());
    expect(json_encode($activity->properties))->not->toContain('amenities/');
});

it('valida las reglas que dependen entre sí', function () {
    ($this->in)(fn () => Amenity::query()->create([...($this->valid)(), 'days' => [1], 'monthly_limit' => null]));

    ($this->as)(CondominiumRole::Admin)
        ->post(route('condominium.reservations.amenities.store'), ($this->valid)([
            'name' => 'salón DE eventos', 'days' => [], 'opens_at' => '22:00', 'closes_at' => '08:00',
            'min_minutes' => '300', 'max_minutes' => '120',
            'photo' => UploadedFile::fake()->create('salon.pdf', 10, 'application/pdf'),
        ]))
        ->assertSessionHasErrors([
            'name' => 'Ya hay otra área con ese nombre.',
            'days' => 'Elegí al menos un día.',
            'closes_at' => 'El horario tiene que terminar después de empezar, el mismo día.',
            'max_minutes' => 'La duración máxima no puede ser menor que la mínima.',
            'photo' => 'La foto tiene que ser una imagen JPG, PNG o WebP.',
        ]);

    // Todo el día no pide horario; la base también rechaza un horario a medias.
    ($this->as)(CondominiumRole::Admin)
        ->post(route('condominium.reservations.amenities.store'), ($this->valid)(['name' => 'Piscina', 'all_day' => '1', 'opens_at' => '', 'closes_at' => '', 'monthly_limit' => '']))
        ->assertSessionHasNoErrors();
    $pool = ($this->in)(fn () => Amenity::query()->where('name', 'Piscina')->sole());
    expect($pool->opens_at)->toBeNull()->and($pool->monthly_limit)->toBeNull()->and($pool->scheduleLabel())->toBe('Vie, Sáb, Dom · todo el día');

    expect(fn () => ($this->in)(fn () => Amenity::query()->create([...($this->valid)(), 'name' => 'Cancha', 'closes_at' => null])))
        ->toThrow(QueryException::class);
});

it('reemplaza y quita la foto, y borra el archivo anterior', function () {
    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.amenities.store'), ($this->valid)(['photo' => UploadedFile::fake()->image('a.png')]));
    $amenity = ($this->in)(fn () => Amenity::query()->sole());
    $first = (string) $amenity->photo_path;

    ($this->as)(CondominiumRole::Admin)
        ->post(route('condominium.reservations.amenities.update', $amenity), ($this->valid)(['name' => 'Salón principal', 'photo' => UploadedFile::fake()->image('b.webp')]))
        ->assertSessionHasNoErrors();
    $second = (string) ($this->in)(fn () => $amenity->fresh())?->photo_path;
    expect($second)->not->toBe($first);
    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists($second);

    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.amenities.photo', $amenity))->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    ($this->as)(CondominiumRole::Admin)
        ->post(route('condominium.reservations.amenities.update', $amenity), ($this->valid)(['name' => 'Salón principal', 'remove_photo' => '1']))
        ->assertSessionHasNoErrors();
    expect(($this->in)(fn () => $amenity->fresh())?->photo_path)->toBeNull();
    Storage::disk('local')->assertMissing($second);
    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.amenities.photo', $amenity))->assertNotFound();
});

it('deja administrar solo a la administración, mirar al directorio y ver la foto a quien reserva', function () {
    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.amenities.store'), ($this->valid)(['photo' => UploadedFile::fake()->image('a.png')]));
    $amenity = ($this->in)(fn () => Amenity::query()->sole());

    ($this->as)(CondominiumRole::Board)->get(route('condominium.reservations.amenities.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.manage', false));
    ($this->as)(CondominiumRole::Board)->get(route('condominium.reservations.amenities.create'))->assertForbidden();
    ($this->as)(CondominiumRole::Board)->post(route('condominium.reservations.amenities.update', $amenity), ($this->valid)())->assertForbidden();

    foreach ([CondominiumRole::Owner, CondominiumRole::Tenant] as $role) {
        ($this->as)($role)->get(route('condominium.reservations.amenities.index'))->assertForbidden();
        ($this->as)($role)->get(route('condominium.reservations.amenities.photo', $amenity))->assertOk();
    }

    foreach ([CondominiumRole::Guard, CondominiumRole::Accountant, CondominiumRole::Maintenance] as $role) {
        ($this->as)($role)->get(route('condominium.reservations.amenities.index'))->assertForbidden();
        ($this->as)($role)->get(route('condominium.reservations.amenities.photo', $amenity))->assertForbidden();
    }
});

it('no deja ver ni editar las áreas de otro condominio', function () {
    $other = ($this->in)(fn () => Amenity::query()->create([...($this->valid)(), 'monthly_limit' => null]), $this->b);

    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.amenities.edit', $other))->assertNotFound();
    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.amenities.update', $other), ($this->valid)())->assertNotFound();
    ($this->as)(CondominiumRole::Admin)->get(route('condominium.reservations.amenities.photo', $other))->assertNotFound();

    // El mismo nombre sí se puede usar en otro condominio.
    ($this->as)(CondominiumRole::Admin)->post(route('condominium.reservations.amenities.store'), ($this->valid)())->assertSessionHasNoErrors();
});
