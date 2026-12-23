<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Staff\Enums\StaffPosition;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * PE1 (PER-01, PER-02): el personal de la administradora. Fichas, documentos y asignaciones las maneja
 * quien responde por ella; la administración de cada condominio ve quién trabaja en el suyo.
 */

beforeEach(function () {
    Storage::fake('local');
    // En La Paz todavía es 22; en UTC ya es 23.
    $this->travelTo(CarbonImmutable::parse('2026-12-22 21:00', 'America/La_Paz')->utc());

    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina']);
    [$this->torres, $this->jardines] = [
        Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Torres del Sur']),
        Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Jardines del Valle']),
    ];
    $this->otherOrg = Organization::factory()->create(['name' => 'Otra Administradora']);
    $this->foreign = Condominium::factory()->create(['organization_id' => $this->otherOrg->id, 'name' => 'Ajeno']);

    $this->manager = User::factory()->create(['email' => 'gestora@demo.test']);
    app(AddOrganizationManager::class)->handle($this->andina, $this->manager->email);
    // También administra Torres: su condominio activo no limita lo que hace con la administradora.
    app(AddMember::class)->handle($this->torres, $this->manager, CondominiumRole::Admin);

    $this->base = '/mi-administradora/'.$this->andina->id.'/personal';
    $this->asManager = fn () => $this->actingAs($this->manager)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id]);
    $this->member = function (array $data = []): StaffMember {
        ($this->asManager)()->post($this->base, [
            'name' => 'Rosa Mamani', 'document_number' => '4821356', 'phone' => '70712345',
            'position' => 'cleaning', 'hired_on' => '2024-03-01', ...$data,
        ])->assertSessionHasNoErrors();

        return StaffMember::query()->latest('id')->firstOrFail();
    };
    $this->assign = fn (StaffMember $member, array $data) => ($this->asManager)()->post($this->base.'/'.$member->id.'/asignaciones', [
        'condominium_id' => $this->torres->id, 'position' => 'cleaning', 'starts_on' => '2026-01-01', ...$data,
    ]);
});

it('da de alta una ficha con foto y la lista con sus condominios', function () {
    $member = ($this->member)(['document_number' => ' 4821356-1a ', 'photo' => UploadedFile::fake()->image('rosa.jpg', 200, 200)]);

    expect($member)->organization_id->toBe($this->andina->id)
        ->document_number->toBe('4821356-1A')
        ->position->toBe(StaffPosition::Cleaning)
        ->is_active->toBeTrue()
        ->and($member->photo_path)->toStartWith('organizations/'.$this->andina->id.'/staff/');
    Storage::disk('local')->assertExists((string) $member->photo_path);

    ($this->assign)($member, [])->assertSessionHasNoErrors();
    ($this->assign)($member, ['condominium_id' => $this->jardines->id])->assertSessionHasNoErrors();

    ($this->asManager)()->get($this->base)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('organization/staff/index')
            ->where('counts', ['active' => 1, 'inactive' => 0])
            ->where('members.0.name', 'Rosa Mamani')
            ->where('members.0.condominiums', ['Torres del Sur', 'Jardines del Valle']));

    ($this->asManager)()->get($this->base.'/'.$member->id.'/foto')->assertOk();
    ($this->asManager)()->get('/mi-administradora/personal')->assertRedirect($this->base);
});

it('el CI es único dentro de la administradora, no entre administradoras', function () {
    ($this->member)();

    ($this->asManager)()->post($this->base, ['name' => 'Otra', 'document_number' => '4821356', 'position' => 'cleaning'])
        ->assertSessionHasErrors(['document_number' => 'Ya hay otra persona del personal con ese CI.']);

    StaffMember::query()->forceCreate(['organization_id' => $this->otherOrg->id, 'name' => 'Homónima', 'document_number' => '4821356', 'position' => 'cleaning']);
    expect(StaffMember::query()->where('document_number', '4821356')->count())->toBe(2);
});

