<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\ReviewSubscriptionReceipt;
use App\Modules\Tenancy\Actions\SubmitSubscriptionReceipt;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Enums\ReceiptStatus;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionReceipt;
use App\Modules\Tenancy\Notifications\SubscriptionNotice;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * X4: la bandeja de solicitudes. El superadmin da el alta o rechaza con motivo, y las que no pagan en
 * 7 días vencen solas.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 21:00', 'America/La_Paz')->utc());
    Notification::fake();
    Storage::fake('local');
    $this->superadmin = User::factory()->superadmin()->create();
    $this->plan = Plan::factory()->create(['name' => 'Hasta 50', 'max_units' => 50, 'monthly_price' => 45_000]);

    // Registra una administradora y devuelve su responsable, con el correo verificado.
    $this->signup = function (string $name): array {
        $email = mb_strtolower(str_replace(' ', '', $name)).'@solicitud.test';
        $this->post('/registro', [
            'organization' => $name, 'phone' => '70012345', 'tax_id' => '', 'plan_id' => $this->plan->id,
            'name' => 'Responsable '.$name, 'email' => $email, 'password' => 'una-Clave-larga-9', 'password_confirmation' => 'una-Clave-larga-9',
        ])->assertRedirect();
        auth()->logout();
        $user = User::query()->where('email', $email)->sole();
        $user->markEmailAsVerified();

        return [Organization::query()->where('name', $name)->sole(), $user->refresh()];
    };
    $this->receipt = fn (Organization $organization, User $user, int $amount = 45_000) => app(SubmitSubscriptionReceipt::class)->handle($organization, [
        'amount' => $amount, 'paid_on' => CarbonImmutable::parse('2026-12-18'), 'reference' => 'T-1',
        'receipt' => UploadedFile::fake()->create('comprobante.pdf', 20, 'application/pdf'), 'receipt_name' => 'comprobante.pdf',
    ], $user->id);
});

it('muestra las solicitudes en revisión solo al superadmin', function () {
    [$organization, $user] = ($this->signup)('Gestora Illimani');
    ($this->receipt)($organization, $user);

    $this->actingAs($this->superadmin)->get('/plataforma/solicitudes')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('platform/signups/index')
        ->where('counts', ['pending' => 1, 'rejected' => 0])
        ->has('requests', 1)
        ->where('requests.0.name', 'Gestora Illimani')
        ->where('requests.0.manager.email', 'gestoraillimani@solicitud.test')
        ->where('requests.0.requested_on', '2026-12-18')
        ->where('requests.0.due_date', '2026-12-25')
        ->where('requests.0.overdue', false)
        ->where('requests.0.paid_minor', 0)
        ->where('requests.0.reviews', 1));

    $this->actingAs($user)->get('/plataforma/solicitudes')->assertForbidden();
    $this->actingAs($user)->post("/plataforma/organizaciones/{$organization->id}/rechazar", ['reason' => 'x'])->assertForbidden();
});

it('da el alta y se lo avisa al responsable', function () {
    [$organization, $user] = ($this->signup)('Gestora Sajama');

    $this->actingAs($this->superadmin)->post("/plataforma/organizaciones/{$organization->id}/activar")->assertRedirect();

    expect($organization->refresh()->status)->toBe(OrganizationStatus::Active);
    Notification::assertSentTo($user, SubscriptionNotice::class, fn (SubscriptionNotice $notice) => str_contains($notice->subject, 'Ya está el alta de Gestora Sajama'));
});

