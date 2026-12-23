<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffSiteCode;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\CondominiumScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * PE3 (PER-05 a PER-07): portería marca al personal con su credencial (también sin conexión), la persona
 * con cuenta marca la suya con el QR del condominio, y la administración ve el día y lo corrige.
 */

beforeEach(function () {
    // Martes 22 de diciembre, 07:05 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-22 07:05', 'America/La_Paz')->utc());

    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina']);
    $this->other = Organization::factory()->create(['name' => 'Otra Gestora']);
    $this->torres = Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    $this->jardines = Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Jardines del Valle', 'timezone' => 'America/La_Paz']);
    $this->manager = User::factory()->create();
    app(AddOrganizationManager::class)->handle($this->andina, $this->manager->email);
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->torres, $this->admin, CondominiumRole::Admin);
    $this->guard = User::factory()->create();
    app(AddMember::class)->handle($this->torres, $this->guard, CondominiumRole::Guard);

    $this->base = '/mi-administradora/'.$this->andina->id.'/personal';
    $this->asManager = fn () => $this->actingAs($this->manager);
    $this->asAdmin = fn () => $this->actingAs($this->admin)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id]);
    $this->asGuard = fn () => $this->actingAs($this->guard)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id]);

    $this->person = function (string $name, string $document, string $position = 'cleaning'): StaffMember {
        ($this->asManager)()->post($this->base, ['name' => $name, 'document_number' => $document, 'position' => $position])->assertSessionHasNoErrors();

        return StaffMember::query()->where('document_number', $document)->sole();
    };
    $this->assign = function (StaffMember $member, Condominium $condominium): StaffAssignment {
        ($this->asManager)()->post($this->base.'/'.$member->id.'/asignaciones', [
            'condominium_id' => $condominium->id, 'position' => $member->position->value, 'starts_on' => '2026-01-01',
        ])->assertSessionHasNoErrors();

        return StaffAssignment::forOrganization($this->andina->id)->where('staff_member_id', $member->id)->where('condominium_id', $condominium->id)->sole();
    };
    $this->shift = fn (StaffAssignment $assignment, string $from, string $to) => ($this->asManager)()->post(
        $this->base.'/'.$assignment->staff_member_id.'/asignaciones/'.$assignment->id.'/turnos',
        ['days' => [1, 2, 3, 4, 5, 6, 7], 'starts_at' => $from, 'ends_at' => $to, 'tolerance_minutes' => 10],
    )->assertSessionHasNoErrors();
    $this->credential = function (StaffMember $member): string {
        ($this->asManager)()->post($this->base.'/'.$member->id.'/credencial')->assertSessionHasNoErrors();

        return (string) $member->refresh()->credentialContent();
    };

    $this->rosa = ($this->person)('Rosa Mamani', '4821356');
    $this->juan = ($this->person)('Juan Quispe', '5632187', 'security');
    $this->lucia = ($this->person)('Lucía Flores', '7345921');
    ($this->shift)(($this->assign)($this->rosa, $this->torres), '07:00', '15:00');
    ($this->shift)(($this->assign)($this->juan, $this->torres), '22:00', '06:00');
    ($this->assign)($this->lucia, $this->jardines);
});

