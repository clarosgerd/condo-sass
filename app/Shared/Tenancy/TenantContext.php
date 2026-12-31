<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Guarda el condominio activo durante una petición, un job o un comando.
 *
 * Se registra como "scoped" (ver TenancyServiceProvider): una instancia por
 * ciclo de vida de petición/job, nunca compartida entre ellos.
 */
final class TenantContext
{
    private ?int $condominiumId = null;

    public function set(int $condominiumId): void
    {
        $this->condominiumId = $condominiumId;
    }

    public function forget(): void
    {
        $this->condominiumId = null;
    }

    public function has(): bool
    {
        return $this->condominiumId !== null;
    }

    public function id(): ?int
    {
        return $this->condominiumId;
    }

    /**
     * Devuelve el condominio activo o lanza excepción. Es la base de "fallar cerrado".
     */
    public function idOrFail(): int
    {
        return $this->condominiumId ?? throw new NoTenantContextException;
    }

    /**
     * Ejecuta un bloque dentro de un condominio y restaura el contexto anterior,
     * incluso si el bloque lanza una excepción.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(int $condominiumId, Closure $callback): mixed
    {
        $previous = $this->condominiumId;
        $this->condominiumId = $condominiumId;

        try {
            return $callback();
        } finally {
            $this->condominiumId = $previous;
        }
    }

    /**
     * Deja un bloque para después del commit, en el condominio activo de ahora (o sin ninguno).
     *
     * DB::afterCommit corre cuando termina la transacción de más afuera, que puede cerrarse ya fuera del
     * condominio: pasa al reiniciar la Demo, que siembra todo en una sola transacción. Los avisos leen el
     * condominio activo, así que van por acá.
     */
    public function afterCommit(Closure $callback): void
    {
        $condominiumId = $this->condominiumId;

        DB::afterCommit(function () use ($condominiumId, $callback): void {
            $previous = $this->condominiumId;
            $this->condominiumId = $condominiumId;

            try {
                $callback();
            } finally {
                $this->condominiumId = $previous;
            }
        });
    }
}
