<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Support\Enums\TicketStatus;
use App\Modules\Support\Models\SupportAttachment;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Notifications\SupportInboxNotice;
use App\Modules\Support\Notifications\SupportReplyNotice;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * SP1 (PLT-08): la administradora le escribe al soporte de la plataforma, con capturas; el superadmin
 * responde desde su panel. Los residentes no escriben: hablan con su administración.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    config(['support.email' => 'soporte@plataforma.test']);

    $this->superadmin = User::factory()->superadmin()->create();
    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina']);
    $this->cusi = Organization::factory()->create(['name' => 'Cusi Administraciones']);
    $this->condominium = Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Torres del Sol']);
    $this->other = Condominium::factory()->create(['organization_id' => $this->cusi->id]);

    $this->rosa = User::factory()->create(['name' => 'Rosa Quispe', 'email' => 'rosa@demo.test']);
    app(AddOrganizationManager::class)->handle($this->andina, 'rosa@demo.test');
    $this->admin = User::factory()->create(['name' => 'Luis Mamani']);
    app(AddMember::class)->handle($this->condominium, $this->admin, CondominiumRole::Admin);
    $this->owner = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->owner, CondominiumRole::Owner);
    $this->guard = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $this->guard, CondominiumRole::Guard);
    $this->stranger = User::factory()->create(['email' => 'eva@demo.test']);
    app(AddOrganizationManager::class)->handle($this->cusi, 'eva@demo.test');

    $this->open = function (User $user, array $data = [], ?int $condominium = null) {
        $request = $this->actingAs($user);

        if ($condominium !== null) {
            $request = $request->withSession([ResolveCondominium::SESSION_KEY => $condominium]);
        }

        return $request->withHeader('User-Agent', 'Navegador de prueba')->post('/soporte', $data + [
            'organization_id' => $this->andina->id,
            'kind' => 'bug',
            'priority' => 'high',
            'subject' => 'No puedo emitir las expensas',
            'body' => "Toco «Emitir» y aparece un error.\nPasa desde ayer.",
            'page_url' => '/condominio/expensas',
        ]);
    };
});

it('la administradora abre un pedido con capturas y le llega al buzón de soporte', function () {
    ($this->open)($this->admin, ['attachments' => [
        UploadedFile::fake()->image('error.png'),
        UploadedFile::fake()->create('detalle.pdf', 120, 'application/pdf'),
    ]], $this->condominium->id)->assertRedirect();

    $ticket = SupportTicket::query()->sole();
    expect($ticket->organization_id)->toBe($this->andina->id)
        ->and($ticket->source_condominium_id)->toBe($this->condominium->id)
        ->and($ticket->opened_by)->toBe($this->admin->id)
        ->and($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->page_url)->toBe('/condominio/expensas')
        ->and($ticket->user_agent)->toBe('Navegador de prueba');

    $attachments = SupportAttachment::query()->orderBy('id')->get();
    expect($attachments->pluck('name')->all())->toBe(['error.png', 'detalle.pdf']);
    Storage::disk('local')->assertExists($attachments->pluck('path')->all());

    Notification::assertSentOnDemand(SupportInboxNotice::class, function (SupportInboxNotice $notice, array $channels, AnonymousNotifiable $notifiable) use ($ticket) {
        return $notifiable->routes['mail'] === 'soporte@plataforma.test'
            && $notice->ticketId === $ticket->id && $notice->event === SupportInboxNotice::OPENED
            && $notice->organization === 'Gestora Andina' && $notice->attachments === 2;
    });

    // La página y el navegador los ve solo el soporte.
    // Rosa no es miembro del condominio: lo ve por la administradora.
    $this->actingAs($this->rosa)->get("/soporte/{$ticket->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('support/show')
        ->where('ticket.subject', 'No puedo emitir las expensas')->where('ticket.condominium', 'Torres del Sol')
        ->where('ticket.page_url', null)->where('ticket.user_agent', null)
        ->has('ticket.messages', 1)->has('ticket.messages.0.attachments', 2));
});

