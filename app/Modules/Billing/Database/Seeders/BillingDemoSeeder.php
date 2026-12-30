<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Models\User;
use App\Modules\Billing\Actions\ApplyLateFees;
use App\Modules\Billing\Actions\GenerateCharges;
use App\Modules\Billing\Actions\ImportConsumption;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\RegisterPayment;
use App\Modules\Billing\Actions\RegisterRefund;
use App\Modules\Billing\Actions\RejectPaymentRequest;
use App\Modules\Billing\Actions\SaveAccountRate;
use App\Modules\Billing\Actions\SaveCollectionQr;
use App\Modules\Billing\Actions\SaveLateFeeRule;
use App\Modules\Billing\Actions\SubmitPaymentRequest;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\LateFeeType;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Enums\SupplierCategory;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use App\Modules\Billing\Models\LateFeeRule;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Support\DemoDates;
use App\Modules\Tenancy\Support\DemoSeeding;
use App\Shared\Tenancy\TenantContext;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * Datos de ejemplo de cobranza (03-modelo-de-datos.md §10). Corre después de TenancyDemoSeeder.
 *
 * - E1: además de EXPEN (de sistema, la crea el alta del condominio), las cuentas EXTRA y AGUA.
 * - E3: EXPEN reparte Bs. 4.000 por alícuota desde hace seis meses y Bs. 4.400 desde el mes actual;
 *   EXTRA cobra Bs. 150 fijos desde octubre, con un ajuste a Bs. 75 en la primera vivienda. AGUA
 *   no tiene tarifa: se carga por consumo (F4).
 * - F2: cargos de EXPEN y EXTRA de los dos meses anteriores y el actual (SP7: fechas de DemoDates), con su débito en el libro.
 * - G1: abonos variados, de a cuatro viviendas: una paga todo y le queda Bs. 100 a favor, otra paga
 *   octubre y noviembre, otra solo octubre y otra no paga nada.
 * - G4: de la primera vivienda que pagó de más se devuelven Bs. 50 de sus Bs. 100 a favor.
 * - G3: la cuenta bancaria de cada condominio; propietario@ avisó un pago que espera revisión y, en el
 *   condominio donde vive, inquilino@ tiene uno rechazado con su motivo.
 * - F4 (J5): el agua de diciembre por lecturas del medidor, a Bs. 6,50 el m³.
 * - H2 (J5): regla de mora en EXPEN (Bs. 20 fijos después de 5 días de gracia, a la cuenta MORA) y
 *   la corrida del 18 de diciembre: multa a cada expensa vencida e impaga, con su recordatorio.
 *
 * Idempotente: lo que ya existe no se repite.
 */
final class BillingDemoSeeder extends Seeder
{
    /** @var array<string, string> */
    private const array ACCOUNTS = [
        'EXTRA' => 'Cuotas extraordinarias',
        'AGUA' => 'Consumo de agua',
        'MORA' => 'Multas por mora',
    ];

    /** @var array<string, string> EG1: las cuentas de egreso de la demo. */
    private const array EXPENSE_ACCOUNTS = [
        'SERV' => 'Servicios básicos',
        'MANT' => 'Mantenimiento',
        'LIMP' => 'Limpieza',
        'SEGU' => 'Seguridad',
    ];

    /** Precio del m³ de agua de la demo, en centavos. */
    private const int WATER_PRICE = 650;

    /** Día del mes actual en que corre el proceso de mora de la demo (SP7: o hoy, si es antes). */
    private const int LATE_FEES_DAY = 18;

    /** Los meses con cargos: dos atrás y el actual (SP7: relativos, DemoDates). */
    private const array CHARGE_MONTHS = [-2, -1, 0];

