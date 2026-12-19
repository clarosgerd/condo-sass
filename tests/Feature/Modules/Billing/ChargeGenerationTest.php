<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * F2 (BIL-03): generar los cargos de un período y una cuenta, con vista previa e idempotente por
 * (vivienda, cuenta, período).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102, $this->a103, $this->shop] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '30']),
        Unit::factory()->create(['code' => 'A-103', 'aliquot' => '20']),
        // Sin alícuota: la tarifa por alícuota no le da monto.
        Unit::factory()->create(['code' => 'L-1', 'type' => UnitType::Commercial, 'aliquot' => null]),
    ]);

    $this->expen = ($this->inCondo)(fn () => Account::query()->where('code', 'EXPEN')->sole());
    $this->rate = fn (Account $account, string $month, RateMethod $method, int $amount, array $overrides = []) => ($this->inCondo)(
        fn () => app(SaveAccountRate::class)->handle($account, [
            'effective_from' => CarbonImmutable::parse($month.'-01'), 'method' => $method,
            'amount' => $amount, 'amounts_by_type' => null, 'overrides' => $overrides,
        ]),
    );
    // Bs. 1.000 por alícuota; A-103 exenta con un ajuste a 0.
    ($this->rate)($this->expen, '2026-01', RateMethod::Aliquot, 100_000, [$this->a103->id => 0]);

    $this->generate = fn (string $month, ?Account $account = null) => ($this->inCondo)(
        fn () => app(GenerateCharges::class)->handle($account ?? $this->expen, CarbonImmutable::parse($month.'-01')),
    );

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create(['name' => 'Carmen Contadora']);
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
});

it('la vista previa muestra qué se genera y las excepciones, sin crear nada', function () {
    ($this->as)(CondominiumRole::Accountant)
        ->get("/condominio/cobranza/cargos/generar?cuenta={$this->expen->id}&mes=2026-12")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/charges/create')
            ->where('month', '2026-12')
            ->where('max_month', '2027-01')
            ->where('preview.concept', 'Expensas 12/2026')
            ->where('preview.due_date', '2026-12-10')
            ->where('preview.rows', fn ($rows) => collect($rows)->pluck('status', 'code')->all() === [
                'A-101' => 'new', 'A-102' => 'new', 'A-103' => 'exempt', 'L-1' => 'no_amount',
            ])
            ->where('preview.totals', ['new' => 2, 'new_total' => 80_000, 'existing' => 0, 'no_amount' => 1, 'exempt' => 1]));

    expect(($this->inCondo)(fn () => Charge::query()->count()))->toBe(0);
});

it('genera los cargos con su vencimiento y su débito en el libro', function () {
    ($this->inCondo)(fn () => $this->expen->update(['due_day' => 31]));

    $as = ($this->as)(CondominiumRole::Accountant);
    $response = $as->post('/condominio/cobranza/cargos/generar', ['account_id' => $this->expen->id, 'period' => '2026-11']);

    $batch = ($this->inCondo)(fn () => ChargeBatch::query()->sole());
    $response->assertRedirect("/condominio/cobranza/cargos/lotes/{$batch->id}");

    $charges = ($this->inCondo)(fn () => Charge::query()->orderBy('unit_id')->get());
    expect($batch->charges_count)->toBe(2)
        ->and($batch->total)->toBe(80_000)
        ->and($batch->generated_by)->not->toBeNull()
        ->and($charges->pluck('amount', 'unit_id')->all())->toBe([$this->a101->id => 50_000, $this->a102->id => 30_000])
        ->and($charges->first()->concept)->toBe('Expensas 11/2026')
        // Noviembre tiene 30 días: el día 31 vence el último.
        ->and($charges->first()->due_date->toDateString())->toBe('2026-11-30')
        ->and($charges->first()->status)->toBe(ChargeStatus::Pending);

    $entries = ($this->inCondo)(fn () => LedgerEntry::query()->orderBy('unit_id')->get());
    expect($entries)->toHaveCount(2)
        ->and($entries->first()->direction)->toBe(LedgerDirection::Debit)
        ->and($entries->first()->source_id)->toBe($charges->first()->id)
        // El débito ocurre al empezar el período, en la hora del condominio.
        ->and($entries->first()->occurred_at->toIso8601String())->toBe('2026-11-01T04:00:00+00:00')
        ->and(($this->inCondo)(fn () => LedgerBalance::forUnit($this->a101->id)))->toBe(50_000);

    $as->get("/condominio/cobranza/cargos/lotes/{$batch->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('condominium/billing/charges/batch')
            ->where('batch.charges_count', 2)
            ->where('batch.generated_by', 'Carmen Contadora')
            ->where('charges.0.unit', 'A-101')
            ->where('charges.1.unit', 'A-102')
            ->where('charges.0.due_date', '2026-11-30'));

    $as->get('/condominio/cobranza/cargos')
        ->assertInertia(fn (Assert $page) => $page->where('batches.total', 1)->where('batches.data.0.period', '2026-11'));
});

