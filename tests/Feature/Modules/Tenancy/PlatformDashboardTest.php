<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\BuildPlatformOverview;
use App\Modules\Tenancy\Actions\CreateSubscriptionCharge;
use App\Modules\Tenancy\Actions\GenerateSubscriptionCharges;
use App\Modules\Tenancy\Actions\RegisterSubscriptionPayment;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * PL3 (doc 21): el tablero de consolidación del superadmin. Lo que le deben y desde cuándo, la
 * morosidad de los residentes de cada condominio (solo totales) y el crecimiento.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00', 'America/La_Paz'));
    Notification::fake();
    $this->superadmin = User::factory()->superadmin()->create();
    $plan = Plan::factory()->create(['name' => 'Hasta 100', 'max_units' => 5, 'monthly_price' => 45_000]);
    $this->andina = Organization::factory()->create(['name' => 'Gestora Andina', 'plan_id' => $plan->id]);
    $this->cusi = Organization::factory()->create(['name' => 'Cusi Administraciones', 'plan_id' => $plan->id]);
    Organization::factory()->create(['name' => 'Solicitud nueva'])->forceFill(['status' => OrganizationStatus::Pending])->save();
    $tenant = app(TenantContext::class);

    // Torres del Sol: 4 viviendas con las expensas de noviembre (pagadas el 15/11: es lo recaudado que
    // cobra el uso de diciembre, SP2) y diciembre, vencida el 10.
    $this->sol = Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->sol->id);
    $tenant->run($this->sol->id, function () {
        Unit::factory()->count(4)->create();
        $expen = Account::query()->where('code', 'EXPEN')->sole();
        app(SaveAccountRate::class)->handle($expen, [
            'effective_from' => CarbonImmutable::parse('2026-11-01'), 'method' => RateMethod::Fixed,
            'amount' => 35_000, 'amounts_by_type' => null, 'overrides' => [],
        ]);
        app(GenerateCharges::class)->handle($expen, CarbonImmutable::parse('2026-11-01'));
        foreach (Unit::query()->orderBy('id')->get() as $unit) {
            app(RegisterPayment::class)->handle(['unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => 35_000, 'paid_on' => CarbonImmutable::parse('2026-11-15')]);
        }
        app(GenerateCharges::class)->handle($expen, CarbonImmutable::parse('2026-12-01'));
    });
    // Altos de la Luna: 2 viviendas, sin cargos.
    $this->luna = Condominium::factory()->create(['organization_id' => $this->andina->id, 'name' => 'Altos de la Luna']);
    $tenant->run($this->luna->id, fn () => Unit::factory()->count(2)->create());
    $this->member = User::factory()->create();
    app(AddMember::class)->handle($this->luna, $this->member, CondominiumRole::Owner);

    $charge = fn (Organization $organization, string $month) => app(CreateSubscriptionCharge::class)->handle($organization, ['period' => CarbonImmutable::parse($month.'-01'), 'amount' => 45_000]);
    // Cusi debe septiembre (venció el 10/10: 78 días).
    $charge($this->cusi, '2026-09');
    // Andina: octubre (pagado), noviembre (venció el 10/12: 17 días) y diciembre con el uso de noviembre.
    $charge($this->andina, '2026-10');
    $charge($this->andina, '2026-11');
    app(GenerateSubscriptionCharges::class)->handle(CarbonImmutable::parse('2026-12-01'));
    app(RegisterSubscriptionPayment::class)->handle($this->andina, [
        'amount' => 45_000, 'paid_on' => CarbonImmutable::parse('2026-12-05'), 'method' => SubscriptionPaymentMethod::Transfer,
    ]);
});