    public function run(
        RunForEachCondominium $forEach,
        SaveAccountRate $saveRate,
        ListBillableUnits $units,
        GenerateCharges $generate,
        RegisterPayment $pay,
        SubmitPaymentRequest $submit,
        RejectPaymentRequest $reject,
        ListResidentUnits $residentUnits,
        RegisterRefund $refund,
        ImportConsumption $consumption,
        SaveLateFeeRule $lateFeeRule,
        ApplyLateFees $lateFees,
        RegisterExpense $expense,
        VoidExpense $voidExpense,
    ): void {
        DemoSeeding::guard();

        $forEach->handle(function () use ($saveRate, $units, $generate, $pay, $submit, $reject, $residentUnits, $refund, $consumption, $lateFeeRule, $lateFees, $expense, $voidExpense): void {
            foreach (self::ACCOUNTS as $code => $name) {
                Account::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => AccountType::Income]);
            }

            $expen = Account::query()->where('code', 'EXPEN')->sole();
            $extra = Account::query()->where('code', 'EXTRA')->sole();

            if (! $expen->rates()->exists() && ! $extra->rates()->exists()) {
                $this->seedRates($saveRate, $units, $expen, $extra);
            }

            if (! ChargeBatch::query()->exists()) {
                foreach (self::CHARGE_MONTHS as $month) {
                    foreach ([$expen, $extra] as $account) {
                        try {
                            $generate->handle($account, DemoDates::month($month));
                        } catch (ValidationException) {
                            // Sin tarifa en ese mes, o sin unidades que cobren: no hay cargos de ejemplo.
                        }
                    }
                }
            }

            // CJ1: antes de los abonos, para que las transferencias vayan a la cuenta de cobro.
            $bankAccount = BankAccount::query()->firstOrCreate([], [
                'bank_name' => 'Banco de Ejemplo', 'account_type' => 'Caja de ahorro en bolivianos',
                'account_number' => '1000-'.str_pad((string) app(TenantContext::class)->idOrFail(), 4, '0', STR_PAD_LEFT).'-01',
                'holder_name' => 'Condominio de ejemplo', 'instructions' => 'Poné el código de tu unidad en la glosa.',
            ]);

            if (! Payment::query()->exists()) {
                $this->seedPayments($pay, $units);
            }

            if (! Refund::query()->exists()) {
                $this->seedRefund($refund);
            }

            if ($bankAccount->qr_path === null) {
                $this->seedQr($bankAccount);
            }

            if (! PaymentRequest::query()->exists()) {
                $this->seedRequests($submit, $reject, $residentUnits);
            }

            $water = Account::query()->where('code', 'AGUA')->sole();
            if (! ChargeBatch::query()->where('account_id', $water->id)->exists()) {
                $this->seedWater($consumption, $units, $water);
            }

            if (! LateFeeRule::query()->exists()) {
                $lateFeeRule->handle($expen, [
                    'fee_account_id' => Account::query()->where('code', 'MORA')->sole()->id,
                    'grace_days' => 5, 'type' => LateFeeType::Fixed, 'value' => 2_000, 'is_active' => true,
                ]);
                $lateFees->handle(DemoDates::day(0, self::LATE_FEES_DAY));
            }

            foreach (self::EXPENSE_ACCOUNTS as $code => $name) {
                Account::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => AccountType::Expense]);
            }

            if (! Expense::query()->exists()) {
                $this->seedExpenses($expense, $voidExpense);
            }

            $this->seedDirectory();
        });
    }

    /**
     * SD1 (ACC-21): los proveedores que la administración recomienda a los residentes: la limpieza
     * del condominio y dos más, sin egresos. Idempotente por nombre.
     */
    private function seedDirectory(): void
    {
        Supplier::query()->where('name', 'Limpiezas Illimani')->whereNull('category')->update([
            'category' => SupplierCategory::Cleaning, 'recommended' => true, 'public_note' => 'Hace limpiezas de departamentos a pedido.',
        ]);

        foreach ([
            ['name' => 'Plomería Los Pinos', 'contact_name' => 'Don Ramiro', 'phone' => '71112233', 'category' => SupplierCategory::Plumbing, 'public_note' => 'Atiende urgencias los fines de semana. Pedile presupuesto antes.'],
            ['name' => 'Cerrajería 24 horas', 'phone' => '76655443', 'category' => SupplierCategory::Locksmith, 'public_note' => 'Abre puertas y cambia chapas.'],
        ] as $data) {
            Supplier::query()->firstOrCreate(['name' => $data['name']], [...$data, 'recommended' => true]);
        }
    }

    /**
     * EG1: tres proveedores y los gastos de octubre a diciembre: luz y agua, limpieza y seguridad
     * fijas, un arreglo y uno anulado por cargado dos veces.
     */
    private function seedExpenses(RegisterExpense $register, VoidExpense $void): void
    {
        $suppliers = [];
        foreach ([
            ['name' => 'Electricidad del Valle', 'nit' => '1000000017', 'phone' => '2222200'],
            ['name' => 'Limpiezas Illimani', 'nit' => '4567890012', 'contact_name' => 'Rosa Choque', 'phone' => '71234567'],
            ['name' => 'Seguridad Andina', 'nit' => '3456789011', 'contact_name' => 'Marco Rojas', 'phone' => '76543210'],
        ] as $data) {
            $suppliers[$data['name']] = Supplier::query()->firstOrCreate(['name' => $data['name']], $data);
        }

        $account = fn (string $code): int => Account::query()->where('code', $code)->sole()->id;
        $add = fn (string $code, ?string $supplier, CarbonImmutable $on, string $description, int $amount, ExpenseMethod $method, ?string $invoice = null, ?ExpenseTemplate $template = null) => $register->handle([
            'account_id' => $account($code), 'supplier_id' => $supplier === null ? null : $suppliers[$supplier]->id,
            'spent_on' => $on, 'description' => $description, 'amount' => $amount, 'method' => $method,
            'invoice_number' => $invoice, 'invoice_nit' => $supplier === null || $invoice === null ? null : $suppliers[$supplier]->nit,
            // RE7: con factura, una autorización (un CUF de ejemplo) para que el libro salga listo para el SIAT.
            'invoice_authorization' => $invoice === null ? null : strtoupper(substr(hash('sha256', $supplier.$invoice), 0, 40)),
            'template_id' => $template?->id, 'period' => $template === null ? null : $on->startOfMonth(),
        ]);

        // EG2: los tres gastos que se repiten son gastos fijos; sus egresos de cada mes salen de ahí.
        $template = fn (string $code, string $supplier, string $description, int $amount, int $day): ExpenseTemplate => ExpenseTemplate::query()->firstOrCreate(['description' => $description], [
            'account_id' => $account($code), 'supplier_id' => $suppliers[$supplier]->id, 'amount' => $amount,
            'method' => ExpenseMethod::Transfer, 'day' => $day, 'is_active' => true,
        ]);
        $fixed = [
            'SERV' => $template('SERV', 'Electricidad del Valle', 'Luz de áreas comunes', 38_500, 8),
            'LIMP' => $template('LIMP', 'Limpiezas Illimani', 'Servicio de limpieza', 150_000, 5),
            'SEGU' => $template('SEGU', 'Seguridad Andina', 'Servicio de portería', 320_000, 5),
        ];

        foreach (self::CHARGE_MONTHS as $offset) {
            $name = DemoDates::monthName($offset);
            $number = DemoDates::month($offset)->format('m');
            $add('SERV', 'Electricidad del Valle', DemoDates::day($offset, 8), 'Luz de áreas comunes, '.$name, 38_500, ExpenseMethod::Transfer, $number.'01', $fixed['SERV']);
            $add('LIMP', 'Limpiezas Illimani', DemoDates::day($offset, 5), 'Servicio de limpieza, '.$name, 150_000, ExpenseMethod::Transfer, $number.'02', $fixed['LIMP']);
            $add('SEGU', 'Seguridad Andina', DemoDates::day($offset, 5), 'Servicio de portería, '.$name, 320_000, ExpenseMethod::Transfer, $number.'03', $fixed['SEGU']);
        }

        $add('MANT', null, DemoDates::day(-1, 17), 'Cambio de foco del pasillo del 2.º piso', 4_500, ExpenseMethod::Cash);
        $twice = $add('MANT', null, DemoDates::day(0, 3), 'Repuesto de la bomba de agua', 52_000, ExpenseMethod::Cash);
        $add('MANT', null, DemoDates::day(0, 3), 'Repuesto de la bomba de agua', 52_000, ExpenseMethod::Cash);
        $void->handle($twice, 'Cargado dos veces');
    }

    private function seedPayments(RegisterPayment $pay, ListBillableUnits $units): void
    {
        foreach ($units->handle() as $i => $unit) {
            $owed = fn (array $months): int => (int) Charge::query()
                ->where('unit_id', $unit['id'])
                ->whereIn('period', array_map(fn (int $month) => DemoDates::month($month)->toDateString(), $months))
                ->where('status', '!=', 'void')
                ->sum('amount');

            [$amount, $paidOn, $method] = match ($i % 4) {
                // CO3: por QR, así el extracto de la demo los trae juntos en una acreditación del día.
                0 => [$owed(self::CHARGE_MONTHS) + 10_000, DemoDates::day(0, 5), PaymentMethod::Qr],
                1 => [$owed([-2, -1]), DemoDates::day(-1, 28), PaymentMethod::Cash],
                2 => [$owed([-2]), DemoDates::day(-2, 20), PaymentMethod::Deposit],
                default => [0, null, PaymentMethod::Cash],
            };

            if ($amount > 0 && $paidOn !== null) {
                $pay->handle([
                    'unit_id' => $unit['id'], 'method' => $method, 'amount' => $amount,
                    'paid_on' => $paidOn, 'reference' => $method === PaymentMethod::Cash ? null : 'DEMO-'.($i + 1),
                ]);
            }
        }
    }

    /** Lecturas del medidor: cada vivienda gasta entre 8 y 22 m³. */
    private function seedWater(ImportConsumption $consumption, ListBillableUnits $units, Account $water): void
    {
        $rows = [];
        foreach ($units->handle() as $i => $unit) {
            $previous = 1_200 + $i * 37;
            $rows[] = ['row' => $i + 2, 'values' => [
                'unit' => $unit['code'], 'previous' => (string) $previous, 'current' => (string) ($previous + 8 + ($i * 5) % 15),
            ]];
        }

        $consumption->handle($water, DemoDates::month(), self::WATER_PRICE, $rows);
    }

    private function seedRefund(RegisterRefund $refund): void
    {
        $payment = Payment::query()->whereIn('method', [PaymentMethod::Transfer, PaymentMethod::Qr])->orderBy('id')->get()
            ->first(fn (Payment $payment): bool => $payment->unallocated() >= 5_000);

        if ($payment !== null) {
            $refund->handle($payment, [
                'method' => PaymentMethod::Transfer, 'amount' => 5_000, 'refunded_on' => DemoDates::day(0, 12),
                'reason' => 'Devolución parcial del saldo a favor', 'reference' => 'DEMO-DEV-1',
            ]);
        }
    }

    private function seedRequests(SubmitPaymentRequest $submit, RejectPaymentRequest $reject, ListResidentUnits $residentUnits): void
    {
        $receipt = tempnam(sys_get_temp_dir(), 'demo');

        if ($receipt === false) {
            return;
        }

        file_put_contents($receipt, Pdf::loadHTML('<p>Comprobante de transferencia de ejemplo.</p>')->output());

        try {
            foreach ([DemoSeeding::email('propietario') => null, DemoSeeding::email('inquilino') => 'El monto no coincide con el comprobante.'] as $email => $rejection) {
                $user = User::query()->where('email', $email)->first();
                $unit = $user === null ? null : ($residentUnits->handle($user->id)[0] ?? null);

                if ($user === null || $unit === null) {
                    continue;
                }

                $request = $submit->handle($user->id, [
                    'unit_id' => $unit['id'], 'method' => PaymentMethod::Transfer, 'amount' => 45_000,
                    'paid_on' => DemoDates::day(0, 14), 'reference' => 'DEMO-SOL-'.$unit['code'],
                    'receipt' => new SplFileInfo($receipt), 'receipt_name' => 'comprobante-'.$unit['code'].'.pdf',
                ]);

                if ($rejection !== null) {
                    $reject->handle($request, $rejection, null);
                }
            }
        } finally {
            @unlink($receipt);
        }
    }

    /** Bloque U: un QR que al leerlo dice que es de ejemplo; no es de ningún banco. */
    private function seedQr(BankAccount $account): void
    {
        $image = tempnam(sys_get_temp_dir(), 'demo');

        if ($image === false) {
            return;
        }

        file_put_contents($image, (new Writer(new GDLibRenderer(480)))->writeString('EJEMPLO: este QR no cobra nada.'));

        try {
            app(SaveCollectionQr::class)->handle($account, new SplFileInfo($image), 'png', null);
        } finally {
            @unlink($image);
        }
    }

    private function seedRates(SaveAccountRate $saveRate, ListBillableUnits $units, Account $expen, Account $extra): void
    {
        $rate = fn (int $month, RateMethod $method, int $amount, array $overrides = []) => [
            'effective_from' => DemoDates::month($month),
            'method' => $method, 'amount' => $amount, 'amounts_by_type' => null, 'overrides' => $overrides,
        ];

        $saveRate->handle($expen, $rate(-6, RateMethod::Aliquot, 400_000));
        $saveRate->handle($expen, $rate(0, RateMethod::Aliquot, 440_000));

        $first = $units->handle()[0]['id'] ?? null;
        $saveRate->handle($extra, $rate(-2, RateMethod::Fixed, 15_000, $first === null ? [] : [$first => 7_500]));
    }
}
