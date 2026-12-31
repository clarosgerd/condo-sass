<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Database\Seeders;

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Actions\CreateCondominium;
use App\Modules\Tenancy\Actions\CreateOrganization;
use App\Modules\Tenancy\Actions\CreateSubscriptionCharge;
use App\Modules\Tenancy\Actions\CreateUnit;
use App\Modules\Tenancy\Actions\InviteMember;
use App\Modules\Tenancy\Actions\RegisterSubscriptionPayment;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Support\DemoDates;
use App\Modules\Tenancy\Support\DemoSeeding;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * D9: datos de ejemplo de Tenancy (03-modelo-de-datos.md §10) para desarrollo y demos.
 *
 * - Planes, 1 administradora y 2 condominios con 8 viviendas cada uno (A-101 … D-202), más su
 *   unidad de Administración.
 * - Una cuenta por rol (contraseña `password`): superadmin@, admin@, directorio@, contador@,
 *   mantenimiento@, guardia@, propietario@ e inquilino@demo.test. El dominio `.test` está
 *   reservado: aunque haya SMTP configurado, no sale ningún correo a una persona real.
 * - Residentes en casi todas las viviendas (algunas quedan vacías) y una invitación pendiente.
 * - J5: precios de ejemplo en los planes y la cuenta de la administradora con la plataforma (J4).
 *   Esto corre también sobre una demo ya cargada.
 *
 * - SP3: dentro de `DemoSeeding::run()` carga la administradora del plan Demo (Administradora Demo,
 *   cuentas `@prueba.test`, sin superadmin ni cobros de la plataforma), también en producción.
 *
 * Todo pasa por las Actions, así que roles, membresías y auditoría quedan como en el uso real.
 * Los datos de cobranza, portería, reservas y tareas los agrega cada módulo cuando exista.
 */
final class TenancyDemoSeeder extends Seeder
{
    public const string PASSWORD = DemoSeeding::PASSWORD;

    /** Personas para las viviendas sin cuenta demo (nombre, viviendas). */
    private const array RESIDENTS = [
        'Torres del Sur' => [
            'A-201' => 'Lucía Mamani',
            'A-202' => 'Jorge Quispe',
            'B-101' => 'Carla Rojas',
            'B-102' => 'Miguel Choque',
            'B-201' => 'Sofía Gutiérrez',
        ],
        'Jardines del Valle' => [
            'C-102' => 'Daniel Flores',
            'C-201' => 'Valeria Vargas',
            'D-101' => 'Andrés Condori',
            'D-102' => 'Paola Céspedes',
            'D-201' => 'Ricardo Salazar',
        ],
    ];

    /** J5/SP1: suscripción de ejemplo por plan, en centavos (los planes los crea la migración 100103). */
    public const array PLAN_PRICES = ['Básico' => 30_000, 'Premium' => 60_000, 'Profesional' => 90_000];

    /** SP1: precio de ejemplo por vivienda, en centavos. */
    public const array UNIT_PRICES = ['Básico' => 500, 'Premium' => 400, 'Profesional' => 300];

    public function __construct(private readonly TenantContext $tenant) {}

    public function run(): void
    {
        DemoSeeding::guard();

        if (DemoSeeding::active()) {
            $this->seedBase();

            return;
        }

        if (User::query()->where('email', 'superadmin@demo.test')->exists()) {
            $this->command?->warn('Los datos de ejemplo ya están cargados; no se repiten.');
        } else {
            $this->seedBase();
        }

        $this->seedPlatformBilling();
    }