it('da la credencial, la reconoce en portería y la deja de reconocer al renovarla', function () {
    $content = ($this->credential)($this->rosa);
    expect($content)->toStartWith('condo-personal:')
        ->and($this->rosa->credential_hash)->toBe(hash('sha256', substr($content, strlen('condo-personal:'))));

    ($this->asManager)()->get($this->base.'/'.$this->rosa->id.'/credencial')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('organization/staff/credential')->where('member.name', 'Rosa Mamani')->where('qr', fn (string $qr) => str_starts_with($qr, 'data:image/svg+xml')));
    ($this->asManager)()->get($this->base.'/'.$this->rosa->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('credential.issued_at', fn (?string $at) => $at !== null)->missing('member.credential_token'));

    ($this->asGuard)()->postJson('/condominio/porteria/personal/buscar', ['credential' => $content])->assertOk()
        ->assertJsonPath('member.name', 'Rosa Mamani')->assertJsonPath('member.expected', ['07:00 a 15:00'])->assertJsonPath('member.last_kind', null);
    ($this->asGuard)()->postJson('/condominio/porteria/personal/buscar', ['credential' => 'cualquier cosa'])
        ->assertJsonValidationErrors(['credential' => 'Eso no es una credencial del personal.']);

    // Lucía trabaja en Jardines, no acá.
    $lucia = ($this->credential)($this->lucia);
    ($this->asGuard)()->postJson('/condominio/porteria/personal/buscar', ['credential' => $lucia])
        ->assertJsonValidationErrors(['credential' => 'Lucía Flores no trabaja hoy en este condominio.']);

    $fresh = ($this->credential)($this->rosa);
    ($this->asGuard)()->postJson('/condominio/porteria/personal/buscar', ['credential' => $content])
        ->assertJsonValidationErrors(['credential' => 'La credencial no es válida: puede que la hayan renovado.']);

    // Solo portería; la credencial solo la maneja la administradora.
    ($this->asAdmin)()->postJson('/condominio/porteria/personal/buscar', ['credential' => $fresh])->assertOk();
    $this->actingAs(User::factory()->create())->post($this->base.'/'.$this->rosa->id.'/credencial')->assertForbidden();
});

it('marca entrada y salida en portería, idempotente por client_uuid', function () {
    $uuid = (string) Str::uuid7();

    ($this->asGuard)()->postJson('/condominio/porteria/personal', ['staff_member_id' => $this->rosa->id, 'kind' => 'in', 'client_uuid' => $uuid])
        ->assertOk()->assertJsonPath('status', 'created');
    ($this->asGuard)()->postJson('/condominio/porteria/personal', ['staff_member_id' => $this->rosa->id, 'kind' => 'in', 'client_uuid' => $uuid])
        ->assertOk()->assertJsonPath('status', 'duplicate');
    ($this->asGuard)()->postJson('/condominio/porteria/personal', ['staff_member_id' => $this->lucia->id, 'kind' => 'in', 'client_uuid' => (string) Str::uuid7()])
        ->assertJsonValidationErrors(['staff_member_id' => 'Lucía Flores no trabaja en este condominio ese día.']);

    $mark = StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->sole();
    expect($mark)->condominium_id->toBe($this->torres->id)->method->value->toBe('gate')->recorded_by->toBe($this->guard->id);

    $rosa = ($this->credential)($this->rosa);
    ($this->asGuard)()->postJson('/condominio/porteria/personal/buscar', ['credential' => $rosa])
        ->assertJsonPath('member.last_kind', 'in');

    // Quien no registra visitas no marca.
    $owner = User::factory()->create();
    app(AddMember::class)->handle($this->torres, $owner, CondominiumRole::Owner);
    $this->actingAs($owner)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id])
        ->postJson('/condominio/porteria/personal', ['staff_member_id' => $this->rosa->id, 'kind' => 'out', 'client_uuid' => (string) Str::uuid7()])->assertForbidden();
});

