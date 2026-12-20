<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Enums\ReceiptStatus;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * X3: una administradora se registra sola, queda en revisión con el primer mes cobrado y lo paga por QR
 * o por transferencia con comprobante.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 21:00', 'America/La_Paz')->utc());
    Notification::fake();
    Storage::fake('local');
    $this->superadmin = User::factory()->superadmin()->create();
    $this->plan = Plan::factory()->create(['name' => 'Hasta 50', 'max_units' => 50, 'monthly_price' => 45_000]);
    $this->data = [
        'organization' => ' Gestora Illimani ', 'phone' => '70012345', 'tax_id' => '', 'plan_id' => $this->plan->id,
        'name' => 'Rosa Quispe', 'email' => 'Rosa@Illimani.test', 'password' => 'una-Clave-larga-9', 'password_confirmation' => 'una-Clave-larga-9',
    ];
    $this->signup = fn (array $override = []) => $this->post('/registro', [...$this->data, ...$override]);
});

it('muestra solo los planes a la venta', function () {
    Plan::factory()->create(['name' => 'Gratis', 'monthly_price' => null]);
    Plan::factory()->create(['name' => 'Viejo', 'monthly_price' => 10_000, 'is_active' => false]);

    $this->get('/registro')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/organization-signup')->has('plans', 1)->where('plans.0.price', 'Bs. 450,00')->where('days_to_pay', 7));
});

it('queda en revisión, con su responsable y el primer mes cobrado', function () {
    $organization = null;
    ($this->signup)()->assertRedirect();
    $organization = Organization::query()->sole();
    $user = User::query()->where('email', 'rosa@illimani.test')->sole();

    expect($organization->name)->toBe('Gestora Illimani')
        ->and($organization->status)->toBe(OrganizationStatus::Pending)
        ->and($organization->tax_id)->toBeNull()
        ->and($organization->contact_email)->toBe('rosa@illimani.test')
        ->and($organization->managers()->value('user_id'))->toBe($user->id)
        ->and($user->hasVerifiedEmail())->toBeFalse();
    $this->assertAuthenticatedAs($user);

    $charge = SubscriptionCharge::query()->sole();
    expect($charge->period->toDateString())->toBe('2026-12-01')
        ->and($charge->amount)->toBe(45_000)
        ->and($charge->due_date->toDateString())->toBe('2026-12-25');
    Notification::assertSentTo($user, VerifyEmail::class);
    Notification::assertSentTo($this->superadmin, fn (SubscriptionNotice $notice) => str_contains($notice->subject, 'Gestora Illimani'));

    // Sin verificar el correo no entra; verificado, ve su plan en revisión.
    $this->get("/mi-administradora/{$organization->id}")->assertRedirect('/email/verify');
    $user->markEmailAsVerified();
    $this->actingAs($user->refresh())->get("/mi-administradora/{$organization->id}")->assertInertia(fn (Assert $page) => $page
        ->where('organization.status', 'pending')->where('account.balance_minor', 45_000));
});

it('valida los datos y no deja registrar dos veces el mismo correo', function () {
    ($this->signup)(['plan_id' => Plan::factory()->create(['monthly_price' => null])->id])->assertSessionHasErrors('plan_id');
    ($this->signup)(['tax_id' => '12-3', 'phone' => 'x', 'organization' => ''])->assertSessionHasErrors(['tax_id', 'phone', 'organization']);
    User::factory()->create(['email' => 'rosa@illimani.test']);
    ($this->signup)()->assertSessionHasErrors('email');

    expect(Organization::query()->count())->toBe(0)->and(SubscriptionCharge::query()->count())->toBe(0);
});

it('con sesión no se registra, y tiene límite de intentos', function () {
    $this->actingAs(User::factory()->create())->get('/registro')->assertRedirect();
    auth()->logout();

    foreach (range(1, 5) as $try) {
        ($this->signup)(['email' => "x{$try}@illimani.test", 'phone' => 'x']);
    }

    ($this->signup)()->assertTooManyRequests();
});

it('en revisión nadie entra a sus condominios; con el alta, sí', function () {
    ($this->signup)();
    $organization = Organization::query()->sole();
    $condominium = Condominium::factory()->create(['organization_id' => $organization->id]);
    $admin = User::factory()->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);
    $this->actingAs($admin)->get('/condominio/viviendas')->assertForbidden();

    $this->actingAs($this->superadmin)->post("/plataforma/organizaciones/{$organization->id}/activar")->assertRedirect();
    expect($organization->refresh()->status)->toBe(OrganizationStatus::Active);
    $this->actingAs($admin)->get('/condominio/viviendas')->assertOk();
});

