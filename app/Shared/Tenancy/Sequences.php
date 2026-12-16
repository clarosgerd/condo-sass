<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Correlativos por condominio y clave (tareas 001, 002…, recurrentes R001…, recibos). No usa el
 * `id` de la base: no repite números ni salta por inserciones fallidas de otras tablas.
 *
 * Bloquea la fila de la secuencia dentro de una transacción (SELECT … FOR UPDATE), de modo que dos
 * peticiones simultáneas no reciben el mismo número. Si se llama dentro de una transacción mayor,
 * el bloqueo dura hasta que esa transacción termina y, si se revierte, el número se libera.
 */
final class Sequences
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function next(string $key): int
    {
        if ($key === '' || mb_strlen($key) > 60) {
            throw new InvalidArgumentException(__('La clave de la secuencia debe tener entre 1 y 60 caracteres.'));
        }

        $condominiumId = $this->tenant->idOrFail();

        return DB::transaction(function () use ($condominiumId, $key): int {
            $find = fn (): ?object => DB::table('sequences')
                ->where('condominium_id', $condominiumId)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            $row = $find();

            if ($row === null) {
                // Si dos peticiones la crean a la vez, una inserta y la otra no hace nada (ON CONFLICT DO NOTHING).
                DB::table('sequences')->insertOrIgnore([
                    'condominium_id' => $condominiumId,
                    'key' => $key,
                    'last_value' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = $find() ?? throw new RuntimeException(__('No se pudo crear la secuencia :key.', ['key' => $key]));
            }

            $next = ((int) $row->last_value) + 1;

            DB::table('sequences')
                ->where('id', $row->id)
                ->update(['last_value' => $next, 'updated_at' => now()]);

            return $next;
        });
    }
}
