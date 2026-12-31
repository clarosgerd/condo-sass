<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\AccountController;
use App\Modules\Billing\Http\Controllers\AccountImportController;
use App\Modules\Billing\Http\Controllers\AccountRateController;
use App\Modules\Billing\Http\Controllers\AccountStatementController;
use App\Modules\Billing\Http\Controllers\BankAccountController;
use App\Modules\Billing\Http\Controllers\BudgetController;
use App\Modules\Billing\Http\Controllers\ChargeController;
use App\Modules\Billing\Http\Controllers\ChargeSummaryController;
use App\Modules\Billing\Http\Controllers\ConsumptionImportController;
use App\Modules\Billing\Http\Controllers\DebtStatusController;
use App\Modules\Billing\Http\Controllers\ExpenseController;
use App\Modules\Billing\Http\Controllers\ExpenseImportController;
use App\Modules\Billing\Http\Controllers\ExpenseTemplateController;
use App\Modules\Billing\Http\Controllers\ExtraordinaryChargeController;
use App\Modules\Billing\Http\Controllers\FinanceReportController;
use App\Modules\Billing\Http\Controllers\FixedExpenseLoadController;
use App\Modules\Billing\Http\Controllers\FundController;
use App\Modules\Billing\Http\Controllers\IndicatorController;
use App\Modules\Billing\Http\Controllers\LateFeeRuleController;
use App\Modules\Billing\Http\Controllers\MonthlyReportController;
use App\Modules\Billing\Http\Controllers\MyPaymentsController;
use App\Modules\Billing\Http\Controllers\PaymentController;
use App\Modules\Billing\Http\Controllers\PaymentRequestController;
use App\Modules\Billing\Http\Controllers\Platform\UtilityProviderController;
use App\Modules\Billing\Http\Controllers\QrPaymentController;
use App\Modules\Billing\Http\Controllers\QrReviewController;
use App\Modules\Billing\Http\Controllers\RecommendedSupplierController;
use App\Modules\Billing\Http\Controllers\RefundController;
use App\Modules\Billing\Http\Controllers\ReportController;
use App\Modules\Billing\Http\Controllers\SignedDocumentController;
use App\Modules\Billing\Http\Controllers\StatementController;
use App\Modules\Billing\Http\Controllers\StatementLineController;
use App\Modules\Billing\Http\Controllers\SupplierController;
use App\Modules\Billing\Http\Controllers\TreasuryController;
use App\Modules\Billing\Http\Controllers\UnitChargeController;
use App\Modules\Billing\Http\Controllers\UtilityBillController;
use App\Modules\Billing\Http\Controllers\UtilityController;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Budget;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\LateFeeRule;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Billing\Policies\ResidentAccessPolicy;
use App\Modules\Payments\Models\PaymentIntent;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Billing (cobranza). Todas llevan `can:` (B6) y van dentro del condominio
 * activo.
 */