it('guarda, baja y quita los documentos, y avisa los que vencen', function () {
    $member = ($this->member)();
    $upload = fn (string $title, ?string $expires) => ($this->asManager)()->post($this->base.'/'.$member->id.'/documentos', [
        'kind' => 'contract', 'title' => $title, 'expires_on' => $expires, 'file' => UploadedFile::fake()->create('contrato.pdf', 120, 'application/pdf'),
    ]);

    $upload('Contrato 2026', '2027-01-10')->assertSessionHasNoErrors();
    $upload('Antecedentes', '2026-12-01')->assertSessionHasNoErrors();
    $upload('Certificado', null)->assertSessionHasNoErrors();
    ($this->asManager)()->post($this->base.'/'.$member->id.'/documentos', ['kind' => 'contract', 'title' => 'Virus', 'file' => UploadedFile::fake()->create('virus.exe', 10)])
        ->assertSessionHasErrors('file');

    ($this->asManager)()->get($this->base.'/'.$member->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('organization/staff/show')
            ->where('documents.0.title', 'Antecedentes')->where('documents.0.expiry', 'expired')
            ->where('documents.1.title', 'Contrato 2026')->where('documents.1.expiry', 'expiring')
            ->where('documents.2.title', 'Certificado')->where('documents.2.expiry', null));
    ($this->asManager)()->get($this->base)->assertInertia(fn (Assert $page) => $page->where('members.0.documents_due', 2));

    $document = StaffDocument::query()->where('title', 'Contrato 2026')->sole();
    ($this->asManager)()->get($this->base.'/'.$member->id.'/documentos/'.$document->id)->assertOk()->assertDownload('contrato.pdf');
    ($this->asManager)()->delete($this->base.'/'.$member->id.'/documentos/'.$document->id)->assertRedirect();
    Storage::disk('local')->assertMissing($document->file_path);
    expect(StaffDocument::query()->count())->toBe(2);
});

it('asigna a los condominios de la administradora, sin fechas que se pisen', function () {
    $member = ($this->member)();

    ($this->assign)($member, ['condominium_id' => $this->foreign->id])->assertSessionHasErrors(['condominium_id' => 'Elegí un condominio de la administradora.']);
    ($this->assign)($member, ['starts_on' => '2026-01-01', 'ends_on' => '2026-06-30'])->assertSessionHasNoErrors();
    ($this->assign)($member, ['starts_on' => '2026-06-01'])->assertSessionHasErrors(['starts_on' => 'Ya tiene una asignación en este condominio en esas fechas.']);
    ($this->assign)($member, ['starts_on' => '2026-07-01'])->assertSessionHasNoErrors();
    ($this->assign)($member, ['starts_on' => '2026-03-01', 'condominium_id' => $this->jardines->id, 'position' => 'maintenance'])->assertSessionHasNoErrors();
    ($this->assign)($member, ['starts_on' => '2026-03-01', 'ends_on' => '2026-02-01'])->assertSessionHasErrors('ends_on');

    // Es del condominio: queda con su condominio aunque el activo de quien la carga sea otro.
    $jardines = StaffAssignment::forOrganization($this->andina->id)->where('condominium_id', $this->jardines->id)->sole();
    expect($jardines->position)->toBe(StaffPosition::Maintenance)
        ->and(StaffAssignment::forOrganization($this->andina->id)->count())->toBe(3);

    // Cambiar fechas: no puede pisar a otra; terminarla sí.
    $first = StaffAssignment::forOrganization($this->andina->id)->where('starts_on', '2026-01-01')->sole();
    ($this->asManager)()->put($this->base.'/'.$member->id.'/asignaciones/'.$first->id, ['position' => 'cleaning', 'starts_on' => '2026-01-01', 'ends_on' => null])
        ->assertSessionHasErrors('starts_on');
    ($this->asManager)()->put($this->base.'/'.$member->id.'/asignaciones/'.$jardines->id, ['position' => 'maintenance', 'starts_on' => '2026-03-01', 'ends_on' => '2026-12-31', 'condominium_id' => $this->torres->id])
        ->assertSessionHasNoErrors();
    expect($jardines->fresh())->condominium_id->toBe($this->jardines->id)->ends_on->toDateString()->toBe('2026-12-31');

    ($this->asManager)()->delete($this->base.'/'.$member->id.'/asignaciones/'.$jardines->id)->assertRedirect();
    expect(StaffAssignment::forOrganization($this->andina->id)->count())->toBe(2);
});

it('al desactivar a alguien terminan hoy sus asignaciones abiertas y no se le asignan nuevas', function () {
    $member = ($this->member)();
    ($this->assign)($member, ['starts_on' => '2026-01-01'])->assertSessionHasNoErrors();
    ($this->assign)($member, ['starts_on' => '2027-01-15', 'condominium_id' => $this->jardines->id])->assertSessionHasNoErrors();
    ($this->assign)($member, ['starts_on' => '2025-01-01', 'ends_on' => '2025-06-30'])->assertSessionHasNoErrors();

    ($this->asManager)()->post($this->base.'/'.$member->id, [
        'name' => 'Rosa Mamani', 'document_number' => '4821356', 'position' => 'cleaning', 'is_active' => 0,
    ])->assertSessionHasNoErrors();

    $assignments = StaffAssignment::forOrganization($this->andina->id)->orderBy('starts_on')->get();
    expect($member->fresh()->is_active)->toBeFalse()
        ->and($assignments->map(fn (StaffAssignment $assignment) => [$assignment->starts_on->toDateString(), $assignment->ends_on?->toDateString()])->all())
        ->toBe([['2025-01-01', '2025-06-30'], ['2026-01-01', '2026-12-22']]);

    ($this->assign)($member, ['starts_on' => '2027-02-01'])->assertSessionHasErrors(['condominium_id' => 'La persona está desactivada: activala para asignarla.']);
    ($this->asManager)()->get($this->base.'?status=inactive')->assertInertia(fn (Assert $page) => $page->where('members.0.name', 'Rosa Mamani')->where('members.0.condominiums', ['Torres del Sur']));
    // Hoy es su último día ahí; mañana ya no figura.
    $this->travel(1)->day();
    ($this->asManager)()->get($this->base.'?status=inactive')->assertInertia(fn (Assert $page) => $page->where('members.0.condominiums', []));
    ($this->asManager)()->get($this->base)->assertInertia(fn (Assert $page) => $page->where('members', []));
});

