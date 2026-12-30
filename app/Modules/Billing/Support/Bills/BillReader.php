<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support\Bills;

/**
 * SP6, capa 2: lee una factura de servicio y devuelve los datos con el esquema del §4 del PRD del
 * extractor. Sin configurar (`available()` falso) solo queda la capa 1 y la carga a mano.
 */
interface BillReader
{
    public function available(): bool;

    /**
     * Con texto (PDF de la capa 1) se lee el texto; sin texto, el archivo (foto o escaneo).
     *
     * @param  list<string>  $providers  nombres de las empresas del catálogo
     * @return array<string, mixed>
     *
     * @throws UnreadableBill si no se pudo leer
     */
    public function read(string $absolutePath, string $mime, string $text, array $providers, ?string $detected): array;
}
