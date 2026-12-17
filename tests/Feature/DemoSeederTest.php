<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\AccountRate;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\BillingSettings;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\ChargeBatch;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Models\Refund;
use App\Modules\Billing\Support\ChargeSummary;
use App\Modules\Billing\Support\DebtStatus;
use App\Modules\Tenancy\Database\Seeders\TenancyDemoSeeder;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Models\UserInvitation;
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
    $this->seed(DatabaseSeeder::class);
    $this->tenant = app(TenantContext::class);

    // Carga la administradora, dos condominios y 16 viviendas más su Administración.
    $organization = Organization::query()->with('plan')->sole();

    expect($organization->name)->toBe('Gestora Andina')
        ->and($organization->plan?->name)->toBe('Hasta 150')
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

    // E1: cada condominio tiene EXPEN (de sistema), EXTRA y AGUA.
    foreach (Condominium::all() as $condominium) {
        $this->tenant->run($condominium->id, function () {
            expect(Account::query()->orderBy('code')->pluck('code')->all())->toBe(['AGUA', 'EXPEN', 'EXTRA'])
                ->and(Account::query()->where('is_system', true)->pluck('code')->all())->toBe(['EXPEN']);

            // E3: EXPEN con dos versiones por alícuota; EXTRA fija con un ajuste.
            $expen = Account::query()->where('code', 'EXPEN')->sole();
            $extra = Account::query()->where('code', 'EXTRA')->sole();

            expect($expen->rates()->orderBy('effective_from')->pluck('amount')->all())->toBe([400_000, 440_000])
                ->and($extra->rates()->sole()->overrides()->count())->toBe(1);

            // F2: EXPEN y EXTRA de octubre a diciembre, cada cargo con su débito en el libro.
            expect(ChargeBatch::query()->orderBy('period')->get()->map(fn (ChargeBatch $batch) => $batch->period->format('Y-m').' '.$batch->account->code)->all())
                ->toEqualCanonicalizing(['2026-10 EXPEN', '2026-10 EXTRA', '2026-11 EXPEN', '2026-11 EXTRA', '2026-12 EXPEN', '2026-12 EXTRA'])
                ->and(Charge::query()->count())->toBeGreaterThan(0)
                ->and(LedgerEntry::query()->where('source_type', 'charge')->count())->toBe(Charge::query()->count());

            // F5: el resumen por período y cuenta cuadra con los cargos de la demo.
            $summary = ChargeSummary::query()->get();
            expect($summary)->toHaveCount(6)
                ->and($summary->sum(fn (object $row): int => (int) $row->total))->toBe((int) Charge::query()->where('status', '!=', 'void')->sum('amount'))
                ->and($summary->sum(fn (object $row): int => (int) $row->balance))->toBe((int) Charge::query()->where('status', '!=', 'void')->sum(DB::raw('amount - paid_amount')));

            // G1: hay abonos; lo cobrado del resumen es lo asignado, y lo que sobra queda a favor.
            expect(Payment::query()->count())->toBeGreaterThan(0)
                ->and($summary->sum(fn (object $row): int => (int) $row->collected))->toBe((int) PaymentAllocation::query()->sum('amount'))
                ->and($summary->sum(fn (object $row): int => (int) $row->collected))->toBeGreaterThan(0)
                // G4: de esos Bs. 100 a favor por abono, se reintegraron Bs. 50 en uno.
                ->and((int) Payment::query()->sum('amount') - (int) PaymentAllocation::query()->sum('amount') - (int) Refund::query()->sum('amount'))->toBe(10_000 * Payment::query()->where('method', 'transfer')->count() - 5_000)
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

        // G3: inquilino@ (vive en Torres) tiene una rechazada con su motivo.
        $this->tenant->run($torres->id, fn () => expect(PaymentRequest::query()->where('status', 'rejected')->sole()->rejection_reason)
            ->toBe('El monto no coincide con el comprobante.'));
    }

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
        ->and(Account::query()->withoutGlobalScopes()->count())->toBe(6)
        ->and(AccountRate::query()->withoutGlobalScopes()->count())->toBe(6)
        ->and(ChargeBatch::query()->withoutGlobalScopes()->count())->toBe(12)
        ->and(Payment::query()->withoutGlobalScopes()->count())->toBe($payments)
        ->and(PaymentRequest::query()->withoutGlobalScopes()->count())->toBe(3)
        ->and(BankAccount::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(Refund::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('no corre en producción', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(TenancyDemoSeeder::class)->run())->toThrow(RuntimeException::class, 'producción');
});
