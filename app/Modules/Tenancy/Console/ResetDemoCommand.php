<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Support\DemoPurge;
use App\Modules\Tenancy\Support\DemoSeeding;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * SP3 (doc 22): vuelve la administradora del plan Demo a sus datos de ejemplo. Borra todo lo que se
 * le agregó (condominios, cobranza, portería, personas que solo estaban ahí, archivos) y la vuelve a
 * sembrar con los mismos seeders de la demo, acotados a ella (DemoSeeding). Corre todos los días a
 * las 03:00 (LP2), en staging y en producción.
 *
 * Candados: tiene que haber un solo plan Demo y a lo sumo una administradora en él, y esa
 * administradora no puede tener pagos del plan (sería una real pasada a Demo por error). Todo va en
 * una transacción: si la siembra falla, la Demo queda como estaba.
 */
final class ResetDemoCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'plataforma:reiniciar-demo
        {--dry-run : Muestra lo que se borraría, sin tocar nada}
        {--si-existe : No crea la Demo si todavía no está (así corre la tarea programada)}
        {--force : Corre en producción sin preguntar}';

    protected $description = 'Vuelve la administradora Demo a sus datos de ejemplo';

    public function handle(DemoPurge $purge): int
    {
        $plan = Plan::query()->where('is_demo', true)->first();

        if ($plan === null) {
            $this->components->error(__('No hay plan Demo: corré las migraciones.'));

            return self::FAILURE;
        }

        $organizations = Organization::query()->where('plan_id', $plan->id)->get();

        if ($organizations->count() > 1) {
            $this->components->error(__('Hay :count administradoras en el plan Demo (:names): tiene que haber una sola.', [
                'count' => $organizations->count(), 'names' => $organizations->pluck('name')->implode(', '),
            ]));

            return self::FAILURE;
        }

        $organization = $organizations->first();

        if ($organization !== null && SubscriptionPayment::query()->where('organization_id', $organization->id)->exists()) {
            $this->components->error(__(':name está en el plan Demo pero tiene pagos del plan: no se reinicia. Revisá su plan.', ['name' => $organization->name]));

            return self::FAILURE;
        }

        if ($organization === null && $this->option('si-existe')) {
            $this->components->info(__('No hay administradora Demo: no se reinicia nada.'));

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            return $this->preview($purge, $organization);
        }

        if (! $this->confirmToProceed(__('Se borra y se vuelve a cargar la administradora Demo.'))) {
            return self::FAILURE;
        }

        $condominiums = $organization === null ? [] : array_values($organization->condominiums()->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        $seeder = $this->laravel->make(DatabaseSeeder::class)->setContainer($this->laravel)->setCommand($this);

        $summary = DB::transaction(function () use ($purge, $organization, $seeder): ?array {
            $summary = $organization === null ? null : $purge->handle($organization);

            Model::unguarded(fn () => DemoSeeding::run(fn () => $seeder->__invoke()));

            return $summary;
        });

        if ($organization !== null) {
            $purge->deleteFiles($organization->id, $condominiums);
        }

        $this->components->info($summary === null
            ? __('Demo creada: :name.', ['name' => DemoSeeding::DEMO_ORGANIZATION])
            : __('Demo reiniciada: :rows filas, :users personas y :files archivos borrados; datos de ejemplo cargados.', [
                'rows' => array_sum($summary['tables']), 'users' => $summary['users'], 'files' => $summary['files'],
            ]));

        return self::SUCCESS;
    }

    private function preview(DemoPurge $purge, ?Organization $organization): int
    {
        if ($organization === null) {
            $this->components->info(__('No hay administradora Demo: se crearía :name con sus datos de ejemplo.', ['name' => DemoSeeding::DEMO_ORGANIZATION]));

            return self::SUCCESS;
        }

        $summary = $purge->handle($organization, dryRun: true);

        $this->components->info(__('Se borraría :name y se volvería a cargar:', ['name' => $organization->name]));
        $this->table([__('Tabla'), __('Filas')], collect($summary['tables'])->map(fn (int $rows, string $table): array => [$table, $rows])->values()->all());
        $this->components->twoColumnDetail(__('Personas que solo están en la Demo'), (string) $summary['users']);
        $this->components->twoColumnDetail(__('Archivos'), (string) $summary['files']);

        return self::SUCCESS;
    }
}
