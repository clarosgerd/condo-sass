<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\AnnouncementRead;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Testing\TestResponse;

/*
 * I2 (API v1, 04-api-movil §5): `GET /announcements`, los comunicados publicados que le llegan al
 * usuario en el condominio de X-Condominium-Id, y abrir uno lo marca leído.
 */

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();

    $publish = fn (array $attributes) => Announcement::query()->forceCreate(['body' => 'Texto', 'audience' => 'all', 'published_at' => now(), ...$attributes]);

    [$this->all, $this->blockB] = $this->tenant->run($this->a->id, function () use ($publish) {
        $unit = Unit::factory()->create(['code' => 'A-101', 'block' => 'A']);
        Unit::factory()->create(['code' => 'B-201', 'block' => 'B']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true]);
        Announcement::query()->create(['title' => 'Borrador', 'body' => 'x', 'audience' => 'all']);

        return [
            $publish(['title' => 'Para todos', 'published_at' => now()->subDay()]),
            $publish(['title' => 'Bloque B', 'audience' => 'block', 'audience_value' => 'B']),
        ];
    });
    $this->foreign = $this->tenant->run($this->b->id, fn () => $publish(['title' => 'De otro condominio']));

    $this->token = User::query()->where('email', 'ana@demo.test')->sole()->createToken('iPhone')->plainTextToken;
    $this->api = function (string $uri, ?Condominium $condominium = null): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($this->token)->getJson('/api/v1/'.$uri, ['X-Condominium-Id' => (string) ($condominium ?? $this->a)->id]);
    };
});

it('lista los comunicados que le llegan, con si los leyó', function () {
    ($this->api)('announcements')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Para todos')
        ->assertJsonPath('data.0.audience.label', 'Todos')
        ->assertJsonPath('data.0.read', false)
        ->assertJsonPath('meta.next_cursor', null);

    ($this->api)('announcements/'.$this->all->id)->assertOk()
        ->assertJsonPath('data.body', 'Texto');

    ($this->api)('announcements')->assertJsonPath('data.0.read', true);
    expect($this->tenant->run($this->a->id, fn () => AnnouncementRead::query()->count()))->toBe(1);
});

it('no abre uno de otra audiencia ni de otro condominio', function () {
    ($this->api)('announcements/'.$this->blockB->id)->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    ($this->api)('announcements/'.$this->foreign->id)->assertNotFound();
});

it('sin membresía en el condominio del encabezado no entra', function () {
    ($this->api)('announcements', $this->b)->assertForbidden();
});