it('suma lo que deben, lo reparte por antigüedad y pone primero al más atrasado', function () {
    $overview = app(BuildPlatformOverview::class)->handle();

    // Diciembre de Cusi (sin uso) también se generó: 450 al día.
    expect($overview['finance'])->toMatchArray([
        'balance' => 45_000 + 49_200 + 90_000,
        'overdue' => 90_000,
        'owing' => 2,
        'aging' => ['current' => 49_200 + 45_000, 'd1_30' => 45_000, 'd31_60' => 0, 'd61' => 45_000],
    ]);

    [$first, $second] = $overview['organizations'];
    expect(count($overview['organizations']))->toBe(2)
        ->and($first)->toMatchArray(['name' => 'Cusi Administraciones', 'overdue' => 45_000, 'overdue_days' => 78, 'bucket' => 'd61', 'condominiums' => []])
        ->and($second)->toMatchArray(['name' => 'Gestora Andina', 'balance' => 94_200, 'overdue' => 45_000, 'overdue_days' => 17, 'bucket' => 'd1_30', 'units' => 6, 'max_units' => 5]);

    $months = collect($overview['finance']['months'])->keyBy('month');
    expect($overview['finance']['months'])->toHaveCount(12)
        ->and($months['2026-01'])->toBe(['month' => '2026-01', 'billed' => 0, 'collected' => 0])
        ->and($months['2026-09']['billed'])->toBe(45_000)
        ->and($months['2026-12'])->toBe(['month' => '2026-12', 'billed' => 49_200 + 45_000, 'collected' => 45_000]);
});

it('por condominio: viviendas, último uso facturado y la morosidad de los residentes, sin nombres', function () {
    $andina = collect(app(BuildPlatformOverview::class)->handle()['organizations'])->firstWhere('name', 'Gestora Andina');

    expect($andina['condominiums'])->toBe([
        ['id' => $this->luna->id, 'name' => 'Altos de la Luna', 'units' => 2, 'last_usage' => null, 'residents' => null],
        ['id' => $this->sol->id, 'name' => 'Torres del Sol', 'units' => 4, 'last_usage' => ['month' => '2026-11', 'amount' => 4_200],
            'residents' => ['overdue' => 140_000, 'units_overdue' => 4, 'issued' => 140_000, 'collected' => 0]],
    ]);
});

it('uso y crecimiento: lo activo hoy y la historia según lo guardado en cada cobro', function () {
    $growth = app(BuildPlatformOverview::class)->handle()['growth'];

    expect($growth)->toMatchArray(['organizations' => 2, 'condominiums' => 2, 'units' => 6, 'users' => 1, 'exceeding' => 1])
        ->and(collect($growth['months'])->keyBy('month')['2026-12'])->toBe(['month' => '2026-12', 'organizations' => 2, 'units' => 6]);
});

it('el superadmin lo ve en /plataforma y lo baja en Excel; nadie más entra', function () {
    $this->actingAs($this->superadmin)->get('/plataforma')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/dashboard/index')
            ->where('overview.today', '2026-12-27')
            ->where('overview.organizations.0.name', 'Cusi Administraciones'));

    $response = $this->actingAs($this->superadmin)->get('/plataforma/tablero/excel');
    $response->assertOk()->assertDownload('tablero-plataforma-2026-12-27.xlsx');

    $file = $response->getFile()->getPathname();
    $sheet = IOFactory::load($file)->getActiveSheet();
    expect($sheet->getCell('A1')->getValue())->toBe('Plataforma · Tablero de la plataforma')
        ->and($sheet->getCell('A5')->getValue())->toBe('Administradora')
        ->and($sheet->getCell('A6')->getValue())->toBe('Cusi Administraciones')
        ->and($sheet->getCell('G6')->getValue())->toBeNull()
        ->and($sheet->getCell('G8')->getValue())->toBe('Torres del Sol')
        ->and($sheet->getCell('M8')->getValue())->toBe(0);
    @unlink($file);

    $this->actingAs($this->member)->get('/plataforma')->assertForbidden();
    $this->actingAs($this->member)->get('/plataforma/tablero/excel')->assertForbidden();
});
