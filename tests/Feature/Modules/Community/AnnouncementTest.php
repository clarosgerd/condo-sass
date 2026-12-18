<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Community\Actions\PublishAnnouncement;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\AnnouncementRead;
use App\Modules\Community\Notifications\AnnouncementPublished;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * I2 (COM-01): comunicados con audiencia (todos, bloque, rol), aviso por correo y lecturas.
 * Criterio de terminado: solo lo ve la audiencia elegida.
 */

beforeEach(function () {
    Notification::fake();
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sol']);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    $member = function (string $name, CondominiumRole $role) {
        $user = User::factory()->create(['name' => $name]);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $user;
    };
    $this->ada = $member('Ada Admin', CondominiumRole::Admin);
    $this->bea = $member('Bea Directorio', CondominiumRole::Board);
    $this->cora = $member('Cora Contadora', CondominiumRole::Accountant);
    $this->gil = $member('Gil Guardia', CondominiumRole::Guard);
    $this->mia = $member('Mia Mantenimiento', CondominiumRole::Maintenance);

    // Ana es dueña en el bloque A; Beto alquila en el bloque B.
    [$this->a101, $this->b201] = ($this->inCondo)(function () {
        $a101 = Unit::factory()->create(['code' => 'A-101', 'block' => 'A']);
        $b201 = Unit::factory()->create(['code' => 'B-201', 'block' => 'B']);
        app(AddResident::class)->handle($a101, ['name' => 'Ana Dueña', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true]);
        app(AddResident::class)->handle($b201, ['name' => 'Beto Inquilino', 'email' => 'beto@demo.test', 'relation' => 'tenant', 'is_primary' => true]);

        return [$a101, $b201];
    });
    User::query()->whereIn('email', ['ana@demo.test', 'beto@demo.test'])->update(['email_verified_at' => now()]);
    $this->ana = User::query()->where('email', 'ana@demo.test')->sole();
    $this->beto = User::query()->where('email', 'beto@demo.test')->sole();

    $this->as = fn (User $user, ?Condominium $condominium = null) => $this->actingAs($user)
        ->withSession([ResolveCondominium::SESSION_KEY => ($condominium ?? $this->condominium)->id]);
    $this->announcement = fn (array $attributes = [], bool $published = true) => ($this->inCondo)(function () use ($attributes, $published) {
        $announcement = Announcement::query()->create(['title' => 'Corte de agua', 'body' => "El martes no hay agua.\nDe 8 a 12.", 'audience' => 'all', ...$attributes]);

        if ($published) {
            $announcement->forceFill(['published_at' => now()])->save();
        }

        return $announcement;
    });
    $this->feed = fn (User $user) => (function () use ($user) {
        $titles = [];
        ($this->as)($user)->get('/condominio/comunicados')->assertOk()
            ->assertInertia(function (Assert $page) use (&$titles) {
                $page->component('condominium/community/announcements/feed');
                $titles = array_column($page->toArray()['props']['announcements']['data'], 'title');
            });
        sort($titles);

        return $titles;
    })();
});

