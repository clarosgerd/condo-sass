<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Community\Models\Document;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * I3 (API v1, 04-api-movil §5): `GET /documents`, los documentos que ve el usuario en el condominio
 * de X-Condominium-Id, y `GET /documents/{id}/download`, una URL firmada que vence a los 10 minutos.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();

    $make = function (int $condominiumId, string $title, array $roles, string $category = 'rules') {
        $path = 'documents/'.$condominiumId.'/'.str()->uuid().'.pdf';
        Storage::disk('local')->put($path, '%PDF '.$title);

        return Document::query()->create([
            'title' => $title, 'category' => $category, 'roles' => $roles,
            'file_path' => $path, 'file_name' => 'archivo.pdf', 'mime_type' => 'application/pdf', 'file_size' => 9,
        ]);
    };

    [$this->rules, $this->tenantsOnly] = $this->tenant->run($this->a->id, function () use ($make) {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true]);
        $make($this->a->id, 'Acta', ['owner'], 'minutes');

        return [$make($this->a->id, 'Reglamento', ['owner', 'tenant']), $make($this->a->id, 'Solo inquilinos', ['tenant'])];
    });
    $this->foreign = $this->tenant->run($this->b->id, fn () => $make($this->b->id, 'De otro', ['owner']));

    $this->token = User::query()->where('email', 'ana@demo.test')->sole()->createToken('iPhone')->plainTextToken;
    $this->api = function (string $uri, ?Condominium $condominium = null): TestResponse {
        app('auth')->forgetGuards();

        return $this->withToken($this->token)->getJson('/api/v1/'.$uri, ['X-Condominium-Id' => (string) ($condominium ?? $this->a)->id]);
    };
});

it('lista los documentos que ve, con filtro por categoría', function () {
    ($this->api)('documents')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.category.label', 'Reglamento')
        ->assertJsonPath('data.0.file_name', 'archivo.pdf')
        ->assertJsonMissingPath('data.0.roles')
        ->assertJsonMissingPath('data.0.file_path')
        ->assertJsonPath('meta.next_cursor', null);

    ($this->api)('documents?category=minutes')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Acta');
});

it('da una URL firmada que baja el archivo sin token', function () {
    $signed = ($this->api)('documents/'.$this->rules->id.'/download')->assertOk()
        ->assertJsonPath('data.expires_at', fn ($at) => is_string($at))
        ->json('data.url');

    app('auth')->forgetGuards();
    $this->flushHeaders();
    expect($this->get($signed)->assertOk()->streamedContent())->toBe('%PDF Reglamento');

    // Sin firma o con la firma alterada, no.
    $this->get(str($signed)->before('?')->toString())->assertForbidden();
    $this->get($signed.'x')->assertForbidden();

    $this->travel(11)->minutes();
    $this->get($signed)->assertForbidden();
});

it('no da el archivo de un documento que no ve ni de otro condominio', function () {
    ($this->api)('documents/'.$this->tenantsOnly->id.'/download')->assertForbidden();
    ($this->api)('documents/'.$this->foreign->id.'/download')->assertNotFound();
    ($this->api)('documents', $this->b)->assertForbidden();
});