it('repetir la generación no duplica: solo crea los que faltan', function () {
    ($this->generate)('2026-12');

    expect(fn () => ($this->generate)('2026-12'))->toThrow(ValidationException::class, 'No hay cargos nuevos');

    // Una vivienda nueva, o con alícuota cargada después, recibe el suyo en otro lote.
    ($this->inCondo)(fn () => $this->shop->update(['aliquot' => '10']));
    $second = ($this->generate)('2026-12');

    expect($second->charges_count)->toBe(1)
        ->and(($this->inCondo)(fn () => Charge::query()->where('charge_batch_id', $second->id)->sole()->unit_id))->toBe($this->shop->id)
        ->and(($this->inCondo)(fn () => Charge::query()->count()))->toBe(3)
        ->and(($this->inCondo)(fn () => LedgerEntry::query()->count()))->toBe(3);

    // La vista previa los marca como ya generados.
    ($this->as)(CondominiumRole::Accountant)
        ->get("/condominio/cobranza/cargos/generar?cuenta={$this->expen->id}&mes=2026-12")
        ->assertInertia(fn (Assert $page) => $page->where('preview.totals.existing', 3)->where('preview.totals.new', 0));
});

it('la base no deja dos cargos periódicos vigentes de la misma vivienda, cuenta y período', function () {
    $batch = ($this->generate)('2026-12');
    $charge = ($this->inCondo)(fn () => Charge::query()->where('unit_id', $this->a101->id)->sole());
    $row = Arr::except($charge->getAttributes(), ['id', 'created_at', 'updated_at']);

    expect(fn () => DB::transaction(fn () => DB::table('charges')->insert($row)))->toThrow(QueryException::class, 'charges_periodic_unique');

    // Si el anterior está anulado (F3), sí.
    DB::table('charges')->where('id', $charge->id)->update(['status' => 'void', 'voided_at' => now(), 'void_reason' => 'Prueba']);
    DB::table('charges')->insert($row);

    expect(DB::table('charges')->where('charge_batch_id', $batch->id)->count())->toBe(3);
});

it('cambiar la tarifa después no cambia los cargos generados', function () {
    ($this->generate)('2026-12');
    ($this->rate)($this->expen, '2026-12', RateMethod::Aliquot, 900_000);

    expect(($this->inCondo)(fn () => Charge::query()->orderBy('unit_id')->pluck('amount')->all()))->toBe([50_000, 30_000]);
});

it('no genera sin tarifa, en cuentas inactivas, ni más allá del mes que viene', function () {
    $water = ($this->inCondo)(fn () => Account::factory()->create(['code' => 'AGUA', 'name' => 'Agua']));
    $as = ($this->as)(CondominiumRole::Admin);

    $as->post('/condominio/cobranza/cargos/generar', ['account_id' => $water->id, 'period' => '2026-12'])
        ->assertSessionHasErrors(['period' => 'La cuenta AGUA no tiene tarifa en 12/2026.']);
    $as->post('/condominio/cobranza/cargos/generar', ['account_id' => $this->expen->id, 'period' => '2027-02'])
        ->assertSessionHasErrors(['period' => 'Se pueden generar cargos hasta el mes que viene.']);
    $as->post('/condominio/cobranza/cargos/generar', ['account_id' => $this->expen->id, 'period' => '12/2026'])
        ->assertSessionHasErrors('period');

    ($this->inCondo)(fn () => $water->update(['is_active' => false]));
    ($this->rate)($water, '2026-01', RateMethod::Fixed, 1_000);
    $as->post('/condominio/cobranza/cargos/generar', ['account_id' => $water->id, 'period' => '2026-12'])
        ->assertSessionHasErrors(['account_id' => 'Solo se generan cargos de cuentas de ingreso activas.']);

    expect(($this->inCondo)(fn () => ChargeBatch::query()->count()))->toBe(0);
});

