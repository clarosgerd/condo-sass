<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Payments\Actions\EnableSimulator;
use App\Modules\Payments\Actions\SettleIntent;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Providers\SimulatedProvider;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Actions\CreateSubscriptionCharge;
use App\Modules\Tenancy\Actions\DeleteAccount;
use App\Modules\Tenancy\Actions\SuspendOrganization;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\OrganizationManager;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * X1 y X2: quien responde por una administradora ve su plan y lo paga por QR con la cuenta de la
 * plataforma. Lo que no calza lo resuelve el superadmin.
 */

beforeEach(function () {
    // En La Paz todavía es 18; en UTC ya es 19.
    $this->travelTo(CarbonImmutable::parse('2026-12-18 21:00', 'America/La_Paz')->utc());
    config(['payments.simulator' => true]);
    Notification::fake();
    $this->superadmin = User::factory()->superadmin()->create();
    $plan = Plan::factory()->create(['name' => 'Hasta 50', 'max_units' => 50, 'monthly_price' => 45_000]);
    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina', 'plan_id' => $plan->id]);
    $this->cusi = Organization::factory()->create(['name' => 'Cusi Administraciones', 'plan_id' => $plan->id]);
    $this->rosa = User::factory()->create(['email' => 'rosa@demo.test']);
    app(AddOrganizationManager::class)->handle($this->andina, ' Rosa@demo.test ');

    foreach (['2026-11', '2026-12'] as $month) {
        app(CreateSubscriptionCharge::class)->handle($this->andina, ['period' => CarbonImmutable::parse("{$month}-01"), 'amount' => 45_000, 'notes' => 'Nota interna']);
    }

    app(EnableSimulator::class)->handle(platform: true);
    $this->url = "/mi-administradora/{$this->andina->id}";
    $this->balance = fn (): int => SubscriptionAccount::of([$this->andina->id])[$this->andina->id]['balance'];
    $this->start = function (): PaymentIntent {
        $this->actingAs($this->rosa)->post("{$this->url}/pagar")->assertRedirect();

        return PaymentIntent::platform()->latest('id')->firstOrFail();
    };
    $this->settle = function (PaymentIntent $intent, int $paid): PaymentIntent {
        SimulatedProvider::put($intent, 'paid', $paid);
        app(SettleIntent::class)->handle($intent->id);

        return PaymentIntent::platform()->findOrFail($intent->id);
    };
});

it('ve su plan, sus cobros y lo que debe, sin las notas internas', function () {
    foreach (['/mi-administradora', $this->url] as $url) {
        $this->actingAs($this->rosa)->get($url)->assertOk()->assertDontSee('Nota interna')->assertInertia(fn (Assert $page) => $page
            ->component('organization/plan')
            ->where('organization.name', 'Gestora Andina')->where('organization.plan', 'Hasta 50')
            ->where('account.balance_minor', 90_000)->where('account.overdue_since', '2026-12-10')
            ->where('can_pay', true)->has('charges', 2)->where('charges.1.status', 'overdue')->has('organizations', 1));
    }
});

it('no ve la de otra, y el resto de la gente no entra', function () {
    $this->actingAs($this->rosa)->get("/mi-administradora/{$this->cusi->id}")->assertForbidden();
    $this->post("/mi-administradora/{$this->cusi->id}/pagar")->assertForbidden();
    $this->get("/plataforma/facturacion/{$this->andina->id}")->assertForbidden();

    $condominium = Condominium::factory()->create(['organization_id' => $this->andina->id]);
    $admin = User::factory()->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);

    foreach ([$admin, $this->superadmin] as $user) {
        $this->actingAs($user)->get('/mi-administradora')->assertForbidden();
        $this->get($this->url)->assertForbidden();
        $this->post("{$this->url}/pagar")->assertForbidden();
    }
});

