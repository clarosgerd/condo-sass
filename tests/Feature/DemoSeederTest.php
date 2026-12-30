<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\BudgetStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\AccountRate;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Budget;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\FundTransfer;
use App\Modules\Billing\Models\LateFee;
use App\Modules\Billing\Models\LateFeeRule;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Models\TreasuryTransfer;
use App\Modules\Billing\Support\ChargeSummary;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Models\Meeting;
use App\Modules\Support\Models\SupportMessage;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Tenancy\Database\Seeders\TenancyDemoSeeder;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Modules\Tenancy\Support\DemoDates;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
 * D9: `migrate:fresh --seed` deja una demo completa (03-modelo-de-datos.md §10).
 */

/*
 * Cargar la demo tarda: se carga una sola vez y se revisa todo en el mismo test.
 */
it('deja una demo completa', function () {
    Notification::fake();
    Storage::fake('local');
    // SP7: las fechas de la demo son relativas al mes actual (DemoDates); a mitad de mes, como un
    // día cualquiera de uso, y a una hora fija (la asistencia del personal depende de la hora).
    $this->travelTo(CarbonImmutable::now('America/La_Paz')->startOfMonth()->setDay(16)->setTime(10, 0));
    $this->seed(DatabaseSeeder::class);
    $this->tenant = app(TenantContext::class);

    // Carga la administradora, dos condominios y 16 viviendas más su Administración.
    $organization = Organization::query()->with('plan')->sole();

    expect($organization->name)->toBe('Gestora Andina')
        ->and($organization->plan?->name)->toBe('Premium')
        ->and(Condominium::query()->pluck('name')->sort()->values()->all())->toBe(['Jardines del Valle', 'Torres del Sur']);

    foreach (Condominium::all() as $condominium) {
        $this->tenant->run($condominium->id, function () {
            expect(Unit::query()->where('type', UnitType::Dwelling)->count())->toBe(8)
                ->and(Unit::query()->where('type', UnitType::Administration)->count())->toBe(1)
                ->and((float) Unit::query()->where('type', UnitType::Dwelling)->sum('aliquot'))->toBe(100.0);
        });
    }

    // Cada cuenta demo entra con su contraseña y tiene su rol.
    $roles = [
        'admin' => ['admin'],
        'directorio' => ['board'],
        'contador' => ['accountant'],
        'mantenimiento' => ['maintenance'],
        'guardia' => ['guard'],
        'propietario' => ['owner'],
        'inquilino' => ['tenant'],
    ];
    $torres = Condominium::query()->where('name', 'Torres del Sur')->sole();

    expect(Auth::validate(['email' => 'superadmin@demo.test', 'password' => TenancyDemoSeeder::PASSWORD]))->toBeTrue()
        ->and(User::query()->where('email', 'superadmin@demo.test')->sole()->is_superadmin)->toBeTrue();

    foreach ($roles as $account => $expected) {
        $user = User::query()->where('email', "{$account}@demo.test")->sole();

        expect(Auth::validate(['email' => $user->email, 'password' => TenancyDemoSeeder::PASSWORD]))->toBeTrue()
            ->and($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->is_superadmin)->toBeFalse();

        $this->tenant->run($torres->id, fn () => expect($user->fresh()->getRoleNames()->all())->toBe($expected));
    }

    // La propietaria está en los dos condominios y hay viviendas vacías.
    $propietaria = User::query()->where('email', 'propietario@demo.test')->sole();

    expect(UnitResident::query()->withoutGlobalScopes()->where('user_id', $propietaria->id)->count())->toBe(2);

    foreach (Condominium::all() as $condominium) {
        $this->tenant->run($condominium->id, function () {
            $empty = Unit::query()->where('type', UnitType::Dwelling)->doesntHave('residents')->count();

            expect($empty)->toBeGreaterThan(0)->toBeLessThan(8);
        });
    }

    // E1: cada condominio tiene EXPEN (de sistema), EXTRA, AGUA y MORA (la de las multas). RP2: las reservas
    // pagas de la demo crean RESER y GARAN (de sistema; GARAN en custodia). EG1: cuatro cuentas de egreso
    // con sus gastos de octubre a diciembre, uno anulado. RE5: dos egresos aplicados a tareas (y el
    // repuesto de la bomba), y en Torres del Sur el sueldo de Rosa Mamani como gasto fijo.
    foreach (Condominium::all() as $condominium) {
        $salary = $condominium->name === 'Torres del Sur' ? 1 : 0;
        $this->tenant->run($condominium->id, function () use ($salary) {
            expect(Account::query()->orderBy('code')->pluck('code')->all())->toBe(['AGUA', 'BANC', 'EXPEN', 'EXTRA', 'GARAN', 'LIMP', 'MANT', 'MORA', 'RESER', 'SEGU', 'SERV'])
                ->and(Account::query()->where('type', AccountType::Expense)->orderBy('code')->pluck('code')->all())->toBe(['BANC', 'LIMP', 'MANT', 'SEGU', 'SERV'])
                ->and(Expense::query()->count())->toBe(15 + $salary) // CO3: con la comisión del extracto, que se carga sola
                ->and(Expense::query()->whereNotNull('voided_at')->count())->toBe(1)
                ->and(Supplier::query()->count())->toBe(5) // SD1: dos recomendados a los residentes
                ->and(Supplier::query()->where('recommended', true)->count())->toBe(3)
                ->and(ExpenseTemplate::query()->count())->toBe(3 + $salary)
                ->and(Expense::query()->whereNotNull('template_id')->count())->toBe(9 + $salary)
                ->and(Expense::query()->whereNotNull('task_id')->count())->toBe(3)
                ->and(Expense::query()->whereNotNull('staff_member_id')->count())->toBe($salary)
                // PR1: el presupuesto de este año aprobado y el del próximo esperando al directorio.
                ->and(Budget::query()->orderBy('year')->pluck('status')->all())->toBe([BudgetStatus::Approved, BudgetStatus::Submitted])
                // CJ1: efectivo y cuenta de cobro con saldo inicial, todo movimiento en una caja, un depósito.
                ->and(Treasury::query()->whereNotNull('opening_on')->count())->toBe(2)
                ->and(Payment::query()->whereNull('treasury_id')->count())->toBe(0)
                ->and(TreasuryTransfer::query()->count())->toBe(1)
                // FO1: el fondo de reserva, alimentado por las cuotas extraordinarias, con un aporte a mano.
                ->and(Fund::query()->pluck('name')->all())->toBe(['Fondo de reserva'])
                ->and(Fund::query()->sole()->accounts()->whereNull('until')->with('account')->get()->pluck('account.code')->all())->toBe(['EXTRA'])
                ->and(FundTransfer::query()->count())->toBe(1)
                // CO2: el extracto del mes de la cuenta de cobro, con su archivo, sin cruzar y con propuestas.
                ->and(BankStatement::query()->count())->toBe(1)
                ->and(BankStatement::query()->sole()->file_path)->not->toBe('')
                ->and(BankStatementLine::query()->where('status', 'proposed')->count())->toBeGreaterThan(0)
                // CO3: la comisión se cargó sola como gasto bancario; lo demás queda para cruzar.
                ->and(BankStatementLine::query()->whereNotIn('status', ['pending', 'proposed'])->pluck('description')->all())->toBe(['Comisión mantenimiento de cuenta'])
                ->and(BankStatementLine::query()->where('description', 'Comisión mantenimiento de cuenta')->sole()->status)->toBe('registered')
                // CO3: los abonos por QR del día, propuestos juntos.
                ->and(BankStatementLine::query()->where('description', 'Abonos QR del día')->get()->every(fn (BankStatementLine $line): bool => $line->status === 'proposed' && $line->matches()->count() > 1))->toBeTrue()
                ->and(Account::query()->where('is_system', true)->orderBy('code')->pluck('code')->all())->toBe(['BANC', 'EXPEN', 'GARAN', 'RESER']);

            // E3: EXPEN con dos versiones por alícuota; EXTRA fija con un ajuste.
            $expen = Account::query()->where('code', 'EXPEN')->sole();
            $extra = Account::query()->where('code', 'EXTRA')->sole();

            expect($expen->rates()->orderBy('effective_from')->pluck('amount')->all())->toBe([400_000, 440_000])
                ->and($extra->rates()->sole()->overrides()->count())->toBe(1);

            // F2: EXPEN y EXTRA de octubre a diciembre (y el agua de diciembre, F4), cada cargo con su
            // débito en el libro.
            expect(ChargeBatch::query()->orderBy('period')->get()->map(fn (ChargeBatch $batch) => $batch->period->format('Y-m').' '.$batch->account->code)->all())
                ->toEqualCanonicalizing([...collect([-2, -1, 0])->flatMap(fn (int $month) => [DemoDates::ym($month).' EXPEN', DemoDates::ym($month).' EXTRA'])->all(), DemoDates::ym().' AGUA'])
                ->and(Charge::query()->count())->toBeGreaterThan(0)
                ->and(LedgerEntry::query()->where('source_type', 'charge')->count())->toBe(Charge::query()->count());

            // F5: el resumen por período y cuenta cuadra con los cargos de la demo.
            $summary = ChargeSummary::query()->get();
            // Por período y cuenta: los 7 lotes más las multas de diciembre (MORA) y, RP2, los cargos de
            // las reservas pagas de la demo (RESER y GARAN).
            expect($summary)->toHaveCount(10)
                ->and($summary->sum(fn (object $row): int => (int) $row->total))->toBe((int) Charge::query()->where('status', '!=', 'void')->sum('amount'))
                ->and($summary->sum(fn (object $row): int => (int) $row->balance))->toBe((int) Charge::query()->where('status', '!=', 'void')->sum(DB::raw('amount - paid_amount')));

            // G1: hay abonos; lo cobrado del resumen es lo asignado, y lo que sobra queda a favor.
            expect(Payment::query()->count())->toBeGreaterThan(0)
                ->and($summary->sum(fn (object $row): int => (int) $row->collected))->toBe((int) PaymentAllocation::query()->sum('amount'))
                ->and($summary->sum(fn (object $row): int => (int) $row->collected))->toBeGreaterThan(0)
                // G4: de esos Bs. 100 a favor por abono (CO3: por QR) se reintegraron Bs. 50 en uno; el agua de
                // diciembre (F4, creada después) usó otra parte del saldo a favor.
                ->and((int) Payment::query()->sum('amount') - (int) PaymentAllocation::query()->sum('amount') - (int) Refund::query()->sum('amount'))
                ->toBeGreaterThanOrEqual(0)->toBeLessThan(10_000 * Payment::query()->where('method', 'qr')->count() - 5_000)
                ->and(Refund::query()->count())->toBe(1)
                ->and(Charge::query()->where('status', 'pending')->count())->toBeGreaterThan(0)
                // G2: los recibos del condominio van de 1 en adelante, sin saltos.
                ->and(Payment::query()->orderBy('receipt_number')->pluck('receipt_number')->all())->toBe(range(1, Payment::query()->count()));

            // G3: la cuenta bancaria y una solicitud pendiente de propietario@ en cada condominio.
            expect(BankAccount::query()->count())->toBe(1)
                ->and(PaymentRequest::query()->where('status', 'pending')->with('submitter')->get()->map(fn (PaymentRequest $request) => $request->submitter?->email)->all())
                ->toBe(['propietario@demo.test']);
            Storage::disk('local')->assertExists(PaymentRequest::query()->pluck('receipt_path')->all());

            // H1: la demo tiene unidades con 1, 2 y 3 meses en mora (las que pagaron todo no deben nada).
            // Con la tolerancia de 1 mes, como en la referencia: 1 mes sigue VIGENTE, 2 o más EN MORA.
            $debts = collect(DebtStatus::perUnit(CarbonImmutable::now('America/La_Paz')->startOfDay()));
            $tolerance = BillingSettings::current()->delinquency_tolerance_months;
            expect($debts->pluck('months')->unique()->sort()->values()->all())->toBe([1, 2, 3])
                ->and($tolerance)->toBe(1)
                ->and($debts->filter(fn (array $debt) => DebtStatus::inArrears($debt['months'], $tolerance))->pluck('months')->unique()->sort()->values()->all())->toBe([2, 3]);
        });

        $this->tenant->run($condominium->id, function () {
            // F4: el agua de diciembre por lecturas, una por vivienda que recibe cargos.
            $water = Charge::query()->whereHas('account', fn ($query) => $query->where('code', 'AGUA'))->get();
            expect($water)->toHaveCount(Unit::query()->where('type', UnitType::Dwelling)->where('is_active', true)->count())
                ->and($water->every(fn (Charge $charge) => $charge->amount % 650 === 0 && $charge->amount >= 8 * 650))->toBeTrue();

            // H2: la regla de mora en EXPEN y una multa de Bs. 20 por cada expensa vencida e impaga.
            $rule = LateFeeRule::query()->with(['account', 'feeAccount'])->sole();
            expect($rule->account->code)->toBe('EXPEN')
                ->and($rule->feeAccount->code)->toBe('MORA')
                ->and(LateFee::query()->count())->toBeGreaterThan(0)
                ->and(LateFee::query()->with('feeCharge')->get()->every(fn (LateFee $fee) => $fee->feeCharge->amount === 2_000))->toBeTrue();

            // I2: tres comunicados publicados (uno para el primer bloque) y un borrador.
            expect(Announcement::query()->whereNotNull('published_at')->count())->toBe(3)
                ->and(Announcement::query()->whereNull('published_at')->count())->toBe(1)
                ->and(Announcement::query()->where('audience', 'block')->count())->toBe(1);

            // I3: reglamento, acta y balance, con su archivo en el disco privado. MT1: el acta de la
            // asamblea pasada, y una convocada para la semana que viene.
            expect(Document::query()->orderBy('id')->pluck('category')->map(fn ($category) => $category->value)->all())->toBe(['rules', 'minutes', 'financial', 'minutes'])
                ->and(Meeting::query()->orderBy('id')->pluck('status')->map(fn ($status) => $status->value)->all())->toBe(['closed', 'called']);
            Storage::disk('local')->assertExists(Document::query()->pluck('file_path')->all());

            // K1: General (del alta) y Vehicular.
            expect(AccessPoint::query()->orderBy('id')->pluck('name')->all())->toBe(['General', 'Vehicular']);

            // K2: seis visitas de los últimos tres días; dos siguen adentro, ninguna en el futuro.
            expect(Visit::query()->count())->toBe(6)
                ->and(Visit::query()->inside()->count())->toBe(2)
                ->and(Visit::query()->where('entered_at', '>', now())->exists())->toBeFalse()
                ->and(Visit::query()->where('entered_at', '<', now()->subDays(3)->startOfDay())->exists())->toBeFalse()
                ->and(RestrictedPerson::query()->where('document', '4455667')->whereNull('unit_id')->count())->toBe(1);

            // N1: propietario@ invitó a una persona para hoy y a un grupo. O3: la administración, al técnico.
            expect(VisitInvitation::query()->open()->orderBy('max_uses')->pluck('max_uses')->all())->toBe([1, 2, 20]);

            // P1: el personal doméstico de propietario@.
            expect(AuthorizedVisitor::query()->sole()->scheduleLabel())->toBe('Lun, Mié, Vie · 08:00 a 17:00');
        });

        // G3: inquilino@ (vive en Torres) tiene una rechazada con su motivo.
        $this->tenant->run($torres->id, fn () => expect(PaymentRequest::query()->where('status', 'rejected')->sole()->rejection_reason)
            ->toBe('El monto no coincide con el comprobante.'));
    }

    // J4: planes con precio de ejemplo y la cuenta de la administradora con la plataforma: noviembre
    // vencido, diciembre por vencer.
    expect(Plan::query()->orderBy('name')->pluck('monthly_price', 'name')->all())->toBe(['Básico' => 30_000, 'Demo' => null, 'Premium' => 60_000, 'Profesional' => 90_000])
        ->and(SubscriptionAccount::of([$organization->id], DemoDates::month()->setDay(18))[$organization->id])
        ->toBe(['billed' => 180_000, 'paid' => 60_000, 'balance' => 120_000, 'overdue' => 60_000, 'overdue_since' => DemoDates::month()->setDay(10)->toDateString()]);

    // Deja una invitación pendiente y el historial de auditoría.
    $this->tenant->run($torres->id, fn () => expect(UserInvitation::query()->pluck('email')->all())->toBe(['nuevo.guardia@demo.test']));

    expect(DB::table('activity_log')->where('condominium_id', $torres->id)->count())->toBeGreaterThan(10);

    // Ningún correo de la demo apunta a un dominio real.
    expect(User::query()->where('email', 'not like', '%@demo.test')->count())->toBe(0)
        ->and(Organization::query()->sole()->contact_email)->toEndWith('@demo.test');

    // Correrlo de nuevo no duplica nada.
    $before = User::query()->count();
    $payments = Payment::query()->withoutGlobalScopes()->count();

    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe($before)
        ->and(Organization::query()->count())->toBe(1)
        ->and(Account::query()->withoutGlobalScopes()->count())->toBe(22) // RP2: RESER y GARAN; EG1: cuatro de egreso; CO3: BANC; en los dos condominios
        ->and(Expense::query()->withoutGlobalScopes()->count())->toBe(31) // CO3: la comisión del extracto en cada condominio
        ->and(Supplier::query()->withoutGlobalScopes()->count())->toBe(10)
        ->and(ExpenseTemplate::query()->withoutGlobalScopes()->count())->toBe(7)
        ->and(AccountRate::query()->withoutGlobalScopes()->count())->toBe(6)
        ->and(ChargeBatch::query()->withoutGlobalScopes()->count())->toBe(14)
        ->and(LateFeeRule::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(Announcement::query()->withoutGlobalScopes()->count())->toBe(8)
        ->and(Document::query()->withoutGlobalScopes()->count())->toBe(8) // MT1: un acta por condominio
        ->and(Meeting::query()->withoutGlobalScopes()->count())->toBe(4)
        ->and(SupportTicket::query()->pluck('status')->map(fn ($status) => $status->value)->sort()->values()->all())->toBe(['in_progress', 'resolved']) // SP1
        ->and(SupportMessage::query()->count())->toBe(5)
        ->and(AccessPoint::query()->withoutGlobalScopes()->count())->toBe(4)
        ->and(Visit::query()->withoutGlobalScopes()->count())->toBe(12)
        ->and(RestrictedPerson::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(VisitInvitation::query()->withoutGlobalScopes()->count())->toBe(6)
        ->and(SubscriptionCharge::query()->count())->toBe(3)
        ->and(SubscriptionPayment::query()->count())->toBe(1)
        ->and(Payment::query()->withoutGlobalScopes()->count())->toBe($payments)
        ->and(PaymentRequest::query()->withoutGlobalScopes()->count())->toBe(3)
        ->and(BankAccount::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(Refund::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('no corre en producción', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(TenancyDemoSeeder::class)->run())->toThrow(RuntimeException::class, 'producción');
});
