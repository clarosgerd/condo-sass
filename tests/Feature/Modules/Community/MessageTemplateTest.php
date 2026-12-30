<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\SaveBankAccount;
use App\Modules\Community\Actions\EnsureDefaultMessageTemplates;
use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Community\Support\DefaultMessageTemplates;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Events\CondominiumCreated;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Mensajes comunes para WhatsApp: los usa y los edita la administración de cada condominio.
 */

beforeEach(function () {
    // Todavía es martes 15 en La Paz; en UTC ya es miércoles 16.
    $this->travelTo(CarbonImmutable::parse('2026-12-15 21:00', 'America/La_Paz')->utc());
    [$this->a, $this->b] = Condominium::factory()->count(2)->sequence(['name' => 'Juan Pablo II'], ['name' => 'Otro'])->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->a)->id, $callback);
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->a, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->a->id]);
    };
    $this->data = ['topic' => 'Agua', 'title' => 'Corte', 'body' => "*CORTE*\nEl [fecha]"];
});

it('un condominio nuevo nace con los mensajes de arranque, una sola vez', function () {
    event(new CondominiumCreated($this->a->id));
    app(EnsureDefaultMessageTemplates::class)->handle($this->a->id);

    // Los comunes más el recordatorio de deuda (WP1).
    $count = count(DefaultMessageTemplates::all()) + 1;
    expect(($this->in)(fn () => MessageTemplate::query()->count()))->toBe($count)
        ->and(($this->in)(fn () => MessageTemplate::query()->count(), $this->b))->toBe(0);

    ($this->as)(CondominiumRole::Admin)->get('/condominio/mensajes')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/community/messages/index')->has('templates', $count)->where('templates.0.topic', 'Pagos'));
});

it('los de arranque entran en el límite y sus corchetes están bien escritos', function () {
    foreach (DefaultMessageTemplates::all() as $template) {
        expect(mb_strlen($template['body']))->toBeLessThan(1500)
            ->and(preg_match_all('/\[[^\[\]\n]{1,40}\]/u', $template['body']))->toBe(substr_count($template['body'], '['))
            ->and(substr_count($template['body'], '*') % 2)->toBe(0);
    }
});

it('completa solo lo que el sistema ya sabe, con la fecha del condominio', function () {
    ($this->in)(fn () => Unit::factory()->count(2)->sequence(['block' => 'B'], ['block' => 'A'])->create());
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->get('/condominio/mensajes')->assertInertia(fn (Assert $page) => $page
        ->where('known.condominio', 'Juan Pablo II')
        ->where('known.mes', 'diciembre de 2026')
        ->where('known.fecha de hoy', 'martes 15 de diciembre')
        ->where('known.enlace de pagos', route('condominium.billing.my-payments.index'))
        ->missing('known.banco')
        ->where('blocks', ['A', 'B']));

    ($this->in)(fn () => app(SaveBankAccount::class)->handle(['bank_name' => 'BNB', 'account_type' => null, 'account_number' => '300', 'holder_name' => 'Condominio', 'holder_document' => null, 'instructions' => null]));
    $admin->get('/condominio/mensajes')->assertInertia(fn (Assert $page) => $page
        ->where('known.banco', 'BNB')->where('known.cuenta', '300')->where('known.titular', 'Condominio')->missing('known.nit'));
});

it('la administración agrega, edita y borra', function () {
    $admin = ($this->as)(CondominiumRole::Admin);
    $admin->post('/condominio/mensajes', [...$this->data, 'body' => " *CORTE*\r\nEl [fecha] "])->assertRedirect('/condominio/mensajes');
    $template = ($this->in)(fn () => MessageTemplate::query()->sole());
    expect($template->body)->toBe("*CORTE*\nEl [fecha]");

    $admin->put("/condominio/mensajes/{$template->id}", [...$this->data, 'title' => 'Corte de agua'])->assertRedirect('/condominio/mensajes');
    expect($template->fresh()->title)->toBe('Corte de agua');

    $admin->post('/condominio/mensajes', ['topic' => ' ', 'title' => str_repeat('a', 81), 'body' => str_repeat('a', 1501)])->assertSessionHasErrors(['topic', 'title', 'body']);

    $admin->delete("/condominio/mensajes/{$template->id}")->assertRedirect('/condominio/mensajes');
    expect(($this->in)(fn () => MessageTemplate::query()->exists()))->toBeFalse();
    $admin->get('/condominio/mensajes')->assertOk()->assertInertia(fn (Assert $page) => $page->where('templates', []));
});

it('no se toca el de otro condominio', function () {
    $other = ($this->in)(fn () => MessageTemplate::query()->create($this->data), $this->b);
    $admin = ($this->as)(CondominiumRole::Admin);

    $admin->put("/condominio/mensajes/{$other->id}", $this->data)->assertNotFound();
    $admin->delete("/condominio/mensajes/{$other->id}")->assertNotFound();
});

it('es solo de la administración', function (CondominiumRole $role) {
    $template = ($this->in)(fn () => MessageTemplate::query()->create($this->data));
    $user = ($this->as)($role);

    $user->get('/condominio/mensajes')->assertForbidden();
    $user->post('/condominio/mensajes', $this->data)->assertForbidden();
    $user->put("/condominio/mensajes/{$template->id}", $this->data)->assertForbidden();
    $user->delete("/condominio/mensajes/{$template->id}")->assertForbidden();
})->with([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Guard, CondominiumRole::Owner]);

it('un mensaje pasa a comunicado como borrador', function () {
    $admin = ($this->as)(CondominiumRole::Admin);
    $admin->post('/condominio/comunicados', ['title' => 'Agua: Corte', 'body' => 'CORTE', 'audience' => 'all', 'audience_value' => ''])->assertSessionHasNoErrors();

    $admin->get('/condominio/comunicados')->assertInertia(fn (Assert $page) => $page->where('announcements.data.0.title', 'Agua: Corte')->where('announcements.data.0.published_at', null));
});
