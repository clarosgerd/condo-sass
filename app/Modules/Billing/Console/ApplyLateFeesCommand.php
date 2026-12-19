<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Actions\ApplyLateFees;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Condominium;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;

/**
 * H2: el proceso diario de mora en cada condominio activo (multas y recordatorios). Lo corre el
 * scheduler todas las mañanas; se puede correr a mano sin duplicar nada.
 */
final class ApplyLateFeesCommand extends Command
{
    protected $signature = 'cobranza:aplicar-mora
        {--fecha= : Fecha a usar como "hoy" (AAAA-MM-DD), para pruebas o para ponerse al día}';

    protected $description = 'Aplica las multas por mora y manda los recordatorios de cada condominio';

    public function handle(RunForEachCondominium $forEach, ApplyLateFees $apply): int
    {
        $date = $this->option('fecha');

        try {
            $today = is_string($date) && $date !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null;
        } catch (InvalidFormatException) {
            $this->components->error(__('La fecha va como AAAA-MM-DD.'));

            return self::FAILURE;
        }

        /** @var list<array{string, int, int}> $rows */
        $rows = [];

        $forEach->handle(function (Condominium $condominium) use ($apply, $today, &$rows): void {
            $result = $apply->handle($today);
            $rows[] = [$condominium->name, $result['fees'], $result['reminders']];
        });

        $this->table([__('Condominio'), __('Multas'), __('Recordatorios')], $rows);

        return self::SUCCESS;
    }
}
