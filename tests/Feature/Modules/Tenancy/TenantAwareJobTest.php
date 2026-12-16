<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Jobs\RunInTenant;
use App\Shared\Jobs\TenantAwareJob;
use App\Shared\Tenancy\NoTenantContextException;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Queue\SerializesModels;

/**
 * Job de prueba: anota en qué condominio corrió y cuántas viviendas ve.
 */
final class ProbeTenantJob extends TenantAwareJob
{
    use SerializesModels;

    /** @var list<array{?int, int}> */
    public static array $seen = [];

    public function __construct(public ?Unit $unit = null) {}

    public function handle(TenantContext $tenant): void
    {
        self::$seen[] = [$tenant->id(), Unit::query()->count()];
    }
}

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->tenant->forget();
    ProbeTenantJob::$seen = [];

    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    $this->tenant->run($this->a->id, fn () => Unit::factory()->count(2)->create());
    $this->tenant->run($this->b->id, fn () => Unit::factory()->create());
});

it('ejecuta el job dentro del condominio indicado y luego restaura el contexto', function () {
    $job = new class
    {
        public ?int $condominiumId = null;
    };
    $job->condominiumId = $this->a->id;

    $seen = (new RunInTenant)->handle($job, fn () => app(TenantContext::class)->id());

    expect($seen)->toBe($this->a->id)
        ->and($this->tenant->has())->toBeFalse();
});

it('falla cerrado si el job no indica condominio', function (object $job) {
    $ran = false;

    try {
        (new RunInTenant)->handle($job, function () use (&$ran) {
            $ran = true;
        });
    } finally {
        expect($ran)->toBeFalse();
    }
})->with([
    'sin la propiedad' => fn () => new class {},
    'con la propiedad vacía' => fn () => new class
    {
        public ?int $condominiumId = null;
    },
])->throws(NoTenantContextException::class);

it('un job despachado por la cola corre en su condominio y solo ve sus datos', function () {
    ProbeTenantJob::dispatch()->forTenant($this->a->id);
    ProbeTenantJob::dispatch()->forTenant($this->b->id);

    expect(ProbeTenantJob::$seen)->toBe([[$this->a->id, 2], [$this->b->id, 1]])
        ->and($this->tenant->has())->toBeFalse();
});

it('un job despachado sin condominio no se ejecuta', function () {
    ProbeTenantJob::dispatch();
})->throws(NoTenantContextException::class);

it('un job despachado desde otro condominio corre en el que se le indicó', function () {
    $this->tenant->run($this->b->id, fn () => ProbeTenantJob::dispatch()->forTenant($this->a->id));

    expect(ProbeTenantJob::$seen)->toBe([[$this->a->id, 2]]);
});

it('un job que suma su propio middleware conserva el del condominio', function () {
    $job = new class extends TenantAwareJob
    {
        public function middleware(): array
        {
            return [...parent::middleware(), new stdClass];
        }
    };

    expect($job->middleware()[0])->toBeInstanceOf(RunInTenant::class);
});

it('un job con un modelo del condominio lo recibe de vuelta al deserializarse', function () {
    $unit = $this->tenant->run($this->a->id, fn () => Unit::query()->firstOrFail());

    $job = unserialize(serialize((new ProbeTenantJob($unit))->forTenant($this->a->id)));

    expect($job->unit?->is($unit))->toBeTrue()
        ->and($job->condominiumId)->toBe($this->a->id);
});
