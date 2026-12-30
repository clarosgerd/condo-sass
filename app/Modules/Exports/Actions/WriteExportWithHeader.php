<?php

declare(strict_types=1);

namespace App\Modules\Exports\Actions;

use App\Modules\Exports\Support\ExportWriter;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportFormat;

/**
 * PL3: como WriteExport, pero con el encabezado que se le pasa en vez del condominio activo. Para lo
 * que no es de un condominio, como el tablero de la plataforma. Devuelve cuántas filas salieron.
 */
final class WriteExportWithHeader
{
    public function __construct(private readonly ExportWriter $writer) {}

    public function handle(Exportable $export, ExportFormat $format, string $path, string $name, string $currency, string $timezone): int
    {
        return $this->writer->write($export, $format, $path, ['name' => $name, 'currency' => $currency, 'timezone' => $timezone]);
    }
}
