<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Actions\ApproveBudget;
use App\Modules\Billing\Actions\CreateCharge;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\SaveBudget;
use App\Modules\Billing\Actions\SubmitBudget;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Budget;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Support\BudgetPdf;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * PR2 (PRE-03, PRE-04, PRE-05): la ejecución del presupuesto aprobado, la comparación en la
 * rendición, el aviso en el panel y la publicación para residentes.
 */

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    $this->condominium = Condominium::factory()->create(['timezone' => 'America/La_Paz']);
    app(EnsureSystemAccounts::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => app(TenantContext::class)->run($this->condominium->id, $callback);

    [$this->expen, $this->services, $this->maintenance] = ($this->in)(fn () => [
        Account::query()->where('code', 'EXPEN')->sole(),
        Account::factory()->create(['code' => 'SERV', 'name' => 'Servicios básicos', 'type' => AccountType::Expense]),
        Account::factory()->create(['code' => 'MANT', 'name' => 'Mantenimiento', 'type' => AccountType::Expense]),
    ]);

    // Lo real: la expensa de noviembre cobrada entera y la de diciembre a medias; servicios por
    // encima de lo previsto; mantenimiento sin presupuesto; un egreso anulado que no cuenta.
    ($this->in)(function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);

        foreach (['2026-11', '2026-12'] as $month) {
            app(CreateCharge::class)->handle($this->expen, [
                'unit_id' => $unit->id, 'concept' => 'Expensa', 'amount' => 30_000,
                'period' => CarbonImmutable::parse($month.'-01'), 'due_date' => CarbonImmutable::parse($month.'-10'),
            ]);
        }

        app(RegisterPayment::class)->handle(['unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => 30_000, 'paid_on' => CarbonImmutable::parse('2026-11-05')]);
        app(RegisterPayment::class)->handle(['unit_id' => $unit->id, 'method' => PaymentMethod::Cash, 'amount' => 20_000, 'paid_on' => CarbonImmutable::parse('2026-12-03')]);
        $expense = fn (Account $account, string $day, int $amount) => app(RegisterExpense::class)->handle([
            'account_id' => $account->id, 'spent_on' => CarbonImmutable::parse($day), 'description' => 'Gasto', 'amount' => $amount, 'method' => ExpenseMethod::Transfer,
        ]);
        $expense($this->services, '2026-11-09', 12_000);
        $expense($this->services, '2026-12-09', 15_000);
        $expense($this->maintenance, '2026-12-11', 5_000);
        app(VoidExpense::class)->handle($expense($this->services, '2026-12-12', 99_000), 'Cargado dos veces.');
    });

    $this->users = [];
    $this->as = function (CondominiumRole $role) {
        if (! isset($this->users[$role->value])) {
            $this->users[$role->value] = User::factory()->create();
            app(AddMember::class)->handle($this->condominium, $this->users[$role->value], $role);
        }

        return $this->actingAs($this->users[$role->value])->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };

    // El presupuesto 2026 aprobado: expensa 300 por mes; servicios, 100 en noviembre y diciembre.
    $this->approve = fn () => ($this->in)(function (): Budget {
        $budget = app(SaveBudget::class)->handle(2026, [
            ['account_id' => $this->expen->id, 'amounts' => array_fill(0, 12, 30_000)],
            ['account_id' => $this->services->id, 'amounts' => [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 10_000, 10_000]],
        ], 'Supuesto: la luz no sube.');
        app(SubmitBudget::class)->handle($budget);

        return app(ApproveBudget::class)->handle($budget);
    });
    $this->url = fn (string $path = '') => '/condominio/cobranza/presupuestos/2026'.$path;
    $this->props = function (string $url, string $component, CondominiumRole $role = CondominiumRole::Accountant): array {
        $props = [];
        ($this->as)($role)->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props, $component) {
            $page->component($component);
            $props = $page->toArray()['props'];
        });

        return $props;
    };
    $this->indicators = fn (CondominiumRole $role) => collect(($this->as)($role)->get('/dashboard')->viewData('page')['props']['indicators'])
        ->flatMap(fn (array $group) => $group['items'])->keyBy('key');
});