it('rechaza con motivo: anula los cobros, rechaza los comprobantes y avisa lo que se devuelve', function () {
    [$organization, $user] = ($this->signup)('Gestora Tunari');
    $approved = ($this->receipt)($organization, $user);
    app(ReviewSubscriptionReceipt::class)->handle($organization, $approved->id, $this->superadmin->id);
    $pending = ($this->receipt)($organization, $user, 10_000);

    $this->actingAs($this->superadmin)->post("/plataforma/organizaciones/{$organization->id}/rechazar", ['reason' => ' '])->assertSessionHasErrors('reason');
    $this->actingAs($this->superadmin)->post("/plataforma/organizaciones/{$organization->id}/rechazar", ['reason' => ' El NIT no corresponde. '])
        ->assertRedirect()->assertSessionHasNoErrors();

    $organization->refresh();
    expect($organization->status)->toBe(OrganizationStatus::Rejected)
        ->and($organization->reject_reason)->toBe('El NIT no corresponde.')
        ->and($organization->rejected_by)->toBe($this->superadmin->id)
        ->and(SubscriptionCharge::query()->where('organization_id', $organization->id)->current()->count())->toBe(0)
        ->and($pending->refresh()->status)->toBe(ReceiptStatus::Rejected)
        ->and($pending->reject_reason)->toBe('El NIT no corresponde.')
        ->and($approved->refresh()->status)->toBe(ReceiptStatus::Approved);
    Notification::assertSentTo($user, SubscriptionNotice::class, fn (SubscriptionNotice $notice) => str_contains($notice->subject, 'no fue aprobada')
        && in_array('Motivo: El NIT no corresponde.', $notice->lines, true)
        && in_array('Te devolvemos Bs. 450,00 por transferencia.', $notice->lines, true));

    // Ya decidida: no se rechaza de nuevo ni se activa, y no recibe más comprobantes.
    $this->actingAs($this->superadmin)->post("/plataforma/organizaciones/{$organization->id}/rechazar", ['reason' => 'Otra vez'])->assertSessionHasErrors('reason');
    $this->actingAs($this->superadmin)->post("/plataforma/organizaciones/{$organization->id}/activar")->assertSessionHasErrors('status');
    expect($organization->refresh()->status)->toBe(OrganizationStatus::Rejected);
    expect(fn () => ($this->receipt)($organization, $user))->toThrow(ValidationException::class);

    // El responsable ve el motivo y lo que le devuelven.
    $this->actingAs($user)->get("/mi-administradora/{$organization->id}")->assertInertia(fn (Assert $page) => $page
        ->where('organization.status', 'rejected')
        ->where('organization.reject_reason', 'El NIT no corresponde.')
        ->where('account.balance_minor', -45_000)
        ->where('can_pay', false));

    $this->actingAs($this->superadmin)->get('/plataforma/solicitudes?estado=rechazadas')->assertInertia(fn (Assert $page) => $page
        ->where('rejected', true)->has('requests', 1)
        ->where('requests.0.rejected_by', $this->superadmin->name)
        ->where('requests.0.expired', false)
        ->where('requests.0.paid_minor', 45_000));
});

it('vence las solicitudes sin pago a los 7 días', function () {
    [$unpaid, $unpaidUser] = ($this->signup)('Gestora Huayna');
    [$withReceipt, $receiptUser] = ($this->signup)('Gestora Condoriri');
    ($this->receipt)($withReceipt, $receiptUser);
    [$paid, $paidUser] = ($this->signup)('Gestora Mururata');
    app(ReviewSubscriptionReceipt::class)->handle($paid, ($this->receipt)($paid, $paidUser)->id, $this->superadmin->id);

    // El 25 todavía está en plazo.
    $this->travelTo(CarbonImmutable::parse('2026-12-25 23:00', 'America/La_Paz')->utc());
    $this->artisan('plataforma:vencer-solicitudes')->assertSuccessful();
    expect($unpaid->refresh()->status)->toBe(OrganizationStatus::Pending);

    $this->travelTo(CarbonImmutable::parse('2026-12-26 07:00', 'America/La_Paz')->utc());
    $this->artisan('plataforma:vencer-solicitudes')->expectsOutputToContain('Gestora Huayna')->assertSuccessful();

    expect($unpaid->refresh()->status)->toBe(OrganizationStatus::Rejected)
        ->and($unpaid->rejected_by)->toBeNull()
        ->and($unpaid->reject_reason)->toBe('Venció el plazo para pagar el primer mes.')
        ->and($withReceipt->refresh()->status)->toBe(OrganizationStatus::Pending)
        ->and($paid->refresh()->status)->toBe(OrganizationStatus::Pending)
        ->and(SubscriptionReceipt::query()->where('organization_id', $withReceipt->id)->value('status'))->toBe(ReceiptStatus::Pending);
    Notification::assertSentTo($unpaidUser, SubscriptionNotice::class, fn (SubscriptionNotice $notice) => str_contains($notice->subject, 'no fue aprobada')
        && count($notice->lines) === 1);

    // Repetir no cambia nada.
    $this->artisan('plataforma:vencer-solicitudes')->expectsOutputToContain('Ninguna solicitud venció')->assertSuccessful();

    $this->actingAs($this->superadmin)->get('/plataforma/solicitudes')->assertInertia(fn (Assert $page) => $page
        ->where('counts', ['pending' => 2, 'rejected' => 1])
        ->where('requests.0.name', 'Gestora Condoriri')
        ->where('requests.0.overdue', true));
    $this->actingAs($this->superadmin)->get('/plataforma/solicitudes?estado=rechazadas')->assertInertia(fn (Assert $page) => $page
        ->where('requests.0.name', 'Gestora Huayna')->where('requests.0.expired', true));
});