it('trabaja sin conexión: el paquete reconoce la credencial y el lote se sincroniza', function () {
    ($this->credential)($this->rosa);
    ($this->credential)($this->lucia);

    $package = ($this->asGuard)()->getJson('/condominio/porteria/personal/paquete')->assertOk()->json();
    expect(collect($package['staff'])->pluck('name')->all())->toBe(['Juan Quispe', 'Rosa Mamani'])
        ->and(collect($package['staff'])->firstWhere('name', 'Rosa Mamani')['credential_hash'])->toBe($this->rosa->refresh()->credential_hash)
        ->and($package['staff'][0])->not->toHaveKey('credential_token');

    $in = (string) Str::uuid7();
    $items = [
        // Juan salió a las 06:02 de su turno de la noche anterior; la hora sin zona es la del condominio.
        ['client_uuid' => (string) Str::uuid7(), 'staff_member_id' => $this->juan->id, 'kind' => 'out', 'marked_at' => '2026-12-22 06:02'],
        ['client_uuid' => $in, 'staff_member_id' => $this->rosa->id, 'kind' => 'in', 'marked_at' => '2026-12-22T06:58:00-04:00'],
        ['client_uuid' => (string) Str::uuid7(), 'staff_member_id' => $this->rosa->id, 'kind' => 'in', 'marked_at' => '2026-12-18T07:00:00-04:00'],
        ['client_uuid' => (string) Str::uuid7(), 'staff_member_id' => $this->lucia->id, 'kind' => 'in', 'marked_at' => '2026-12-22T07:00:00-04:00'],
        ['client_uuid' => 'no-es-uuid', 'staff_member_id' => $this->rosa->id, 'kind' => 'in', 'marked_at' => '2026-12-22T07:00:00-04:00'],
    ];

    $results = ($this->asGuard)()->postJson('/condominio/porteria/personal/sincronizar', ['items' => $items])->assertOk()->json('items');
    expect(array_column($results, 'status'))->toBe(['created', 'created', 'rejected', 'rejected', 'rejected'])
        ->and($results[2]['errors']['marked_at'][0])->toBe('La marca es de hace más de 72 horas.');

    // Repetir el lote no duplica.
    $again = ($this->asGuard)()->postJson('/condominio/porteria/personal/sincronizar', ['items' => array_slice($items, 0, 2)])->json('items');
    expect(array_column($again, 'status'))->toBe(['duplicate', 'duplicate'])
        ->and(StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->count())->toBe(2)
        ->and(StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->where('client_uuid', $in)->sole()->marked_at->toIso8601String())->toBe('2026-12-22T10:58:00+00:00');
});

it('compara las marcas con los turnos y deja corregir con motivo', function () {
    StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->delete();
    $this->travelTo(CarbonImmutable::parse('2026-12-22 16:00', 'America/La_Paz')->utc());
    ($this->asGuard)()->postJson('/condominio/porteria/personal', ['staff_member_id' => $this->rosa->id, 'kind' => 'in', 'client_uuid' => (string) Str::uuid7()]);
    $wrong = StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->sole();

    // La marca de las 16:00 fue un error: se anula y se cargan a mano las de verdad.
    ($this->asAdmin)()->post('/condominio/personal/asistencia/'.$wrong->id.'/anular', ['reason' => ''])->assertSessionHasErrors('reason');
    ($this->asAdmin)()->post('/condominio/personal/asistencia/'.$wrong->id.'/anular', ['reason' => 'Marcó por error'])->assertSessionHasNoErrors();
    $manual = fn (string $kind, string $time, string $reason = 'Se olvidó la credencial') => ($this->asAdmin)()->post('/condominio/personal/asistencia', [
        'staff_member_id' => $this->rosa->id, 'kind' => $kind, 'date' => '2026-12-22', 'time' => $time, 'reason' => $reason,
    ]);
    $manual('in', '07:25')->assertSessionHasNoErrors();
    $manual('out', '14:30')->assertSessionHasNoErrors();
    $manual('out', '14:30', '')->assertSessionHasErrors('reason');
    $manual('out', '23:30')->assertSessionHasErrors(['time' => 'La hora no puede ser futura.']);

    expect(StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->count())->toBe(3)
        ->and($wrong->refresh())->voided_by->toBe($this->admin->id)->void_reason->toBe('Marcó por error');

    ($this->asAdmin)()->get('/condominio/personal/asistencia?dia=2026-12-22')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/staff/attendance')
            ->where('rows.0.name', 'Rosa Mamani')->where('rows.0.status', 'late')->where('rows.0.late_minutes', 25)
            ->where('rows.0.entry', '07:25')->where('rows.0.exit', '14:30')->where('rows.0.early', true)->where('rows.0.worked_minutes', 425)
            // Juan entra a las 22:00: todavía no llegó.
            ->where('rows.1.name', 'Juan Quispe')->where('rows.1.status', 'pending')
            ->has('marks', 3)->where('marks.0.voided', false)->where('marks.2.voided', true)
            ->where('can.manage', true));

    // El día anterior Juan no vino: ausente.
    ($this->asAdmin)()->get('/condominio/personal/asistencia?dia=2026-12-21')
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.name', 'Rosa Mamani')->where('rows.0.status', 'absent')
            ->where('rows.1.name', 'Juan Quispe')->where('rows.1.status', 'absent'));

    // Portería no ve ni corrige la asistencia.
    ($this->asGuard)()->get('/condominio/personal/asistencia')->assertForbidden();
    ($this->asGuard)()->post('/condominio/personal/asistencia', [])->assertForbidden();
});

