<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\MonthlyReportPdf;
use App\Modules\Community\Enums\AnnouncementAudience;
use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\Document;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * RE4: rendición de cuentas mensual (REP-06) y su publicación a los residentes (REP-07). La arma y
 * la cierra la administración, la aprueba el directorio (D-02) y recién ahí se publica, solo con
 * totales.
 */

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->inCondo = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    [$this->a101, $this->a102] = ($this->inCondo)(fn () => [
        Unit::factory()->create(['code' => 'A-101']),
        Unit::factory()->create(['code' => 'A-102']),
    ]);
    [$this->expen, $this->services, $this->light] = ($this->inCondo)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
        Supplier::query()->create(['name' => 'Electricidad del Valle', 'nit' => '1000000017']),
    ]);

    $this->charge = fn (Unit $unit, string $month, int $amount) => ($this->inCondo)(fn () => app(CreateCharge::class)->handle($this->expen, [
        'unit_id' => $unit->id, 'concept' => 'Expensa '.$month, 'amount' => $amount,
        'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
    ]));
    $this->pay = fn (Unit $unit, int $amount, string $paidOn) => ($this->inCondo)(fn () => app(RegisterPayment::class)->handle([
        'unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => $amount, 'paid_on' => CarbonImmutable::parse($paidOn),
    ]));
    $this->spend = fn (string $on, int $amount) => ($this->inCondo)(fn () => app(RegisterExpense::class)->handle([
        'account_id' => $this->services->id, 'spent_on' => CarbonImmutable::parse($on), 'description' => 'Luz '.$on,
        'amount' => $amount, 'method' => ExpenseMethod::Transfer, 'supplier_id' => $this->light->id,
    ]));

    // Octubre: entra la expensa de A-101 y se paga la luz. Noviembre: A-101 paga y A-102 no.
    ($this->charge)($this->a101, '2026-10', 30_000);
    ($this->pay)($this->a101, 30_000, '2026-10-05');
    $this->octoberExpense = ($this->spend)('2026-10-08', 10_000);
    ($this->charge)($this->a101, '2026-11', 30_000);
    ($this->charge)($this->a102, '2026-11', 30_000);
    ($this->pay)($this->a101, 30_000, '2026-11-05');
    ($this->spend)('2026-11-09', 20_000);

    $this->users = [];
    $this->as = function (CondominiumRole $role) {
        if (! isset($this->users[$role->value])) {
            $this->users[$role->value] = User::factory()->create();
            app(AddMember::class)->handle($this->condominium, $this->users[$role->value], $role);
        }

        return $this->actingAs($this->users[$role->value])->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->url = fn (string $period, string $action = '') => '/condominio/cobranza/rendiciones/'.$period.($action === '' ? '' : '/'.$action);
    $this->props = function (string $period, CondominiumRole $role = CondominiumRole::Accountant): array {
        $props = [];
        ($this->as)($role)->get(($this->url)($period))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->component('condominium/billing/monthly-reports/show');
                $props = $page->toArray()['props'];
            });

        return $props;
    };
    $this->report = fn (string $period) => ($this->inCondo)(fn () => MonthlyReport::query()->where('period', $period.'-01')->first());

    // Arma octubre (la primera: lleva el saldo inicial) y la cierra.
    $this->closeOctober = function () {
        ($this->as)(CondominiumRole::Accountant)->put(($this->url)('2026-10'), ['opening_balance' => '1000', 'notes' => 'Se cambió el medidor.'])->assertSessionHasNoErrors();
        ($this->as)(CondominiumRole::Accountant)->post(($this->url)('2026-10', 'cerrar'))->assertSessionHasNoErrors();
    };
    $this->approveOctober = function () {
        ($this->closeOctober)();
        ($this->as)(CondominiumRole::Board)->post(($this->url)('2026-10', 'aprobar'))->assertSessionHasNoErrors();
    };
});

it('arma la rendición en vivo, la cierra y deja los números fijos', function () {
    $draft = ($this->props)('2026-10');
    expect($draft)->toMatchArray(['status' => 'draft', 'is_first' => true, 'live' => true])
        ->and($draft['data'])->toMatchArray(['income_total' => 30_000, 'expense_total' => 10_000, 'result' => 20_000])
        ->and($draft['data']['expenses'][0]['items'][0])->toMatchArray(['supplier' => 'Electricidad del Valle', 'amount' => 10_000])
        ->and($draft['can'])->toBe(['edit' => true, 'review' => false]);

    ($this->closeOctober)();

    $closed = ($this->props)('2026-10');
    expect($closed)->toMatchArray(['status' => 'closed', 'status_label' => 'Esperando aprobación', 'live' => false, 'blockers' => []])
        ->and($closed['data'])->toMatchArray(['opening_balance' => 100_000, 'closing_balance' => 120_000, 'notes' => 'Se cambió el medidor.'])
        ->and($closed['can']['edit'])->toBeFalse();

    // Un cobro con fecha de octubre registrado después no cambia la rendición cerrada.
    ($this->pay)($this->a102, 5_000, '2026-10-20');
    expect(($this->props)('2026-10')['data']['income_total'])->toBe(30_000);
});