it('compara lo presupuestado con lo real del mes y del acumulado, por caja', function () {
    ($this->approve)();

    $props = ($this->props)(($this->url)('/ejecucion'), 'condominium/billing/budgets/execution');
    $income = collect($props['execution']['income'])->keyBy('account');
    $expenses = collect($props['execution']['expenses'])->keyBy('account');

    // Sin elegir: el mes en curso.
    expect($props['month'])->toBe(12)
        ->and($props['years'])->toBe([2026])
        ->and($income->get('EXPEN · '.$this->expen->name))->toMatchArray([
            'budgeted' => true, 'month_budget' => 30_000, 'month_actual' => 20_000,
            'ytd_budget' => 360_000, 'ytd_actual' => 50_000, 'year_budget' => 360_000, 'difference' => -310_000, 'percent' => 14,
        ])
        // El anulado no cuenta.
        ->and($expenses->get('SERV · Servicios básicos'))->toMatchArray([
            'month_budget' => 10_000, 'month_actual' => 15_000, 'ytd_budget' => 20_000, 'ytd_actual' => 27_000, 'difference' => 7_000, 'percent' => 135,
        ])
        // Con movimiento y sin presupuesto: entra igual.
        ->and($expenses->get('MANT · Mantenimiento'))->toMatchArray(['budgeted' => false, 'ytd_budget' => 0, 'ytd_actual' => 5_000, 'percent' => null])
        ->and($props['execution']['expense_total'])->toMatchArray(['ytd_budget' => 20_000, 'ytd_actual' => 32_000])
        ->and($props['execution']['result'])->toMatchArray(['ytd_budget' => 340_000, 'ytd_actual' => 18_000]);

    $november = ($this->props)(($this->url)('/ejecucion?month=11'), 'condominium/billing/budgets/execution');
    expect(collect($november['execution']['expenses'])->firstWhere('account', 'SERV · Servicios básicos'))
        ->toMatchArray(['month_actual' => 12_000, 'ytd_budget' => 10_000, 'ytd_actual' => 12_000, 'percent' => 120]);
});

it('la exporta en Excel como la pantalla', function () {
    ($this->approve)();

    /** @var TestResponse $response */
    $response = ($this->as)(CondominiumRole::Accountant)->get('/condominio/exportaciones/nueva/billing.budget-execution?format=xlsx&year=2026&month=12');
    $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
    $body = array_values(array_filter(array_slice($rows, 5), fn (array $row) => array_filter($row, fn ($cell) => $cell !== null) !== []));

    expect($rows[1][0])->toContain('2026, acumulado de enero a diciembre')
        ->and($rows[4])->toBe(['Cuenta', 'Presupuesto del mes', 'Real del mes', 'Presupuesto acumulado', 'Real acumulado', 'Diferencia', '% ejecutado', 'Presupuesto del año'])
        ->and(array_column($body, 0))->toBe([
            'Ingresos', 'EXPEN · '.$this->expen->name, 'Total ingresos',
            'Egresos', 'MANT · Mantenimiento', 'SERV · Servicios básicos', 'Total egresos', 'Resultado',
        ]);

    $services = collect($body)->firstWhere(0, 'SERV · Servicios básicos');
    expect((float) $services[4])->toBe(270.0)->and((int) $services[6])->toBe(135);
});

it('sin presupuesto aprobado no hay ejecución, y la ve solo quien ve la cobranza', function () {
    ($this->as)(CondominiumRole::Accountant)->get(($this->url)('/ejecucion'))->assertNotFound();

    ($this->approve)();

    foreach ([CondominiumRole::Board, CondominiumRole::Accountant, CondominiumRole::Admin] as $role) {
        ($this->as)($role)->get(($this->url)('/ejecucion'))->assertOk();
    }
    foreach ([CondominiumRole::Owner, CondominiumRole::Guard] as $role) {
        ($this->as)($role)->get(($this->url)('/ejecucion'))->assertForbidden();
        ($this->as)($role)->get('/condominio/exportaciones/nueva/billing.budget-execution?format=xlsx&year=2026')->assertForbidden();
    }
});

