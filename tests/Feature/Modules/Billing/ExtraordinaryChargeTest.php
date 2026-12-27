<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\ApplyLateFees;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\IssueExtraordinaryCharges;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\LateFeeType;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\LateFee;
use App\Modules\Billing\Models\LateFeeRule;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * PL1 (doc 21): cuotas extraordinarias con concepto, monto y fecha límite propios, con vista previa,
 * sin duplicarse al repetirlas y con la mora de la regla de su cuenta.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00', 'America/La_Paz'));
    Notification::fake();
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103, $this->shop] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '30']),
        Unit::factory()->create(['code' => 'A-103', 'aliquot' => '20']),
        Unit::factory()->create(['code' => 'L-1', 'type' => UnitType::Commercial, 'aliquot' => null]),
    ]);

    [$this->expen, $this->extra, $this->fees] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'EXTRA', 'name' => 'Cuotas extraordinarias']),
        Account::factory()->create(['code' => 'MULTA', 'name' => 'Multas por mora']),
    ]);

    $this->issue = fn (array $data = [], ?Account $account = null) => ($this->inCondo)(fn () => app(IssueExtraordinaryCharges::class)->handle($account ?? $this->extra, [
        'concept' => 'Pintura de fachada',
        'period' => CarbonImmutable::parse('2026-12-01'),
        'due_date' => CarbonImmutable::parse('2027-01-10'),
        'method' => RateMethod::Fixed,
        'amount' => 20_000,
        ...$data,
    ]));

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create(['name' => 'Carmen Contadora']);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
});

