<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Staff\Enums\StaffAbsenceKind;
use App\Modules\Staff\Enums\StaffDocumentKind;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Notifications\StaffNotice;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * PE4 (PER-08, PER-09): el reporte de asistencia del período (condominio y administradora) y los
 * avisos de documentos por vencer y de turnos sin cubrir.
 */

beforeEach(function () {
    // Miércoles 23 de diciembre, 10:00 en La Paz.
    $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00', 'America/La_Paz')->utc());

    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina']);
    $this->torres = Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Torres del Sur', 'timezone' => 'America/La_Paz']);
    $this->manager = User::factory()->create();
    app(AddOrganizationManager::class)->handle($this->andina, $this->manager->email);
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->torres, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id]);
    };
    $this->admin = User::factory()->create();
    app(AddMember::class)->handle($this->torres, $this->admin, CondominiumRole::Admin);
    $this->asAdmin = fn () => $this->actingAs($this->admin)->withSession([ResolveCondominium::SESSION_KEY => $this->torres->id]);

    $base = '/mi-administradora/'.$this->andina->id.'/personal';
    $this->base = $base;
    $person = function (string $name, string $document, string $position, string $from, string $to) use ($base): StaffMember {
        $this->actingAs($this->manager)->post($base, ['name' => $name, 'document_number' => $document, 'position' => $position])->assertSessionHasNoErrors();
        $member = StaffMember::query()->where('document_number', $document)->sole();
        $this->actingAs($this->manager)->post($base.'/'.$member->id.'/asignaciones', ['condominium_id' => $this->torres->id, 'position' => $position, 'starts_on' => '2026-01-01'])->assertSessionHasNoErrors();
        $assignment = StaffAssignment::forOrganization($this->andina->id)->where('staff_member_id', $member->id)->sole();
        $this->actingAs($this->manager)->post($base.'/'.$member->id.'/asignaciones/'.$assignment->id.'/turnos', [
            'days' => [1, 2, 3, 4, 5, 6, 7], 'starts_at' => $from, 'ends_at' => $to, 'tolerance_minutes' => 10,
        ])->assertSessionHasNoErrors();

        return $member;
    };
    $this->rosa = $person('Rosa Mamani', '4821356', 'cleaning', '07:00', '15:00');
    $this->juan = $person('Juan Quispe', '5632187', 'security', '22:00', '06:00');

    $this->mark = function (StaffMember $member, string $kind, string $at): void {
        app(TenantContext::class)->run($this->torres->id, function () use ($member, $kind, $at): void {
            $mark = new StaffAttendance(['kind' => $kind, 'marked_at' => CarbonImmutable::parse($at, 'America/La_Paz')->utc(), 'method' => 'gate']);
            $mark->forceFill(['staff_member_id' => $member->id, 'organization_id' => $this->andina->id])->save();
        });
    };
});

it('resume la asistencia del período: por persona solo para la administración, sin nombres para el directorio', function () {
    // Rosa: el 21 puntual, el 22 tarde y salió antes. Juan no vino ninguna noche.
    ($this->mark)($this->rosa, 'in', '2026-12-21 06:58');
    ($this->mark)($this->rosa, 'out', '2026-12-21 15:00');
    ($this->mark)($this->rosa, 'in', '2026-12-22 07:20');
    ($this->mark)($this->rosa, 'out', '2026-12-22 14:30');

    ($this->asAdmin)()->get('/condominio/personal/reporte?desde=2026-12-21&hasta=2026-12-22')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/staff/report')
            ->where('from', '2026-12-21')->where('to', '2026-12-22')
            ->where('totals', ['shifts' => 4, 'covered' => 2, 'present' => 1, 'late' => 1, 'absent' => 2, 'excused' => 0, 'early' => 1, 'late_minutes' => 20, 'worked_minutes' => 482 + 430])
            ->where('people.0.name', 'Juan Quispe')->where('people.0.absent', 2)
            ->where('people.1.name', 'Rosa Mamani')->where('people.1.covered', 2)
            ->where('positions.0.position_label', 'Guardia')->where('positions.1.position_label', 'Limpieza')
            ->where('days', [
                ['date' => '2026-12-21', 'shifts' => 2, 'covered' => 1, 'uncovered' => 1],
                ['date' => '2026-12-22', 'shifts' => 2, 'covered' => 1, 'uncovered' => 1],
            ]));

    ($this->as)(CondominiumRole::Board)->get('/condominio/personal/reporte?desde=2026-12-21&hasta=2026-12-22')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('people', null)->where('totals.shifts', 4)->has('positions', 2));
    ($this->as)(CondominiumRole::Guard)->get('/condominio/personal/reporte')->assertForbidden();

    // Hoy a las 10: Rosa no marcó (ausente); el turno de Juan todavía no empezó y no cuenta. Sin
    // período, va del 1.º del mes a hoy; nunca después de hoy ni más de 62 días.
    ($this->asAdmin)()->get('/condominio/personal/reporte?hasta=2027-01-31')
        ->assertInertia(fn (Assert $page) => $page->where('from', '2026-12-01')->where('to', '2026-12-23')
            ->where('days.22', ['date' => '2026-12-23', 'shifts' => 1, 'covered' => 0, 'uncovered' => 1]));
    ($this->asAdmin)()->get('/condominio/personal/reporte?desde=2026-01-01')
        ->assertInertia(fn (Assert $page) => $page->where('from', '2026-10-23'));
});

