<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/*
 * B9: varios procesos piden números de la misma secuencia a la vez. Sin RefreshDatabase: los
 * procesos hijos usan sus propias conexiones y tienen que ver el condominio ya confirmado. El test
 * borra lo que creó al terminar.
 */

const SEQUENCE_PROCESSES = 6;
const SEQUENCE_CALLS_PER_PROCESS = 25;

beforeEach(function () {
    Artisan::call('migrate', ['--force' => true]);

    $this->organization = Organization::factory()->create(['name' => 'Concurrencia (test)']);
    $this->condominium = Condominium::factory()->create(['organization_id' => $this->organization->id]);
});

afterEach(function () {
    // En cascada borra el condominio y sus secuencias.
    $this->organization?->delete();
});

it('procesos simultáneos no reciben números repetidos ni dejan saltos', function () {
    $script = base_path('tests/Concurrency/fixtures/next-sequence.php');
    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'pgsql',
        'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
    ];

    $results = Process::pool(function ($pool) use ($script, $env) {
        foreach (range(1, SEQUENCE_PROCESSES) as $i) {
            $pool->as("p{$i}")->env($env)->timeout(120)->command([
                PHP_BINARY, $script, (string) $this->condominium->id, 'concurrencia', (string) SEQUENCE_CALLS_PER_PROCESS,
            ]);
        }
    })->start()->wait();

    $values = [];

    foreach ($results as $name => $result) {
        expect($result->successful())->toBeTrue("El proceso {$name} falló: ".$result->errorOutput());
        $values = [...$values, ...json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    sort($values);
    $total = SEQUENCE_PROCESSES * SEQUENCE_CALLS_PER_PROCESS;

    expect($values)->toBe(range(1, $total))
        ->and((int) DB::table('sequences')->where('condominium_id', $this->condominium->id)->value('last_value'))
        ->toBe($total);
});
