<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Actions\ApplyPlanChanges;
use App\Modules\Tenancy\Support\SubscriptionAccount;
use Illuminate\Console\Command;

/**
 * X6: aplica los cambios de plan que rigen desde hoy. Se puede repetir.
 */
final class ApplyPlanChangesCommand extends Command
{
    protected $signature = 'plataforma:aplicar-cambios-de-plan';

    protected $description = 'Aplica los cambios de plan que ya rigen';

    public function handle(ApplyPlanChanges $apply): int
    {
        $changed = $apply->handle(SubscriptionAccount::today());

        $this->components->info(trans_choice('{0} Ningún cambio de plan para hoy.|{1} Cambió de plan: :names|[2,*] Cambiaron de plan :count administradoras: :names', count($changed), [
            'count' => count($changed),
            'names' => implode(', ', $changed),
        ]));

        return self::SUCCESS;
    }
}
