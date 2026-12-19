<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\ApplyLateFees;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LateFeeType;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LateFee;
use App\Modules\Billing\Models\LateFeeRule;
use App\Modules\Billing\Notifications\LateFeeReminder;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * H2 (BIL-12): reglas de mora, el proceso diario que carga las multas como cargo aparte y los
 * recordatorios por correo. Correrlo dos veces el mismo día no duplica nada.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 06:00', 'America/La_Paz'));
    Notification::fake();
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sol', 'timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101', 'aliquot' => '50']),
        Unit::factory()->create(['code' => 'A-102', 'aliquot' => '50']),
    ]);
    [$this->expen, $this->fees, $this->water] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'MULTA', 'name' => 'Multas por mora']),
        Account::factory()->create(['code' => 'AGUA', 'name' => 'Consumo de agua']),
    ]);
    $this->rosa = User::factory()->create(['name' => 'Rosa Quispe', 'email' => 'rosa@demo.test']);
    ($this->inCondo)(fn () => app(AddResident::class)->handle($this->a101, [
        'name' => 'Rosa Quispe', 'email' => 'rosa@demo.test', 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true,
    ]));

    $this->rule = fn (array $overrides = []) => ($this->inCondo)(fn () => LateFeeRule::query()->create([
        'account_id' => $this->expen->id, 'fee_account_id' => $this->fees->id, 'grace_days' => 5,
        'type' => LateFeeType::Percent, 'value' => 1_000, ...$overrides,
    ]));
    $this->charge = fn (Unit $unit, string $month, int $amount, string $due, ?Account $account = null) => ($this->inCondo)(
        fn () => app(CreateCharge::class)->handle($account ?? $this->expen, [
            'unit_id' => $unit->id, 'concept' => 'Expensas '.$month, 'amount' => $amount,
            'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($due),
        ]),
    );
    $this->apply = fn (?string $today = null) => ($this->inCondo)(fn () => app(ApplyLateFees::class)->handle($today ? CarbonImmutable::parse($today) : null));
    $this->feeCharges = fn () => ($this->inCondo)(fn () => Charge::query()->where('account_id', $this->fees->id)->orderBy('id')->get());
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };

    // Hoy es 16/12 y la gracia es de 5 días: lo que venció hasta el 10/12 ya tiene multa.
    $this->november = ($this->charge)($this->a101, '2026-11', 30_000, '2026-11-10');
    $this->december = ($this->charge)($this->a101, '2026-12', 30_000, '2026-12-11');
});

it('carga la multa de un cargo vencido pasados los días de gracia, como cargo aparte', function () {
    $rule = ($this->rule)();

    expect(($this->apply)())->toBe(['fees' => 1, 'reminders' => 1]);

    $fee = ($this->feeCharges)()->sole();
    expect($fee->unit_id)->toBe($this->a101->id)
        ->and($fee->amount)->toBe(3_000)
        ->and($fee->concept)->toBe('Mora: Expensas 2026-11')
        ->and($fee->period->toDateString())->toBe('2026-12-01')
        ->and($fee->due_date->toDateString())->toBe('2026-12-16')
        ->and($fee->status)->toBe(ChargeStatus::Pending)
        ->and(($this->inCondo)(fn () => $fee->ledgerEntries()->sole()->amount))->toBe(3_000);

    $late = ($this->inCondo)(fn () => LateFee::query()->sole());
    expect($late->charge_id)->toBe($this->november->id)
        ->and($late->fee_charge_id)->toBe($fee->id)
        ->and($late->rule_id)->toBe($rule->id)
        ->and($late->applied_on->toDateString())->toBe('2026-12-16')
        ->and($late->notified_at)->not->toBeNull();
});

