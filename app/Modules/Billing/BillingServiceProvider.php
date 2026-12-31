<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Actions\StartQrPayment;
use App\Modules\Billing\Console\ApplyLateFeesCommand;
use App\Modules\Billing\Console\NotifyExpiringQrCommand;
use App\Modules\Billing\Listeners\BlockUnitDeletionWithMovements;
use App\Modules\Billing\Listeners\CreateSystemAccounts;
use App\Modules\Billing\Listeners\NotifyQrPaymentInReview;
use App\Modules\Billing\Listeners\RegisterQrPayment;
use App\Modules\Billing\Listings\AccountBookList;
use App\Modules\Billing\Listings\AccountList;
use App\Modules\Billing\Listings\BankReconciliationList;
use App\Modules\Billing\Listings\BudgetExecutionList;
use App\Modules\Billing\Listings\ChargeBatchList;
use App\Modules\Billing\Listings\ChargeList;
use App\Modules\Billing\Listings\ChargeSummaryList;
use App\Modules\Billing\Listings\CollectionByAccountList;
use App\Modules\Billing\Listings\CollectionByMethodList;
use App\Modules\Billing\Listings\DebtAgingList;
use App\Modules\Billing\Listings\DebtList;
use App\Modules\Billing\Listings\ExpenseBreakdownList;
use App\Modules\Billing\Listings\ExpenseList;
use App\Modules\Billing\Listings\FundMovementsList;
use App\Modules\Billing\Listings\IncomeAndExpensesList;
use App\Modules\Billing\Listings\PaymentList;
use App\Modules\Billing\Listings\PaymentRequestList;
use App\Modules\Billing\Listings\PurchaseBookList;
use App\Modules\Billing\Listings\QrDailyReport;
use App\Modules\Billing\Listings\QrPaymentList;
use App\Modules\Billing\Listings\RefundList;
use App\Modules\Billing\Listings\SupplierList;
use App\Modules\Billing\Listings\TreasuryMovementsList;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Budget;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\FundTransfer;
use App\Modules\Billing\Models\LateFeeRule;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Models\TreasuryTransfer;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Billing\Policies\AccountPolicy;
use App\Modules\Billing\Policies\BankAccountPolicy;
use App\Modules\Billing\Policies\BankStatementPolicy;
use App\Modules\Billing\Policies\BillingSettingsPolicy;
use App\Modules\Billing\Policies\BudgetPolicy;
use App\Modules\Billing\Policies\ChargeBatchPolicy;
use App\Modules\Billing\Policies\ChargePolicy;
use App\Modules\Billing\Policies\ExpensePolicy;
use App\Modules\Billing\Policies\ExpenseTemplatePolicy;
use App\Modules\Billing\Policies\FundPolicy;
use App\Modules\Billing\Policies\FundTransferPolicy;
use App\Modules\Billing\Policies\LateFeeRulePolicy;
use App\Modules\Billing\Policies\MonthlyReportPolicy;
use App\Modules\Billing\Policies\PaymentPolicy;
use App\Modules\Billing\Policies\PaymentRequestPolicy;
use App\Modules\Billing\Policies\RefundPolicy;
use App\Modules\Billing\Policies\ResidentAccessPolicy;
use App\Modules\Billing\Policies\SupplierPolicy;
use App\Modules\Billing\Policies\TreasuryPolicy;
use App\Modules\Billing\Policies\TreasuryTransferPolicy;
use App\Modules\Billing\Policies\UtilityProviderPolicy;
use App\Modules\Billing\Support\BillingIndicators;
use App\Modules\Billing\Support\Bills\BillReader;
use App\Modules\Billing\Support\Bills\ClaudeBillReader;
use App\Modules\Billing\Support\BudgetIndicators;
use App\Modules\Billing\Support\CollectedBase;
use App\Modules\Billing\Support\CondominiumResidentDebt;
use App\Modules\Billing\Support\FixedExpenseIndicators;
use App\Modules\Billing\Support\MonthlyReportIndicators;
use App\Modules\Payments\Events\PaymentConfirmed;
use App\Modules\Payments\Events\PaymentNeedsReview;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\PaymentPurposes;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Events\CondominiumCreated;
use App\Modules\Tenancy\Events\UnitDeleting;
use App\Shared\Dashboard\Dashboard;
use App\Shared\Export\ExportRegistry;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use App\Shared\Platform\ResidentDebt;
use App\Shared\Platform\UsageBase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Billing: cobranza manual de la fase 1A (cuentas, tarifas, cargos, abonos, mora y libro).
 */
