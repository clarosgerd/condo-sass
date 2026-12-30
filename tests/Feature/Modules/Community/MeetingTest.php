<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Community\Actions\ProcessMeetings;
use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MeetingAttendance;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Notifications\MeetingNotice;
use App\Modules\Community\Support\MeetingMinutesPdf;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * MT1 (COM-04): reuniones. La administración y el directorio las convocan (con el permiso de las
 * votaciones); los convocados entran con «Unirme», que registra la asistencia; la administración la
 * corrige y cierra la reunión con el acta, que queda en Documentos.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-26 10:00', 'America/La_Paz')->utc());
    $this->a = Condominium::factory()->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->a->id, $callback);
    $this->member = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $user;
    };
    $this->resident = function (Unit $unit, string $name, string $relation = 'owner') {
        $user = ($this->in)(fn () => app(AddResident::class)->handle($unit, ['name' => $name, 'email' => Str::slug($name).'@example.test', 'relation' => $relation, 'is_primary' => $relation === 'owner']))->user;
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
    $this->board = ($this->member)(CondominiumRole::Board);
    $this->guard = ($this->member)(CondominiumRole::Guard);
    [$this->a101, $this->a102, $this->a103] = ($this->in)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '0.50000']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '0.30000']),
        Unit::factory()->create(['code' => 'A-103', 'aliquot' => '0.20000']),
    ]);
    $this->rosa = ($this->resident)($this->a101, 'Rosa Vecina');
    $this->juan = ($this->resident)($this->a102, 'Juan Vecino');
    $this->ana = ($this->resident)($this->a103, 'Ana Vecina');
    $this->leo = ($this->resident)($this->a101, 'Leo Inquilino', 'tenant');
    $this->link = 'https://meet.google.com/abc-defg-hij';
    $this->fields = fn (array $overrides = []): array => [
        'title' => 'Asamblea ordinaria',
        'agenda' => "Informe de la administración\nPintura de la fachada",
        'audience' => 'owners',
        'modality' => 'virtual',
        'starts_at' => '2026-12-28T19:00',
        'duration_minutes' => 90,
        'link' => $this->link,
        'quorum_basis' => 'aliquot',
        'quorum_percent' => 50,
        ...$overrides,
    ];
    $this->draft = function (User $by, array $overrides = []): Meeting {
        ($this->login)($by)->post('/condominio/reuniones', ($this->fields)($overrides))->assertRedirect()->assertSessionHasNoErrors();

        return ($this->in)(fn () => Meeting::query()->latest('id')->firstOrFail());
    };
    $this->called = function (array $overrides = []): Meeting {
        $meeting = ($this->draft)($this->admin, $overrides);
        ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/convocar")->assertRedirect()->assertSessionHasNoErrors();

        return ($this->in)(fn () => $meeting->fresh());
    };
    $this->detail = function (User $user, Meeting $meeting): array {
        $props = [];
        ($this->login)($user)->get("/condominio/reuniones/{$meeting->id}")->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $props = $page->toArray()['props']['meeting'];
            });

        return $props;
    };
    $this->atMeeting = fn () => $this->travelTo(CarbonImmutable::parse('2026-12-28 19:05', 'America/La_Paz')->utc());
});

it('el directorio arma la asamblea; al convocarla avisa a los propietarios', function () {
    $meeting = ($this->draft)($this->board);
    expect($meeting->status)->toBe(MeetingStatus::Draft)
        ->and($meeting->starts_at->toIso8601String())->toBe('2026-12-28T23:00:00+00:00')
        ->and($meeting->agendaItems())->toBe(['Informe de la administración', 'Pintura de la fachada']);

    // Los borradores no los ven los residentes.
    ($this->login)($this->rosa)->get("/condominio/reuniones/{$meeting->id}")->assertForbidden();

    ($this->login)($this->board)->post("/condominio/reuniones/{$meeting->id}/convocar")->assertRedirect()->assertSessionHasNoErrors();
    $meeting = ($this->in)(fn () => $meeting->fresh());
    expect($meeting->status)->toBe(MeetingStatus::Called)
        ->and($meeting->eligible_count)->toBe(3)
        ->and((float) $meeting->eligible_weight)->toBe(1.0);

    Notification::assertSentTo([$this->rosa, $this->juan, $this->ana], MeetingNotice::class, fn (MeetingNotice $notice) => $notice->kind === MeetingNotice::CALLED && $notice->when === '28/12/2026 19:00');
    Notification::assertNotSentTo([$this->leo, $this->admin], MeetingNotice::class);

    // El link no se muestra: se entra con «Unirme».
    $detail = ($this->detail)($this->rosa, $meeting);
    expect($detail)->not->toHaveKey('link')
        ->and($detail['mine'])->toBe(['invited' => true, 'units' => [['id' => $this->a101->id, 'code' => 'A-101', 'present' => false]], 'present' => false])
        ->and($detail['joinable'])->toBeFalse()
        ->and($detail['attendance']['list'])->toBeNull();
});

