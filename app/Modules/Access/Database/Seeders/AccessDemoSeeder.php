<?php

declare(strict_types=1);

namespace App\Modules\Access\Database\Seeders;

use App\Models\User;
use App\Modules\Access\Actions\CreateAccessPoint;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Actions\RegisterVisit;
use App\Modules\Access\Actions\SaveAuthorizedVisitor;
use App\Modules\Access\Actions\SaveRestrictedPerson;
use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\EnsureAdministrationUnit;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Support\DemoSeeding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Datos de ejemplo de portería (12-fase-2a1-backlog.md). Corre después de TenancyDemoSeeder.
 *
 * - K1: cada condominio tiene "General" (lo crea el alta) y suma "Vehicular".
 * - K2: seis visitas de los últimos tres días, contados desde que corre el seeder (portería
 *   trabaja con el día de hoy). Dos siguen adentro.
 * - L1: una persona restringida en todo el condominio, para probar la alerta (CI 4455667).
 * - N1: propietario@ espera a una persona hoy y tiene un cumpleaños para 20 el fin de semana.
 *
 * Idempotente: lo que ya existe no se repite.
 */
final class AccessDemoSeeder extends Seeder
{
    /**
     * Días atrás, hora de entrada y de salida (null: sigue adentro) en la zona del condominio.
     *
     * @var list<array{days: int, in: string, out: string|null, type: VisitType, name: string|null, document: string|null, plate: string|null, unit: int|null, notes: string|null}>
     */
    private const array VISITS = [
        ['days' => 2, 'in' => '09:23', 'out' => '11:20', 'type' => VisitType::Person, 'name' => 'Mariana Lejía', 'document' => '5012345', 'plate' => null, 'unit' => 3, 'notes' => null],
        ['days' => 2, 'in' => '16:44', 'out' => '18:20', 'type' => VisitType::Delivery, 'name' => 'Pedidos Ya', 'document' => null, 'plate' => null, 'unit' => 2, 'notes' => null],
        ['days' => 1, 'in' => '08:10', 'out' => '10:00', 'type' => VisitType::Provider, 'name' => 'Jardinería El Bosque', 'document' => '6901234', 'plate' => '2333CKT', 'unit' => 0, 'notes' => 'Poda de áreas verdes'],
        ['days' => 1, 'in' => '15:31', 'out' => '17:00', 'type' => VisitType::Person, 'name' => 'Silvia Chávez', 'document' => '2890123', 'plate' => null, 'unit' => 4, 'notes' => null],
        ['days' => 0, 'in' => '00:05', 'out' => null, 'type' => VisitType::Person, 'name' => 'Carlos Méndez', 'document' => '5123456', 'plate' => null, 'unit' => 1, 'notes' => null],
        ['days' => 0, 'in' => '00:10', 'out' => null, 'type' => VisitType::Provider, 'name' => 'Técnico de internet', 'document' => '7123450', 'plate' => '4512KTP', 'unit' => null, 'notes' => 'Revisa la antena del techo'],
    ];

