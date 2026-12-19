<?php

declare(strict_types=1);

namespace App\Shared\Export;

use Carbon\CarbonInterface;

/**
 * J1 (PLT-02, 02-arquitectura: "Exportable con salida PDF y Excel desde la misma consulta"): un
 * listado que se puede exportar. La clase que lo implementa es la misma que arma la consulta de la
 * pantalla, así la exportación sale con los mismos filtros, búsqueda y orden.
 */
interface Exportable
{
    /** "Abonos", "Estado de deudas". */
    public function exportTitle(): string;

    /**
     * Los filtros aplicados, para leerlos en el archivo: "Cuenta: EXPEN · Expensas".
     *
     * @return list<string>
     */
    public function exportFilters(): array;

    /**
     * @return list<ExportColumn>
     */
    public function exportColumns(): array;

    /** Cuántas filas van a salir (decide si se baja en el momento o va a la cola). */
    public function exportCount(): int;

    /**
     * Todas las filas, sin paginar, en el orden de las columnas. Montos en unidad menor (centavos);
     * fechas como CarbonInterface o 'Y-m-d'.
     *
     * @return iterable<list<string|int|CarbonInterface|null>>
     */
    public function exportRows(): iterable;
}