it('para convocar pide fecha con una hora de margen, orden del día y el link o el lugar', function () {
    $meeting = ($this->draft)($this->admin, ['agenda' => '', 'link' => '', 'starts_at' => '']);
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/convocar")
        ->assertSessionHasErrors(['starts_at' => 'Poné la fecha y hora.', 'agenda' => 'Poné el orden del día.', 'link' => 'Poné el link de la sala (Meet, Zoom o Jitsi).']);

    ($this->login)($this->admin)->put("/condominio/reuniones/{$meeting->id}", ($this->fields)(['modality' => 'hybrid', 'starts_at' => '2026-12-26T10:30']))->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/convocar")
        ->assertSessionHasErrors(['location' => 'Poné el lugar.']);

    ($this->login)($this->admin)->put("/condominio/reuniones/{$meeting->id}", ($this->fields)(['modality' => 'hybrid', 'location' => 'Salón', 'starts_at' => '2026-12-26T10:30']))->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/convocar")
        ->assertSessionHasErrors(['meeting' => 'Poné la fecha al menos una hora después de ahora.']);

    ($this->login)($this->admin)->put("/condominio/reuniones/{$meeting->id}", ($this->fields)(['link' => 'http://inseguro.test/sala']))->assertSessionHasErrors('link');
});

it('«Unirme» marca presente la vivienda y lleva a la sala; el inquilino entra sin contar', function () {
    $meeting = ($this->called)();

    ($this->login)($this->rosa)->post("/condominio/reuniones/{$meeting->id}/unirme")
        ->assertSessionHasErrors(['meeting' => 'Se puede entrar desde media hora antes del inicio hasta una hora después del final.']);

    ($this->atMeeting)();
    ($this->login)($this->rosa)->post("/condominio/reuniones/{$meeting->id}/unirme")->assertRedirect($this->link);
    ($this->login)($this->rosa)->post("/condominio/reuniones/{$meeting->id}/unirme")->assertRedirect($this->link);
    ($this->login)($this->leo)->post("/condominio/reuniones/{$meeting->id}/unirme")->assertRedirect($this->link);

    // El inquilino entra a mirar, pero en una asamblea cuenta la vivienda: una sola vez.
    $rows = ($this->in)(fn () => MeetingAttendance::query()->get());
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->unit_id)->toBe($this->a101->id)
        ->and($rows[0]->source)->toBe(MeetingAttendance::JOINED)
        ->and($rows[0]->marked_by)->toBe($this->rosa->id);

    $attendance = ($this->detail)($this->admin, $meeting)['attendance'];
    expect($attendance['present'])->toBe(1)
        ->and($attendance['units_percent'])->toEqual(33.33)
        ->and($attendance['aliquot_percent'])->toEqual(50)
        ->and($attendance['quorum_reached'])->toBeTrue();

    // Pasada una hora del final, ya no.
    $this->travelTo(CarbonImmutable::parse('2026-12-28 21:31', 'America/La_Paz')->utc());
    ($this->login)($this->juan)->post("/condominio/reuniones/{$meeting->id}/unirme")->assertSessionHasErrors('meeting');
});

it('la administración corrige la asistencia: presentes, poderes y sacar', function () {
    $meeting = ($this->called)(['quorum_basis' => 'units', 'quorum_percent' => 60]);
    ($this->atMeeting)();

    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/asistencia", ['unit_id' => $this->a102->id])->assertRedirect()->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/asistencia", ['unit_id' => $this->a103->id, 'proxy' => 'Carla Apoderada'])->assertSessionHasNoErrors();
    ($this->login)($this->rosa)->post("/condominio/reuniones/{$meeting->id}/asistencia", ['unit_id' => $this->a101->id])->assertForbidden();

    $attendance = ($this->detail)($this->admin, $meeting)['attendance'];
    expect($attendance['present'])->toBe(2)
        ->and($attendance['quorum_reached'])->toBeTrue()
        ->and(collect($attendance['list'])->firstWhere('label', 'A-103'))->toMatchArray(['present' => true, 'source' => 'manual', 'proxy' => 'Carla Apoderada']);

    $row = ($this->in)(fn () => MeetingAttendance::query()->where('unit_id', $this->a103->id)->firstOrFail());
    ($this->login)($this->admin)->delete("/condominio/reuniones/{$meeting->id}/asistencia/{$row->id}")->assertRedirect();

    expect(($this->detail)($this->admin, $meeting)['attendance'])->toMatchArray(['present' => 1, 'quorum_reached' => false]);
});

