<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Community\Models\Document;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * I3 (COM-02): documentos (reglamento, actas, balances) con visibilidad por rol.
 * Criterio de terminado: se bajan solo con permiso y los archivos quedan fuera del disco público.
 */

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    $member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $user;
    };
    $this->admin = $member(CondominiumRole::Admin);
    $this->board = $member(CondominiumRole::Board);
    $this->guard = $member(CondominiumRole::Guard);
    $this->maintenance = $member(CondominiumRole::Maintenance);

    ($this->inCondo)(function () {
        $unit = Unit::factory()->create(['code' => 'A-101', 'block' => 'A']);
        app(AddResident::class)->handle($unit, ['name' => 'Ana', 'email' => 'ana@demo.test', 'relation' => 'owner', 'is_primary' => true]);
        app(AddResident::class)->handle($unit, ['name' => 'Beto', 'email' => 'beto@demo.test', 'relation' => 'tenant']);
    });
    User::query()->whereIn('email', ['ana@demo.test', 'beto@demo.test'])->update(['email_verified_at' => now()]);
    $this->owner = User::query()->where('email', 'ana@demo.test')->sole();
    $this->tenantUser = User::query()->where('email', 'beto@demo.test')->sole();

    $this->as = fn (User $user) => $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    $this->document = fn (string $title, array $roles, string $category = 'rules') => ($this->inCondo)(function () use ($title, $roles, $category) {
        $path = 'documents/'.$this->condominium->id.'/'.str()->uuid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 '.$title);

        return Document::query()->create([
            'title' => $title, 'category' => $category, 'roles' => $roles,
            'file_path' => $path, 'file_name' => str($title)->slug().'.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100,
        ]);
    });
    $this->titles = function (User $user, string $query = '') {
        $titles = [];
        ($this->as)($user)->get('/condominio/documentos'.$query)->assertOk()
            ->assertInertia(function (Assert $page) use (&$titles) {
                $page->component('condominium/community/documents/index');
                $titles = array_column($page->toArray()['props']['documents']['data'], 'title');
            });
        sort($titles);

        return $titles;
    };
    $this->pdf = fn (string $name = 'reglamento.pdf') => UploadedFile::fake()->create($name, 120, 'application/pdf');
});

it('la administración sube un documento al disco privado', function () {
    ($this->as)($this->admin)->post('/condominio/documentos', [
        'title' => 'Reglamento interno', 'category' => 'rules', 'roles' => ['owner', 'tenant'], 'file' => ($this->pdf)('Reglamento 2026.pdf'),
    ])->assertRedirect('/condominio/documentos')->assertSessionHasNoErrors();

    $document = ($this->inCondo)(fn () => Document::query()->sole());
    expect($document->roles)->toBe(['owner', 'tenant'])
        ->and($document->file_name)->toBe('Reglamento 2026.pdf')
        ->and($document->file_size)->toBe(120 * 1024)
        ->and($document->uploaded_by)->toBe($this->admin->id)
        ->and($document->file_path)->toStartWith('documents/'.$this->condominium->id.'/')
        ->and($document->file_path)->not->toContain('Reglamento');
    Storage::disk('local')->assertExists($document->file_path);
    expect(Storage::disk('public')->allFiles())->toBe([]);

    // El disco local no está dentro de public/: no hay URL directa al archivo.
    expect(str_starts_with(str_replace('\\', '/', (string) config('filesystems.disks.local.root')), str_replace('\\', '/', public_path())))->toBeFalse();
});

it('cada rol ve solo sus documentos y mantenimiento ninguno', function () {
    ($this->document)('Reglamento', ['board', 'accountant', 'guard', 'owner', 'tenant']);
    ($this->document)('Acta de asamblea', ['owner'], 'minutes');
    ($this->document)('Balance 2026', ['board', 'owner'], 'financial');
    ($this->document)('Normas de inquilinos', ['tenant'], 'other');

    expect(($this->titles)($this->owner))->toBe(['Acta de asamblea', 'Balance 2026', 'Reglamento'])
        ->and(($this->titles)($this->tenantUser))->toBe(['Normas de inquilinos', 'Reglamento'])
        ->and(($this->titles)($this->board))->toBe(['Balance 2026', 'Reglamento'])
        ->and(($this->titles)($this->guard))->toBe(['Reglamento'])
        ->and(($this->titles)($this->admin))->toBe(['Acta de asamblea', 'Balance 2026', 'Normas de inquilinos', 'Reglamento'])
        ->and(($this->titles)($this->owner, '?category=minutes'))->toBe(['Acta de asamblea']);

    ($this->as)($this->maintenance)->get('/condominio/documentos')->assertForbidden();

    // Quien lee no ve a quién más se compartió.
    ($this->as)($this->owner)->get('/condominio/documentos')
        ->assertInertia(fn (Assert $page) => $page->missing('documents.data.0.roles')->where('can.manage', false));
});

it('se baja solo con permiso', function () {
    $acta = ($this->document)('Acta de asamblea', ['owner'], 'minutes');
    $url = '/condominio/documentos/'.$acta->id.'/descargar';

    $response = ($this->as)($this->owner)->get($url)->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('acta-de-asamblea.pdf')
        ->and($response->streamedContent())->toBe('%PDF-1.4 Acta de asamblea');

    ($this->as)($this->admin)->get($url)->assertOk();
    ($this->as)($this->tenantUser)->get($url)->assertForbidden();
    ($this->as)($this->board)->get($url)->assertForbidden();
    ($this->as)($this->maintenance)->get($url)->assertForbidden();
    auth()->logout();
    $this->get($url)->assertRedirect('/login');
});

