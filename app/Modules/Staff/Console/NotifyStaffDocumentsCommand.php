<?php

declare(strict_types=1);

namespace App\Modules\Staff\Console;

use App\Modules\Staff\Actions\NotifyExpiringStaffDocuments;
use Illuminate\Console\Command;

/**
 * PE4 (PER-09): el aviso diario de los documentos del personal por vencer. Correrlo de nuevo no
 * repite avisos.
 */
final class NotifyStaffDocumentsCommand extends Command
{
    protected $signature = 'personal:avisar-documentos';

    protected $description = 'Avisa a cada administradora de los documentos de su personal que vencen o vencieron';

    public function handle(NotifyExpiringStaffDocuments $notify): int
    {
        $this->components->info(__('Documentos avisados: :count', ['count' => $notify->handle()]));

        return self::SUCCESS;
    }
}