it('se cierra con el acta: PDF en Documentos con la asistencia y las votaciones, y aviso a los convocados', function () {
    $meeting = ($this->called)();

    // Una votación de la reunión, abierta.
    ($this->login)($this->admin)->post('/condominio/votaciones', [
        'title' => '¿Pintamos la fachada?', 'mode' => 'aliquot', 'closes_at' => '2026-12-28T20:00',
        'options' => ['Sí', 'No'], 'meeting_id' => $meeting->id,
    ])->assertSessionHasNoErrors();
    $poll = ($this->in)(fn () => Poll::query()->latest('id')->firstOrFail());
    expect($poll->meeting_id)->toBe($meeting->id);
    ($this->login)($this->admin)->post("/condominio/votaciones/{$poll->id}/abrir")->assertSessionHasNoErrors();

    // Antes de empezar no hay acta.
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/acta", ['minutes' => 'Se aprobó.'])
        ->assertSessionHasErrors(['meeting' => 'El acta se escribe cuando empezó la reunión.']);

    ($this->atMeeting)();
    ($this->login)($this->rosa)->post("/condominio/reuniones/{$meeting->id}/unirme");
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/asistencia", ['unit_id' => $this->a102->id, 'proxy' => 'Carla Apoderada']);
    ($this->login)($this->rosa)->post("/condominio/votaciones/{$poll->id}/votar", ['option_id' => ($this->in)(fn () => $poll->options()->where('label', 'Sí')->value('id'))]);

    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/acta", ['minutes' => 'Se aprobó.'])
        ->assertSessionHasErrors(['meeting' => 'Cerrá primero las votaciones de la reunión que siguen abiertas.']);
    ($this->login)($this->admin)->post("/condominio/votaciones/{$poll->id}/cerrar")->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/acta", ['minutes' => ''])->assertSessionHasErrors('minutes');

    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/acta", ['minutes' => "1. Informe: aprobado.\n2. Fachada: se pinta en marzo."])
        ->assertRedirect()->assertSessionHasNoErrors();

    $meeting = ($this->in)(fn () => $meeting->fresh());
    expect($meeting->status)->toBe(MeetingStatus::Closed)
        ->and($meeting->summary['attendance'])->toMatchArray(['present' => 2, 'eligible' => 3, 'aliquot_percent' => 80.0, 'quorum_reached' => true])
        ->and($meeting->summary['attendance']['list'])->toBe([
            ['label' => 'A-101', 'proxy' => null, 'joined' => true],
            ['label' => 'A-102', 'proxy' => 'Carla Apoderada', 'joined' => false],
        ])
        ->and($meeting->summary['polls'][0])->toMatchArray(['title' => '¿Pintamos la fachada?', 'participation' => 50.0]);

    $document = ($this->in)(fn () => Document::query()->findOrFail($meeting->document_id));
    expect($document->category)->toBe(DocumentCategory::Minutes)
        ->and($document->roles)->toEqualCanonicalizing(['owner', 'board'])
        ->and($document->mime_type)->toBe('application/pdf');
    Storage::disk('local')->assertExists($document->file_path);

    Notification::assertSentTo($this->juan, MeetingNotice::class, fn (MeetingNotice $notice) => $notice->kind === MeetingNotice::MINUTES);

    // El propietario ve el acta y la baja; ya no se cambia la asistencia.
    $detail = ($this->detail)($this->juan, $meeting);
    expect($detail['minutes'])->toContain('se pinta en marzo')
        ->and($detail['document_id'])->toBe($document->id)
        ->and($detail['attendance'])->toMatchArray(['present' => 2, 'list' => null]);
    ($this->login)($this->juan)->get("/condominio/documentos/{$document->id}/descargar")->assertOk();
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/asistencia", ['unit_id' => $this->a103->id])->assertForbidden();

    // El PDF tiene lo que importa y no el link.
    $html = ($this->in)(fn () => view('community::meetings.minutes', MeetingMinutesPdf::viewData($meeting))->render());
    expect($html)->toContain('Asamblea ordinaria')->toContain('Con poder a Carla Apoderada')->toContain('Hubo quórum')
        ->toContain('¿Pintamos la fachada?')->not->toContain($this->link);
});

it('la reunión informativa convoca a todos los residentes y cuenta a cada persona', function () {
    $meeting = ($this->called)(['audience' => 'residents', 'modality' => 'hybrid', 'location' => 'Salón']);
    expect($meeting->eligible_count)->toBe(4)->and($meeting->quorum_percent)->toBeNull();
    Notification::assertSentTo([$this->rosa, $this->leo], MeetingNotice::class);

    ($this->atMeeting)();
    ($this->login)($this->leo)->post("/condominio/reuniones/{$meeting->id}/unirme")->assertRedirect($this->link);
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/asistencia", ['user_id' => $this->ana->id])->assertSessionHasNoErrors();
    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/asistencia", ['user_id' => $this->guard->id])->assertSessionHasErrors(['user_id' => 'Esa persona no está convocada.']);

    $attendance = ($this->detail)($this->admin, $meeting)['attendance'];
    expect($attendance['present'])->toBe(2)
        ->and($attendance['aliquot_percent'])->toBeNull()
        ->and($attendance['quorum_reached'])->toBeNull()
        ->and(collect($attendance['list'])->where('present', true)->pluck('label')->all())->toBe(['Ana Vecina', 'Leo Inquilino']);
});

