<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Actions\VoidCharge;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Support\LedgerBalance;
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
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * F3 (BIL-04): cargos individuales (multa, cargo especial) y anulación con contra-asiento.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->pool] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'PISCINA', 'type' => UnitType::Common]),
    ]);
    [$this->expen, $this->fines] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'MULTA', 'name' => 'Multas', 'due_day' => 20]),
    ]);

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create(['name' => 'Ana Admin']);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->payload = fn (array $overrides = []) => [
        'unit_id' => $this->a101->id, 'account_id' => $this->fines->id, 'concept' => 'Multa por ruidos',
        'amount' => '250,50', 'period' => '2026-12', ...$overrides,
    ];
});

it('crea un cargo individual con su débito en el libro', function () {
    $response = ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/cargos/nuevo', ($this->payload)());

    $charge = ($this->inCondo)(fn () => Charge::query()->sole());
    $response->assertRedirect("/condominio/cobranza/cargos/{$charge->id}");

    expect($charge->charge_batch_id)->toBeNull()
        ->and($charge->isIndividual())->toBeTrue()
        ->and($charge->amount)->toBe(25_050)
        ->and($charge->concept)->toBe('Multa por ruidos')
        ->and($charge->period->toDateString())->toBe('2026-12-01')
        // Sin vencimiento, el día de la cuenta (20) en ese mes.
        ->and($charge->due_date->toDateString())->toBe('2026-12-20')
        ->and($charge->status)->toBe(ChargeStatus::Pending);

    $entry = ($this->inCondo)(fn () => LedgerEntry::query()->sole());
    expect($entry->direction)->toBe(LedgerDirection::Debit)
        ->and($entry->source_id)->toBe($charge->id)
        ->and($entry->amount)->toBe(25_050)
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(25_050);
});

it('sin vencimiento, si el día de la cuenta ya pasó vence hoy', function () {
    ($this->inCondo)(fn () => $this->fines->update(['due_day' => 5]));

    ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/cargos/nuevo', ($this->payload)())->assertSessionHasNoErrors();

    // Hoy es 16/12 en La Paz: el 5 ya pasó.
    expect(($this->inCondo)(fn () => Charge::query()->sole()->due_date->toDateString()))->toBe('2026-12-16');
});

it('acepta un vencimiento propio y convive con el cargo periódico del mismo mes', function () {
    ($this->inCondo)(fn () => app(SaveAccountRate::class)->handle($this->expen, [
        'effective_from' => CarbonImmutable::parse('2026-01-01'), 'method' => RateMethod::Fixed,
        'amount' => 10_000, 'amounts_by_type' => null, 'overrides' => [],
    ]));
    ($this->inCondo)(fn () => app(GenerateCharges::class)->handle($this->expen, CarbonImmutable::parse('2026-12-01')));

    ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/cargos/nuevo', ($this->payload)([
        'account_id' => $this->expen->id, 'concept' => 'Expensa extra por arreglo', 'due_date' => '2026-12-28',
    ]))->assertSessionHasNoErrors();

    $individual = ($this->inCondo)(fn () => Charge::query()->whereNull('charge_batch_id')->sole());
    expect($individual->due_date->toDateString())->toBe('2026-12-28')
        ->and(($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a101->id)->where('account_id', $this->expen->id)->count()))->toBe(2);
});

it('valida monto, concepto, unidad y cuenta', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $other = Condominium::factory()->create();
    $otherUnit = $this->tenant->run($other->id, fn () => Unit::factory()->create());

    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)(['amount' => '0']))->assertSessionHasErrors('amount');
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)(['amount' => '-5']))->assertSessionHasErrors('amount');
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)(['concept' => ' ']))->assertSessionHasErrors('concept');
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)(['period' => '12/2026']))->assertSessionHasErrors('period');
    // Un área común no recibe cargos, ni una unidad de otro condominio.
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)(['unit_id' => $this->pool->id]))
        ->assertSessionHasErrors(['unit_id' => 'La unidad no recibe cargos en este condominio.']);
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)(['unit_id' => $otherUnit->id]))->assertSessionHasErrors('unit_id');

    ($this->inCondo)(fn () => $this->fines->update(['is_active' => false]));
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)())
        ->assertSessionHasErrors(['account_id' => 'Solo se cargan cuentas de ingreso activas.']);

    expect(($this->inCondo)(fn () => Charge::query()->count()))->toBe(0)
        ->and(($this->inCondo)(fn () => LedgerEntry::query()->count()))->toBe(0);
});