it('escriben quienes responden por la administradora y sus administradores, no los residentes', function () {
    ($this->open)($this->admin, [], $this->condominium->id)->assertRedirect();
    $ticket = SupportTicket::query()->sole();

    // Rosa lo ve aunque lo abrió otro de su administradora.
    $this->actingAs($this->rosa)->get('/soporte')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('support/index')->has('tickets', 1)->where('tickets.0.opened_by', 'Luis Mamani'));

    foreach ([$this->owner, $this->guard] as $user) {
        $this->actingAs($user)->get('/soporte')->assertForbidden();
        $this->get('/soporte/nuevo')->assertForbidden();
        $this->post('/soporte', [])->assertForbidden();
        $this->get("/soporte/{$ticket->id}")->assertForbidden();
    }

    // La de otra administradora no lo ve, ni puede escribir por Andina.
    $this->actingAs($this->stranger)->get("/soporte/{$ticket->id}")->assertForbidden();
    $this->post("/soporte/{$ticket->id}/mensajes", ['body' => 'Hola'])->assertForbidden();
    $this->actingAs($this->stranger)->get('/soporte')->assertOk()->assertInertia(fn (Assert $page) => $page->has('tickets', 0));
    ($this->open)($this->stranger)->assertSessionHasErrors('organization_id');

    // Y sin plataforma: el panel de soporte es del superadmin.
    $this->actingAs($this->rosa)->get('/plataforma/soporte')->assertForbidden();
    $this->get("/plataforma/soporte/{$ticket->id}")->assertForbidden();
});

it('no guarda el condominio si es de otra administradora, ni acepta más de tres adjuntos o un ejecutable', function () {
    ($this->open)($this->stranger, ['organization_id' => $this->cusi->id], $this->condominium->id)->assertRedirect();
    expect(SupportTicket::query()->sole()->source_condominium_id)->toBeNull();

    ($this->open)($this->rosa, ['attachments' => array_map(fn (int $i) => UploadedFile::fake()->image("c{$i}.png"), range(1, 4))])
        ->assertSessionHasErrors('attachments');
    ($this->open)($this->rosa, ['attachments' => [UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream')]])
        ->assertSessionHasErrors('attachments.0');
    ($this->open)($this->rosa, ['attachments' => [UploadedFile::fake()->create('grande.pdf', 6000, 'application/pdf')]])
        ->assertSessionHasErrors('attachments.0');

    expect(SupportTicket::query()->count())->toBe(1);
});

it('el soporte responde, pasa a en curso y le avisa a quienes escribieron', function () {
    ($this->open)($this->rosa)->assertRedirect();
    $ticket = SupportTicket::query()->sole();
    $this->actingAs($this->admin)->post("/soporte/{$ticket->id}/mensajes", ['body' => 'Yo tampoco puedo.'])->assertRedirect();
    Notification::assertSentOnDemandTimes(SupportInboxNotice::class, 2);

    $this->actingAs($this->superadmin)->get('/plataforma/soporte')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('platform/support/index')->has('tickets', 1)
        ->where('tickets.0.waiting', true)->where('counts.open', 1)->where('inbox', true));

    $this->post("/plataforma/soporte/{$ticket->id}/mensajes", [
        'body' => 'Ya lo arreglamos, probá de nuevo.',
        'attachments' => [UploadedFile::fake()->image('listo.png')],
    ])->assertRedirect();

    $ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::InProgress)->and($ticket->last_from_platform)->toBeTrue();
    Notification::assertSentTo([$this->rosa, $this->admin], SupportReplyNotice::class, fn (SupportReplyNotice $notice) => $notice->event === SupportReplyNotice::REPLIED);
    Notification::assertNotSentTo($this->superadmin, SupportReplyNotice::class);

    $this->get("/plataforma/soporte/{$ticket->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('platform/support/show')
        ->where('ticket.page_url', '/condominio/expensas')->where('ticket.user_agent', 'Navegador de prueba')
        ->where('ticket.opener_email', 'rosa@demo.test')->where('ticket.messages.2.author', $this->superadmin->name));

    // A la administradora le llega firmado «Soporte», y le toca a ella.
    $this->actingAs($this->rosa)->get("/soporte/{$ticket->id}")->assertInertia(fn (Assert $page) => $page
        ->where('ticket.messages.2.author', 'Soporte')->where('ticket.waiting', true));

    $attachment = SupportAttachment::query()->latest('id')->firstOrFail();
    $this->get("/soporte/{$ticket->id}/adjuntos/{$attachment->id}")->assertOk()->assertDownload('listo.png');
    $this->actingAs($this->superadmin)->get("/plataforma/soporte/{$ticket->id}/adjuntos/{$attachment->id}")->assertOk();
    $this->actingAs($this->stranger)->get("/soporte/{$ticket->id}/adjuntos/{$attachment->id}")->assertForbidden();
});

it('resuelto avisa una vez, y si la administradora vuelve a escribir se reabre', function () {
    ($this->open)($this->rosa)->assertRedirect();
    $ticket = SupportTicket::query()->sole();

    $this->actingAs($this->superadmin)->put("/plataforma/soporte/{$ticket->id}", ['status' => 'resolved', 'priority' => 'normal'])->assertRedirect();
    $this->put("/plataforma/soporte/{$ticket->id}", ['status' => 'resolved', 'priority' => 'low'])->assertRedirect();

    $ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::Resolved)->and($ticket->resolved_by)->toBe($this->superadmin->id)
        ->and($ticket->priority->value)->toBe('low');
    Notification::assertSentToTimes($this->rosa, SupportReplyNotice::class, 1);

    $this->actingAs($this->rosa)->post("/soporte/{$ticket->id}/mensajes", ['body' => 'Me volvió a pasar.'])->assertRedirect();

    $ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::Open)->and($ticket->resolved_at)->toBeNull()->and($ticket->resolved_by)->toBeNull();
    Notification::assertSentOnDemand(SupportInboxNotice::class, fn (SupportInboxNotice $notice) => $notice->event === SupportInboxNotice::REPLIED && $notice->body === 'Me volvió a pasar.');

    $this->actingAs($this->superadmin)->put("/plataforma/soporte/{$ticket->id}", ['status' => 'cerrado', 'priority' => 'normal'])->assertSessionHasErrors('status');
});