it('el panel avisa de los egresos que pasaron lo presupuestado en el año', function () {
    expect(($this->indicators)(CondominiumRole::Admin))->not->toHaveKey('budget_overspent');

    ($this->approve)();

    $indicator = ($this->indicators)(CondominiumRole::Board)->get('budget_overspent');
    expect($indicator)->toMatchArray(['value' => 1, 'tone' => 'danger', 'hint' => 'SERV · Servicios básicos (135 %)'])
        ->and($indicator['href'])->toEndWith('/condominio/cobranza/presupuestos/2026/ejecucion')
        ->and(($this->indicators)(CondominiumRole::Accountant))->toHaveKey('budget_overspent')
        ->and(($this->indicators)(CondominiumRole::Owner))->not->toHaveKey('budget_overspent');
});

it('la rendición del mes lleva la comparación con el presupuesto', function () {
    $as = ($this->as)(CondominiumRole::Accountant);
    $without = ($this->props)('/condominio/cobranza/rendiciones/2026-11', 'condominium/billing/monthly-reports/show');
    expect($without['data']['budget'])->toBeNull();

    ($this->approve)();
    $as->put('/condominio/cobranza/rendiciones/2026-11', ['opening_balance' => '0', 'notes' => null])->assertSessionHasNoErrors();
    $as->post('/condominio/cobranza/rendiciones/2026-11/cerrar')->assertSessionHasNoErrors();

    $budget = ($this->props)('/condominio/cobranza/rendiciones/2026-11', 'condominium/billing/monthly-reports/show')['data']['budget'];
    expect($budget)->toMatchArray(['year' => 2026, 'month' => 11, 'version' => 1])
        ->and(collect($budget['expenses'])->firstWhere('account', 'SERV · Servicios básicos'))
        ->toMatchArray(['month_budget' => 10_000, 'month_actual' => 12_000, 'ytd_budget' => 10_000, 'ytd_actual' => 12_000]);

    // La foto queda fija y también va en el PDF para residentes.
    $report = ($this->in)(fn () => MonthlyReport::query()->where('period', '2026-11-01')->sole());
    expect(data_get($report->snapshot, 'budget.version'))->toBe(1)
        ->and(($this->in)(fn () => view('billing::reports.monthly', MonthlyReportPdf::viewData($report, residents: true))->render()))
        ->toContain('Comparación con el presupuesto')->toContain('Presupuesto 2026, versión 1');
});

it('el directorio publica el aprobado para residentes, una vez, con aviso', function () {
    $budget = ($this->approve)();
    $show = fn (CondominiumRole $role) => ($this->props)(($this->url)(), 'condominium/billing/budgets/show', $role);

    expect($show(CondominiumRole::Admin)['can']['publish'])->toBeFalse()
        ->and($show(CondominiumRole::Board)['can']['publish'])->toBeTrue();
    ($this->as)(CondominiumRole::Admin)->post(($this->url)('/publicar'))->assertForbidden();

    ($this->as)(CondominiumRole::Board)->post(($this->url)('/publicar'))->assertSessionHasNoErrors()->assertRedirect(($this->url)());

    $budget = ($this->in)(fn () => Budget::query()->findOrFail($budget->id));
    expect($budget->published_at)->not->toBeNull()->and($budget->published_by)->toBe($this->users['board']->id);

    $document = ($this->in)(fn () => Document::query()->findOrFail($budget->document_id));
    expect($document)->title->toBe('Presupuesto 2026')
        ->category->toBe(DocumentCategory::Financial)
        ->file_name->toBe('presupuesto-2026-v1.pdf')
        ->and($document->roles)->toEqualCanonicalizing(['owner', 'tenant', 'board', 'accountant']);

    $announcement = ($this->in)(fn () => Announcement::query()->sole());
    expect($announcement)->audience->toBe(AnnouncementAudience::All)->published_at->not->toBeNull();

    // Una sola vez por versión.
    expect($show(CondominiumRole::Board)['can']['publish'])->toBeFalse()
        ->and($show(CondominiumRole::Board)['approved']['published_at'])->not->toBeNull();
    ($this->as)(CondominiumRole::Board)->post(($this->url)('/publicar'))->assertForbidden();

    // Solo totales: sin las notas del directorio.
    $html = ($this->in)(fn () => view('billing::budgets.residents', BudgetPdf::viewData($budget))->render());
    expect($html)->toContain('Presupuesto 2026')->toContain('SERV · Servicios básicos')->not->toContain('la luz no sube');
});