// I1: PDFs para la app por URL firmada. Sin sesión: la firma (que da la API tras verificar el permiso) es la autorización.
Route::middleware('signed')->prefix('cobranza/documentos')->name('condominium.billing.signed.')->group(function () {
    Route::get('recibo/{condominium}/{payment}', [SignedDocumentController::class, 'receipt'])
        ->name('receipt')->whereNumber(['condominium', 'payment']);
    Route::get('estado-de-cuenta/{condominium}/{unit}', [SignedDocumentController::class, 'statement'])
        ->name('statement')->whereNumber(['condominium', 'unit']);
    Route::get('qr/{condominium}', [SignedDocumentController::class, 'qr'])
        ->name('qr')->whereNumber('condominium');
});

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/cobranza')->name('condominium.billing.')->group(function () {
    // E1: catálogo de cuentas.
    Route::get('cuentas', [AccountController::class, 'index'])
        ->name('accounts.index')->can('viewAny', Account::class);
    Route::get('cuentas/crear', [AccountController::class, 'create'])
        ->name('accounts.create')->can('create', Account::class);
    Route::post('cuentas', [AccountController::class, 'store'])
        ->name('accounts.store')->can('create', Account::class);
    // E2: carga por plantilla. Antes de {account}, para que "importar" no se lea como cuenta.
    Route::get('cuentas/importar', [AccountImportController::class, 'show'])
        ->name('accounts.import')->can('import', Account::class);
    Route::get('cuentas/importar/plantilla', [AccountImportController::class, 'template'])
        ->name('accounts.import.template')->can('import', Account::class);
    Route::post('cuentas/importar', [AccountImportController::class, 'store'])
        ->name('accounts.import.store')->can('import', Account::class);
    Route::get('cuentas/importar/errores/{report}', [AccountImportController::class, 'errors'])
        ->name('accounts.import.errors')->can('import', Account::class)->whereUuid('report');
    Route::get('cuentas/{account}/editar', [AccountController::class, 'edit'])
        ->name('accounts.edit')->can('update', 'account');
    Route::put('cuentas/{account}', [AccountController::class, 'update'])
        ->name('accounts.update')->can('update', 'account');
    // H2: regla de mora de la cuenta.
    Route::put('cuentas/{account}/mora', [LateFeeRuleController::class, 'update'])
        ->name('accounts.late-fee')->can('update', LateFeeRule::class);
    Route::delete('cuentas/{account}', [AccountController::class, 'destroy'])
        ->name('accounts.destroy')->can('delete', 'account');

    // E3: tarifas por cuenta.
    Route::get('tarifas', [AccountRateController::class, 'index'])
        ->name('rates.index')->can('viewAny', Account::class);
    Route::get('tarifas/{account}', [AccountRateController::class, 'show'])
        ->name('rates.show')->can('viewRates', 'account');
    Route::put('tarifas/{account}', [AccountRateController::class, 'update'])
        ->name('rates.update')->can('manageRates', 'account');
    Route::delete('tarifas/{account}/{rate}', [AccountRateController::class, 'destroy'])
        ->name('rates.destroy')->can('manageRates', 'account')->scopeBindings();

    // F2: cargos generados por período y generación con vista previa.
    Route::get('cargos', [ChargeController::class, 'index'])
        ->name('charges.index')->can('viewAny', ChargeBatch::class);
    Route::get('cargos/generar', [ChargeController::class, 'create'])
        ->name('charges.create')->can('create', ChargeBatch::class);
    Route::post('cargos/generar', [ChargeController::class, 'store'])
        ->name('charges.store')->can('create', ChargeBatch::class);
    // PL1: cuota extraordinaria con concepto, monto y fecha límite propios.
    Route::get('cargos/extraordinaria', [ExtraordinaryChargeController::class, 'create'])
        ->name('charges.extraordinary.create')->can('create', ChargeBatch::class);
    Route::post('cargos/extraordinaria', [ExtraordinaryChargeController::class, 'store'])
        ->name('charges.extraordinary.store')->can('create', ChargeBatch::class);
    Route::get('cargos/lotes/{batch}', [ChargeController::class, 'show'])
        ->name('charges.batches.show')->can('view', 'batch');

    // F4: consumos (agua) por plantilla. Generan cargos periódicos: el mismo permiso que generar.
    // SP4: solo con la función de servicios del plan (Profesional y Demo); lo ya cargado se conserva.
    Route::get('cargos/consumos', [ConsumptionImportController::class, 'show'])
        ->name('charges.consumption')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::get('cargos/consumos/plantilla', [ConsumptionImportController::class, 'template'])
        ->name('charges.consumption.template')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::post('cargos/consumos', [ConsumptionImportController::class, 'store'])
        ->name('charges.consumption.store')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::get('cargos/consumos/errores/{report}', [ConsumptionImportController::class, 'errors'])
        ->name('charges.consumption.errors')->can('plan.utilities')->can('create', ChargeBatch::class)->whereUuid('report');

    // SP5: servicios (luz, agua, gas u otro) del plan Profesional: lecturas del mes y medidores.
    Route::get('servicios', [UtilityController::class, 'readings'])
        ->name('utilities.readings')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::post('servicios', [UtilityController::class, 'storeReadings'])
        ->name('utilities.readings.store')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::get('servicios/medidores', [UtilityController::class, 'meters'])
        ->name('utilities.meters')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::put('servicios/medidores', [UtilityController::class, 'saveMeters'])
        ->name('utilities.meters.save')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::get('servicios/facturas', [UtilityBillController::class, 'index'])
        ->name('utilities.bills')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::post('servicios/facturas', [UtilityBillController::class, 'store'])
        ->name('utilities.bills.store')->can('plan.utilities')->can('create', ChargeBatch::class);
    Route::get('servicios/facturas/{bill}', [UtilityBillController::class, 'show'])
        ->name('utilities.bills.show')->can('plan.utilities')->can('create', ChargeBatch::class)->whereNumber('bill');
    Route::get('servicios/facturas/{bill}/archivo', [UtilityBillController::class, 'file'])
        ->name('utilities.bills.file')->can('plan.utilities')->can('create', ChargeBatch::class)->whereNumber('bill');
    Route::post('servicios/facturas/{bill}/confirmar', [UtilityBillController::class, 'verify'])
        ->name('utilities.bills.verify')->can('plan.utilities')->can('create', ChargeBatch::class)->whereNumber('bill');
    Route::post('servicios/facturas/{bill}/descartar', [UtilityBillController::class, 'discard'])
        ->name('utilities.bills.discard')->can('plan.utilities')->can('create', ChargeBatch::class)->whereNumber('bill');

    // F5: resumen por período y cuenta, con detalle por vivienda.
    Route::get('cargos/resumen', [ChargeSummaryController::class, 'index'])
        ->name('charges.summary')->can('viewAny', Charge::class);
    Route::get('cargos/resumen/{account}/{period}', [ChargeSummaryController::class, 'show'])
        ->name('charges.summary.show')->can('viewAny', Charge::class)->where('period', '\d{4}-\d{2}');

    // H3: indicadores de cobranza (los del resumen de cargos y los del estado de deudas).
    Route::get('indicadores', IndicatorController::class)
        ->name('indicators')->can('viewAny', Charge::class)->can('viewAny', Payment::class);

    // EG1: egresos del condominio y su directorio de proveedores.
    Route::get('egresos', [ExpenseController::class, 'index'])
        ->name('expenses.index')->can('viewAny', Expense::class);
    Route::get('egresos/nuevo', [ExpenseController::class, 'create'])
        ->name('expenses.create')->can('create', Expense::class);
    Route::post('egresos', [ExpenseController::class, 'store'])
        ->name('expenses.store')->can('create', Expense::class);
    // EG2: gastos fijos y carga por plantilla. Antes de {expense}, para que "fijos" o "importar" no
    // se lean como egreso.
    Route::get('egresos/fijos', [ExpenseTemplateController::class, 'index'])
        ->name('fixed-expenses.index')->can('viewAny', ExpenseTemplate::class);
    Route::get('egresos/fijos/nuevo', [ExpenseTemplateController::class, 'create'])
        ->name('fixed-expenses.create')->can('create', ExpenseTemplate::class);
    Route::post('egresos/fijos', [ExpenseTemplateController::class, 'store'])
        ->name('fixed-expenses.store')->can('create', ExpenseTemplate::class);
    Route::get('egresos/fijos/{template}/editar', [ExpenseTemplateController::class, 'edit'])
        ->name('fixed-expenses.edit')->can('update', 'template')->whereNumber('template');
    Route::put('egresos/fijos/{template}', [ExpenseTemplateController::class, 'update'])
        ->name('fixed-expenses.update')->can('update', 'template')->whereNumber('template');
    Route::delete('egresos/fijos/{template}', [ExpenseTemplateController::class, 'destroy'])
        ->name('fixed-expenses.destroy')->can('delete', 'template')->whereNumber('template');
    Route::get('egresos/fijos/cargar', [FixedExpenseLoadController::class, 'show'])
        ->name('fixed-expenses.load')->can('create', Expense::class);
    Route::post('egresos/fijos/cargar', [FixedExpenseLoadController::class, 'store'])
        ->name('fixed-expenses.confirm')->can('create', Expense::class);
    Route::get('egresos/importar', [ExpenseImportController::class, 'show'])
        ->name('expenses.import')->can('import', Expense::class);
    Route::get('egresos/importar/plantilla', [ExpenseImportController::class, 'template'])
        ->name('expenses.import.template')->can('import', Expense::class);
    Route::post('egresos/importar', [ExpenseImportController::class, 'store'])
        ->name('expenses.import.store')->can('import', Expense::class);
    Route::get('egresos/importar/errores/{report}', [ExpenseImportController::class, 'errors'])
        ->name('expenses.import.errors')->can('import', Expense::class)->whereUuid('report');
    Route::get('egresos/{expense}', [ExpenseController::class, 'show'])
        ->name('expenses.show')->can('view', 'expense')->whereNumber('expense');
    Route::get('egresos/{expense}/comprobante', [ExpenseController::class, 'receipt'])
        ->name('expenses.receipt')->can('view', 'expense')->whereNumber('expense');
    Route::post('egresos/{expense}/anular', [ExpenseController::class, 'void'])
        ->name('expenses.void')->can('void', 'expense')->whereNumber('expense');

    Route::get('proveedores', [SupplierController::class, 'index'])
        ->name('suppliers.index')->can('viewAny', Supplier::class);
    Route::get('proveedores/nuevo', [SupplierController::class, 'create'])
        ->name('suppliers.create')->can('create', Supplier::class);
    Route::post('proveedores', [SupplierController::class, 'store'])
        ->name('suppliers.store')->can('create', Supplier::class);
    Route::get('proveedores/{supplier}/editar', [SupplierController::class, 'edit'])
        ->name('suppliers.edit')->can('update', 'supplier')->whereNumber('supplier');
    Route::put('proveedores/{supplier}', [SupplierController::class, 'update'])
        ->name('suppliers.update')->can('update', 'supplier')->whereNumber('supplier');
    Route::delete('proveedores/{supplier}', [SupplierController::class, 'destroy'])
        ->name('suppliers.destroy')->can('delete', 'supplier')->whereNumber('supplier');

    // RE2: antigüedad de la deuda por vivienda (como el estado de deudas) y cobranza del mes (como los indicadores).
    Route::get('reportes/antiguedad', [ReportController::class, 'aging'])
        ->name('reports.aging')->can('viewAny', Payment::class);
    Route::get('reportes/cobranza-del-mes', [ReportController::class, 'collection'])
        ->name('reports.collection')->can('viewAny', Charge::class)->can('viewAny', Payment::class);

    // RE4: rendiciones de cuentas mensuales. Cada acción revisa su habilidad en el controlador
    // (armar y cerrar: billing.manage; aprobar u observar: billing.approve), porque la rendición de un
    // mes puede no existir todavía.
    Route::get('rendiciones', [MonthlyReportController::class, 'index'])
        ->name('monthly-reports.index')->can('viewAny', MonthlyReport::class);
    Route::get('rendiciones/{period}', [MonthlyReportController::class, 'show'])
        ->name('monthly-reports.show')->can('viewAny', MonthlyReport::class)->where('period', '\d{4}-\d{2}');
    Route::put('rendiciones/{period}', [MonthlyReportController::class, 'update'])
        ->name('monthly-reports.update')->can('viewAny', MonthlyReport::class)->where('period', '\d{4}-\d{2}');
    Route::post('rendiciones/{period}/cerrar', [MonthlyReportController::class, 'close'])
        ->name('monthly-reports.close')->can('viewAny', MonthlyReport::class)->where('period', '\d{4}-\d{2}');
    Route::post('rendiciones/{period}/observar', [MonthlyReportController::class, 'observe'])
        ->name('monthly-reports.observe')->can('viewAny', MonthlyReport::class)->where('period', '\d{4}-\d{2}');
    Route::post('rendiciones/{period}/aprobar', [MonthlyReportController::class, 'approve'])
        ->name('monthly-reports.approve')->can('viewAny', MonthlyReport::class)->where('period', '\d{4}-\d{2}');
    Route::get('rendiciones/{period}/pdf', [MonthlyReportController::class, 'pdf'])
        ->name('monthly-reports.pdf')->can('viewAny', MonthlyReport::class)->where('period', '\d{4}-\d{2}');

    // PR1 (PRE-01, PRE-02): el presupuesto anual; cada acción revisa su habilidad en el controlador.
    Route::get('presupuestos', [BudgetController::class, 'index'])
        ->name('budgets.index')->can('viewAny', Budget::class);
    Route::get('presupuestos/{year}', [BudgetController::class, 'show'])
        ->name('budgets.show')->can('viewAny', Budget::class)->whereNumber('year');
    Route::put('presupuestos/{year}', [BudgetController::class, 'update'])
        ->name('budgets.update')->can('viewAny', Budget::class)->whereNumber('year');
    Route::post('presupuestos/{year}/enviar', [BudgetController::class, 'submit'])
        ->name('budgets.submit')->can('viewAny', Budget::class)->whereNumber('year');
    Route::post('presupuestos/{year}/observar', [BudgetController::class, 'observe'])
        ->name('budgets.observe')->can('viewAny', Budget::class)->whereNumber('year');
    Route::post('presupuestos/{year}/aprobar', [BudgetController::class, 'approve'])
        ->name('budgets.approve')->can('viewAny', Budget::class)->whereNumber('year');
    Route::post('presupuestos/{year}/reformular', [BudgetController::class, 'reformulate'])
        ->name('budgets.reformulate')->can('viewAny', Budget::class)->whereNumber('year');
    Route::delete('presupuestos/{year}/borrador', [BudgetController::class, 'discard'])
        ->name('budgets.discard')->can('viewAny', Budget::class)->whereNumber('year');
    Route::get('presupuestos/{year}/ejecucion', [BudgetController::class, 'execution'])
        ->name('budgets.execution')->can('viewAny', Budget::class)->whereNumber('year');
    Route::post('presupuestos/{year}/publicar', [BudgetController::class, 'publish'])
        ->name('budgets.publish')->can('viewAny', Budget::class)->whereNumber('year');

    // CJ1: las cajas (efectivo y cuentas bancarias), sus movimientos y los traspasos.
    Route::get('cajas', [TreasuryController::class, 'index'])
        ->name('treasuries.index')->can('viewAny', Treasury::class);
    Route::post('cajas', [TreasuryController::class, 'store'])
        ->name('treasuries.store')->can('viewAny', Treasury::class);
    Route::post('cajas/mover', [TreasuryController::class, 'move'])
        ->name('treasuries.move')->can('viewAny', Treasury::class);
    Route::post('cajas/traspasos', [TreasuryController::class, 'transfer'])
        ->name('treasuries.transfers.store')->can('viewAny', Treasury::class);
    Route::post('cajas/traspasos/{transfer}/anular', [TreasuryController::class, 'voidTransfer'])
        ->name('treasuries.transfers.void')->can('void', 'transfer')->whereNumber('transfer');
    Route::get('cajas/traspasos/{transfer}/comprobante', [TreasuryController::class, 'transferReceipt'])
        ->name('treasuries.transfers.receipt')->can('view', 'transfer')->whereNumber('transfer');
    // CO1: los extractos del banco de una cuenta bancaria.
    Route::get('cajas/{treasury}/extractos', [StatementController::class, 'index'])
        ->name('treasuries.statements.index')->can('view', 'treasury')->whereNumber('treasury');
    Route::post('cajas/{treasury}/extractos/archivo', [StatementController::class, 'upload'])
        ->name('treasuries.statements.upload')->can('update', 'treasury')->whereNumber('treasury');
    Route::get('cajas/{treasury}/extractos/nuevo', [StatementController::class, 'create'])
        ->name('treasuries.statements.create')->can('update', 'treasury')->whereNumber('treasury');
    Route::post('cajas/{treasury}/extractos', [StatementController::class, 'store'])
        ->name('treasuries.statements.store')->can('update', 'treasury')->whereNumber('treasury');
    // CO3: la regla de los gastos bancarios que se cargan solos.
    Route::put('cajas/{treasury}/extractos/gastos-bancarios', [StatementController::class, 'bankFees'])
        ->name('treasuries.statements.bank-fees')->can('update', 'treasury')->whereNumber('treasury');
    Route::get('cajas/extractos/{statement}', [StatementController::class, 'show'])
        ->name('treasuries.statements.show')->can('view', 'statement')->whereNumber('statement');
    Route::get('cajas/extractos/{statement}/archivo', [StatementController::class, 'download'])
        ->name('treasuries.statements.download')->can('view', 'statement')->whereNumber('statement');
    Route::delete('cajas/extractos/{statement}', [StatementController::class, 'destroy'])
        ->name('treasuries.statements.destroy')->can('delete', 'statement')->whereNumber('statement');
    // CO2: el cruce de las líneas del extracto con los movimientos de la cuenta.
    Route::post('cajas/extractos/{statement}/proponer', [StatementLineController::class, 'propose'])
        ->name('treasuries.statements.propose')->can('update', 'statement')->whereNumber('statement');
    // CO2b: cerrar y reabrir la conciliación.
    Route::post('cajas/extractos/{statement}/cerrar', [StatementController::class, 'close'])
        ->name('treasuries.statements.close')->can('update', 'statement')->whereNumber('statement');
    Route::post('cajas/extractos/{statement}/reabrir', [StatementController::class, 'reopen'])
        ->name('treasuries.statements.reopen')->can('update', 'statement')->whereNumber('statement');
    Route::scopeBindings()->group(function () {
        foreach (['match' => 'cruzar', 'confirm' => 'confirmar', 'reject' => 'rechazar', 'ignore' => 'no-corresponde', 'register' => 'registrar', 'undo' => 'deshacer'] as $action => $path) {
            Route::post('cajas/extractos/{statement}/lineas/{line}/'.$path, [StatementLineController::class, $action])
                ->name('treasuries.statements.lines.'.$action)->can('update', 'statement')->whereNumber(['statement', 'line']);
        }
    });
    Route::get('cajas/{treasury}', [TreasuryController::class, 'show'])
        ->name('treasuries.show')->can('view', 'treasury')->whereNumber('treasury');
    Route::put('cajas/{treasury}', [TreasuryController::class, 'update'])
        ->name('treasuries.update')->can('update', 'treasury')->whereNumber('treasury');

    // FO1: los fondos, lo que se aparta del saldo libre y el fondo de un egreso.
    Route::get('fondos', [FundController::class, 'index'])
        ->name('funds.index')->can('viewAny', Fund::class);
    Route::post('fondos', [FundController::class, 'store'])
        ->name('funds.store')->can('viewAny', Fund::class);
    Route::post('fondos/movimientos', [FundController::class, 'transfer'])
        ->name('funds.transfers.store')->can('viewAny', Fund::class);
    Route::post('fondos/movimientos/{transfer}/anular', [FundController::class, 'voidTransfer'])
        ->name('funds.transfers.void')->can('void', 'transfer')->whereNumber('transfer');
    Route::post('fondos/egresos/{expense}', [FundController::class, 'expense'])
        ->name('funds.expense')->can('viewAny', Fund::class)->whereNumber('expense');
    Route::get('fondos/{fund}', [FundController::class, 'show'])
        ->name('funds.show')->can('view', 'fund')->whereNumber('fund');
    Route::put('fondos/{fund}', [FundController::class, 'update'])
        ->name('funds.update')->can('update', 'fund')->whereNumber('fund');

    // RE3: reportes con los egresos (ingresos y egresos, gastos, libro por cuenta).
    Route::get('reportes/ingresos-y-egresos', [FinanceReportController::class, 'incomeExpenses'])
        ->name('reports.income-expenses')->can('viewAny', Payment::class)->can('viewAny', Expense::class);
    Route::get('reportes/gastos', [FinanceReportController::class, 'expenses'])
        ->name('reports.expenses')->can('viewAny', Expense::class);
    // RE7: el libro de compras para el Registro Masivo del SIAT.
    Route::get('reportes/gastos/siat', [FinanceReportController::class, 'siat'])
        ->name('reports.purchase-book-siat')->can('viewAny', Expense::class);
    Route::get('reportes/libro-por-cuenta', [FinanceReportController::class, 'accountBook'])
        ->name('reports.account-book')->can('viewAny', Payment::class)->can('viewAny', Expense::class);

    // F3: todos los cargos, cargos individuales y anulación.
    Route::get('cargos/todos', [UnitChargeController::class, 'index'])
        ->name('charges.list')->can('viewAny', Charge::class);
    Route::get('cargos/nuevo', [UnitChargeController::class, 'create'])
        ->name('charges.individual.create')->can('create', Charge::class);
    Route::post('cargos/nuevo', [UnitChargeController::class, 'store'])
        ->name('charges.individual.store')->can('create', Charge::class);
    Route::get('cargos/{charge}', [UnitChargeController::class, 'show'])
        ->name('charges.show')->can('view', 'charge')->whereNumber('charge');
    Route::post('cargos/{charge}/anular', [UnitChargeController::class, 'void'])
        ->name('charges.void')->can('void', 'charge')->whereNumber('charge');

    // H1: estado de deudas por vivienda y la tolerancia de mora.
    Route::get('abonos/estado-de-deudas', [DebtStatusController::class, 'index'])
        ->name('debts.index')->can('viewAny', Payment::class);
    Route::put('abonos/estado-de-deudas/tolerancia', [DebtStatusController::class, 'updateTolerance'])
        ->name('debts.tolerance')->can('update', BillingSettings::class);
    // WP1 (BIL-16): anota el recordatorio de deuda por WhatsApp de una vivienda.
    Route::post('abonos/estado-de-deudas/{unit}/recordatorio', [DebtStatusController::class, 'remind'])
        ->name('debts.reminder')->can('viewAny', Payment::class)->whereNumber('unit');

    // H4: estado de cuenta de una vivienda, en pantalla y en PDF.
    Route::get('estado-de-cuenta/{unit}', [AccountStatementController::class, 'show'])
        ->name('statements.show')->can('viewAny', Payment::class)->whereNumber('unit');
    Route::get('estado-de-cuenta/{unit}/pdf', [AccountStatementController::class, 'pdf'])
        ->name('statements.pdf')->can('viewAny', Payment::class)->whereNumber('unit');

    // G3: solicitudes de pago de los residentes y la cuenta bancaria que ven. Antes que abonos/{payment}.
    Route::get('abonos/solicitudes', [PaymentRequestController::class, 'index'])
        ->name('payment-requests.index')->can('viewAny', PaymentRequest::class);
    Route::get('abonos/solicitudes/{paymentRequest}', [PaymentRequestController::class, 'show'])
        ->name('payment-requests.show')->can('view', 'paymentRequest')->whereNumber('paymentRequest');
    Route::get('abonos/solicitudes/{paymentRequest}/comprobante', [PaymentRequestController::class, 'receipt'])
        ->name('payment-requests.receipt')->can('view', 'paymentRequest')->whereNumber('paymentRequest');
    Route::post('abonos/solicitudes/{paymentRequest}/aprobar', [PaymentRequestController::class, 'approve'])
        ->name('payment-requests.approve')->can('review', 'paymentRequest')->whereNumber('paymentRequest');
    Route::post('abonos/solicitudes/{paymentRequest}/rechazar', [PaymentRequestController::class, 'reject'])
        ->name('payment-requests.reject')->can('review', 'paymentRequest')->whereNumber('paymentRequest');
    Route::get('abonos/cuenta-bancaria', [BankAccountController::class, 'edit'])
        ->name('bank-account.edit')->can('update', BankAccount::class);
    Route::put('abonos/cuenta-bancaria', [BankAccountController::class, 'update'])
        ->name('bank-account.update')->can('update', BankAccount::class);
    // Bloque U: el QR propio del condominio.
    Route::get('abonos/cuenta-bancaria/qr', [BankAccountController::class, 'qr'])
        ->name('bank-account.qr')->can('update', BankAccount::class);
    Route::post('abonos/cuenta-bancaria/qr', [BankAccountController::class, 'saveQr'])
        ->name('bank-account.qr.store')->can('update', BankAccount::class);
    Route::delete('abonos/cuenta-bancaria/qr', [BankAccountController::class, 'removeQr'])
        ->name('bank-account.qr.destroy')->can('update', BankAccount::class);

    // W2: pagos por QR; resolver los que no se registraron solos. W3: conciliación por día.
    Route::get('abonos/pagos-qr', [QrReviewController::class, 'index'])
        ->name('qr-payments.index')->can('viewAny', PaymentIntent::class);
    Route::get('abonos/pagos-qr/conciliacion', [QrReviewController::class, 'report'])
        ->name('qr-payments.report')->can('viewAny', PaymentIntent::class);
    Route::get('abonos/pagos-qr/{intent}', [QrReviewController::class, 'show'])
        ->name('qr-payments.show')->can('view', 'intent')->whereNumber('intent');
    Route::post('abonos/pagos-qr/{intent}/aplicar', [QrReviewController::class, 'apply'])
        ->name('qr-payments.apply')->can('resolve', 'intent')->whereNumber('intent');
    Route::post('abonos/pagos-qr/{intent}/devolver', [QrReviewController::class, 'refund'])
        ->name('qr-payments.refund')->can('resolve', 'intent')->whereNumber('intent');
    Route::post('abonos/pagos-qr/{intent}/devuelto', [QrReviewController::class, 'refunded'])
        ->name('qr-payments.refunded')->can('resolve', 'intent')->whereNumber('intent');

    // G4: reintegros, desde el abono que tiene el saldo a favor.
    Route::get('abonos/reintegros', [RefundController::class, 'index'])
        ->name('refunds.index')->can('viewAny', Refund::class);
    Route::post('abonos/{payment}/reintegros', [RefundController::class, 'store'])
        ->name('refunds.store')->can('create', Refund::class)->whereNumber('payment');

    // G3: "Mis pagos" del residente.
    Route::get('mis-pagos', [MyPaymentsController::class, 'index'])
        ->name('my-payments.index')->can('submit', PaymentRequest::class);
    Route::post('mis-pagos', [MyPaymentsController::class, 'store'])
        ->name('my-payments.store')->can('submit', PaymentRequest::class);
    Route::get('mis-pagos/qr', [MyPaymentsController::class, 'qr'])
        ->name('my-payments.qr')->can('submit', PaymentRequest::class);
    // W1: pagar una unidad por QR.
    Route::get('mis-pagos/pagar/{unit}', [QrPaymentController::class, 'create'])
        ->name('my-payments.pay')->can(ResidentAccessPolicy::OWN_UNIT, 'unit')->whereNumber('unit');
    Route::post('mis-pagos/pagar/{unit}', [QrPaymentController::class, 'store'])
        ->middleware('throttle:10,1')->name('my-payments.pay.store')->can(ResidentAccessPolicy::OWN_UNIT, 'unit')->whereNumber('unit');
    // I1: portal del residente: estado de cuenta de sus unidades y recibos de sus abonos.
    Route::get('mis-pagos/estado-de-cuenta/{unit}', [AccountStatementController::class, 'mine'])
        ->name('my-payments.statement')->can(ResidentAccessPolicy::OWN_UNIT, 'unit')->whereNumber('unit');
    Route::get('mis-pagos/estado-de-cuenta/{unit}/pdf', [AccountStatementController::class, 'minePdf'])
        ->name('my-payments.statement.pdf')->can(ResidentAccessPolicy::OWN_UNIT, 'unit')->whereNumber('unit');
    Route::get('mis-pagos/abonos/{payment}/recibo', [MyPaymentsController::class, 'paymentPdf'])
        ->name('my-payments.payment-pdf')->can('viewOwn', 'payment')->whereNumber('payment');
    Route::get('mis-pagos/{paymentRequest}/comprobante', [MyPaymentsController::class, 'receipt'])
        ->name('my-payments.receipt')->can('viewOwn', 'paymentRequest')->whereNumber('paymentRequest');
    Route::get('mis-pagos/{paymentRequest}/recibo', [MyPaymentsController::class, 'pdf'])
        ->name('my-payments.pdf')->can('viewOwn', 'paymentRequest')->whereNumber('paymentRequest');

    // G1: abonos con su asignación a cargos y comprobante.
    Route::get('abonos', [PaymentController::class, 'index'])
        ->name('payments.index')->can('viewAny', Payment::class);
    Route::get('abonos/registrar', [PaymentController::class, 'create'])
        ->name('payments.create')->can('create', Payment::class);
    Route::post('abonos', [PaymentController::class, 'store'])
        ->name('payments.store')->can('create', Payment::class);
    Route::get('abonos/{payment}', [PaymentController::class, 'show'])
        ->name('payments.show')->can('view', 'payment')->whereNumber('payment');
    Route::get('abonos/{payment}/comprobante', [PaymentController::class, 'receipt'])
        ->name('payments.receipt')->can('view', 'payment')->whereNumber('payment');
    // G2: recibo en PDF con número correlativo.
    Route::get('abonos/{payment}/recibo', [PaymentController::class, 'pdf'])
        ->name('payments.pdf')->can('view', 'payment')->whereNumber('payment');
});