it('es idempotente: correrlo dos veces el mismo día no duplica multas ni correos', function () {
    ($this->rule)();

    ($this->apply)();
    expect(($this->apply)())->toBe(['fees' => 0, 'reminders' => 0]);

    $this->artisan('cobranza:aplicar-mora')->assertSuccessful();
    $this->artisan('cobranza:aplicar-mora')->assertSuccessful();

    expect(($this->feeCharges)())->toHaveCount(1);
    Notification::assertSentToTimes($this->rosa, LateFeeReminder::class, 1);
});

it('cada cargo genera su multa una sola vez, aunque siga impago', function () {
    ($this->rule)();
    ($this->apply)();

    // Un mes después también venció diciembre: solo diciembre suma su multa.
    expect(($this->apply)('2027-01-16'))->toMatchArray(['fees' => 1])
        ->and(($this->feeCharges)()->pluck('concept')->all())->toBe(['Mora: Expensas 2026-11', 'Mora: Expensas 2026-12']);
});

it('las multas no generan multas', function () {
    ($this->rule)();
    ($this->apply)();
    // Una regla sobre la cuenta de multas no se puede guardar, pero aunque existiera…
    ($this->inCondo)(fn () => DB::table('late_fee_rules')->insert([
        'condominium_id' => $this->condominium->id, 'account_id' => $this->fees->id, 'fee_account_id' => $this->water->id,
        'grace_days' => 0, 'type' => 'fixed', 'value' => 100, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]));

    ($this->apply)('2027-03-01');

    expect(($this->inCondo)(fn () => Charge::query()->where('account_id', $this->water->id)->count()))->toBe(0);
});

it('dentro de la gracia, pagados o de otra cuenta: sin multa', function () {
    ($this->rule)(['grace_days' => 40]);
    ($this->charge)($this->a102, '2026-10', 10_000, '2026-10-10', $this->water);
    $paid = ($this->charge)($this->a102, '2026-10', 10_000, '2026-10-10');
    ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a102->id, 'method' => PaymentMethod::Cash, 'amount' => 10_000, 'paid_on' => CarbonImmutable::parse('2026-12-16'),
    ]));
    // El pago fue al cargo de AGUA (más antiguo por id): se paga también el de EXPEN.
    ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a102->id, 'method' => PaymentMethod::Cash, 'amount' => 10_000, 'paid_on' => CarbonImmutable::parse('2026-12-16'),
    ]));

    // Noviembre venció hace 36 días: con 40 de gracia, todavía no.
    expect(($this->apply)()['fees'])->toBe(0)
        ->and(($this->inCondo)(fn () => $paid->fresh()?->status))->toBe(ChargeStatus::Paid);
});

it('el porcentaje es de lo que falta cobrar; el monto fijo es el mismo siempre', function () {
    ($this->rule)(['value' => 250]);
    ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $this->a101->id, 'method' => PaymentMethod::Cash, 'amount' => 10_000, 'paid_on' => CarbonImmutable::parse('2026-12-16'),
    ]));

    ($this->apply)();
    // Faltaban 200 de noviembre: 2,5 % son 5.
    expect(($this->feeCharges)()->sole()->amount)->toBe(500);

    ($this->inCondo)(fn () => LateFeeRule::query()->update(['type' => 'fixed', 'value' => 5_000]));
    ($this->apply)('2027-01-16');
    expect(($this->feeCharges)()->last()?->amount)->toBe(5_000);
});

it('redondea el porcentaje al centavo', function (int $balance, int $value, int $expected) {
    expect((new LateFeeRule(['type' => LateFeeType::Percent, 'value' => $value]))->feeFor($balance))->toBe($expected);
})->with([
    [30_000, 1_000, 3_000],
    [333, 1_000, 33],
    [335, 1_000, 34],
    [1, 10_000, 1],
    [1, 1, 0],
]);

it('una regla inactiva o con la cuenta de multas inactiva no carga nada', function () {
    $rule = ($this->rule)(['is_active' => false]);
    expect(($this->apply)()['fees'])->toBe(0);

    ($this->inCondo)(function () use ($rule) {
        $rule->update(['is_active' => true]);
        $this->fees->forceFill(['is_active' => false])->save();
    });
    expect(($this->apply)()['fees'])->toBe(0);
});