it('el día de vencimiento se configura en la cuenta, también en EXPEN', function () {
    $as = ($this->as)(CondominiumRole::Admin);

    $as->put("/condominio/cobranza/cuentas/{$this->expen->id}", ['name' => 'Expensas', 'due_day' => '5'])->assertSessionHasNoErrors();
    $as->put("/condominio/cobranza/cuentas/{$this->expen->id}", ['name' => 'Expensas', 'due_day' => '32'])->assertSessionHasErrors('due_day');

    expect(($this->inCondo)(fn () => $this->expen->fresh()?->due_day))->toBe(5)
        ->and(fn () => DB::transaction(fn () => DB::table('accounts')->where('id', $this->expen->id)->update(['due_day' => 0])))
        ->toThrow(QueryException::class, 'accounts_due_day_check');
});

it('directorio ve los cargos sin generarlos; guardia y propietario no entran', function () {
    $batch = ($this->generate)('2026-12');
    $board = ($this->as)(CondominiumRole::Board);

    $board->get('/condominio/cobranza/cargos')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.create', false));
    $board->get("/condominio/cobranza/cargos/lotes/{$batch->id}")->assertOk();
    $board->get('/condominio/cobranza/cargos/generar')->assertForbidden();
    $board->post('/condominio/cobranza/cargos/generar', ['account_id' => $this->expen->id, 'period' => '2026-11'])->assertForbidden();

    ($this->as)(CondominiumRole::Guard)->get('/condominio/cobranza/cargos')->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get("/condominio/cobranza/cargos/lotes/{$batch->id}")->assertForbidden();
});

it('no muestra ni genera cargos de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureSystemAccounts::class)->handle($other->id);
    $otherExpen = $this->tenant->run($other->id, function () {
        Unit::factory()->create(['aliquot' => '100']);
        $expen = Account::query()->sole();
        app(SaveAccountRate::class)->handle($expen, [
            'effective_from' => CarbonImmutable::parse('2026-01-01'), 'method' => RateMethod::Fixed,
            'amount' => 5_000, 'amounts_by_type' => null, 'overrides' => [],
        ]);

        return $expen;
    });
    $otherBatch = $this->tenant->run($other->id, fn () => app(GenerateCharges::class)->handle($otherExpen, CarbonImmutable::parse('2026-12-01')));
    $as = ($this->as)(CondominiumRole::Admin);

    $as->get("/condominio/cobranza/cargos/lotes/{$otherBatch->id}")->assertNotFound();
    $as->get('/condominio/cobranza/cargos')->assertInertia(fn (Assert $page) => $page->where('batches.total', 0));
    $as->get("/condominio/cobranza/cargos/generar?cuenta={$otherExpen->id}")->assertInertia(fn (Assert $page) => $page->where('preview', null));
    $as->post('/condominio/cobranza/cargos/generar', ['account_id' => $otherExpen->id, 'period' => '2026-12'])->assertSessionHasErrors('account_id');

    expect($this->tenant->run($other->id, fn () => Charge::query()->count()))->toBe(1);
});

it('cada cargo generado queda en la auditoría', function () {
    ($this->generate)('2026-12');

    $events = DB::table('activity_log')->where('condominium_id', $this->condominium->id)
        ->where('subject_type', (new Charge)->getMorphClass())
        ->pluck('event')->all();

    expect($events)->toBe(['created', 'created']);
});