it('va en orden: el mes tiene que haber terminado y el anterior estar aprobado', function () {
    $december = ($this->props)('2026-12');
    expect($december['blockers'])->toContain('El mes todavía no terminó.');

    // Noviembre sin octubre: falta la rendición anterior.
    ($this->as)(CondominiumRole::Accountant)->put(($this->url)('2026-11'), ['opening_balance' => '0'])->assertSessionHasNoErrors();
    expect(($this->props)('2026-11')['is_first'])->toBeTrue();

    ($this->closeOctober)();
    $november = ($this->props)('2026-11');
    expect($november['is_first'])->toBeFalse()
        ->and($november['blockers'])->toBe(['La rendición de octubre de 2026 todavía no está aprobada.']);
    ($this->as)(CondominiumRole::Accountant)->post(($this->url)('2026-11', 'cerrar'))->assertSessionHasErrors('report');

    ($this->as)(CondominiumRole::Board)->post(($this->url)('2026-10', 'aprobar'))->assertSessionHasNoErrors();
    ($this->as)(CondominiumRole::Accountant)->post(($this->url)('2026-11', 'cerrar'))->assertSessionHasNoErrors();

    // Noviembre arranca con el saldo final de octubre, aunque guardaran otro saldo inicial.
    expect(($this->report)('2026-11')->snapshot)->toMatchArray(['opening_balance' => 120_000, 'closing_balance' => 130_000])
        ->and(($this->report)('2026-11')->snapshot['debt'])->toMatchArray(['overdue' => 30_000, 'units' => 2]);
    ($this->as)(CondominiumRole::Accountant)->post(($this->url)('2026-12', 'cerrar'))->assertSessionHasErrors('report');
});

it('lleva al mes siguiente lo que se registró con fecha de un mes ya cerrado', function () {
    ($this->approveOctober)();
    $this->travel(5)->minutes();

    ($this->pay)($this->a102, 30_000, '2026-10-28');

    expect(($this->props)('2026-11')['data'])->toMatchArray([
        'late' => ['payments' => 30_000, 'refunds' => 0, 'amount' => 30_000],
        'income_total' => 60_000,
        'opening_balance' => 120_000,
        'closing_balance' => 160_000,
    ]);
});

it('no deja registrar ni anular egresos en un mes cerrado', function () {
    ($this->closeOctober)();

    expect(fn () => ($this->spend)('2026-10-20', 5_000))->toThrow(ValidationException::class, 'ya está cerrada');
    expect(fn () => ($this->inCondo)(fn () => app(VoidExpense::class)->handle($this->octoberExpense, 'Error')))->toThrow(ValidationException::class);
    expect(($this->inCondo)(fn () => Expense::query()->whereNull('voided_at')->count()))->toBe(2);

    // Noviembre sigue abierto.
    ($this->spend)('2026-11-20', 5_000);
});

it('el directorio la observa y vuelve a la administración para corregirla', function () {
    ($this->closeOctober)();

    ($this->as)(CondominiumRole::Board)->post(($this->url)('2026-10', 'observar'), ['reason' => ''])->assertSessionHasErrors('reason');
    ($this->as)(CondominiumRole::Board)->post(($this->url)('2026-10', 'observar'), ['reason' => 'Falta la factura de la luz.'])->assertSessionHasNoErrors();

    $observed = ($this->props)('2026-10');
    expect($observed)->toMatchArray(['status' => 'observed', 'live' => true, 'closed' => null])
        ->and($observed['observed']['reason'])->toBe('Falta la factura de la luz.')
        ->and($observed['can']['edit'])->toBeTrue();

    // Ya se puede corregir el mes y volver a cerrarla.
    ($this->spend)('2026-10-25', 2_000);
    ($this->as)(CondominiumRole::Accountant)->post(($this->url)('2026-10', 'cerrar'))->assertSessionHasNoErrors();
    expect(($this->report)('2026-10'))->status->toBe(MonthlyReportStatus::Closed)
        ->observation->toBeNull()
        ->snapshot->toMatchArray(['expense_total' => 12_000]);
});

it('al aprobarla la publica en documentos para los residentes y les avisa', function () {
    ($this->approveOctober)();

    $report = ($this->report)('2026-10');
    expect($report)->status->toBe(MonthlyReportStatus::Approved)->document_id->not->toBeNull();

    $document = ($this->inCondo)(fn () => Document::query()->findOrFail($report->document_id));
    expect($document)->title->toBe('Rendición de cuentas de octubre de 2026')
        ->category->toBe(DocumentCategory::Financial)
        ->file_name->toBe('rendicion-2026-10.pdf')
        ->and($document->roles)->toEqualCanonicalizing(['owner', 'tenant', 'board', 'accountant']);

    $announcement = ($this->inCondo)(fn () => Announcement::query()->sole());
    expect($announcement)->audience->toBe(AnnouncementAudience::All)->published_at->not->toBeNull()
        ->and($announcement->body)->not->toContain('A-102');

    expect(($this->props)('2026-10', CondominiumRole::Board))->toMatchArray(['status' => 'approved'])
        ->and(($this->props)('2026-10', CondominiumRole::Board)['can'])->toBe(['edit' => false, 'review' => false]);
    ($this->as)(CondominiumRole::Board)->post(($this->url)('2026-10', 'aprobar'))->assertForbidden();
});