it('la vista previa muestra lo que le toca a cada unidad, sin crear nada', function () {
    ($this->as)(CondominiumRole::Accountant)
        ->get('/condominio/cobranza/cargos/extraordinaria?'.http_build_query([
            'cuenta' => $this->extra->id, 'concepto' => '  Pintura   de fachada ', 'mes' => '2026-12',
            'vence' => '2027-01-10', 'metodo' => 'aliquot', 'monto' => '1000,00',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/charges/extraordinary')
            ->where('form.concept', 'Pintura de fachada')
            ->where('form.due_date', '2027-01-10')
            ->where('form.amount', '1000.00')
            ->where('min_due_date', '2026-12-27')
            ->where('preview.rows', fn ($rows) => collect($rows)->pluck('amount', 'code')->all() === [
                'A-101' => 50_000, 'A-102' => 30_000, 'A-103' => 20_000, 'L-1' => null,
            ])
            ->where('preview.totals', ['new' => 3, 'new_total' => 100_000, 'existing' => 0, 'no_amount' => 1, 'exempt' => 0]));

    expect(($this->inCondo)(fn () => Charge::query()->count()))->toBe(0);
});

it('sin concepto o sin monto no hay vista previa; por defecto propone la cuenta EXTRA', function () {
    ($this->as)(CondominiumRole::Accountant)
        ->get('/condominio/cobranza/cargos/extraordinaria')
        ->assertInertia(fn (Assert $page) => $page
            ->where('form.account_id', $this->extra->id)
            ->where('form.method', 'fixed')
            ->where('preview', null));
});

it('emite la cuota con su concepto, su fecha límite y su débito en el libro', function () {
    $as = ($this->as)(CondominiumRole::Accountant);
    $response = $as->post('/condominio/cobranza/cargos/extraordinaria', [
        'account_id' => $this->extra->id, 'concept' => 'Pintura de fachada', 'period' => '2026-12',
        'due_date' => '2027-01-10', 'method' => 'fixed', 'amount' => '200',
    ]);

    $batch = ($this->inCondo)(fn () => ChargeBatch::query()->sole());
    $response->assertRedirect("/condominio/cobranza/cargos/lotes/{$batch->id}");

    $charges = ($this->inCondo)(fn () => Charge::query()->orderBy('unit_id')->get());
    expect($batch->concept)->toBe('Pintura de fachada')
        ->and($batch->due_date?->toDateString())->toBe('2027-01-10')
        ->and($batch->method)->toBe(RateMethod::Fixed)
        ->and($batch->charges_count)->toBe(4)
        ->and($batch->total)->toBe(80_000)
        ->and($batch->isExtraordinary())->toBeTrue()
        ->and($charges->every(fn (Charge $charge) => $charge->extraordinary && $charge->amount === 20_000
            && $charge->concept === 'Pintura de fachada' && $charge->due_date->toDateString() === '2027-01-10'))->toBeTrue();

    $entries = ($this->inCondo)(fn () => LedgerEntry::query()->get());
    expect($entries)->toHaveCount(4)
        ->and($entries->every(fn (LedgerEntry $entry) => $entry->direction === LedgerDirection::Debit))->toBeTrue();

    $as->get("/condominio/cobranza/cargos/lotes/{$batch->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('batch.concept', 'Pintura de fachada')
            ->where('batch.due_date', '2027-01-10'));

    $as->get('/condominio/cobranza/cargos?search=fachada')
        ->assertInertia(fn (Assert $page) => $page->where('batches.total', 1)->where('batches.data.0.concept', 'Pintura de fachada'));
});

it('repetirla no duplica; otra cuota del mismo mes y la cuota mensual conviven', function () {
    ($this->issue)();

    expect(fn () => ($this->issue)(['concept' => 'PINTURA DE FACHADA']))->toThrow(ValidationException::class, 'No hay cargos nuevos');

    // Una unidad nueva recibe la suya en otro lote.
    ($this->inCondo)(fn () => Unit::factory()->create(['code' => 'A-104', 'aliquot' => '0']));
    expect(($this->issue)()->charges_count)->toBe(1);

    // Otra cuota extraordinaria en el mismo mes y la misma cuenta.
    expect(($this->issue)(['concept' => 'Cambio de bomba de agua'])->charges_count)->toBe(5);

    // En EXPEN, una extraordinaria no le quita el lugar a la expensa del mes, ni al revés.
    ($this->inCondo)(fn () => app(SaveAccountRate::class)->handle($this->expen, [
        'effective_from' => CarbonImmutable::parse('2026-12-01'), 'method' => RateMethod::Fixed,
        'amount' => 35_000, 'amounts_by_type' => null, 'overrides' => [],
    ]));
    expect(($this->issue)(['concept' => 'Ascensor'], $this->expen)->charges_count)->toBe(5)
        ->and(($this->inCondo)(fn () => app(GenerateCharges::class)->handle($this->expen, CarbonImmutable::parse('2026-12-01')))->charges_count)->toBe(5);
});

it('la base de datos no admite la misma cuota dos veces en una unidad', function () {
    ($this->issue)();
    $charge = ($this->inCondo)(fn () => Charge::query()->firstOrFail());

    expect(fn () => DB::table('charges')->insert([
        'condominium_id' => $this->condominium->id, 'charge_batch_id' => $charge->charge_batch_id,
        'unit_id' => $charge->unit_id, 'account_id' => $charge->account_id, 'period' => '2026-12-01',
        'concept' => 'pintura de fachada', 'amount' => 100, 'due_date' => '2027-01-10', 'status' => 'pending',
        'extraordinary' => true, 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('rechaza una fecha límite pasada, una cuenta que no es de ingreso y el cálculo por tipo', function () {
    expect(fn () => ($this->issue)(['due_date' => CarbonImmutable::parse('2026-12-26')]))
        ->toThrow(ValidationException::class, 'anterior a hoy');

    $custody = ($this->inCondo)(fn () => Account::factory()->create(['code' => 'GAR', 'type' => AccountType::Custody]));
    expect(fn () => ($this->issue)([], $custody))->toThrow(ValidationException::class, 'cuentas de ingreso activas');

    ($this->as)(CondominiumRole::Accountant)
        ->post('/condominio/cobranza/cargos/extraordinaria', [
            'account_id' => $this->extra->id, 'concept' => 'Pintura', 'period' => '2026-12',
            'due_date' => '2027-01-10', 'method' => 'by_type', 'amount' => '0',
        ])
        ->assertSessionHasErrors(['method', 'amount']);

    expect(($this->inCondo)(fn () => Charge::query()->count()))->toBe(0);
});

it('un residente no emite cuotas', function () {
    ($this->as)(CondominiumRole::Owner)
        ->get('/condominio/cobranza/cargos/extraordinaria')
        ->assertForbidden();
});

it('como el piloto: expensa de 350 que vence el 15 y extraordinaria con su fecha, cada una con su multa', function () {
    ($this->inCondo)(function () {
        $this->expen->update(['due_day' => 15]);
        app(SaveAccountRate::class)->handle($this->expen, [
            'effective_from' => CarbonImmutable::parse('2027-01-01'), 'method' => RateMethod::Fixed,
            'amount' => 35_000, 'amounts_by_type' => null, 'overrides' => [],
        ]);
        foreach ([$this->expen, $this->extra] as $account) {
            LateFeeRule::query()->create([
                'account_id' => $account->id, 'fee_account_id' => $this->fees->id, 'grace_days' => 0,
                'type' => LateFeeType::Fixed, 'value' => 5_000, 'is_active' => true,
            ]);
        }
        app(GenerateCharges::class)->handle($this->expen, CarbonImmutable::parse('2027-01-01'));
    });
    ($this->issue)(['period' => CarbonImmutable::parse('2027-01-01'), 'due_date' => CarbonImmutable::parse('2027-01-20')]);

    // El 15 todavía no hay multa; el 16 la tiene la expensa; el 21, también la extraordinaria.
    $run = fn (string $day) => ($this->inCondo)(fn () => app(ApplyLateFees::class)->handle(CarbonImmutable::parse($day, 'America/La_Paz')));

    expect($run('2027-01-15')['fees'])->toBe(0)
        ->and($run('2027-01-16')['fees'])->toBe(4)
        ->and($run('2027-01-21')['fees'])->toBe(4);

    $fees = ($this->inCondo)(fn () => LateFee::query()->with('feeCharge')->get());
    expect($fees->every(fn (LateFee $fee) => $fee->feeCharge->amount === 5_000))->toBeTrue()
        ->and($fees->map(fn (LateFee $fee) => $fee->feeCharge->concept)->unique()->sort()->values()->all())
        ->toBe(['Mora: Expensas 01/2027', 'Mora: Pintura de fachada']);
});