it('la administración escribe un borrador, lo publica y avisa por correo solo a la audiencia', function () {
    ($this->as)($this->ada)->post('/condominio/comunicados', [
        'title' => 'Asamblea del bloque A', 'body' => 'Jueves 20:00 en el salón.', 'audience' => 'block', 'audience_value' => 'A',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $announcement = ($this->inCondo)(fn () => Announcement::query()->sole());
    expect($announcement->isPublished())->toBeFalse()
        ->and($announcement->author_id)->toBe($this->ada->id);
    Notification::assertNothingSent();
    expect(($this->feed)($this->ana))->toBe([]);

    ($this->as)($this->ada)->post('/condominio/comunicados/'.$announcement->id.'/publicar')->assertRedirect();

    Notification::assertSentTo($this->ana, AnnouncementPublished::class, function (AnnouncementPublished $notification) {
        $mail = $notification->toMail($this->ana);

        return $mail->subject === 'Torres del Sol: Asamblea del bloque A' && in_array('Jueves 20:00 en el salón.', $mail->introLines, true);
    });
    Notification::assertCount(1);
    expect(($this->feed)($this->ana))->toBe(['Asamblea del bloque A'])
        ->and(($this->feed)($this->beto))->toBe([]);

    // Publicar dos veces no se puede: el correo sale una sola vez.
    ($this->as)($this->ada)->post('/condominio/comunicados/'.$announcement->id.'/publicar')->assertForbidden();
    expect(fn () => ($this->inCondo)(fn () => app(PublishAnnouncement::class)->handle($announcement->fresh())))
        ->toThrow(ValidationException::class);
    Notification::assertCount(1);
});

it('cada uno ve solo lo de su audiencia', function () {
    ($this->announcement)(['title' => 'Para todos']);
    ($this->announcement)(['title' => 'Bloque A', 'audience' => 'block', 'audience_value' => 'A']);
    ($this->announcement)(['title' => 'Bloque B', 'audience' => 'block', 'audience_value' => 'B']);
    ($this->announcement)(['title' => 'Guardias', 'audience' => 'role', 'audience_value' => 'guard']);
    ($this->announcement)(['title' => 'Propietarios', 'audience' => 'role', 'audience_value' => 'owner']);
    ($this->announcement)(['title' => 'Borrador'], published: false);

    expect(($this->feed)($this->ana))->toBe(['Bloque A', 'Para todos', 'Propietarios'])
        ->and(($this->feed)($this->beto))->toBe(['Bloque B', 'Para todos'])
        ->and(($this->feed)($this->gil))->toBe(['Guardias', 'Para todos'])
        ->and(($this->feed)($this->cora))->toBe(['Para todos'])
        ->and(($this->feed)($this->bea))->toBe(['Para todos']);

    // Mantenimiento no tiene comunicados (01-producto §3).
    ($this->as)($this->mia)->get('/condominio/comunicados')->assertForbidden();
});

it('manda el correo a quienes son la audiencia al publicar', function (array $audience, array $expected) {
    $announcement = ($this->announcement)($audience, published: false);

    ($this->inCondo)(fn () => app(PublishAnnouncement::class)->handle($announcement));

    $sent = collect(['ada', 'bea', 'cora', 'gil', 'mia', 'ana', 'beto'])
        ->filter(fn (string $name) => Notification::sent($this->{$name}, AnnouncementPublished::class)->isNotEmpty())
        ->values()->all();

    expect($sent)->toBe($expected);
})->with([
    'todos (menos mantenimiento)' => [['audience' => 'all'], ['ada', 'bea', 'cora', 'gil', 'ana', 'beto']],
    'bloque A' => [['audience' => 'block', 'audience_value' => 'A'], ['ana']],
    'inquilinos' => [['audience' => 'role', 'audience_value' => 'tenant'], ['beto']],
    'directorio' => [['audience' => 'role', 'audience_value' => 'board'], ['bea']],
]);

it('abrirlo lo marca leído una vez; fuera de la audiencia no se abre', function () {
    $announcement = ($this->announcement)(['audience' => 'block', 'audience_value' => 'A']);
    $url = '/condominio/comunicados/'.$announcement->id;

    ($this->as)($this->ana)->get($url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/community/announcements/show')
            ->where('announcement.body', "El martes no hay agua.\nDe 8 a 12.")
            ->where('readers', null)
            ->where('can.update', false));
    ($this->as)($this->ana)->get($url)->assertOk();

    ($this->as)($this->beto)->get($url)->assertForbidden();
    ($this->as)($this->mia)->get($url)->assertForbidden();

    expect(($this->inCondo)(fn () => AnnouncementRead::query()->where('announcement_id', $announcement->id)->pluck('user_id')->all()))
        ->toBe([$this->ana->id]);
});

it('la administración ve quién lo leyó', function () {
    $announcement = ($this->announcement)(['audience' => 'role', 'audience_value' => 'owner']);
    ($this->as)($this->ana)->get('/condominio/comunicados/'.$announcement->id);

    ($this->as)($this->ada)->get('/condominio/comunicados/'.$announcement->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('readers', 1)
            ->where('readers.0.name', 'Ana Dueña')
            ->where('readers.0.read_at', fn ($at) => is_string($at)));

    ($this->as)($this->ada)->get('/condominio/comunicados')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/community/announcements/index')
            ->where('announcements.data.0.reads', 1)
            ->where('announcements.data.0.audience_size', 1)
            ->where('announcements.data.0.audience_label', 'Propietario'));
});

it('quien se fue del bloque deja de verlo', function () {
    $announcement = ($this->announcement)(['audience' => 'block', 'audience_value' => 'A']);
    ($this->inCondo)(fn () => UnitResident::query()->where('unit_id', $this->a101->id)->update(['until' => now()->subDay()->toDateString()]));

    ($this->as)($this->ana)->get('/condominio/comunicados/'.$announcement->id)->assertForbidden();
});

it('un publicado se corrige sin cambiar la audiencia ni volver a avisar', function () {
    $announcement = ($this->announcement)(['audience' => 'block', 'audience_value' => 'A']);

    ($this->as)($this->ada)->put('/condominio/comunicados/'.$announcement->id, [
        'title' => 'Corte de agua (corregido)', 'body' => 'El miércoles.', 'audience' => 'all',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $fresh = $announcement->fresh();
    expect($fresh?->title)->toBe('Corte de agua (corregido)')
        ->and($fresh?->audience->value)->toBe('block')
        ->and($fresh?->audience_value)->toBe('A');
    Notification::assertNothingSent();
});

it('valida el comunicado', function (array $data, string $field) {
    ($this->as)($this->ada)->post('/condominio/comunicados', [
        'title' => 'Aviso', 'body' => 'Texto', 'audience' => 'all', ...$data,
    ])->assertSessionHasErrors($field);

    expect(($this->inCondo)(fn () => Announcement::query()->count()))->toBe(0);
})->with([
    'sin título' => [['title' => '  '], 'title'],
    'sin texto' => [['body' => ''], 'body'],
    'audiencia desconocida' => [['audience' => 'vecinos'], 'audience'],
    'bloque que no existe' => [['audience' => 'block', 'audience_value' => 'Z'], 'audience_value'],
    'bloque sin elegir' => [['audience' => 'block'], 'audience_value'],
    'mantenimiento' => [['audience' => 'role', 'audience_value' => 'maintenance'], 'audience_value'],
    'rol desconocido' => [['audience' => 'role', 'audience_value' => 'vecino'], 'audience_value'],
]);

it('la base exige audiencias coherentes', function (array $values) {
    $announcement = ($this->announcement)();

    expect(fn () => DB::table('announcements')->where('id', $announcement->id)->update($values))
        ->toThrow(QueryException::class, 'announcements_audience_check');
})->with([
    'todos con valor' => [['audience' => 'all', 'audience_value' => 'A']],
    'bloque sin valor' => [['audience' => 'block', 'audience_value' => null]],
    'audiencia desconocida' => [['audience' => 'otra', 'audience_value' => 'x']],
]);

it('solo la administración escribe, publica y borra', function (CondominiumRole $role) {
    $user = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $user, $role);
    $draft = ($this->announcement)([], published: false);

    ($this->as)($user)->get('/condominio/comunicados/crear')->assertForbidden();
    ($this->as)($user)->post('/condominio/comunicados', ['title' => 'x', 'body' => 'y', 'audience' => 'all'])->assertForbidden();
    ($this->as)($user)->post('/condominio/comunicados/'.$draft->id.'/publicar')->assertForbidden();
    ($this->as)($user)->delete('/condominio/comunicados/'.$draft->id)->assertForbidden();
})->with([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Guard]);

it('borra un comunicado con sus lecturas', function () {
    $announcement = ($this->announcement)();
    ($this->as)($this->ana)->get('/condominio/comunicados/'.$announcement->id);

    ($this->as)($this->ada)->delete('/condominio/comunicados/'.$announcement->id)->assertRedirect('/condominio/comunicados');

    expect(($this->inCondo)(fn () => [Announcement::query()->count(), AnnouncementRead::query()->count()]))->toBe([0, 0]);
});

it('no mezcla comunicados de otro condominio', function () {
    $other = Condominium::factory()->create();
    $foreign = $this->tenant->run($other->id, fn () => Announcement::query()->forceCreate([
        'title' => 'De otro', 'body' => 'x', 'audience' => 'all', 'published_at' => now(),
    ]));
    $url = '/condominio/comunicados/'.$foreign->id;

    ($this->as)($this->ada)->get($url)->assertNotFound();
    ($this->as)($this->ada)->get($url.'/editar')->assertNotFound();
    ($this->as)($this->ada)->put($url, ['title' => 'x', 'body' => 'y', 'audience' => 'all'])->assertNotFound();
    ($this->as)($this->ada)->post($url.'/publicar')->assertNotFound();
    ($this->as)($this->ada)->delete($url)->assertNotFound();
    expect(($this->feed)($this->ana))->toBe([]);
});

it('el menú muestra Comunicados a quien puede leerlos', function () {
    $nav = fn (User $user) => (function () use ($user) {
        $items = [];
        ($this->as)($user)->get('/condominio/comunicados')
            ->assertInertia(function (Assert $page) use (&$items) {
                $items = collect($page->toArray()['props']['navigation'] ?? [])->flatMap(fn ($section) => array_column($section['items'] ?? [], 'title'))->all();
            });

        return $items;
    })();

    expect($nav($this->ana))->toContain('Comunicados')
        ->and($nav($this->ada))->toContain('Comunicados');
});