it('edita quién lo ve y reemplaza el archivo', function () {
    $document = ($this->document)('Balance', ['owner']);
    $old = $document->file_path;

    ($this->as)($this->admin)->post('/condominio/documentos/'.$document->id, [
        '_method' => 'put', 'title' => 'Balance anual', 'category' => 'financial', 'roles' => ['tenant'],
    ])->assertRedirect('/condominio/documentos')->assertSessionHasNoErrors();

    $document->refresh();
    expect([$document->title, $document->category->value, $document->roles, $document->file_path])->toBe(['Balance anual', 'financial', ['tenant'], $old]);
    expect(($this->titles)($this->owner))->toBe([])
        ->and(($this->titles)($this->tenantUser))->toBe(['Balance anual']);

    ($this->as)($this->admin)->post('/condominio/documentos/'.$document->id, [
        '_method' => 'put', 'title' => 'Balance anual', 'category' => 'financial', 'roles' => ['tenant'], 'file' => ($this->pdf)('balance-v2.pdf'),
    ])->assertSessionHasNoErrors();

    $document->refresh();
    expect($document->file_name)->toBe('balance-v2.pdf')->and($document->file_path)->not->toBe($old);
    Storage::disk('local')->assertMissing($old);
    Storage::disk('local')->assertExists($document->file_path);
});

it('borra el documento y su archivo', function () {
    $document = ($this->document)('Reglamento', ['owner']);

    ($this->as)($this->admin)->delete('/condominio/documentos/'.$document->id)->assertRedirect('/condominio/documentos');

    expect(($this->inCondo)(fn () => Document::query()->count()))->toBe(0);
    Storage::disk('local')->assertMissing($document->file_path);
});

it('valida el documento', function (array $data, string $field) {
    ($this->as)($this->admin)->post('/condominio/documentos', [
        'title' => 'Reglamento', 'category' => 'rules', 'roles' => ['owner'], 'file' => ($this->pdf)(), ...$data,
    ])->assertSessionHasErrors($field);

    expect(($this->inCondo)(fn () => Document::query()->count()))->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'sin título' => [['title' => ' '], 'title'],
    'sin archivo' => [['file' => null], 'file'],
    'sin roles' => [['roles' => []], 'roles'],
    'mantenimiento' => [['roles' => ['maintenance']], 'roles'],
    'administración (ya ve todos)' => [['roles' => ['owner', 'admin']], 'roles'],
    'rol desconocido' => [['roles' => ['vecino']], 'roles'],
    'categoría desconocida' => [['category' => 'fotos'], 'category'],
    'ejecutable' => [['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')], 'file'],
    'muy grande' => [['file' => UploadedFile::fake()->create('enorme.pdf', 20_481, 'application/pdf')], 'file'],
]);

it('la base exige al menos un rol', function () {
    $document = ($this->document)('Reglamento', ['owner']);

    expect(fn () => DB::table('documents')->where('id', $document->id)->update(['roles' => '[]']))
        ->toThrow(QueryException::class, 'documents_roles_check');
});

it('solo la administración sube, edita y borra', function (string $who) {
    $user = $this->{$who};
    $document = ($this->document)('Reglamento', ['board', 'accountant', 'guard', 'owner', 'tenant']);
    $url = '/condominio/documentos/'.$document->id;

    ($this->as)($user)->get('/condominio/documentos/subir')->assertForbidden();
    ($this->as)($user)->post('/condominio/documentos', ['title' => 'x', 'category' => 'rules', 'roles' => ['owner'], 'file' => ($this->pdf)()])->assertForbidden();
    ($this->as)($user)->get($url.'/editar')->assertForbidden();
    ($this->as)($user)->put($url, ['title' => 'x', 'category' => 'rules', 'roles' => ['owner']])->assertForbidden();
    ($this->as)($user)->delete($url)->assertForbidden();
    ($this->as)($user)->get('/condominio/documentos')->assertInertia(fn (Assert $page) => $page->where('can.manage', false));
})->with(['board', 'guard', 'owner']);

it('no mezcla documentos de otro condominio', function () {
    $other = Condominium::factory()->create();
    $foreign = $this->tenant->run($other->id, fn () => Document::query()->create([
        'title' => 'De otro', 'category' => 'rules', 'roles' => ['owner'],
        'file_path' => 'documents/'.$other->id.'/x.pdf', 'file_name' => 'x.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1,
    ]));
    $url = '/condominio/documentos/'.$foreign->id;

    ($this->as)($this->admin)->get($url.'/descargar')->assertNotFound();
    ($this->as)($this->admin)->get($url.'/editar')->assertNotFound();
    ($this->as)($this->admin)->delete($url)->assertNotFound();
    expect(($this->titles)($this->admin))->toBe([]);
});

it('la pantalla de subir ofrece los roles elegibles', function () {
    ($this->as)($this->admin)->get('/condominio/documentos/subir')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/community/documents/form')
            ->where('roles', fn ($roles) => collect($roles)->pluck('value')->all() === ['board', 'accountant', 'guard', 'owner', 'tenant']));
});
