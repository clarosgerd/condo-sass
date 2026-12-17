<?php

declare(strict_types=1);

namespace App\Shared\Import;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Las filas que no se importaron se guardan una hora en caché, atadas al condominio y a quien
 * importó, para bajarlas como Excel. Cada importación usa su propio prefijo.
 */
final class ImportErrorReport
{
    private const int TTL_MINUTES = 60;

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  list<array{row: int, values: array<string, string|null>, messages: list<string>}>  $errors
     * @return string|null id del reporte; null si no hubo errores
     */
    public function store(string $prefix, ?int $userId, array $errors): ?string
    {
        if ($errors === []) {
            return null;
        }

        $report = (string) Str::uuid();
        Cache::put($this->key($prefix, $report), [
            'condominium_id' => $this->tenant->idOrFail(),
            'user_id' => $userId,
            'errors' => $errors,
        ], now()->addMinutes(self::TTL_MINUTES));

        return $report;
    }

    /**
     * Los errores del reporte, o null si venció o es de otro condominio u otra persona.
     *
     * @return list<array{row: int, values: array<string, string|null>, messages: list<string>}>|null
     */
    public function find(string $prefix, string $report, ?int $userId): ?array
    {
        /** @var array{condominium_id: int, user_id: int|null, errors: list<array{row: int, values: array<string, string|null>, messages: list<string>}>}|null $data */
        $data = Cache::get($this->key($prefix, $report));

        if ($data === null || $data['condominium_id'] !== $this->tenant->idOrFail() || $data['user_id'] !== $userId) {
            return null;
        }

        return $data['errors'];
    }

    private function key(string $prefix, string $report): string
    {
        return $prefix.':'.$report;
    }
}