    /**
     * J4/J5: precios de ejemplo en los planes (los reales siguen por definir, Q-16) y la cuenta de la
     * administradora con la plataforma: octubre a diciembre cobrados, octubre pagado. Noviembre
     * queda vencido (venció el 10 de diciembre) y diciembre por vencer.
     */
    private function seedPlatformBilling(): void
    {
        foreach (self::PLAN_PRICES as $name => $price) {
            Plan::query()->where('name', $name)->whereNull('monthly_price')->update(['monthly_price' => $price]);
            Plan::query()->where('name', $name)->whereNull('unit_price')->update(['unit_price' => self::UNIT_PRICES[$name]]);
        }

        $organization = Organization::query()->with('plan')->where('name', 'Gestora Andina')->first();

        // X1: admin@ responde por la administradora y ve su plan.
        if ($organization !== null && User::query()->where('email', 'admin@demo.test')->exists()) {
            app(AddOrganizationManager::class)->handle($organization, 'admin@demo.test');
        }

        if ($organization === null || SubscriptionCharge::query()->where('organization_id', $organization->id)->exists()) {
            return;
        }

        $price = $organization->plan->monthly_price ?? self::PLAN_PRICES['Premium'];

        foreach ([-2, -1, 0] as $month) {
            app(CreateSubscriptionCharge::class)->handle($organization, ['period' => DemoDates::month($month), 'amount' => $price]);
        }

        app(RegisterSubscriptionPayment::class)->handle($organization, [
            'amount' => $price, 'paid_on' => DemoDates::day(-1, 8),
            'method' => SubscriptionPaymentMethod::Transfer, 'reference' => 'DEMO-PLAT-1',
        ]);
    }

    private function seedBase(): void
    {
        $accounts = $this->accounts();

        // SP1: Básico, Premium, Profesional y Demo ya vienen de la migración 100103.
        $plan = DemoSeeding::active()
            ? Plan::query()->where('is_demo', true)->sole()
            : Plan::query()->firstOrCreate(['name' => 'Premium'], ['min_units' => 51, 'max_units' => 150]);

        $organization = app(CreateOrganization::class)->handle([
            'name' => DemoSeeding::organizationName(),
            'country' => 'BO',
            'plan_id' => $plan->id,
            'contact_email' => DemoSeeding::email('contacto'),
        ]);
        DemoSeeding::bind($organization->id);

        // SP3: en la Demo, admin@ responde por la administradora desde el principio (no hay J5).
        if (DemoSeeding::active()) {
            app(AddOrganizationManager::class)->handle($organization, $accounts['admin']->email);
        }

        $torres = app(CreateCondominium::class)->handle($organization, [
            'name' => 'Torres del Sur', 'country' => 'BO', 'currency' => 'BOB',
            'timezone' => 'America/La_Paz', 'unit_label' => 'departamento', 'address' => 'Av. Ballivián 1234, Calacoto, La Paz', 'city' => 'LPZ',
        ], $accounts['admin']);

        $jardines = app(CreateCondominium::class)->handle($organization, [
            'name' => 'Jardines del Valle', 'country' => 'BO', 'currency' => 'BOB',
            'timezone' => 'America/La_Paz', 'unit_label' => 'vivienda', 'address' => 'Calle Los Pinos 45, Cochabamba', 'city' => 'CBBA',
        ], $accounts['admin']);

        $this->units($torres, ['A', 'B']);
        $this->units($jardines, ['C', 'D']);

        foreach ([
            'directorio' => CondominiumRole::Board,
            'contador' => CondominiumRole::Accountant,
            'mantenimiento' => CondominiumRole::Maintenance,
            'guardia' => CondominiumRole::Guard,
        ] as $account => $role) {
            $this->tenant->run($torres->id, fn () => app(AddMember::class)->handle($torres, $accounts[$account], $role));
        }

        // Propietaria en los dos condominios (para probar el cambio de condominio) e inquilino.
        $this->resident($torres, 'A-101', $accounts['propietario'], 'owner', primary: true, billing: true);
        $this->resident($jardines, 'C-101', $accounts['propietario'], 'owner', primary: true, billing: true);
        $this->resident($torres, 'A-102', $accounts['inquilino'], 'tenant', primary: true);

        foreach (self::RESIDENTS as $condominiumName => $units) {
            $condominium = $condominiumName === $torres->name ? $torres : $jardines;

            foreach ($units as $code => $name) {
                $this->tenant->run($condominium->id, fn () => app(AddResident::class)->handle(
                    Unit::query()->where('code', $code)->sole(),
                    ['name' => $name, 'email' => DemoSeeding::email(Str::slug($name, '.')), 'relation' => 'owner', 'is_primary' => true, 'is_billing_contact' => true],
                ));
            }
        }

        // Una invitación pendiente: el correo sale por el mailer configurado (en dev, `log`).
        $this->tenant->run($torres->id, fn () => app(InviteMember::class)->handle(
            ['email' => DemoSeeding::email('nuevo.guardia'), 'role' => CondominiumRole::Guard->value],
            $accounts['admin'],
        ));

        $this->command?->info(DemoSeeding::active()
            ? 'Demo cargada. Cuentas: admin@, directorio@, contador@, mantenimiento@, guardia@, propietario@ e inquilino@'.DemoSeeding::DEMO_DOMAIN.'.'
            : 'Datos de ejemplo cargados. Cuentas: superadmin@, admin@, directorio@, contador@, mantenimiento@, guardia@, propietario@ e inquilino@demo.test (contraseña: '.self::PASSWORD.').');
    }