it('un adjunto de otro pedido no se baja por este', function () {
    ($this->open)($this->rosa, ['attachments' => [UploadedFile::fake()->image('a.png')]])->assertRedirect();
    ($this->open)($this->rosa, ['subject' => 'Otro'])->assertRedirect();
    [$first, $second] = SupportTicket::query()->orderBy('id')->get()->all();
    $attachment = SupportAttachment::query()->sole();

    $this->actingAs($this->rosa)->get("/soporte/{$second->id}/adjuntos/{$attachment->id}")->assertNotFound();
    $this->actingAs($this->superadmin)->get("/plataforma/soporte/{$second->id}/adjuntos/{$attachment->id}")->assertNotFound();
    $this->actingAs($this->rosa)->get("/soporte/{$first->id}/adjuntos/{$attachment->id}")->assertOk();
});

it('sin buzón configurado el pedido igual queda en el panel', function () {
    config(['support.email' => '']);

    ($this->open)($this->rosa)->assertRedirect();

    expect(SupportTicket::query()->count())->toBe(1);
    Notification::assertNothingSent();
    $this->actingAs($this->superadmin)->get('/plataforma/soporte')->assertInertia(fn (Assert $page) => $page->where('inbox', false)->has('tickets', 1));
});

it('el formulario elige la administradora del condominio activo y la página anterior', function () {
    $this->actingAs($this->rosa)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->from('/condominio/viviendas?bloque=A')->get('/soporte/nuevo')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('support/create')
            ->where('organization_id', $this->andina->id)->has('organizations', 1)
            ->where('page_url', '/condominio/viviendas?bloque=A')->has('kinds', 3)->where('max_files', 3));
});