it('deja marcar la propia con el QR del condominio a quien tiene la cuenta vinculada', function () {
    $rosaUser = User::factory()->create(['email' => 'rosa@example.test']);
    $this->actingAs($rosaUser)->get('/mi-asistencia')->assertForbidden();

    ($this->asManager)()->put($this->base.'/'.$this->rosa->id.'/cuenta', ['email' => 'nadie@example.test'])
        ->assertSessionHasErrors(['email' => 'No hay una cuenta con ese correo. La persona tiene que registrarse primero.']);
    ($this->asManager)()->put($this->base.'/'.$this->rosa->id.'/cuenta', ['email' => 'ROSA@example.test'])->assertSessionHasNoErrors();
    ($this->asManager)()->put($this->base.'/'.$this->lucia->id.'/cuenta', ['email' => 'rosa@example.test'])
        ->assertSessionHasErrors(['email' => 'Esa cuenta ya está vinculada a Rosa Mamani.']);
    expect($this->rosa->refresh()->user_id)->toBe($rosaUser->id);

    ($this->asAdmin)()->post('/condominio/personal/qr')->assertRedirect('/condominio/personal/qr');
    $code = StaffSiteCode::query()->withoutGlobalScope(CondominiumScope::class)->sole();
    expect($code->condominium_id)->toBe($this->torres->id)->and($code->content())->toStartWith('condo-sitio:');
    ($this->asAdmin)()->get('/condominio/personal/qr')->assertInertia(fn (Assert $page) => $page->component('condominium/staff/site-code')->where('qr', fn (?string $qr) => $qr !== null));

    $this->actingAs($rosaUser)->get('/mi-asistencia')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/own-attendance')->where('shifts.0.condominium', 'Torres del Sur')->where('suggested', 'in'));

    $this->actingAs($rosaUser)->post('/mi-asistencia', ['code' => 'condo-sitio:'.str_repeat('a', 43), 'kind' => 'in'])
        ->assertSessionHasErrors('code');
    $this->actingAs($rosaUser)->post('/mi-asistencia', ['code' => $code->content(), 'kind' => 'in'])->assertSessionHasNoErrors()->assertRedirect('/mi-asistencia');

    $mark = StaffAttendance::query()->withoutGlobalScope(CondominiumScope::class)->sole();
    expect($mark)->condominium_id->toBe($this->torres->id)->method->value->toBe('self')->recorded_by->toBe($rosaUser->id);
    $this->actingAs($rosaUser)->get('/mi-asistencia')->assertInertia(fn (Assert $page) => $page->where('suggested', 'out')->has('marks', 1));

    // El QR de Jardines no le sirve: no trabaja ahí. Renovado, el viejo tampoco.
    $old = $code->content();
    ($this->asAdmin)()->post('/condominio/personal/qr');
    $this->actingAs($rosaUser)->post('/mi-asistencia', ['code' => $old, 'kind' => 'out'])->assertSessionHasErrors('code');

    // Una cuenta de otra administradora no marca acá.
    $stranger = User::factory()->create();
    StaffMember::query()->forceCreate(['organization_id' => $this->other->id, 'user_id' => $stranger->id, 'name' => 'Ana Ríos', 'position' => 'cleaning', 'is_active' => true]);
    $this->actingAs($stranger)->post('/mi-asistencia', ['code' => $code->refresh()->content(), 'kind' => 'in'])
        ->assertSessionHasErrors(['code' => 'No sos parte del personal de este condominio.']);
});