it('el menú lo muestra solo a quien responde por una, y no da acceso a condominios', function () {
    Condominium::factory()->create(['organization_id' => $this->andina->id]);
    $keys = fn (User $user): array => array_column($this->actingAs($user)->get('/dashboard')->viewData('page')['props']['navigation'], 'key');

    expect($keys($this->rosa))->toBe(['general', 'organization'])
        ->and($keys(User::factory()->create()))->toBe(['general']);
    $this->actingAs($this->rosa)->get('/condominio/viviendas')->assertForbidden();
});

it('paga todo el saldo por QR y se registra solo', function () {
    $intent = ($this->start)();
    expect($intent->amount)->toBe(90_000)->and($intent->is_platform)->toBeTrue()->and($intent->condominium_id)->toBeNull();
    $this->get("/mi-administradora/pagos-qr/{$intent->id}")->assertInertia(fn (Assert $page) => $page
        ->where('intent.title', 'Plan de Gestora Andina')->where('intent.platform', true)
        ->where('urls.cancel', route('organization.payments.cancel', $intent->id))->has('scenarios.0'));
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('intents.0.id', $intent->id));

    // Desde el simulador, por el mismo camino que un aviso real; el aviso repetido no duplica.
    $this->post("/mi-administradora/pagos-qr/{$intent->id}/simular", ['scenario' => 'repeated_notice'])->assertRedirect("/mi-administradora/pagos-qr/{$intent->id}");

    $payment = SubscriptionPayment::query()->sole();
    expect($payment->amount)->toBe(90_000)
        ->and($payment->payment_intent_id)->toBe($intent->id)
        ->and($payment->recorded_by)->toBeNull()
        ->and($payment->paid_on->toDateString())->toBe('2026-12-18')
        ->and(($this->balance)())->toBe(0);
    Notification::assertSentToTimes($this->rosa, SubscriptionNotice::class, 1);
    Notification::assertNotSentTo($this->superadmin, SubscriptionNotice::class);

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('can_pay', false)->has('payments', 1)->has('intents', 0));
    $this->post("{$this->url}/pagar")->assertSessionHasErrors('payment');
});

it('un QR nuevo cancela el anterior, y otra persona no ve el de nadie', function () {
    $first = ($this->start)();
    $second = ($this->start)();
    expect(PaymentIntent::platform()->findOrFail($first->id)->status)->toBe(IntentStatus::Cancelled);

    $other = User::factory()->create();
    app(AddOrganizationManager::class)->handle($this->andina, $other->email);
    $this->actingAs($other)->get("/mi-administradora/pagos-qr/{$second->id}")->assertForbidden();
    $this->delete("/mi-administradora/pagos-qr/{$second->id}")->assertForbidden();
    $this->post("/mi-administradora/pagos-qr/{$second->id}/simular", ['scenario' => 'paid'])->assertForbidden();

    $this->actingAs($this->rosa)->delete("/mi-administradora/pagos-qr/{$second->id}")->assertRedirect($this->url);
});

it('nunca usa la cuenta de un condominio ni mezcla las rutas', function () {
    $condominium = Condominium::factory()->create(['organization_id' => $this->andina->id]);
    app(AddMember::class)->handle($condominium, $this->rosa, CondominiumRole::Admin);
    $intent = ($this->start)();
    expect($intent->account->is_platform)->toBeTrue();
    // Por la ruta de un condominio, un cobro de la plataforma no existe.
    $this->get("/condominio/pagos-qr/{$intent->id}")->assertNotFound();

    $intent->account->update(['is_active' => false]);
    app(TenantContext::class)->run($condominium->id, fn () => app(EnableSimulator::class)->handle());
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('can_pay', false));
    $this->post("{$this->url}/pagar")->assertSessionHasErrors('payment');
});

it('suspendida, puede pagar; el pago no la reactiva', function () {
    app(SuspendOrganization::class)->handle($this->andina);
    ($this->settle)(($this->start)(), 90_000);

    expect(($this->balance)())->toBe(0)->and($this->andina->refresh()->isActive())->toBeFalse();
});