it('muestra a la administradora la cobertura de hoy y el período por condominio y persona', function () {
    ($this->mark)($this->rosa, 'in', '2026-12-22 06:55');
    ($this->mark)($this->rosa, 'out', '2026-12-22 15:05');

    $this->actingAs($this->manager)->get('/mi-administradora/asistencia')->assertRedirect($this->base.'/reporte');
    $this->actingAs($this->manager)->get($this->base.'/reporte?desde=2026-12-22&hasta=2026-12-23')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('organization/staff/report')
            ->where('condominiums.0.name', 'Torres del Sur')
            ->where('condominiums.0.today.shifts', 2)->where('condominiums.0.today.pending', 1)
            ->where('condominiums.0.today.uncovered.0.name', 'Rosa Mamani')->where('condominiums.0.today.uncovered.0.status', 'absent')
            ->where('condominiums.0.totals.shifts', 3)->where('condominiums.0.totals.covered', 1)
            ->where('people.1.name', 'Rosa Mamani')->where('people.1.condominium', 'Torres del Sur')->where('people.1.worked_minutes', 490));

    ($this->asAdmin)()->get($this->base.'/reporte')->assertForbidden();

    // En el panel de la administración.
    $indicator = collect(($this->asAdmin)()->get('/dashboard')->viewData('page')['props']['indicators'])
        ->flatMap(fn (array $group) => $group['items'])->firstWhere('key', 'staff_uncovered_today');
    expect($indicator)->toMatchArray(['value' => 1, 'tone' => 'danger', 'hint' => '0 de 2 cubiertos']);
});

it('avisa a la administradora de los documentos por vencer, una vez por vencimiento', function () {
    Notification::fake();
    $document = fn (StaffMember $member, string $title, string $expires) => StaffDocument::query()->forceCreate([
        'staff_member_id' => $member->id, 'kind' => StaffDocumentKind::Contract, 'title' => $title, 'expires_on' => $expires,
        'file_path' => 'x.pdf', 'file_name' => 'x.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10,
    ]);
    $document($this->rosa, 'Contrato 2026', '2027-01-10');
    $document($this->juan, 'Antecedentes', '2026-12-01');
    $late = $document($this->juan, 'Certificado', '2027-03-01');
    $inactive = $this->juan->replicate()->forceFill(['document_number' => '1111111', 'is_active' => false]);
    $inactive->save();
    $document($inactive, 'Contrato viejo', '2026-12-30');

    $this->artisan('personal:avisar-documentos')->assertSuccessful();

    Notification::assertSentTo($this->manager, StaffNotice::class, fn (StaffNotice $notice) => $notice->lines === [
        'Antecedentes de Juan Quispe venció el 01/12/2026.',
        'Contrato 2026 de Rosa Mamani vence el 10/01/2027.',
        'Renovalos y subí el nuevo en la ficha de cada persona.',
    ]);
    Notification::assertSentTimes(StaffNotice::class, 1);

    // Otra vez no repite; si cambian la fecha y entra en el plazo, avisa de nuevo.
    $this->artisan('personal:avisar-documentos');
    Notification::assertSentTimes(StaffNotice::class, 1);
    $late->forceFill(['expires_on' => '2027-01-05'])->save();
    $this->artisan('personal:avisar-documentos');
    Notification::assertSentTimes(StaffNotice::class, 2);
});

it('avisa de los turnos sin cubrir a la administración y a la administradora, una vez por turno', function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-23 07:05', 'America/La_Paz')->utc());
    $this->artisan('personal:avisar-turnos')->assertSuccessful();
    Notification::assertNothingSent();

    // Pasó la tolerancia y Rosa no marcó.
    $this->travelTo(CarbonImmutable::parse('2026-12-23 07:15', 'America/La_Paz')->utc());
    $this->artisan('personal:avisar-turnos');
    Notification::assertSentTo([$this->admin, $this->manager], StaffNotice::class, fn (StaffNotice $notice) => $notice->subject === 'Torres del Sur: turnos sin cubrir'
        && $notice->lines === ['Rosa Mamani no marcó la entrada del turno de 07:00 a 15:00.']);
    Notification::assertSentTimes(StaffNotice::class, 2);

    $this->artisan('personal:avisar-turnos');
    Notification::assertSentTimes(StaffNotice::class, 2);

    // Juan falta hoy y nadie lo cubre: avisa una hora antes de su turno de las 22.
    $this->actingAs($this->manager)->post($this->base.'/'.$this->juan->id.'/ausencias', [
        'kind' => StaffAbsenceKind::Sick->value, 'starts_on' => '2026-12-23', 'ends_on' => '2026-12-23',
    ])->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-12-23 20:30', 'America/La_Paz')->utc());
    $this->artisan('personal:avisar-turnos');
    Notification::assertSentTimes(StaffNotice::class, 2);
    $this->travelTo(CarbonImmutable::parse('2026-12-23 21:01', 'America/La_Paz')->utc());
    $this->artisan('personal:avisar-turnos');
    Notification::assertSentTo($this->admin, StaffNotice::class, fn (StaffNotice $notice) => $notice->lines === ['Juan Quispe falta (baja médica) y nadie cubre su turno de 22:00 a 06:00.']);
    Notification::assertSentTimes(StaffNotice::class, 4);
});