    public function run(RunForEachCondominium $condominiums, EnsureDefaultAccessPoint $default, CreateAccessPoint $create, RegisterVisit $register, ListActiveUnits $units, SaveRestrictedPerson $restrict, CreateVisitInvitation $invite, ListResidentUnits $residentUnits, SaveAuthorizedVisitor $frequent): void
    {
        $guardId = User::query()->where('email', DemoSeeding::email('guardia'))->value('id');
        $adminId = User::query()->where('email', DemoSeeding::email('admin'))->value('id');
        $hostId = User::query()->where('email', DemoSeeding::email('propietario'))->value('id');

        $condominiums->handle(function (Condominium $condominium) use ($default, $create, $register, $units, $restrict, $invite, $residentUnits, $frequent, $guardId, $adminId, $hostId): void {
            $default->handle($condominium->id);

            if (! AccessPoint::query()->whereRaw('lower(name) = ?', ['vehicular'])->exists()) {
                $create->handle(['name' => 'Vehicular']);
            }

            if (! Visit::query()->exists()) {
                $this->seedVisits($condominium, $register, $units->handle(), $guardId);
            }

            if (! RestrictedPerson::query()->exists()) {
                $restrict->handle(null, [
                    'document' => '4455667',
                    'name' => 'Ricardo Saucedo',
                    'reason' => 'Ingreso prohibido por el directorio: daños en áreas comunes. Avisar a la administración.',
                    'unit_id' => null,
                    'is_active' => true,
                ], $adminId);
            }

            $unitId = $hostId === null ? null : ($residentUnits->handle($hostId)[0]['id'] ?? null);

            if ($unitId !== null && ! VisitInvitation::query()->exists()) {
                $this->seedInvitations($condominium, $invite, $unitId, $hostId);
            }

            // P1: el personal doméstico de propietario@.
            if ($unitId !== null && ! AuthorizedVisitor::query()->exists()) {
                $frequent->handle(null, [
                    'type' => 'domestic', 'name' => 'Juana Choque', 'document' => '3344556', 'plate' => null,
                    'days' => [1, 3, 5], 'starts_at' => '08:00', 'ends_at' => '17:00', 'is_active' => true,
                ], ['unit_id' => $unitId, 'host_id' => $hostId, 'by_administration' => false]);
            }

            // O3: la administración espera al técnico del ascensor.
            $administrationId = array_column($units->handle(), 'id', 'code')[EnsureAdministrationUnit::CODE] ?? null;

            if ($adminId !== null && $administrationId !== null && ! VisitInvitation::query()->where('by_administration', true)->exists()) {
                $now = CarbonImmutable::now($condominium->timezone);
                $invite->handle([
                    'unit_id' => $administrationId, 'type' => VisitType::Provider->value, 'name' => 'Técnico del ascensor', 'document' => null, 'plate' => null,
                    'valid_from' => $now->startOfDay()->utc(), 'valid_until' => $now->addDays(3)->endOfDay()->utc(),
                    'max_uses' => 2, 'instructions' => 'Que pase por la oficina a buscar la llave.',
                ], $adminId, byAdministration: true);
            }
        });
    }

    private function seedInvitations(Condominium $condominium, CreateVisitInvitation $invite, int $unitId, int $hostId): void
    {
        $now = CarbonImmutable::now($condominium->timezone);
        $party = $now->next(CarbonImmutable::SATURDAY);

        $invite->handle([
            'unit_id' => $unitId, 'type' => VisitType::Person->value, 'name' => 'Lucía Fernández', 'document' => '6543210', 'plate' => null,
            'valid_from' => $now->startOfDay()->utc(), 'valid_until' => $now->addDay()->endOfDay()->utc(),
            'max_uses' => 1, 'instructions' => 'Puede estacionar en visitas.',
        ], $hostId);
        $invite->handle([
            'unit_id' => $unitId, 'type' => VisitType::Person->value, 'name' => 'Cumpleaños de Mateo', 'document' => null, 'plate' => null,
            'valid_from' => $party->setTime(15, 0)->utc(), 'valid_until' => $party->setTime(22, 0)->utc(),
            'max_uses' => 20, 'instructions' => 'Es en el salón de eventos.',
        ], $hostId);
    }

    /**
     * @param  list<array{id: int, code: string, resident: string|null}>  $units
     */
    private function seedVisits(Condominium $condominium, RegisterVisit $register, array $units, ?int $guardId): void
    {
        $general = AccessPoint::query()->whereRaw('lower(name) = ?', ['general'])->value('id')
            ?? AccessPoint::query()->where('is_active', true)->value('id');
        $vehicular = AccessPoint::query()->whereRaw('lower(name) = ?', ['vehicular'])->value('id') ?? $general;
        $now = CarbonImmutable::now($condominium->timezone);

        foreach (self::VISITS as $item) {
            $day = $now->subDays($item['days']);
            $enteredAt = $day->setTimeFromTimeString($item['in']);

            // Las de hoy: unos minutos antes de ahora, para que no queden en el futuro.
            if ($item['days'] === 0) {
                $enteredAt = $now->subMinutes(90 - (int) substr($item['in'], 3));
            }

            $visit = $register->handle([
                'client_uuid' => (string) Str::uuid7(),
                'type' => $item['type']->value,
                'name' => $item['name'],
                'document' => $item['document'],
                'plate' => $item['plate'],
                'unit_id' => $item['unit'] === null ? null : ($units[$item['unit']]['id'] ?? null),
                'access_point_id' => $item['plate'] === null ? (int) $general : (int) $vehicular,
                'notes' => $item['notes'],
            ], $guardId)['visit'];

            // El registro usa la hora del servidor; la demo la lleva a su día.
            $visit->forceFill([
                'entered_at' => $enteredAt->utc(),
                'exited_at' => $item['out'] === null ? null : $day->setTimeFromTimeString($item['out'])->utc(),
                'exited_by' => $item['out'] === null ? null : $guardId,
            ])->saveQuietly();
        }
    }
}