it('la versión para residentes lleva solo totales: sin el detalle de egresos ni las notas', function () {
    ($this->approveOctober)();
    $report = ($this->report)('2026-10');

    $full = ($this->inCondo)(fn () => view('billing::reports.monthly', MonthlyReportPdf::viewData($report))->render());
    $residents = ($this->inCondo)(fn () => view('billing::reports.monthly', MonthlyReportPdf::viewData($report, residents: true))->render());

    expect($full)->toContain('Electricidad del Valle')->toContain('Se cambió el medidor.')->toContain('Viviendas en mora')
        ->and($residents)->toContain('Servicios básicos')
        ->not->toContain('Electricidad del Valle')
        ->not->toContain('Se cambió el medidor.')
        ->not->toContain('Viviendas en mora');

    ($this->as)(CondominiumRole::Accountant)->get(($this->url)('2026-10', 'pdf'))->assertOk()->assertDownload('rendicion-2026-10.pdf');
});

it('cada rol hace solo lo suyo', function () {
    // El directorio no la arma ni la cierra.
    ($this->as)(CondominiumRole::Board)->put(($this->url)('2026-10'), ['opening_balance' => '0'])->assertForbidden();
    ($this->as)(CondominiumRole::Board)->post(($this->url)('2026-10', 'cerrar'))->assertForbidden();

    ($this->closeOctober)();

    // La administración no se aprueba a sí misma, ni puede tocarla cerrada.
    ($this->as)(CondominiumRole::Admin)->post(($this->url)('2026-10', 'aprobar'))->assertForbidden();
    ($this->as)(CondominiumRole::Admin)->post(($this->url)('2026-10', 'observar'), ['reason' => 'x'])->assertForbidden();
    ($this->as)(CondominiumRole::Admin)->put(($this->url)('2026-10'), ['notes' => 'otra'])->assertSessionHasErrors('notes');
    expect(($this->props)('2026-10', CondominiumRole::Board)['can'])->toBe(['edit' => false, 'review' => true]);

    // Los residentes la ven en documentos, no acá.
    ($this->as)(CondominiumRole::Owner)->get('/condominio/cobranza/rendiciones')->assertForbidden();
    ($this->as)(CondominiumRole::Owner)->get(($this->url)('2026-10', 'pdf'))->assertForbidden();

    ($this->as)(CondominiumRole::Accountant)->get(($this->url)('2027-01'))->assertNotFound();
    ($this->as)(CondominiumRole::Accountant)->get(($this->url)('2026-13'))->assertNotFound();
});

it('lista los meses con su estado y avisa en el panel lo que espera a cada uno', function () {
    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/rendiciones')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('condominium/billing/monthly-reports/index')
            ->where('started', false)
            ->where('months', [['period' => '2026-11', 'status' => null, 'status_label' => 'Sin armar', 'closing_balance' => null]]));

    ($this->closeOctober)();

    ($this->as)(CondominiumRole::Accountant)->get('/condominio/cobranza/rendiciones')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('started', true)
            ->where('months.0', ['period' => '2026-11', 'status' => null, 'status_label' => 'Sin armar', 'closing_balance' => null])
            ->where('months.1', ['period' => '2026-10', 'status' => 'closed', 'status_label' => 'Esperando aprobación', 'closing_balance' => 120_000]));

    $indicator = fn (CondominiumRole $role, string $key): ?array => collect(($this->as)($role)->get('/dashboard')->viewData('page')['props']['indicators'])
        ->flatMap(fn (array $group) => $group['items'])->firstWhere('key', $key);

    expect($indicator(CondominiumRole::Board, 'monthly_reports_to_approve'))->toMatchArray(['value' => 1])
        ->and($indicator(CondominiumRole::Accountant, 'monthly_reports_to_approve'))->toBeNull()
        ->and($indicator(CondominiumRole::Accountant, 'monthly_reports_to_close'))->toMatchArray(['value' => 1]);
});

it('cada condominio tiene sus rendiciones', function () {
    ($this->closeOctober)();

    $other = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($other->id);
    $admin = User::factory()->create();
    app(AddMember::class)->handle($other, $admin, CondominiumRole::Accountant);

    $this->actingAs($admin)->withSession([ResolveCondominium::SESSION_KEY => $other->id])
        ->get('/condominio/cobranza/rendiciones/2026-10')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('status', 'draft')->where('is_first', true)->where('data.income_total', 0));
});
