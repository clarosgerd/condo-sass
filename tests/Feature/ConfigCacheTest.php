<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

/*
 * A7: `php artisan config:cache` corre en cada despliegue y falla si algún valor no sobrevive a
 * `var_export` (un objeto sin `__set_state`, una closure). Los tests no cachean la config, así
 * que se revisa acá con el mismo criterio que ConfigCacheCommand.
 */

/**
 * @param  array<string, mixed>  $config
 * @return list<string> claves que no se pueden cachear
 */
function nonCacheableConfig(array $config): array
{
    try {
        eval('return '.var_export($config, true).';');

        return [];
    } catch (Throwable) {
        // Sigue abajo para encontrar la clave.
    }

    $found = [];

    foreach (Arr::dot($config) as $key => $value) {
        try {
            eval('return '.var_export($value, true).';');
        } catch (Throwable) {
            $found[] = (string) $key;
        }
    }

    return $found;
}

it('toda la config se puede cachear', function () {
    expect(nonCacheableConfig(config()->all()))->toBe([]);
});

it('detecta un valor que rompería config:cache', function () {
    config(['ejemplo.objeto' => new ArrayObject]);

    expect(nonCacheableConfig(config()->all()))->toBe(['ejemplo.objeto']);
});
