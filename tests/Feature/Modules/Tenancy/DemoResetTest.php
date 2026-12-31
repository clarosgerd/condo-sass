<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\MeterReading;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Notifications\QrPaymentInReview;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Actions\SchedulePlanChange;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Support\DemoPurge;
use App\Modules\Tenancy\Support\DemoSeeding;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;

/*
 * SP3 (doc 22): la administradora del plan Demo vuelve a sus datos de ejemplo el 1.º de cada mes,
 * también en producción, sin tocar a ninguna otra.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    $this->demoPlan = Plan::query()->where('is_demo', true)->sole();
});

/** Una administradora real con un abono (y su asiento en el libro), para ver que no se toca. */
function controlOrganization(): array
{
    $organization = Organization::factory()->create(['name' => 'Cusi Administraciones']);
    $condominium = Condominium::factory()->create(['organization_id' => $organization->id, 'name' => 'Torres del Sur']);
    $member = User::factory()->create(['email' => 'rosa@cusi.bo']);
    app(EnsureSystemAccounts::class)->handle($condominium->id);
    $payment = app(TenantContext::class)->run($condominium->id, function () use ($condominium, $member): Payment {
        $unit = Unit::factory()->create();
        app(AddMember::class)->handle($condominium, $member, CondominiumRole::Owner);

        return app(RegisterPayment::class)->handle(['unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => 10_000, 'paid_on' => now()]);
    });

    return [$organization, $condominium, $member, $payment];
}

it('crea la Demo, borra lo que se le agregó y vuelve a sus datos sin tocar a otra administradora', function () {
    // Hora fija: la asistencia de ejemplo del personal depende de la hora en que se siembra.
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'America/La_Paz'));
    // Corre como en producción: sin el candado de los seeders y con --force.
    app()->detectEnvironment(fn () => 'production');
    [$control, $controlCondominium, $rosa, $controlPayment] = controlOrganization();

    $this->artisan('plataforma:reiniciar-demo', ['--force' => true])->assertSuccessful();

    $demo = Organization::query()->where('plan_id', $this->demoPlan->id)->sole();
    $admin = User::query()->where('email', 'admin@prueba.test')->sole();
    $first = app(DemoPurge::class)->handle($demo, dryRun: true);

    expect($demo->name)->toBe(DemoSeeding::DEMO_ORGANIZATION)
        ->and($demo->condominiums()->pluck('name')->sort()->values()->all())->toBe(['Jardines del Valle', 'Torres del Sur'])
        ->and(User::query()->where('email', 'like', '%@prueba.test')->where('is_superadmin', true)->exists())->toBeFalse()
        ->and(User::query()->where('email', 'like', '%@demo.test')->exists())->toBeFalse()
        ->and(Auth::validate(['email' => 'admin@prueba.test', 'password' => DemoSeeding::PASSWORD]))->toBeTrue()
        ->and($first['tables'])->toHaveKeys(['payments', 'ledger_entries', 'visits', 'tasks', 'staff_members', 'utility_meters', 'utility_bills'])
        ->and($first['users'])->toBeGreaterThan(8);

    // Lo que agrega quien prueba la demo: una persona invitada, un abono, un archivo, otra contraseña, otro nombre.
    $torres = $demo->condominiums()->where('name', 'Torres del Sur')->sole();
    $visitor = User::factory()->create(['email' => 'prospecto@empresa.bo']);
    app(TenantContext::class)->run($torres->id, function () use ($torres, $visitor): void {
        app(AddMember::class)->handle($torres, $visitor, CondominiumRole::Accountant);
        app(RegisterPayment::class)->handle(['unit_id' => Unit::query()->where('code', 'B-202')->value('id'), 'method' => PaymentMethod::Cash, 'amount' => 777_00, 'paid_on' => now()]);
    });
    // Rosa también entra a la Demo: como está en otra administradora, su cuenta queda.
    app(AddMember::class)->handle($torres, $rosa, CondominiumRole::Board);
    Storage::disk('local')->put("documents/{$torres->id}/agregado.pdf", 'x');
    $admin->forceFill(['password' => 'otra-clave', 'two_factor_secret' => 'secreto'])->save();
    $demo->forceFill(['name' => 'Mi administradora'])->save();

    // --dry-run cuenta, no borra.
    $this->artisan('plataforma:reiniciar-demo', ['--dry-run' => true])->assertSuccessful();
    expect(User::query()->whereKey($visitor->id)->exists())->toBeTrue();

    $this->artisan('plataforma:reiniciar-demo', ['--force' => true])->assertSuccessful();

    $demo = Organization::query()->where('plan_id', $this->demoPlan->id)->sole();
    $again = app(DemoPurge::class)->handle($demo, dryRun: true);
    $admin = User::query()->where('email', 'admin@prueba.test')->sole();

    expect($again['tables'])->toBe($first['tables'])
        ->and($demo->name)->toBe(DemoSeeding::DEMO_ORGANIZATION)
        ->and(User::query()->whereKey($visitor->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($rosa->id)->exists())->toBeTrue()
        ->and(Hash::check(DemoSeeding::PASSWORD, $admin->password))->toBeTrue()
        ->and($admin->two_factor_secret)->toBeNull()
        ->and(Payment::query()->withoutGlobalScopes()->where('amount', 777_00)->exists())->toBeFalse()
        ->and(Storage::disk('local')->exists("documents/{$torres->id}/agregado.pdf"))->toBeFalse()
        // La otra administradora sigue igual.
        ->and(Organization::query()->whereKey($control->id)->exists())->toBeTrue()
        ->and(Payment::query()->withoutGlobalScopes()->whereKey($controlPayment->id)->exists())->toBeTrue()
        ->and(LedgerEntry::query()->withoutGlobalScopes()->where('condominium_id', $controlCondominium->id)->count())->toBe(1)
        ->and(User::query()->whereKey($rosa->id)->exists())->toBeTrue();

    // El libro sigue siendo de solo inserción fuera del reinicio.
    expect(fn () => DB::transaction(fn () => LedgerEntry::query()->withoutGlobalScopes()->where('condominium_id', $controlCondominium->id)->delete()))
        ->toThrow(QueryException::class);
});

it('el 1.º del mes, al reiniciar, siembra con las fechas del mes y nada en el futuro; trae los servicios', function () {
    // SP7: a la hora de la tarea programada, el primer día de un mes cualquiera.
    $this->travelTo(CarbonImmutable::parse('2027-03-01 03:00', 'America/La_Paz'));
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('plataforma:reiniciar-demo', ['--force' => true])->assertSuccessful();

    $torres = Organization::query()->where('plan_id', $this->demoPlan->id)->sole()->condominiums()->where('name', 'Torres del Sur')->sole();

    app(TenantContext::class)->run($torres->id, function () {
        $bill = UtilityBill::query()->sole();

        expect(ChargeBatch::query()->max('period'))->toStartWith('2027-03-01')
            ->and(Payment::query()->where('paid_on', '>', '2027-03-01')->exists())->toBeFalse()
            ->and(Expense::query()->where('spent_on', '>', '2027-03-01')->exists())->toBeFalse()
            ->and(MeterReading::query()->whereHas('account', fn ($query) => $query->where('code', 'LUZ'))->pluck('period')->unique()->map(fn ($period) => $period->toDateString())->all())->toBe(['2027-02-01'])
            ->and(UtilityMeter::query()->count())->toBe(16)
            ->and($bill->status)->toBe(UtilityBillStatus::Extracted)
            ->and($bill->period?->toDateString())->toBe('2027-03-01')
            ->and($bill->amount)->toBe(17_040);
        Storage::disk('local')->assertExists($bill->path);
    });

    // SC1: cada condominio de ejemplo tiene su ciudad y medidores de las empresas de ahí.
    $jardines = Organization::query()->where('plan_id', $this->demoPlan->id)->sole()->condominiums()->where('name', 'Jardines del Valle')->sole();
    $providers = fn (Condominium $condominium) => app(TenantContext::class)->run($condominium->id, fn () => UtilityMeter::query()
        ->join('utility_providers', 'utility_providers.id', '=', 'utility_meters.utility_provider_id')
        ->distinct()->orderBy('utility_providers.slug')->pluck('utility_providers.slug')->all());

    expect([$torres->city, $jardines->city])->toBe(['LPZ', 'CBBA'])
        ->and($providers($torres))->toBe(['delapaz', 'epsas'])
        ->and($providers($jardines))->toBe(['elfec', 'semapa'])
        ->and(app(TenantContext::class)->run($jardines->id, fn () => UtilityBill::query()->sole()->extracted['provider'] ?? null))->toBe('ELFEC');
});

it('con el simulador de pagos, el pago por QR en revisión avisa en su condominio aunque todo se siembre en una transacción', function () {
    // Así está staging: la Demo siembra un pago por QR que entró de más, y su aviso corre después del
    // commit de todo el reinicio, ya fuera del condominio.
    config(['payments.simulator' => true]);

    $this->artisan('plataforma:reiniciar-demo', ['--force' => true])->assertSuccessful();
    $this->artisan('plataforma:reiniciar-demo', ['--force' => true])->assertSuccessful();

    $admin = User::query()->where('email', 'admin@'.DemoSeeding::DEMO_DOMAIN)->sole();
    expect(PaymentIntent::anyOwner()->whereNotNull('review_reason')->count())->toBe(1);
    Notification::assertSentTo($admin, QrPaymentInReview::class);
});

it('la tarea programada no crea la Demo si no está', function () {
    $this->artisan('plataforma:reiniciar-demo', ['--si-existe' => true])->assertSuccessful();

    expect(Organization::query()->where('plan_id', $this->demoPlan->id)->exists())->toBeFalse();
});

it('se niega si hay dos administradoras en el plan Demo o si la Demo tiene pagos del plan', function () {
    $demo = Organization::factory()->create(['plan_id' => $this->demoPlan->id]);
    $other = Organization::factory()->create(['plan_id' => $this->demoPlan->id]);

    $this->artisan('plataforma:reiniciar-demo', ['--force' => true])->assertFailed();

    $other->delete();
    SubscriptionPayment::query()->forceCreate(['organization_id' => $demo->id, 'amount' => 45_000, 'paid_on' => now()->toDateString(), 'method' => 'transfer']);

    $this->artisan('plataforma:reiniciar-demo', ['--force' => true])->assertFailed();
    expect(Organization::query()->whereKey($demo->id)->exists())->toBeTrue();
});

it('la Demo no cambia de plan, avisa en pantalla y no ofrece pagar', function () {
    $demo = Organization::factory()->create(['plan_id' => $this->demoPlan->id]);
    $condominium = Condominium::factory()->create(['organization_id' => $demo->id]);
    $admin = User::factory()->create(['email' => 'admin@prueba.test']);
    app(AddOrganizationManager::class)->handle($demo, $admin->email);
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);

    expect(fn () => app(SchedulePlanChange::class)->handle($demo, Plan::query()->where('name', 'Premium')->value('id')))
        ->toThrow(ValidationException::class);

    $this->actingAs($admin)->get("/mi-administradora/{$demo->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('organization/plan')
        ->where('organization.is_demo', true)
        ->where('can_pay', false));

    $this->actingAs($admin)->withSession([ResolveCondominium::SESSION_KEY => $condominium->id])->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('tenant.isDemo', true));
});

it('no manda correos a las cuentas .test, salvo con el mailer de desarrollo', function () {
    $email = fn (string $to) => (new Email)->to($to)->subject('Hola')->text('x');

    config(['mail.default' => 'smtp']);
    expect(Event::until(new MessageSending($email('admin@prueba.test'))))->toBeFalse()
        ->and(Event::until(new MessageSending($email('rosa@cusi.bo'))))->toBeNull();

    config(['mail.default' => 'log']);
    expect(Event::until(new MessageSending($email('admin@prueba.test'))))->toBeNull();
});