it('anular deja el cargo a la vista y revierte su asiento', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)());
    $charge = ($this->inCondo)(fn () => Charge::query()->sole());

    $as->post("/condominio/cobranza/cargos/{$charge->id}/anular", ['reason' => 'Se cargó a la unidad equivocada'])
        ->assertRedirect("/condominio/cobranza/cargos/{$charge->id}");

    $charge = ($this->inCondo)(fn () => $charge->fresh());
    expect($charge?->status)->toBe(ChargeStatus::Void)
        ->and($charge?->void_reason)->toBe('Se cargó a la unidad equivocada')
        ->and($charge?->voided_at)->not->toBeNull()
        ->and($charge?->voided_by)->not->toBeNull();

    $entries = ($this->inCondo)(fn () => LedgerEntry::query()->orderBy('id')->get());
    expect($entries)->toHaveCount(2)
        ->and($entries[1]->reversal_of)->toBe($entries[0]->id)
        ->and($entries[1]->direction)->toBe(LedgerDirection::Credit)
        ->and($entries[1]->description)->toBe('Anulación: Se cargó a la unidad equivocada')
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(0);

    $as->get("/condominio/cobranza/cargos/{$charge?->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/charges/show')
            ->where('charge.status', 'void')
            ->where('charge.voided_by', 'Ana Admin')
            ->where('charge.void_reason', 'Se cargó a la unidad equivocada')
            ->where('entries', fn ($entries) => collect($entries)->pluck('is_reversal')->all() === [false, true])
            ->where('can.void', false));

    // Sigue en el listado, también filtrando por anulados.
    $as->get('/condominio/cobranza/cargos/todos?status=void')
        ->assertInertia(fn (Assert $page) => $page->where('charges.total', 1)->where('charges.data.0.unit', 'A-101'));

    // Una segunda anulación no pasa: ni por la ruta ni por la Action.
    $as->post("/condominio/cobranza/cargos/{$charge?->id}/anular", ['reason' => 'otra vez'])->assertForbidden();
    expect(fn () => ($this->inCondo)(fn () => app(VoidCharge::class)->handle($charge, 'otra vez')))
        ->toThrow(ValidationException::class, 'ya está anulado');
    expect(($this->inCondo)(fn () => LedgerEntry::query()->count()))->toBe(2);
});

it('un cargo periódico anulado se puede volver a generar', function () {
    ($this->inCondo)(fn () => app(SaveAccountRate::class)->handle($this->expen, [
        'effective_from' => CarbonImmutable::parse('2026-01-01'), 'method' => RateMethod::Fixed,
        'amount' => 10_000, 'amounts_by_type' => null, 'overrides' => [],
    ]));
    ($this->inCondo)(fn () => app(GenerateCharges::class)->handle($this->expen, CarbonImmutable::parse('2026-12-01')));
    $periodic = ($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a101->id)->sole());

    ($this->inCondo)(fn () => app(VoidCharge::class)->handle($periodic, 'Monto equivocado'));
    $again = ($this->inCondo)(fn () => app(GenerateCharges::class)->handle($this->expen, CarbonImmutable::parse('2026-12-01')));

    expect($again->charges_count)->toBe(1)
        ->and(($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a101->id)->pluck('status')->map->value->all()))
        ->toEqualCanonicalizing(['void', 'pending'])
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(10_000);
});