it('avisa una transferencia y el superadmin la aprueba una sola vez', function () {
    ($this->signup)();
    $organization = Organization::query()->sole();
    $rosa = User::query()->where('email', 'rosa@illimani.test')->sole();
    $rosa->markEmailAsVerified();
    $this->actingAs($rosa->refresh());
    $url = "/mi-administradora/{$organization->id}/comprobantes";

    $this->post($url, ['amount' => '450', 'paid_on' => '2026-12-19', 'receipt' => UploadedFile::fake()->image('c.jpg')])->assertSessionHasErrors('paid_on');
    $this->post($url, ['amount' => '450', 'paid_on' => '2026-12-18', 'reference' => 'TR-1', 'receipt' => UploadedFile::fake()->create('c.exe', 10)])->assertSessionHasErrors('receipt');
    $this->post($url, ['amount' => '450,00', 'paid_on' => '2026-12-18', 'reference' => 'TR-1', 'receipt' => UploadedFile::fake()->image('comprobante.jpg')])->assertRedirect("/mi-administradora/{$organization->id}");

    $receipt = SubscriptionReceipt::query()->sole();
    expect($receipt->amount)->toBe(45_000)->and($receipt->status)->toBe(ReceiptStatus::Pending);
    Storage::disk('local')->assertExists($receipt->receipt_path);
    Notification::assertSentTo($this->superadmin, fn (SubscriptionNotice $notice) => str_contains($notice->subject, 'avisó un pago'));
    $this->get("{$url}/{$receipt->id}")->assertDownload('comprobante.jpg');

    $other = Organization::factory()->create();
    $this->actingAs($this->superadmin)->post("/plataforma/facturacion/{$other->id}/comprobantes/{$receipt->id}/aprobar")->assertNotFound();
    $this->get("/plataforma/facturacion/{$organization->id}")->assertInertia(fn (Assert $page) => $page->where('receipts.0.status', 'pending'));
    $this->get('/plataforma/facturacion')->assertInertia(fn (Assert $page) => $page->where('organizations', fn ($rows) => collect($rows)->firstWhere('id', $organization->id)['reviews'] === 1));

    $this->post("/plataforma/facturacion/{$organization->id}/comprobantes/{$receipt->id}/aprobar")->assertRedirect();
    $this->post("/plataforma/facturacion/{$organization->id}/comprobantes/{$receipt->id}/aprobar")->assertSessionHasErrors('receipt');

    $payment = SubscriptionPayment::query()->sole();
    expect($payment->amount)->toBe(45_000)->and($payment->reference)->toBe('TR-1')->and($payment->paid_on->toDateString())->toBe('2026-12-18')
        ->and($receipt->refresh()->subscription_payment_id)->toBe($payment->id);
    Notification::assertSentTo($rosa, fn (SubscriptionNotice $notice) => str_contains($notice->lines[0], 'Aprobamos'));
    // Aprobar el pago no da el alta.
    expect($organization->refresh()->status)->toBe(OrganizationStatus::Pending);
});

it('el superadmin rechaza con motivo, y nadie más revisa ni baja comprobantes ajenos', function () {
    ($this->signup)();
    $organization = Organization::query()->sole();
    $rosa = User::query()->where('email', 'rosa@illimani.test')->sole();
    $rosa->markEmailAsVerified();
    $this->actingAs($rosa->refresh());
    $this->post("/mi-administradora/{$organization->id}/comprobantes", ['amount' => '450', 'paid_on' => '2026-12-18', 'receipt' => UploadedFile::fake()->image('c.jpg')]);
    $receipt = SubscriptionReceipt::query()->sole();
    $platform = "/plataforma/facturacion/{$organization->id}/comprobantes/{$receipt->id}";

    $this->post("{$platform}/aprobar")->assertForbidden();
    $this->get($platform)->assertForbidden();

    $stranger = User::factory()->create();
    $this->actingAs($stranger)->get("/mi-administradora/{$organization->id}/comprobantes/{$receipt->id}")->assertForbidden();

    $this->actingAs($this->superadmin)->post("{$platform}/rechazar", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("{$platform}/rechazar", ['reason' => 'No figura en el extracto'])->assertRedirect();
    expect($receipt->refresh()->status)->toBe(ReceiptStatus::Rejected)->and(SubscriptionPayment::query()->count())->toBe(0);
});