// SD1 (ACC-21): los proveedores que recomienda la administración, para los residentes.
Route::middleware(['auth', 'verified', 'condominium'])->get('condominio/proveedores-recomendados', [RecommendedSupplierController::class, 'index'])
    ->name('condominium.suppliers.directory')->can('viewDirectory', Supplier::class);

// SC2 (doc 23): el catálogo de empresas de servicios, de la plataforma.
Route::middleware(['auth', 'verified'])->prefix('plataforma/empresas-de-servicios')->name('platform.utility-providers.')->group(function () {
    Route::get('/', [UtilityProviderController::class, 'index'])
        ->name('index')->can('viewAny', UtilityProvider::class);
    Route::get('crear', [UtilityProviderController::class, 'create'])
        ->name('create')->can('create', UtilityProvider::class);
    Route::post('/', [UtilityProviderController::class, 'store'])
        ->name('store')->can('create', UtilityProvider::class);
    Route::get('{provider}/editar', [UtilityProviderController::class, 'edit'])
        ->name('edit')->can('update', 'provider')->whereNumber('provider');
    Route::put('{provider}', [UtilityProviderController::class, 'update'])
        ->name('update')->can('update', 'provider')->whereNumber('provider');
    Route::delete('{provider}', [UtilityProviderController::class, 'destroy'])
        ->name('destroy')->can('delete', 'provider')->whereNumber('provider');
});
