<?php

declare(strict_types=1);

namespace App\Modules\Exports\Actions;

use App\Modules\Exports\Support\ExportWriter;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportFormat;

/**
 * J1: escribe un Exportable al archivo, con los datos del condominio activo (nombre, moneda y
 * zona). La usan la descarga en el momento y el job de la cola. Devuelve cuántas filas salieron.
 */
final class WriteExport
{
    public function __construct(
        private readonly ExportWriter $writer,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    public function handle(Exportable $export, ExportFormat $format, string $path): int
    {
        $condominium = $this->condominium->handle();

        return $this->writer->write($export, $format, $path, [
            'name' => $condominium['name'],
            'currency' => $condominium['currency'],
            'timezone' => $condominium['timezone'],
        ]);
    }
}