    /**
     * Las cuentas de ejemplo. En la Demo no hay superadmin; si una cuenta quedó de un reinicio
     * anterior, vuelve a su nombre y contraseña, sin doble factor.
     *
     * @return array<string, User>
     */
    private function accounts(): array
    {
        $names = [
            'superadmin' => 'Superadmin de la plataforma',
            'admin' => 'Ana Administradora',
            'directorio' => 'Diego Directorio',
            'contador' => 'Carmen Contadora',
            'mantenimiento' => 'Marcos Mantenimiento',
            'guardia' => 'Gabriel Guardia',
            'propietario' => 'Patricia Propietaria',
            'inquilino' => 'Iván Inquilino',
        ];

        $accounts = [];

        if (DemoSeeding::active()) {
            unset($names['superadmin']);
        }

        foreach ($names as $key => $name) {
            // Sin factory: en producción no está Faker (require-dev).
            $user = User::query()->firstOrNew(['email' => DemoSeeding::email($key)]);
            $user->forceFill([
                'name' => $name, 'password' => DemoSeeding::password(), 'email_verified_at' => now(), 'is_superadmin' => false,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
            ])->save();
            $accounts[$key] = $user;
        }

        if (isset($accounts['superadmin'])) {
            $accounts['superadmin']->forceFill(['is_superadmin' => true])->save();
        }

        return $accounts;
    }

    /**
     * 8 viviendas: dos pisos por bloque, dos por piso, con alícuotas que suman 100.
     *
     * @param  list<string>  $blocks
     */
    private function units(Condominium $condominium, array $blocks): void
    {
        $this->tenant->run($condominium->id, function () use ($blocks): void {
            foreach ($blocks as $block) {
                foreach ([1, 2] as $floor) {
                    foreach ([1, 2] as $number) {
                        app(CreateUnit::class)->handle([
                            'code' => sprintf('%s-%d%02d', $block, $floor, $number),
                            'block' => $block,
                            'floor' => (string) $floor,
                            'type' => 'dwelling',
                            'aliquot' => '12.5',
                            'area_m2' => $number === 1 ? '85' : '62.5',
                            'is_active' => true,
                        ]);
                    }
                }
            }
        });
    }

    private function resident(Condominium $condominium, string $code, User $user, string $relation, bool $primary = false, bool $billing = false): void
    {
        $this->tenant->run($condominium->id, fn () => app(AddResident::class)->handle(
            Unit::query()->where('code', $code)->sole(),
            ['name' => $user->name, 'email' => $user->email, 'relation' => $relation, 'is_primary' => $primary, 'is_billing_contact' => $billing],
        ));
    }
}
