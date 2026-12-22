<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateVisitInvitation;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/*
 * O1 (ACC-10): varios guardias leen a la vez la misma invitación grupal. Entran tantos como usos
 * tiene, ni uno más. Sin RefreshDatabase: los procesos hijos usan sus propias conexiones.
 */

beforeEach(function () {
    Artisan::call('migrate', ['--force' => true]);

    $this->organization = Organization::factory()->create(['name' => 'Concurrencia invitaciones (test)']);
    $this->condominium = Condominium::factory()->create(['organization_id' => $this->organization->id]);
    $this->host = User::factory()->create();
});

afterEach(function () {
    $id = $this->condominium->id;

    // Estas tablas no se borran en cascada, a propósito.
    foreach (['visits', 'visit_invitations', 'access_points', 'unit_residents', 'units'] as $table) {
        DB::table($table)->where('condominium_id', $id)->delete();
    }

    $this->organization->delete();
    $this->host->delete();
});

it('guardias simultáneos no pasan del máximo de usos', function () {
    [$pointId, $invitation] = app(TenantContext::class)->run($this->condominium->id, function () {
        app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
        $unit = Unit::factory()->create();
        app(AddResident::class)->handle($unit, ['name' => $this->host->name, 'email' => $this->host->email, 'relation' => 'owner']);

        return [AccessPoint::query()->value('id'), app(CreateVisitInvitation::class)->handle([
            'unit_id' => $unit->id, 'type' => 'person', 'name' => 'Cumpleaños', 'document' => null, 'plate' => null,
            'valid_from' => CarbonImmutable::now()->subHour(), 'valid_until' => CarbonImmutable::now()->addHour(), 'max_uses' => 10, 'instructions' => null,
        ], $this->host->id)];
    });

    $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => (string) config('database.connections.pgsql.database')];
    $results = Process::pool(function ($pool) use ($env, $pointId, $invitation) {
        foreach (range(1, 4) as $i) {
            $pool->as("p{$i}")->env($env)->timeout(120)->command([
                PHP_BINARY, base_path('tests/Concurrency/fixtures/enter-with-invitation.php'), (string) $this->condominium->id, (string) $pointId, $invitation->code, '6',
            ]);
        }
    })->start()->wait();

    $entered = 0;

    foreach ($results as $name => $result) {
        expect($result->successful())->toBeTrue("El proceso {$name} falló: ".$result->errorOutput());
        $entered += (int) $result->output();
    }

    expect($entered)->toBe(10)
        ->and((int) DB::table('visit_invitations')->where('id', $invitation->id)->value('uses'))->toBe(10)
        ->and(DB::table('visits')->where('visit_invitation_id', $invitation->id)->count())->toBe(10);
});
