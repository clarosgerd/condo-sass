<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\Organization;
use Closure;
use RuntimeException;

/**
 * SP3 (doc 22): los seeders de ejemplo sirven para dos cosas. Normalmente cargan la demo de
 * desarrollo (Gestora Andina, cuentas `@demo.test`, contraseña `password`). Dentro de `run()`
 * cargan la administradora del plan Demo, que corre también en producción: cuentas `@prueba.test`,
 * la contraseña de `platform.demo.password`, sin superadmin, y `RunForEachCondominium` recorre solo
 * los condominios de esa administradora, así ningún seeder toca a otra.
 *
 * El dominio `.test` está reservado: a esas cuentas no les sale ningún correo.
 */
final class DemoSeeding
{
    public const string DOMAIN = 'demo.test';

    public const string DEMO_DOMAIN = 'prueba.test';

    public const string ORGANIZATION = 'Gestora Andina';

    public const string DEMO_ORGANIZATION = 'Administradora Demo';

    public const string PASSWORD = 'password';

    private static bool $active = false;

    private static ?int $organizationId = null;

    /**
     * Corre el bloque cargando la administradora Demo. La crea TenancyDemoSeeder y la fija con
     * `bind()`; hasta entonces no se recorre ningún condominio.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        [$active, $organizationId] = [self::$active, self::$organizationId];
        [self::$active, self::$organizationId] = [true, null];

        try {
            return $callback();
        } finally {
            [self::$active, self::$organizationId] = [$active, $organizationId];
        }
    }

    public static function bind(int $organizationId): void
    {
        if (self::$active) {
            self::$organizationId = $organizationId;
        }
    }

    public static function active(): bool
    {
        return self::$active;
    }

    /** La administradora que se está cargando (solo dentro de `run()`, después de `bind()`). */
    public static function organizationId(): ?int
    {
        return self::$organizationId;
    }

    public static function organizationName(): string
    {
        return self::$active ? self::DEMO_ORGANIZATION : self::ORGANIZATION;
    }

    /** La administradora de ejemplo: la Demo que se está cargando o Gestora Andina. */
    public static function organization(): ?Organization
    {
        if (self::$active) {
            return self::$organizationId === null ? null : Organization::query()->find(self::$organizationId);
        }

        return Organization::query()->where('name', self::ORGANIZATION)->first();
    }

    /** La dirección de una cuenta de ejemplo: `admin` → admin@demo.test o admin@prueba.test. */
    public static function email(string $local): string
    {
        return $local.'@'.(self::$active ? self::DEMO_DOMAIN : self::DOMAIN);
    }

    public static function password(): string
    {
        if (! self::$active) {
            return self::PASSWORD;
        }

        $password = config('platform.demo.password');

        return is_string($password) && $password !== '' ? $password : self::PASSWORD;
    }

    /** Los datos de ejemplo no se cargan en producción, salvo los de la administradora Demo. */
    public static function guard(): void
    {
        if (app()->isProduction() && ! self::$active) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }
    }
}