it('una unidad que dejó de recibir cargos no frena el proceso', function () {
    ($this->rule)();
    ($this->charge)($this->a102, '2026-11', 10_000, '2026-11-10');
    ($this->inCondo)(fn () => $this->a101->forceFill(['is_active' => false])->save());

    expect(($this->apply)()['fees'])->toBe(1)
        ->and(($this->feeCharges)()->sole()->unit_id)->toBe($this->a102->id);
});

it('el recordatorio va al responsable de pago con las multas y la deuda', function () {
    ($this->rule)();
    ($this->apply)();

    Notification::assertSentTo($this->rosa, LateFeeReminder::class, function (LateFeeReminder $reminder) {
        $mail = $reminder->toMail($this->rosa);
        $lines = implode("\n", $mail->introLines);

        return $mail->subject === 'Torres del Sol: tenés pagos vencidos en A-101'
            && str_contains($lines, 'Expensas 2026-11 (venció el 10/11/2026): multa de Bs. 30,00')
            && str_contains($lines, 'Hoy la unidad debe Bs. 630,00 en total.');
    });
});

it('sin responsable de pago no se manda correo, y la multa queda avisada', function () {
    ($this->rule)();
    ($this->charge)($this->a102, '2026-11', 10_000, '2026-11-10');

    expect(($this->apply)())->toBe(['fees' => 2, 'reminders' => 1])
        ->and(($this->inCondo)(fn () => LateFee::query()->whereNull('notified_at')->count()))->toBe(0);
});

it('guarda la regla de mora desde la cuenta', function () {
    $accountant = ($this->as)(CondominiumRole::Accountant);
    $url = '/condominio/cobranza/cuentas/'.$this->expen->id.'/mora';

    $accountant->put($url, ['fee_account_id' => $this->fees->id, 'grace_days' => 5, 'type' => 'percent', 'value' => '2,5', 'is_active' => true])
        ->assertSessionHasNoErrors()->assertRedirect();
    $accountant->put($url, ['fee_account_id' => $this->fees->id, 'grace_days' => 10, 'type' => 'fixed', 'value' => '50', 'is_active' => true])
        ->assertSessionHasNoErrors();

    $rule = ($this->inCondo)(fn () => LateFeeRule::query()->sole());
    expect($rule->type)->toBe(LateFeeType::Fixed)
        ->and($rule->value)->toBe(5_000)
        ->and($rule->grace_days)->toBe(10);

    $accountant->get('/condominio/cobranza/cuentas/'.$this->expen->id.'/editar')->assertInertia(fn (Assert $page) => $page
        ->where('late_fee_rule', ['fee_account_id' => $this->fees->id, 'grace_days' => 10, 'type' => 'fixed', 'value' => '50.00', 'is_active' => true])
        ->where('fee_accounts', fn ($accounts) => collect($accounts)->pluck('label')->all() === ['AGUA · Consumo de agua', 'MULTA · Multas por mora'])
        ->where('is_fee_account', false)
        ->where('can.late_fee', true));

    // La cuenta de multas sabe que es de multas.
    $accountant->get('/condominio/cobranza/cuentas/'.$this->fees->id.'/editar')
        ->assertInertia(fn (Assert $page) => $page->where('is_fee_account', true));
});

it('valida la regla de mora', function (Closure $data, string $field) {
    ($this->rule)(['account_id' => $this->water->id, 'fee_account_id' => $this->fees->id]);

    ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/cuentas/'.$this->expen->id.'/mora', [
        'fee_account_id' => $this->fees->id, 'grace_days' => 5, 'type' => 'percent', 'value' => '2', 'is_active' => true, ...$data($this),
    ])->assertSessionHasErrors($field);

    expect(($this->inCondo)(fn () => LateFeeRule::query()->where('account_id', $this->expen->id)->exists()))->toBeFalse();
})->with([
    'porcentaje mayor a 100' => [fn () => ['value' => '100,01'], 'value'],
    'valor cero' => [fn () => ['value' => '0'], 'value'],
    'gracia de más' => [fn () => ['grace_days' => 91], 'grace_days'],
    'tipo desconocido' => [fn () => ['type' => 'interes'], 'type'],
    'la misma cuenta' => [fn ($test) => ['fee_account_id' => $test->expen->id], 'fee_account_id'],
    'cuenta con su propia regla' => [fn ($test) => ['fee_account_id' => $test->water->id], 'fee_account_id'],
]);