it('otro monto queda en revisión, avisa al superadmin y se aplica por lo que entró', function () {
    $intent = ($this->settle)(($this->start)(), 100_000);
    expect($intent->needsReview())->toBeTrue()->and(SubscriptionPayment::query()->count())->toBe(0);
    Notification::assertSentTo($this->superadmin, fn (SubscriptionNotice $notice) => str_contains($notice->subject, 'Gestora Andina') && str_contains($notice->lines[0], 'Bs. 1.000,00'));

    $url = "/plataforma/facturacion/{$this->andina->id}";
    $this->actingAs($this->superadmin)->get('/plataforma/facturacion')->assertInertia(fn (Assert $page) => $page->where('organizations.0.reviews', 0)->where('organizations.1.reviews', 1));
    $this->get($url)->assertInertia(fn (Assert $page) => $page->has('qr_reviews', 1)->where('qr_reviews.0.paid_amount', 100_000));
    // El cobro es de otra administradora.
    $this->post("/plataforma/facturacion/{$this->cusi->id}/pagos-qr/{$intent->id}/aplicar")->assertNotFound();

    $this->post("{$url}/pagos-qr/{$intent->id}/aplicar")->assertRedirect($url);
    $this->post("{$url}/pagos-qr/{$intent->id}/aplicar")->assertSessionHasErrors('intent');
    expect(SubscriptionPayment::query()->sole()->amount)->toBe(100_000)->and(($this->balance)())->toBe(-10_000);
    Notification::assertSentTo($this->rosa, fn (SubscriptionNotice $notice) => str_contains($notice->lines[0], 'ya está registrado'));
});

it('o se devuelve, sin tocar la cuenta', function () {
    $intent = ($this->settle)(($this->start)(), 100_000);
    $url = "/plataforma/facturacion/{$this->andina->id}/pagos-qr/{$intent->id}";

    $this->actingAs($this->rosa)->post("{$url}/devolver", ['reason' => 'x'])->assertForbidden();
    $this->actingAs($this->superadmin)->post("{$url}/devolver", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("{$url}/devolver", ['reason' => 'Pagó de más'])->assertRedirect();
    $this->post("{$url}/devuelto", ['refunded_on' => '2026-12-19'])->assertSessionHasErrors('refunded_on');
    $this->post("{$url}/devuelto", ['refunded_on' => '2026-12-18', 'reference' => 'TR-1'])->assertRedirect();

    expect(PaymentIntent::platform()->findOrFail($intent->id)->resolution)->toBe(Resolution::Refunded)
        ->and(SubscriptionPayment::query()->count())->toBe(0)
        ->and(($this->balance)())->toBe(90_000);
});

it('el superadmin agrega y quita responsables', function () {
    $url = "/plataforma/organizaciones/{$this->andina->id}/responsables";
    $this->actingAs($this->rosa)->post($url, ['email' => 'rosa@demo.test'])->assertForbidden();

    $this->actingAs($this->superadmin)->post($url, ['email' => 'nadie@demo.test'])->assertSessionHasErrors('email');
    $this->post($url, ['email' => 'rosa@demo.test'])->assertRedirect();
    expect(OrganizationManager::query()->count())->toBe(1);

    $manager = OrganizationManager::query()->sole();
    $this->get("/plataforma/organizaciones/{$this->andina->id}/editar")->assertInertia(fn (Assert $page) => $page->where('managers.0.email', 'rosa@demo.test'));
    $this->delete("/plataforma/organizaciones/{$this->cusi->id}/responsables/{$manager->id}")->assertNotFound();
    $this->delete("{$url}/{$manager->id}")->assertRedirect();
    $this->actingAs($this->rosa)->get($this->url)->assertForbidden();
});

it('al eliminar su cuenta deja de ser responsable', function () {
    app(DeleteAccount::class)->handle($this->rosa);

    expect(OrganizationManager::query()->count())->toBe(0);
});