it('pide motivo y no anula cargos con abonos', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)());
    $charge = ($this->inCondo)(fn () => Charge::query()->sole());

    $as->post("/condominio/cobranza/cargos/{$charge->id}/anular", ['reason' => ''])->assertSessionHasErrors('reason');
    expect(fn () => ($this->inCondo)(fn () => app(VoidCharge::class)->handle($charge, '   ')))->toThrow(ValidationException::class, 'por qué');

    // Con abonos (G1 lo pondrá en parcial), primero va el reintegro.
    DB::table('charges')->where('id', $charge->id)->update(['status' => 'partial', 'paid_amount' => 10_000]);
    $as->post("/condominio/cobranza/cargos/{$charge->id}/anular", ['reason' => 'x'])->assertForbidden();
    expect(fn () => ($this->inCondo)(fn () => app(VoidCharge::class)->handle($charge, 'x')))->toThrow(ValidationException::class, 'reintegrá');

    // La base no deja un cargo anulado sin fecha ni motivo.
    expect(fn () => DB::transaction(fn () => DB::table('charges')->where('id', $charge->id)->update(['status' => 'void', 'paid_amount' => 0])))
        ->toThrow(QueryException::class, 'charges_void_check');
});

it('directorio ve los cargos sin crearlos ni anularlos; guardia y propietario no entran', function () {
    ($this->as)(CondominiumRole::Admin)->post('/condominio/cobranza/cargos/nuevo', ($this->payload)());
    $charge = ($this->inCondo)(fn () => Charge::query()->sole());
    $board = ($this->as)(CondominiumRole::Board);

    $board->get('/condominio/cobranza/cargos/todos')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.create', false));
    $board->get("/condominio/cobranza/cargos/{$charge->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.void', false));
    $board->get('/condominio/cobranza/cargos/nuevo')->assertForbidden();
    $board->post('/condominio/cobranza/cargos/nuevo', ($this->payload)())->assertForbidden();
    $board->post("/condominio/cobranza/cargos/{$charge->id}/anular", ['reason' => 'x'])->assertForbidden();

    ($this->as)(CondominiumRole::Guard)->get('/condominio/cobranza/cargos/todos')->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get("/condominio/cobranza/cargos/{$charge->id}")->assertForbidden();
});

it('no muestra ni anula cargos de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $otherCharge = $this->tenant->run($other->id, function () {
        $unit = Unit::factory()->create();

        return app(CreateCharge::class)->handle(Account::query()->sole(), [
            'unit_id' => $unit->id, 'concept' => 'Ajena', 'amount' => 1_000,
            'period' => CarbonImmutable::parse('2026-12-01'), 'due_date' => CarbonImmutable::parse('2026-12-10'),
        ]);
    });
    $as = ($this->as)(CondominiumRole::Admin);

    $as->get("/condominio/cobranza/cargos/{$otherCharge->id}")->assertNotFound();
    $as->post("/condominio/cobranza/cargos/{$otherCharge->id}/anular", ['reason' => 'x'])->assertNotFound();
    $as->get('/condominio/cobranza/cargos/todos')->assertInertia(fn (Assert $page) => $page->where('charges.total', 0));

    expect($this->tenant->run($other->id, fn () => $otherCharge->fresh()?->status))->toBe(ChargeStatus::Pending);
});

it('el alta y la anulación quedan en la auditoría', function () {
    $as = ($this->as)(CondominiumRole::Admin);
    $as->post('/condominio/cobranza/cargos/nuevo', ($this->payload)());
    $charge = ($this->inCondo)(fn () => Charge::query()->sole());
    $as->post("/condominio/cobranza/cargos/{$charge->id}/anular", ['reason' => 'Error']);

    $activity = DB::table('activity_log')->where('subject_type', (new Charge)->getMorphClass())->where('subject_id', $charge->id)->orderBy('id')->get();

    expect($activity->pluck('event')->all())->toBe(['created', 'updated'])
        ->and(json_decode((string) $activity[1]->attribute_changes, true)['attributes']['status'] ?? null)->toBe('void');
});