final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // PL2: la base del cobro por uso de la plataforma.
        $this->app->bind(UsageBase::class, CollectedBase::class);
        // PL3: la morosidad de los residentes, para el tablero de la plataforma.
        $this->app->bind(ResidentDebt::class, CondominiumResidentDebt::class);
        // SP6: la lectura de facturas con IA; sin ANTHROPIC_API_KEY queda la carga a mano.
        $this->app->bind(BillReader::class, function (): BillReader {
            $key = config('services.anthropic.key');
            $model = config('services.anthropic.utility_model');

            return new ClaudeBillReader(is_string($key) && $key !== '' ? $key : null, is_string($model) && $model !== '' ? $model : 'claude-opus-5-6');
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'billing');

        Gate::policy(Account::class, AccountPolicy::class);
        Gate::policy(ChargeBatch::class, ChargeBatchPolicy::class);
        Gate::policy(Charge::class, ChargePolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(PaymentRequest::class, PaymentRequestPolicy::class);
        Gate::policy(BankAccount::class, BankAccountPolicy::class);
        Gate::policy(Refund::class, RefundPolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(ExpenseTemplate::class, ExpenseTemplatePolicy::class);
        Gate::policy(MonthlyReport::class, MonthlyReportPolicy::class);
        Gate::policy(Budget::class, BudgetPolicy::class);
        Gate::policy(Treasury::class, TreasuryPolicy::class);
        Gate::policy(TreasuryTransfer::class, TreasuryTransferPolicy::class);
        Gate::policy(Fund::class, FundPolicy::class);
        Gate::policy(BankStatement::class, BankStatementPolicy::class);
        Gate::policy(FundTransfer::class, FundTransferPolicy::class);
        Gate::policy(UtilityProvider::class, UtilityProviderPolicy::class);
        Gate::policy(BillingSettings::class, BillingSettingsPolicy::class);
        Gate::policy(LateFeeRule::class, LateFeeRulePolicy::class);
        Gate::define(ResidentAccessPolicy::RESIDENT, [ResidentAccessPolicy::class, 'resident']);
        Gate::define(ResidentAccessPolicy::OWN_UNIT, [ResidentAccessPolicy::class, 'ownUnit']);

        if ($this->app->runningInConsole()) {
            $this->commands([ApplyLateFeesCommand::class, NotifyExpiringQrCommand::class]);
        }

        $this->registerExports();

        // RE1: la cobranza en el panel, para quien ve los abonos.
        $this->app->make(Dashboard::class)->register(
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Payment::class),
            fn (): array => $this->app->make(BillingIndicators::class)->handle(),
        );

        // RE4: la rendición que espera al directorio, o que la administración tiene que cerrar o corregir.
        $this->app->make(Dashboard::class)->register(
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', MonthlyReport::class),
            fn (): array => $this->app->make(MonthlyReportIndicators::class)->handle(),
        );
        // PR1: el presupuesto para aprobar (directorio) u observado (administración).
        $this->app->make(Dashboard::class)->register(
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Budget::class),
            fn (): array => $this->app->make(BudgetIndicators::class)->handle(),
        );

        // EG2: los gastos fijos del mes que faltan cargar, para quien registra egresos.
        $this->app->make(Dashboard::class)->register(
            fn (User $user): bool => Gate::forUser($user)->allows('create', Expense::class),
            fn (): array => $this->app->make(FixedExpenseIndicators::class)->handle(),
        );

        Event::listen(CondominiumCreated::class, CreateSystemAccounts::class);
        Event::listen(UnitDeleting::class, BlockUnitDeletionWithMovements::class);

        // W1: el pago de expensas por QR.
        Event::listen(PaymentConfirmed::class, RegisterQrPayment::class);
        Event::listen(PaymentNeedsReview::class, NotifyQrPaymentInReview::class);
        $this->app->make(PaymentPurposes::class)->register(StartQrPayment::PURPOSE, function (int $intentId, array $subject): array {
            $unitId = (int) $subject['unit_id'];
            $payment = Payment::query()->where('payment_intent_id', $intentId)->first();

            return [
                'title' => __('Expensas de :unit', ['unit' => app(DescribeUnits::class)->handle([$unitId])[$unitId]['code'] ?? '—']),
                'back_url' => route('condominium.billing.my-payments.index'),
                'payment_id' => $payment?->id,
                'receipt_url' => $payment === null ? null : route('condominium.billing.my-payments.payment-pdf', $payment->id),
            ];
        });

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
            // I1: la API del residente, dentro del condominio de X-Condominium-Id (como la de Tenancy).
            Route::middleware(['api', 'auth:sanctum', 'throttle:api', 'condominium.api'])
                ->prefix('api/v1')->name('api.v1.')
                ->group(__DIR__.'/Http/api.php');
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->section('billing', __('Cobranza'), order: 20);
        $navigation->add(new NavigationItem('billing', __('Cuentas'), 'condominium.billing.accounts.index', 'book-open', order: 10));
        $navigation->add(new NavigationItem('billing', __('Tarifas'), 'condominium.billing.rates.index', 'calculator', order: 20));
        $navigation->add(new NavigationItem('billing', __('Cargos'), 'condominium.billing.charges.summary', 'receipt', order: 30));
        // SP5: solo con el plan que tiene servicios (la ruta pide `plan.utilities`).
        $navigation->add(new NavigationItem('billing', __('Servicios'), 'condominium.billing.utilities.readings', 'zap', order: 35));
        $navigation->add(new NavigationItem('billing', __('Abonos'), 'condominium.billing.debts.index', 'wallet', order: 40));
        $navigation->add(new NavigationItem('billing', __('Egresos'), 'condominium.billing.expenses.index', 'banknote', order: 50));
        $navigation->add(new NavigationItem('billing', __('Proveedores'), 'condominium.billing.suppliers.index', 'truck', order: 60));
        // SD1 (ACC-21): los recomendados, en Comunidad (la sección la arma Community).
        $navigation->add(new NavigationItem('community', __('Proveedores recomendados'), 'condominium.suppliers.directory', 'wrench', order: 25));
        // SC2: en el menú de la plataforma, junto a Planes (20).
        $navigation->add(new NavigationItem('platform', __('Empresas de servicios'), 'platform.utility-providers.index', 'zap', order: 25));
        $navigation->add(new NavigationItem('billing', __('Rendiciones'), 'condominium.billing.monthly-reports.index', 'file-check', order: 70));
        $navigation->add(new NavigationItem('billing', __('Presupuesto'), 'condominium.billing.budgets.index', 'piggy-bank', order: 75));
        $navigation->add(new NavigationItem('billing', __('Cajas'), 'condominium.billing.treasuries.index', 'landmark', order: 65));
        $navigation->add(new NavigationItem('billing', __('Fondos'), 'condominium.billing.funds.index', 'vault', order: 67));
        $navigation->add(new NavigationItem('billing', __('Mis pagos'), 'condominium.billing.my-payments.index', 'hand-coins', order: 90));
    }

    /**
     * J1: cada tabla de cobranza se exporta con los mismos filtros y la misma habilidad que su
     * pantalla (tipo → habilidad → listado).
     */
    private function registerExports(): void
    {
        $registry = $this->app->make(ExportRegistry::class);
        $lists = [
            'billing.accounts' => [Account::class, AccountList::class],
            'billing.charge-batches' => [ChargeBatch::class, ChargeBatchList::class],
            'billing.charges' => [Charge::class, ChargeList::class],
            'billing.charge-summary' => [Charge::class, ChargeSummaryList::class],
            'billing.debts' => [Payment::class, DebtList::class],
            'billing.debt-aging' => [Payment::class, DebtAgingList::class],
            'billing.expenses' => [Expense::class, ExpenseList::class],
            'billing.suppliers' => [Supplier::class, SupplierList::class],
            'billing.expense-breakdown' => [Expense::class, ExpenseBreakdownList::class],
            'billing.purchase-book' => [Expense::class, PurchaseBookList::class],
            'billing.collection-accounts' => [Charge::class, CollectionByAccountList::class],
            'billing.collection-methods' => [Payment::class, CollectionByMethodList::class],
            'billing.payment-requests' => [PaymentRequest::class, PaymentRequestList::class],
            'billing.refunds' => [Refund::class, RefundList::class],
            'billing.payments' => [Payment::class, PaymentList::class],
            'billing.qr-payments' => [PaymentIntent::class, QrPaymentList::class],
            'billing.qr-daily' => [PaymentIntent::class, QrDailyReport::class],
        ];

        // RE3: los que mezclan cobros y egresos piden las dos habilidades.
        foreach (['billing.income-expenses' => IncomeAndExpensesList::class, 'billing.account-book' => AccountBookList::class] as $type => $list) {
            $registry->register(
                $type,
                fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Payment::class) && Gate::forUser($user)->allows('viewAny', Expense::class),
                fn (array $params) => new $list(Request::create('/', 'GET', $params)),
            );
        }

        // CJ1: los movimientos de una caja.
        $registry->register(
            'billing.treasury-movements',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Treasury::class),
            fn (array $params) => new TreasuryMovementsList(Request::create('/', 'GET', $params)),
        );

        // FO1: los movimientos de un fondo.
        $registry->register(
            'billing.fund-movements',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Fund::class),
            fn (array $params) => new FundMovementsList(Request::create('/', 'GET', $params)),
        );

        // CO2b: el reporte de conciliación de un extracto.
        $registry->register(
            'billing.bank-reconciliation',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Treasury::class),
            fn (array $params) => new BankReconciliationList(Request::create('/', 'GET', $params)),
        );

        // PR2: la ejecución del presupuesto, para quien ve la cobranza.
        $registry->register(
            'billing.budget-execution',
            fn (User $user): bool => Gate::forUser($user)->allows('viewAny', Budget::class),
            fn (array $params) => new BudgetExecutionList(Request::create('/', 'GET', $params)),
        );

        foreach ($lists as $type => [$model, $list]) {
            $registry->register(
                $type,
                fn (User $user): bool => Gate::forUser($user)->allows('viewAny', $model),
                fn (array $params) => new $list(Request::create('/', 'GET', $params)),
            );
        }
    }
}