it('recuerda el día antes una sola vez, de día, y avisa si se cancela o se mueve', function () {
    $meeting = ($this->called)();
    Notification::fake();

    // Faltan más de 24 h: nada.
    expect(($this->in)(fn () => app(ProcessMeetings::class)->handle()))->toBe(0);

    // A las 22 de la víspera tampoco: de noche no.
    $this->travelTo(CarbonImmutable::parse('2026-12-27 22:00', 'America/La_Paz')->utc());
    expect(($this->in)(fn () => app(ProcessMeetings::class)->handle()))->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-28 08:30', 'America/La_Paz')->utc());
    expect(($this->in)(fn () => app(ProcessMeetings::class)->handle()))->toBe(3)
        ->and(($this->in)(fn () => app(ProcessMeetings::class)->handle()))->toBe(0);
    Notification::assertSentTo($this->rosa, MeetingNotice::class, fn (MeetingNotice $notice) => $notice->kind === MeetingNotice::REMINDER);

    // Si se mueve, se avisa de nuevo y vuelve a salir el recordatorio.
    ($this->login)($this->admin)->put("/condominio/reuniones/{$meeting->id}", ($this->fields)(['starts_at' => '2026-12-29T19:00']))->assertSessionHasNoErrors();
    expect(($this->in)(fn () => $meeting->fresh()->reminded_at))->toBeNull();
    Notification::assertSentTo($this->rosa, MeetingNotice::class, fn (MeetingNotice $notice) => $notice->kind === MeetingNotice::CALLED && $notice->when === '29/12/2026 19:00');
    ($this->login)($this->admin)->put("/condominio/reuniones/{$meeting->id}", ($this->fields)(['audience' => 'residents']))
        ->assertSessionHasErrors(['audience' => 'Ya está convocada: no se cambia a quién se convoca.']);

    ($this->login)($this->admin)->post("/condominio/reuniones/{$meeting->id}/cancelar")->assertRedirect();
    expect(($this->in)(fn () => $meeting->fresh()->status))->toBe(MeetingStatus::Cancelled);
    Notification::assertSentTo($this->juan, MeetingNotice::class, fn (MeetingNotice $notice) => $notice->kind === MeetingNotice::CANCELLED);
    ($this->login)($this->rosa)->get("/condominio/reuniones/{$meeting->id}")->assertForbidden();
});

it('portería no ve las reuniones y una votación no se ata a una reunión cerrada', function () {
    ($this->login)($this->guard)->get('/condominio/reuniones')->assertForbidden();
    ($this->login)($this->rosa)->post('/condominio/reuniones', ($this->fields)())->assertForbidden();

    $meeting = ($this->called)();
    ($this->in)(fn () => $meeting->forceFill(['status' => MeetingStatus::Cancelled, 'cancelled_at' => now()])->save());

    ($this->login)($this->admin)->post('/condominio/votaciones', [
        'title' => 'Otra', 'mode' => 'units', 'closes_at' => '2026-12-28T20:00', 'options' => ['Sí', 'No'], 'meeting_id' => $meeting->id,
    ])->assertSessionHasErrors(['meeting_id' => 'Esa reunión ya terminó o no existe.']);
});

it('la app lista las reuniones sin el link y lo da al entrar', function () {
    $meeting = ($this->called)();

    ($this->api)($this->rosa, 'GET', 'meetings')->assertOk()
        ->assertJsonPath('data.0.id', $meeting->id)
        ->assertJsonPath('data.0.invited', true)
        ->assertJsonMissingPath('data.0.link');
    ($this->api)($this->rosa, 'GET', "meetings/{$meeting->id}")->assertOk()
        ->assertJsonPath('data.agenda', ['Informe de la administración', 'Pintura de la fachada'])
        ->assertJsonMissingPath('data.link');
    ($this->api)($this->rosa, 'POST', "meetings/{$meeting->id}/join")->assertUnprocessable();

    ($this->atMeeting)();
    ($this->api)($this->rosa, 'POST', "meetings/{$meeting->id}/join")->assertOk()->assertJsonPath('data.link', $this->link);
    expect(($this->in)(fn () => MeetingAttendance::query()->where('unit_id', $this->a101->id)->exists()))->toBeTrue();
});