it('la administración del condominio ve quién trabaja en el suyo', function () {
    $rosa = ($this->member)();
    $juan = ($this->member)(['name' => 'Juan Quispe', 'document_number' => '5632187', 'position' => 'security']);
    $pedro = ($this->member)(['name' => 'Pedro Condori', 'document_number' => '5987123', 'position' => 'gardening']);
    ($this->assign)($rosa, [])->assertSessionHasNoErrors();
    ($this->assign)($juan, ['position' => 'security', 'starts_on' => '2027-01-05', 'notes' => 'Turno noche'])->assertSessionHasNoErrors();
    ($this->assign)($pedro, ['starts_on' => '2025-01-01', 'ends_on' => '2025-12-31'])->assertSessionHasNoErrors();
    ($this->assign)($pedro, ['condominium_id' => $this->jardines->id])->assertSessionHasNoErrors();

    $admin = User::factory()->create();
    app(AddMember::class)->handle($this->torres, $admin, CondominiumRole::Admin);

    $this->actingAs($admin)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id])->get('/condominio/personal')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/staff/index')
            ->has('assignments', 2)
            ->where('assignments.0.name', 'Rosa Mamani')->where('assignments.0.state', 'current')
            ->where('assignments.1.name', 'Juan Quispe')->where('assignments.1.state', 'upcoming')->where('assignments.1.notes', 'Turno noche'));

    // La administración no maneja las fichas: eso es de la administradora.
    $this->actingAs($admin)->get($this->base)->assertForbidden();
    $this->actingAs($admin)->get('/mi-administradora/personal')->assertForbidden();

    foreach ([CondominiumRole::Board, CondominiumRole::Guard, CondominiumRole::Owner] as $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->torres, $user, $role);
        $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id])->get('/condominio/personal')->assertForbidden();
    }
});

it('cada administradora ve solo su personal', function () {
    $member = ($this->member)();
    ($this->assign)($member, [])->assertSessionHasNoErrors();
    $assignment = StaffAssignment::forOrganization($this->andina->id)->sole();

    $other = User::factory()->create();
    app(AddOrganizationManager::class)->handle($this->otherOrg, $other->email);
    $otherBase = '/mi-administradora/'.$this->otherOrg->id.'/personal';

    $this->actingAs($other)->get($this->base)->assertForbidden();
    $this->actingAs($other)->get($this->base.'/'.$member->id)->assertForbidden();
    // Por su propia administradora tampoco llega a una ficha ajena.
    $this->actingAs($other)->get($otherBase.'/'.$member->id)->assertNotFound();
    $this->actingAs($other)->get($otherBase.'/'.$member->id.'/foto')->assertNotFound();
    $this->actingAs($other)->post($otherBase.'/'.$member->id.'/asignaciones', ['condominium_id' => $this->foreign->id, 'position' => 'cleaning', 'starts_on' => '2026-01-01'])->assertNotFound();
    $this->actingAs($other)->delete($otherBase.'/'.$member->id.'/asignaciones/'.$assignment->id)->assertNotFound();

    $this->actingAs($other)->get($otherBase)->assertOk()->assertInertia(fn (Assert $page) => $page->where('members', []));
    expect(StaffAssignment::forOrganization($this->andina->id)->count())->toBe(1);
});

it('muestra Personal en el menú de quien responde por la administradora y de la administración', function () {
    $items = fn (User $user, int $condominium) => collect($this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $condominium])
        ->get('/dashboard')->viewData('page')['props']['navigation'])
        ->flatMap(fn (array $section) => collect($section['items'])->pluck('href'))->all();

    expect($items($this->manager, $this->torres->id))->toContain('/mi-administradora/personal', '/condominio/personal');

    $owner = User::factory()->create();
    app(AddMember::class)->handle($this->torres, $owner, CondominiumRole::Owner);
    expect($items($owner, $this->torres->id))->not->toContain('/mi-administradora/personal')->not->toContain('/condominio/personal');
});