it('una cuenta de multas no puede tener regla', function () {
    ($this->rule)();

    ($this->as)(CondominiumRole::Accountant)->put('/condominio/cobranza/cuentas/'.$this->fees->id.'/mora', [
        'fee_account_id' => $this->water->id, 'grace_days' => 5, 'type' => 'fixed', 'value' => '10', 'is_active' => true,
    ])->assertSessionHasErrors('account');
});

it('directorio ve la cuenta sin cambiar su regla de mora', function () {
    $board = ($this->as)(CondominiumRole::Board);

    $board->put('/condominio/cobranza/cuentas/'.$this->expen->id.'/mora', [
        'fee_account_id' => $this->fees->id, 'grace_days' => 5, 'type' => 'fixed', 'value' => '10', 'is_active' => true,
    ])->assertForbidden();
});

it('el comando recorre cada condominio y acepta una fecha', function () {
    ($this->rule)();

    $this->artisan('cobranza:aplicar-mora', ['--fecha' => '2026-11-20'])
        ->expectsTable(['Condominio', 'Multas', 'Recordatorios'], [['Torres del Sol', 1, 1]])
        ->assertSuccessful();
    $this->artisan('cobranza:aplicar-mora', ['--fecha' => '20/11/2026'])->assertFailed();

    expect(($this->feeCharges)()->sole()->due_date->toDateString())->toBe('2026-11-20');
});

it('no carga multas en otro condominio', function () {
    ($this->rule)();
    $other = Condominium::factory()->create(['name' => 'Otro']);
    app(EnsureSystemAccounts::class)->handle($other->id);

    $this->artisan('cobranza:aplicar-mora')->assertSuccessful();

    expect($this->tenant->run($other->id, fn () => Charge::query()->count()))->toBe(0)
        ->and(($this->feeCharges)())->toHaveCount(1);
});

it('corre cada mañana', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'cobranza:aplicar-mora'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 6 * * *')
        ->and($event->timezone)->toBe('America/La_Paz');
});

it('la base exige reglas coherentes y una multa por cargo', function (Closure $values, string $error) {
    $rule = ($this->rule)();

    expect(fn () => DB::table('late_fee_rules')->where('id', $rule->id)->update($values($this)))
        ->toThrow(QueryException::class, $error);
})->with([
    'porcentaje mayor a 100 %' => [fn () => ['value' => 10_001], 'late_fee_rules_value_check'],
    'valor cero' => [fn () => ['type' => 'fixed', 'value' => 0], 'late_fee_rules_value_check'],
    'tipo desconocido' => [fn () => ['type' => 'interes'], 'late_fee_rules_type_check'],
    'la misma cuenta' => [fn ($test) => ['fee_account_id' => $test->expen->id], 'late_fee_rules_accounts_check'],
    'gracia de más' => [fn () => ['grace_days' => 91], 'late_fee_rules_grace_check'],
]);

it('un cargo no puede tener dos multas', function () {
    ($this->rule)();
    ($this->apply)();
    $other = ($this->charge)($this->a101, '2026-12', 100, '2026-12-16', $this->fees);

    expect(fn () => ($this->inCondo)(fn () => LateFee::query()->create([
        'charge_id' => $this->november->id, 'fee_charge_id' => $other->id, 'applied_on' => '2026-12-16',
    ])))->toThrow(QueryException::class, 'late_fees_charge_id_unique');
});
